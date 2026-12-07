<?php

namespace App\Models;

use App\Notifications\TerminalDeviceReplacedNotification;
use App\Notifications\TerminalLinkWindowExpiredNotification;
use App\Notifications\TerminalProvisionedNotification;
use App\Services\DeviceHintsParser;
use App\Services\LocationRadiusService;
use App\Settings\GeneralSettings;
use App\Support\PhoneNormalizer;
use Carbon\CarbonInterface;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * Representa un dispositivo físico de marcación de asistencia en una sucursal.
 *
 * Puede autenticarse contra la API de sincronización offline (ver routes/api.php)
 * mediante un token Sanctum con ability `terminal:sync`, emitido al reclamar un
 * enlace de configuración (setup_token) generado desde TerminalResource.
 *
 * Implementa `Authenticatable` (no solo `HasApiTokens`) porque el terminal es
 * el "usuario" autenticado en las rutas de la API de sincronización — sin
 * esto, `$request->user()` funciona en producción (el guard de Sanctum
 * resuelve el usuario sin pasar por `Guard::setUser()`), pero el helper de
 * test `Sanctum::actingAs()` sí llama `setUser()` directamente, que exige
 * el contrato `Authenticatable` con tipado estricto.
 */
class Terminal extends Model implements AuthenticatableContract
{
    use Authenticatable, HasApiTokens;

    /** Mínimo de minutos configurable como umbral de desconexión por terminal (el heartbeat va cada ~90 s). */
    public const MIN_STALE_MINUTES = 5;

    /**
     * Días de la semana (ISO: 1 = lunes … 7 = domingo) para el horario de vigilancia.
     *
     * @var array<int, string>
     */
    public const WATCH_DAY_OPTIONS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    /** Días de anticipación con los que una garantía se considera «por vencer». */
    public const WARRANTY_EXPIRING_DAYS = 60;

    /** Ability Sanctum requerida para consumir la API de sincronización de terminales. */
    public const SYNC_ABILITY = 'terminal:sync';

    protected $fillable = [
        'name',
        'code',
        'branch_id',
        'status',
        'is_mobile',
        'device_brand',
        'device_model',
        'device_serial',
        'device_mac',
        'device_notes',
        'responsible_name',
        'responsible_phone',
        'purchased_at',
        'warranty_until',
        'user_agent',
        'installed_at',
        'installed_by_id',
        'last_seen_at',
        'last_heartbeat_at',
        'linked_at',
        'linked_ip',
        'last_employee_sync_at',
        'last_event_sync_at',
        'last_pending_events_count',
        'last_conflict_events_count',
        'setup_token',
        'setup_token_expires_at',
        'setup_token_consumed_at',
        'link_window_until',
        'link_window_opened_by_id',
        'stale_after_minutes',
        'confirm_exit',
        'watch_days',
        'watch_from',
        'watch_to',
        'watch_day_hours',
        'admin_pin',
        'clear_admin_pin',
        'device_report',
        'device_report_at',
        'queue_backlog_since',
        'health_snapshot',
    ];

    protected $hidden = [
        'setup_token',
        'admin_pin_salt',
        'admin_pin_hash',
    ];

    protected $casts = [
        'installed_at' => 'date',
        'purchased_at' => 'date',
        'warranty_until' => 'date',
        'last_seen_at' => 'datetime',
        'last_heartbeat_at' => 'datetime',
        'linked_at' => 'datetime',
        'last_employee_sync_at' => 'datetime',
        'last_event_sync_at' => 'datetime',
        'last_pending_events_count' => 'integer',
        'last_conflict_events_count' => 'integer',
        'setup_token_expires_at' => 'datetime',
        'setup_token_consumed_at' => 'datetime',
        'link_window_until' => 'datetime',
        'stale_after_minutes' => 'integer',
        'confirm_exit' => 'boolean',
        'watch_days' => 'array',
        'watch_day_hours' => 'array',
        'is_mobile' => 'boolean',
        'device_report' => 'array',
        'device_report_at' => 'datetime',
        'queue_backlog_since' => 'datetime',
        'health_snapshot' => 'array',
    ];

    // =========================================================================
    // BOOT
    // =========================================================================

    /** Genera el código único automáticamente al crear la terminal. */
    protected static function booted(): void
    {
        static::creating(function (Terminal $terminal) {
            if (empty($terminal->code)) {
                $terminal->code = static::generateUniqueCode();
            }
        });

        static::saving(function (Terminal $terminal) {
            $terminal->watch_day_hours = static::normalizeDayHours($terminal->watch_day_hours);
        });

        static::updated(function (Terminal $terminal) {
            if ($terminal->wasChanged('admin_pin_hash')) {
                $actor = auth()->user();
                TerminalEvent::record($terminal, $terminal->hasAdminPin() ? 'admin_pin_changed' : 'admin_pin_removed', null, $actor instanceof User ? $actor->id : null);
            }
        });
    }

    // =========================================================================
    // PIN DE ADMINISTRADOR
    // =========================================================================

    /** Iteraciones de PBKDF2 del PIN: el cliente deriva igual con WebCrypto (terminal/admin-pin.js). */
    public const ADMIN_PIN_ITERATIONS = 100000;

    /** Largo mínimo y máximo del PIN (solo dígitos). */
    public const ADMIN_PIN_MIN_LENGTH = 4;

    public const ADMIN_PIN_MAX_LENGTH = 8;

    /**
     * Deriva el PIN con PBKDF2-SHA256 (hex de 64 caracteres). Es lo único que se guarda y se manda al dispositivo.
     */
    public static function deriveAdminPin(string $pin, string $salt): string
    {
        return hash_pbkdf2('sha256', $pin, $salt, self::ADMIN_PIN_ITERATIONS, 64);
    }

    /** Define el PIN de administrador desde el formulario: vacío no cambia nada. Nunca se guarda en claro. */
    public function setAdminPinAttribute(?string $pin): void
    {
        if (blank($pin)) {
            return;
        }

        $salt = bin2hex(random_bytes(16));
        $this->attributes['admin_pin_salt'] = $salt;
        $this->attributes['admin_pin_hash'] = static::deriveAdminPin(trim($pin), $salt);
    }

    /** «Quitar el PIN» desde el formulario. */
    public function setClearAdminPinAttribute(mixed $clear): void
    {
        if (filter_var($clear, FILTER_VALIDATE_BOOLEAN)) {
            $this->attributes['admin_pin_salt'] = null;
            $this->attributes['admin_pin_hash'] = null;
        }
    }

    /** Si el terminal tiene un PIN de administrador definido. */
    public function hasAdminPin(): bool
    {
        return filled($this->admin_pin_hash) && filled($this->admin_pin_salt);
    }

    /**
     * Lo que el dispositivo guarda para verificar el PIN sin conexión, o null si no hay PIN.
     *
     * @return array{salt: string, hash: string, iterations: int}|null
     */
    public function adminPinConfig(): ?array
    {
        if (! $this->hasAdminPin()) {
            return null;
        }

        return ['salt' => $this->admin_pin_salt, 'hash' => $this->admin_pin_hash, 'iterations' => self::ADMIN_PIN_ITERATIONS];
    }

    // =========================================================================
    // RELACIONES
    // =========================================================================

    /** Solicitudes de vinculación por código de emparejamiento. */
    public function pairingRequests(): HasMany
    {
        return $this->hasMany(TerminalPairingRequest::class);
    }

    /** Bitácora de cambios de estado del terminal. */
    public function events(): HasMany
    {
        return $this->hasMany(TerminalEvent::class);
    }

    /** Comandos remotos enviados a este terminal. */
    public function commands(): HasMany
    {
        return $this->hasMany(TerminalCommand::class);
    }

    /** Sucursal a la que pertenece esta terminal. */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** Usuario que instaló la terminal. */
    public function installedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'installed_by_id');
    }

    /** Eventos de asistencia registrados desde esta terminal. */
    public function attendanceEvents(): HasMany
    {
        return $this->hasMany(AttendanceEvent::class);
    }

    // =========================================================================
    // HELPERS ESTÁTICOS — LABELS, COLORES, OPCIONES
    // =========================================================================

    /**
     * Opciones de estado para Select en formularios.
     *
     * @return array<string, string>
     */
    public static function getStatusOptions(): array
    {
        return [
            'active' => 'Activo',
            'inactive' => 'Inactivo',
        ];
    }

    /**
     * Labels cortos para badges y columnas.
     *
     * @return array<string, string>
     */
    public static function getStatusLabels(): array
    {
        return [
            'active' => 'Activo',
            'inactive' => 'Inactivo',
        ];
    }

    /**
     * Colores semánticos para badges de Filament.
     *
     * @return array<string, string>
     */
    public static function getStatusColors(): array
    {
        return [
            'active' => 'success',
            'inactive' => 'danger',
        ];
    }

    /**
     * Opciones de estado de conectividad para filtros.
     *
     * @return array<string, string>
     */
    public static function getConnectivityStatusOptions(): array
    {
        return [
            'unlinked' => 'Sin vincular',
            'online' => 'En línea',
            'stale' => 'Desconectado',
            'off_hours' => 'Fuera de horario',
            'never_connected' => 'Nunca conectado',
        ];
    }

    /**
     * Labels cortos para badges de conectividad.
     *
     * @return array<string, string>
     */
    public static function getConnectivityStatusLabels(): array
    {
        return [
            'unlinked' => 'Sin vincular',
            'online' => 'En línea',
            'stale' => 'Desconectado',
            'off_hours' => 'Fuera de horario',
            'never_connected' => 'Nunca conectado',
        ];
    }

    /**
     * Colores semánticos para badges de conectividad.
     *
     * @return array<string, string>
     */
    public static function getConnectivityStatusColors(): array
    {
        return [
            'unlinked' => 'danger',
            'online' => 'success',
            'stale' => 'danger',
            'off_hours' => 'gray',
            'never_connected' => 'gray',
        ];
    }

    /** Resumen diario de confiabilidad (disponibilidad, cortes e identificaciones), un registro por día. */
    public function dailyStats(): HasMany
    {
        return $this->hasMany(TerminalDailyStat::class);
    }

    /**
     * Opciones del filtro de garantía del equipo.
     *
     * @return array<string, string>
     */
    public static function getWarrantyStatusOptions(): array
    {
        return [
            'active' => 'Vigente',
            'expiring' => 'Por vencer',
            'expired' => 'Vencida',
            'unknown' => 'Sin datos de garantía',
        ];
    }

    /**
     * Colores de badge por estado de garantía.
     *
     * @return array<string, string>
     */
    public static function getWarrantyStatusColors(): array
    {
        return [
            'active' => 'success',
            'expiring' => 'warning',
            'expired' => 'danger',
            'unknown' => 'gray',
        ];
    }

    /**
     * Opciones de estado de cola de sincronización para filtros.
     *
     * @return array<string, string>
     */
    public static function getSyncQueueStatusOptions(): array
    {
        return [
            'ok' => 'Sin pendientes',
            'pending' => 'Con pendientes',
            'conflict' => 'Con conflictos',
        ];
    }

    /**
     * Labels cortos para badges de cola de sincronización.
     *
     * @return array<string, string>
     */
    public static function getSyncQueueStatusLabels(): array
    {
        return [
            'ok' => 'Sin pendientes',
            'pending' => 'Con pendientes',
            'conflict' => 'Con conflictos',
        ];
    }

    /**
     * Colores semánticos para badges de cola de sincronización.
     *
     * @return array<string, string>
     */
    public static function getSyncQueueStatusColors(): array
    {
        return [
            'ok' => 'gray',
            'pending' => 'warning',
            'conflict' => 'danger',
        ];
    }

    // =========================================================================
    // VERIFICADORES DE ESTADO
    // =========================================================================

    /** Indica si la terminal está activa. */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Indica si la terminal está inactiva. */
    public function isInactive(): bool
    {
        return $this->status === 'inactive';
    }

    /**
     * Estado de conectividad del terminal. La vinculación tiene prioridad
     * sobre el heartbeat: sin un token de sincronización vigente el terminal
     * no puede sincronizar ni (en el cliente) marcar, aunque haya tenido
     * heartbeats antes de que se le revocara el token. A partir de
     * `last_heartbeat_at` (a diferencia de `last_seen_at`, que también se
     * actualiza con cada carga de página vía sesión y por eso no distingue un
     * terminal que quedó abierto offline días de uno que realmente sigue
     * sincronizando):
     * - 'unlinked': sin token Sanctum vigente con ability `terminal:sync`
     *   (nunca se provisionó, se revocó, o el enlace de setup no se reclamó).
     * - 'never_connected': vinculado pero sin ningún heartbeat exitoso todavía.
     * - 'online': el último heartbeat exitoso está dentro del umbral
     *   configurado (`GeneralSettings->terminal_stale_threshold_minutes`).
     * - 'stale': el último heartbeat exitoso superó el umbral.
     */
    public function getConnectivityStatusAttribute(): string
    {
        if (! $this->hasActiveSyncToken()) {
            return 'unlinked';
        }

        if (! $this->last_heartbeat_at instanceof Carbon) {
            return 'never_connected';
        }

        if ($this->last_heartbeat_at->gte(now()->subMinutes($this->effectiveStaleMinutes()))) {
            return 'online';
        }

        return $this->isWithinWatchWindow() ? 'stale' : 'off_hours';
    }

    // =========================================================================
    // MONITOREO — UMBRAL, HORARIO DE VIGILANCIA Y REPORTE DEL DISPOSITIVO
    // =========================================================================

    /** Minutos sin heartbeat para considerarlo desconectado: el propio del terminal o, si no tiene, el global. */
    public function effectiveStaleMinutes(): int
    {
        return $this->stale_after_minutes ?? app(GeneralSettings::class)->terminal_stale_threshold_minutes;
    }

    /**
     * Horario de vigilancia efectivo del terminal: el propio si tiene alguno configurado y, si no,
     * el de su sucursal (`Branch::watch_*`); sin ninguno de los dos se vigila siempre (24/7).
     *
     * @return array{days: array<int, int>, from: ?string, to: ?string, day_hours: array<int, array{from: string, to: string}>, source: string} `source` = terminal|branch|none
     */
    public function watchConfig(): array
    {
        if ($this->hasOwnWatchSchedule()) {
            return ['days' => array_map('intval', $this->watch_days ?? []), 'from' => $this->watch_from, 'to' => $this->watch_to, 'day_hours' => static::dayHoursMap($this->watch_day_hours), 'source' => 'terminal'];
        }

        $branch = $this->branch;

        if ($branch && $branch->hasWatchSchedule()) {
            return ['days' => array_map('intval', $branch->watch_days ?? []), 'from' => $branch->watch_from, 'to' => $branch->watch_to, 'day_hours' => static::dayHoursMap($branch->watch_day_hours), 'source' => 'branch'];
        }

        return ['days' => [], 'from' => null, 'to' => null, 'day_hours' => [], 'source' => 'none'];
    }

    /** Indica si el terminal tiene días u horas de vigilancia propios (los tiene prioridad sobre los de la sucursal). */
    public function hasOwnWatchSchedule(): bool
    {
        return ! empty($this->watch_days) || filled($this->watch_from) || filled($this->watch_to) || ! empty($this->watch_day_hours);
    }

    /**
     * Indica si `$at` cae dentro del horario de vigilancia efectivo del terminal
     * (ver {@see self::watchConfig()}). Sin días ni horas se vigila siempre (24/7).
     */
    public function isWithinWatchWindow(?CarbonInterface $at = null): bool
    {
        $config = $this->watchConfig();

        // Sin hora explícita se usa la hora local de la sucursal (la zona horaria de la sucursal rige el horario).
        $at ??= $this->branch?->now();

        return static::windowContains($config['days'], $config['from'], $config['to'], $at, $config['day_hours']);
    }

    /**
     * Indica si `$at` cae dentro de un horario de vigilancia. Un rango que cruza medianoche
     * (ej. 22:00–06:00) pertenece al día en que empieza: a las 02:00 del martes cuenta como el
     * turno del lunes. Compartido por terminales y sucursales.
     *
     * `$dayHours` (ver {@see self::dayHoursMap()}) cambia las horas de ciertos días (por ejemplo, el sábado hasta el
     * mediodía); los demás días usan `$from`/`$to`. Los días de la semana que se vigilan siguen siendo `$days`.
     *
     * @param  array<int, int|string>  $days  Días ISO 1–7; vacío = todos.
     * @param  array<int, array{from: string, to: string}>  $dayHours  Horas propias por día ISO.
     */
    public static function windowContains(array $days, ?string $from, ?string $to, ?CarbonInterface $at = null, array $dayHours = []): bool
    {
        $days = array_map('intval', $days);

        if ($days === [] && ! $from && ! $to && $dayHours === []) {
            return true;
        }

        $at = Carbon::instance($at ?? now())->setTimezone(config('app.timezone'));
        $minutes = $at->hour * 60 + $at->minute;

        // Un rango que cruza medianoche empezó ayer: ese tramo cuenta con las horas del día en que empezó.
        $yesterday = static::dayRange($at->copy()->subDay()->isoWeekday(), $days, $from, $to, $dayHours);
        if ($yesterday !== null && $yesterday[0] > $yesterday[1] && $minutes < $yesterday[1]) {
            return true;
        }

        $today = static::dayRange($at->isoWeekday(), $days, $from, $to, $dayHours);

        if ($today === null) {
            return false;
        }

        [$fromMinutes, $toMinutes] = $today;

        return match (true) {
            $fromMinutes < $toMinutes => $minutes >= $fromMinutes && $minutes < $toMinutes,
            $fromMinutes > $toMinutes => $minutes >= $fromMinutes,
            default => true,
        };
    }

    /**
     * Rango de minutos (desde, hasta) que se vigila el día ISO `$day`, o null si ese día no se vigila.
     * Sin horas (ni generales ni propias del día) se vigila el día entero.
     *
     * @param  array<int, int>  $days
     * @param  array<int, array{from: string, to: string}>  $dayHours
     * @return array{0: int, 1: int}|null
     */
    private static function dayRange(int $day, array $days, ?string $from, ?string $to, array $dayHours): ?array
    {
        if ($days !== [] && ! in_array($day, $days, true)) {
            return null;
        }

        if (isset($dayHours[$day])) {
            [$from, $to] = [$dayHours[$day]['from'], $dayHours[$day]['to']];
        }

        if (! $from || ! $to) {
            return [0, 0];
        }

        $f = Carbon::createFromTimeString($from);
        $t = Carbon::createFromTimeString($to);

        return [$f->hour * 60 + $f->minute, $t->hour * 60 + $t->minute];
    }

    /**
     * Normaliza la lista `{day, from, to}` del formulario: días ISO únicos y ordenados, con las dos horas cargadas.
     * Devuelve null si no queda ninguno (así la base guarda null y no una lista vacía).
     *
     * @param  array<int, mixed>|null  $rows
     * @return array<int, array{day: int, from: string, to: string}>|null
     */
    public static function normalizeDayHours(?array $rows): ?array
    {
        $byDay = [];

        foreach ($rows ?? [] as $row) {
            $day = (int) ($row['day'] ?? 0);

            if ($day < 1 || $day > 7 || blank($row['from'] ?? null) || blank($row['to'] ?? null)) {
                continue;
            }

            $byDay[$day] = ['day' => $day, 'from' => substr((string) $row['from'], 0, 5), 'to' => substr((string) $row['to'], 0, 5)];
        }

        ksort($byDay);

        return $byDay === [] ? null : array_values($byDay);
    }

    /**
     * Mapa día ISO => horas propias a partir de la lista guardada, para consultarlo por día.
     *
     * @param  array<int, mixed>|null  $rows
     * @return array<int, array{from: string, to: string}>
     */
    public static function dayHoursMap(?array $rows): array
    {
        $map = [];

        foreach (static::normalizeDayHours($rows) ?? [] as $row) {
            $map[$row['day']] = ['from' => $row['from'], 'to' => $row['to']];
        }

        return $map;
    }

    /** Texto legible del horario de vigilancia efectivo; si lo hereda de la sucursal lo aclara. */
    public function watchScheduleLabel(): string
    {
        $config = $this->watchConfig();
        $label = static::windowLabel($config['days'], $config['from'], $config['to'], $config['day_hours']);

        return $config['source'] === 'branch' ? "{$label} (de la sucursal)" : $label;
    }

    /**
     * Texto legible de un horario de vigilancia (ej. "Lun a Vie · 08:00–20:00" o "Siempre (24/7)"). Con horas propias
     * en ciertos días las agrega al final (ej. "Lun, Mar, Sáb · 06:30–19:00 · Sáb 06:30–13:00").
     *
     * @param  array<int, int|string>  $days
     * @param  array<int, array{from: string, to: string}>  $dayHours
     */
    public static function windowLabel(array $days, ?string $from, ?string $to, array $dayHours = []): string
    {
        $days = collect($days)->map(fn ($d) => (int) $d)->sort()->values();
        $hours = $from && $to
            ? Carbon::createFromTimeString($from)->format('H:i').'–'.Carbon::createFromTimeString($to)->format('H:i')
            : null;
        $short = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];

        $extra = collect($dayHours)->sortKeys()
            ->map(fn (array $range, int $day) => "{$short[$day]} ".Carbon::createFromTimeString($range['from'])->format('H:i').'–'.Carbon::createFromTimeString($range['to'])->format('H:i'))
            ->implode(' · ');

        if ($days->isEmpty() && ! $hours && $extra === '') {
            return 'Siempre (24/7)';
        }

        $daysLabel = $days->isEmpty() || $days->count() === 7
            ? 'Todos los días'
            : $days->map(fn (int $d) => $short[$d])->implode(', ');
        $base = $hours ? "{$daysLabel} · {$hours}" : $daysLabel;

        return $extra === '' ? $base : "{$base} · {$extra}";
    }

    /**
     * Terminales cuyo último heartbeat superó su umbral (el propio o el global).
     *
     * @param  Builder<Terminal>  $query
     * @return Builder<Terminal>
     */
    public function scopeHeartbeatStale(Builder $query): Builder
    {
        return $query->whereNotNull('last_heartbeat_at')
            ->whereRaw('TIMESTAMPDIFF(SECOND, last_heartbeat_at, ?) > COALESCE(stale_after_minutes, ?) * 60', [now()->toDateTimeString(), app(GeneralSettings::class)->terminal_stale_threshold_minutes]);
    }

    /**
     * Terminales con heartbeat dentro de su umbral.
     *
     * @param  Builder<Terminal>  $query
     * @return Builder<Terminal>
     */
    public function scopeHeartbeatFresh(Builder $query): Builder
    {
        return $query->whereNotNull('last_heartbeat_at')
            ->whereRaw('TIMESTAMPDIFF(SECOND, last_heartbeat_at, ?) <= COALESCE(stale_after_minutes, ?) * 60', [now()->toDateTimeString(), app(GeneralSettings::class)->terminal_stale_threshold_minutes]);
    }

    /**
     * IDs de los terminales que ahora mismo están fuera de su horario de vigilancia.
     * Se evalúa en PHP (días + rangos que cruzan medianoche): son pocos terminales. Incluye los que heredan el horario de su sucursal.
     *
     * @return array<int, int>
     */
    public static function idsOutsideWatchWindow(): array
    {
        return static::query()
            ->with('branch')
            ->where(fn (Builder $q) => $q
                ->whereNotNull('watch_days')->orWhereNotNull('watch_from')->orWhereNotNull('watch_to')->orWhereNotNull('watch_day_hours')
                ->orWhereHas('branch', fn (Builder $b) => $b->whereNotNull('watch_days')->orWhereNotNull('watch_from')->orWhereNotNull('watch_to')->orWhereNotNull('watch_day_hours')))
            ->get()
            ->reject(fn (Terminal $terminal) => $terminal->isWithinWatchWindow())
            ->pluck('id')
            ->all();
    }

    /**
     * Registra un heartbeat: contadores de la cola offline, desde cuándo hay marcaciones
     * pendientes y el último reporte de estado del dispositivo (si el cliente lo envía;
     * los clientes viejos no lo hacen).
     *
     * @param  array<string, mixed>|null  $deviceReport
     */
    public function recordHeartbeat(?int $pendingEvents, ?int $conflictEvents, ?array $deviceReport = null): void
    {
        $attributes = [
            'last_seen_at' => now(),
            'last_heartbeat_at' => now(),
            'last_pending_events_count' => $pendingEvents,
            'last_conflict_events_count' => $conflictEvents,
        ];

        // Solo cuentan las marcaciones pendientes: un evento en conflicto ya fue rechazado por el servidor (queda en
        // `AttendanceMarkFailure`) y el dispositivo lo conserva sin reintentarlo, así que nunca "se vacía" y
        // dejaría la cola como atascada para siempre.
        if ($pendingEvents !== null) {
            $attributes['queue_backlog_since'] = $pendingEvents > 0 ? ($this->queue_backlog_since ?? now()) : null;
        }

        if ($deviceReport !== null) {
            $attributes['device_report'] = $deviceReport;
            $attributes['device_report_at'] = now();
        }

        $this->update($attributes);
    }

    /**
     * Encola un comando remoto que el terminal recibirá en su próximo heartbeat (≈90 s).
     * Si ya hay uno igual sin resolver devuelve ese (no se acumulan duplicados).
     * Solo terminales activos y vinculados pueden recibir comandos.
     *
     * @throws \DomainException si el terminal no puede recibir comandos o el comando no existe
     */
    public function sendCommand(string $command, ?User $by = null): TerminalCommand
    {
        if (! array_key_exists($command, TerminalCommand::getCommandLabels())) {
            throw new \DomainException('Comando desconocido.');
        }
        if (! $this->isActive() || ! $this->hasActiveSyncToken()) {
            throw new \DomainException('El terminal debe estar activo y vinculado para recibir comandos.');
        }

        return DB::transaction(function () use ($command, $by) {
            $existing = $this->commands()->open()->where('command', $command)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            $created = $this->commands()->create([
                'command' => $command,
                'status' => 'pending',
                'requested_by_id' => $by?->id,
                'expires_at' => now()->addMinutes(TerminalCommand::deliveryWindowMinutes($command)),
            ]);
            TerminalEvent::record($this, 'command_sent', ['command' => $command], $by?->id);

            return $created;
        });
    }

    /**
     * Entrega los comandos pendientes (los marca `delivered`) en la respuesta del heartbeat.
     *
     * @return array<int, array{id: int, command: string}>
     */
    public function deliverPendingCommands(): array
    {
        TerminalCommand::expireStale($this);

        return DB::transaction(function () {
            $pending = $this->commands()->where('status', 'pending')->orderBy('id')->lockForUpdate()->get();

            foreach ($pending as $command) {
                $command->update([
                    'status' => 'delivered',
                    'delivered_at' => now(),
                    // Un comando diferible espera horas la entrega, pero una vez entregado tiene el plazo normal para confirmarse.
                    'expires_at' => TerminalCommand::isDeferrable($command->command) ? now()->addMinutes(TerminalCommand::TTL_MINUTES) : $command->expires_at,
                ]);
            }

            return $pending->map(fn (TerminalCommand $c) => ['id' => $c->id, 'command' => $c->command])->all();
        });
    }

    /**
     * Procesa las confirmaciones que el terminal envía en el heartbeat. Ignora ids que no
     * pertenezcan a este terminal o que ya no estén `delivered`.
     *
     * @param  array<int, array{id: int, status: string, message?: string|null}>  $acks
     */
    public function acknowledgeCommands(array $acks): void
    {
        foreach ($acks as $ack) {
            $command = $this->commands()->whereIn('status', ['delivered', 'failed'])->find($ack['id']);
            if (! $command) {
                continue;
            }

            $ok = $ack['status'] === 'done';

            // Un teléfono suspendido puede confirmar después de que el plazo venció: si el comando quedó en "no confirmó"
            // y ahora informa "hecho", sí se ejecutó. Cualquier otro comando ya cerrado no se reabre.
            $late = $command->status === 'failed';
            if ($late && (! $ok || $command->result_message !== TerminalCommand::MESSAGE_NOT_CONFIRMED)) {
                continue;
            }

            $message = isset($ack['message']) ? mb_substr((string) $ack['message'], 0, 255) : null;
            $command->update(['status' => $ok ? 'done' : 'failed', 'completed_at' => now(), 'result_message' => $message]);
            TerminalEvent::record($this, $ok ? 'command_done' : 'command_failed', array_filter([
                'command' => $command->command,
                'message' => $message,
                'late' => $late ?: null,
            ], fn ($value) => $value !== null));
        }
    }

    /**
     * Identificador de la versión de la app que sirve el servidor (huella del manifest de
     * Vite, que cambia con cada build). El terminal lo reporta en el heartbeat y el panel
     * lo compara para detectar dispositivos que siguen corriendo código viejo.
     */
    public static function currentAppVersion(): string
    {
        static $version = null;

        return $version ??= is_file($manifest = public_path('build/manifest.json'))
            ? substr(md5_file($manifest), 0, 10)
            : 'dev';
    }

    /** El dispositivo reportó una versión distinta de la que sirve hoy el servidor (null = sin dato). */
    public function isAppOutdated(): ?bool
    {
        $reported = $this->device_report['app_version'] ?? null;

        return $reported === null ? null : $reported !== static::currentAppVersion();
    }

    /** Cola atascada: el terminal sincroniza (en línea) pero la cola no se vacía hace más del umbral configurado. */
    public function isQueueStuck(): bool
    {
        if ($this->connectivity_status !== 'online' || ! $this->queue_backlog_since) {
            return false;
        }

        return $this->queue_backlog_since->lte(now()->subMinutes(app(GeneralSettings::class)->terminal_queue_stuck_minutes));
    }

    /** Nivel de batería informado en el último reporte (null si el navegador no lo informa). */
    public function reportedBatteryLevel(): ?int
    {
        $level = $this->device_report['battery_level'] ?? null;

        return $level === null ? null : (int) $level;
    }

    /** Desfase del reloj del dispositivo respecto del servidor, en segundos, según el último reporte (null si no lo informa). */
    public function reportedClockSkewSeconds(): ?int
    {
        $seconds = $this->device_report['clock_skew_seconds'] ?? null;

        return $seconds === null ? null : (int) $seconds;
    }

    /** Empleados en caché que informó el dispositivo en su último reporte (null si no lo informa). */
    public function reportedCachedEmployees(): ?int
    {
        $count = $this->device_report['cached_employees'] ?? null;

        return $count === null ? null : (int) $count;
    }

    /**
     * Empleados activos de la sucursal del terminal con rostro registrado: son los únicos que el terminal puede
     * identificar y cachear. Cero significa que, por más que sincronice, no podrá identificar a nadie.
     */
    public function enrolledEmployeesCount(): int
    {
        return Employee::query()->active()->withFace()->markableAtBranch($this->branch_id)->count();
    }

    /** Empleados activos de la sucursal del terminal, con o sin rostro registrado (contexto del conteo de enrolados). */
    public function activeEmployeesCount(): int
    {
        return Employee::query()->active()->markableAtBranch($this->branch_id)->count();
    }

    /** El último reporte llegó dentro del umbral de desconexión: sus datos (batería, caché, reloj) son confiables. */
    public function hasFreshDeviceReport(): bool
    {
        return $this->device_report_at !== null
            && $this->device_report_at->gte(now()->subMinutes($this->effectiveStaleMinutes()));
    }

    /**
     * Si este terminal pide confirmar la salida y los descansos: el valor propio, o el de Configuración General
     * (`terminal_confirm_exit`) cuando no tiene (`confirm_exit` en null). La entrada siempre es automática.
     */
    public function confirmExitEnabled(?GeneralSettings $settings = null): bool
    {
        return $this->confirm_exit ?? (bool) ($settings ?? app(GeneralSettings::class))->terminal_confirm_exit;
    }

    /** Mediana de identificación (ms) a partir de la cual se considera lento el reconocimiento de un equipo. */
    public const SLOW_IDENTIFICATION_MS = 8000;

    /**
     * Cuánto tarda este equipo en reconocer a una persona, según su último reporte: mediana y percentil 90 de las
     * últimas identificaciones exitosas, medidas por el navegador. Null si todavía no informó ninguna.
     *
     * @return array{median_ms: int, p90_ms: int, samples: int}|null
     */
    public function identificationTiming(): ?array
    {
        $report = $this->device_report ?? [];
        $median = $report['identification_median_ms'] ?? null;

        if (! is_numeric($median)) {
            return null;
        }

        return [
            'median_ms' => (int) $median,
            'p90_ms' => (int) ($report['identification_p90_ms'] ?? $median),
            'samples' => (int) ($report['identification_samples'] ?? 0),
        ];
    }

    /** El equipo tarda en reconocer: la mediana de sus últimas identificaciones supera `SLOW_IDENTIFICATION_MS`. */
    public function isIdentificationSlow(): bool
    {
        $timing = $this->identificationTiming();

        return $timing !== null && $timing['median_ms'] >= self::SLOW_IDENTIFICATION_MS;
    }

    /**
     * Motivos conocidos por los que el navegador no concede el bloqueo de pantalla (Wake Lock), según el
     * `wake_lock_error` del reporte del dispositivo (`unsupported` o el nombre del error del navegador).
     *
     * @return array<string, string>
     */
    public static function getWakeLockErrorLabels(): array
    {
        return [
            'unsupported' => 'este navegador no permite mantener la pantalla encendida',
            'NotAllowedError' => 'el navegador no lo concedió (ahorro de energía, pestaña oculta o falta una interacción)',
            'AbortError' => 'el navegador interrumpió la solicitud',
            'NotSupportedError' => 'el dispositivo no lo admite',
            'hidden' => 'la pestaña del terminal está oculta o minimizada: el navegador suelta el bloqueo',
        ];
    }

    /** Motivo legible por el que el terminal no logra mantener la pantalla encendida, o null si no se informó. */
    public function wakeLockErrorLabel(): ?string
    {
        $error = $this->device_report['wake_lock_error'] ?? null;

        if (! is_string($error) || $error === '') {
            return null;
        }

        return self::getWakeLockErrorLabels()[$error] ?? "el navegador informó «{$error}»";
    }

    /**
     * Causas probables de que el terminal haya dejado de reportar, según su último reporte del dispositivo.
     * Son pistas para quien recibe el aviso de desconexión, no un diagnóstico: el reporte es de antes del corte.
     *
     * @return array<int, string>
     */
    public function offlineHints(): array
    {
        $report = $this->device_report ?? [];

        if ($report === []) {
            return ['Nunca informó el estado del dispositivo.'];
        }

        $hints = [];

        if (array_key_exists('wake_lock', $report) && $report['wake_lock'] === false) {
            $hints[] = 'No lograba mantener la pantalla encendida: probablemente el equipo se suspendió.'.($this->wakeLockErrorLabel() ? ' Motivo: '.$this->wakeLockErrorLabel().'.' : '');
        }

        if ($this->displayKind() === 'browser') {
            $hints[] = 'Estaba abierto en una pestaña del navegador, sin instalar como app.';
        }

        if (($report['save_data'] ?? false) === true) {
            $recommendations[] = [
                'title' => 'Desactivar el ahorro de datos',
                'text' => 'El equipo tiene activado el ahorro de datos: el sistema puede frenar la conexión de la app en segundo plano y causar cortes. Desactivarlo para el navegador o la app en los ajustes de datos del equipo.',
            ];
        }

        if ($this->reportedHidden() === true) {
            $hints[] = 'La pestaña del terminal estaba oculta o minimizada: el navegador la frena y suelta el bloqueo de pantalla.';
        }

        $level = $this->reportedBatteryLevel();
        if ($this->reportedCharging() === false) {
            $hints[] = 'Funcionaba sin cargador'.($level !== null ? " (batería al {$level}%)." : '.');
        }

        $skew = $this->reportedClockSkewSeconds();
        if ($skew !== null && abs($skew) > app(GeneralSettings::class)->terminal_clock_skew_max_seconds) {
            $hints[] = 'El reloj del dispositivo estaba desajustado ('.$skew.' s).';
        }

        if ($this->isAppOutdated()) {
            $hints[] = 'Tenía una versión anterior de la app.';
        }

        if ($hints === []) {
            $hints[] = 'Su último reporte era normal: lo más probable es que el equipo se suspendió o perdió la red. Revisar el ahorro de energía y el Wi-Fi.';
        }

        return $hints;
    }

    /**
     * Modos de visualización que informa el terminal y su etiqueta en el panel. `browser` es una pestaña; el resto
     * es una ventana propia (app instalada, pantalla completa o modo kiosko).
     *
     * @return array<string, string>
     */
    public static function getDisplayModeLabels(): array
    {
        return [
            'browser' => 'En el navegador (sin instalar)',
            'standalone' => 'Instalada como app',
            'fullscreen' => 'Pantalla completa (modo kiosko)',
            'minimal-ui' => 'Ventana de app',
            'window-controls-overlay' => 'Instalada como app',
        ];
    }

    /**
     * Etiquetas de `displayKind()` para columnas y filtros.
     *
     * @return array<string, string>
     */
    public static function getDisplayKindLabels(): array
    {
        return ['app' => 'App o kiosko', 'browser' => 'Pestaña'];
    }

    /**
     * Colores de `displayKind()` para badges.
     *
     * @return array<string, string>
     */
    public static function getDisplayKindColors(): array
    {
        return ['app' => 'success', 'browser' => 'warning'];
    }

    /**
     * Cómo corre el terminal según su último reporte: `browser`, `app` (ventana propia) o null si no se sabe.
     * Un reporte viejo sin `display_mode` se resuelve con `standalone`.
     */
    public function displayKind(): ?string
    {
        $report = $this->device_report ?? [];

        if (array_key_exists('display_mode', $report)) {
            return $report['display_mode'] === 'browser' ? 'browser' : 'app';
        }

        if (array_key_exists('standalone', $report)) {
            return $report['standalone'] ? 'app' : 'browser';
        }

        return null;
    }

    /** Si el último reporte dice que la pestaña del terminal estaba oculta o minimizada (null si no se sabe). */
    public function reportedHidden(): ?bool
    {
        $visible = $this->device_report['visible'] ?? null;

        return $visible === null ? null : ! $visible;
    }

    /** Ids de los terminales que corren en una pestaña (`browser`) o en una ventana propia (`app`), según su último reporte. */
    public static function idsByDisplayKind(string $kind): array
    {
        return static::query()->get(['id', 'device_report'])
            ->filter(fn (self $terminal) => $terminal->displayKind() === $kind)
            ->pluck('id')
            ->all();
    }

    /** Indica si el último reporte dice que el dispositivo está enchufado (null si no se sabe). */
    public function reportedCharging(): ?bool
    {
        $charging = $this->device_report['battery_charging'] ?? null;

        return $charging === null ? null : (bool) $charging;
    }

    /**
     * Ubicación del equipo móvil frente a la de su sucursal según su última lectura, o null si no aplica (no es un equipo
     * móvil, la sucursal no tiene coordenadas o todavía no mandó ninguna lectura). El radio es el de la sucursal si lo
     * tiene configurado y, si no, el radio por defecto de Configuración General. Una lectura cuya precisión es peor que
     * el radio no es confiable: no alcanza para decir que salió.
     *
     * @return array{distance_m: int, accuracy_m: int|null, radius_m: int, outside: bool, reliable: bool, read_at: ?Carbon}|null
     */
    public function locationStatus(): ?array
    {
        $reading = $this->device_report['location'] ?? null;
        $coordinates = $this->branch?->coordinates;

        if (! $this->is_mobile || ! is_array($reading) || ! isset($reading['lat'], $reading['lng']) || ! is_array($coordinates) || ! isset($coordinates['lat'], $coordinates['lng'])) {
            return null;
        }

        $radius = (int) ($this->branch->location_radius_m ?: app(GeneralSettings::class)->attendance_location_default_radius);
        $distance = (int) round(LocationRadiusService::distanceMeters((float) $coordinates['lat'], (float) $coordinates['lng'], (float) $reading['lat'], (float) $reading['lng']));
        $accuracy = isset($reading['accuracy_m']) ? (int) $reading['accuracy_m'] : null;

        return [
            'distance_m' => $distance,
            'accuracy_m' => $accuracy,
            'radius_m' => $radius,
            'outside' => $distance > $radius,
            'reliable' => $accuracy === null || $accuracy <= $radius,
            'read_at' => isset($reading['read_at']) ? Carbon::parse($reading['read_at']) : null,
        ];
    }

    /**
     * Qué conviene corregir en el equipo según lo que informó en su último reporte, para mostrarlo en el detalle del
     * terminal. Pensado también para equipos que se usan para otra cosa (por ejemplo un celular de ventas): lo que
     * importa es que esté enchufado, con la pantalla encendida y con esta app visible. Vacío si no hay nada que corregir
     * o el equipo nunca informó su estado.
     *
     * @return list<array{title: string, text: string}>
     */
    public function recommendations(): array
    {
        $report = $this->device_report ?? [];

        if ($report === []) {
            return [];
        }

        $recommendations = [];

        if ($this->reportedCharging() === false) {
            $level = $this->reportedBatteryLevel();
            $recommendations[] = [
                'title' => 'Enchufar el equipo',
                'text' => 'Funciona con batería'.($level !== null ? " (al {$level}%)" : '').'. Conectarlo al cargador y, en los ajustes del equipo, activar «mantener la pantalla encendida mientras carga» para que no se suspenda y deje de marcar.',
            ];
        }

        if (array_key_exists('wake_lock', $report) && $report['wake_lock'] === false) {
            $reason = $this->wakeLockErrorLabel();
            $recommendations[] = [
                'title' => 'Mantener la pantalla encendida',
                'text' => 'El equipo no logra mantener la pantalla encendida'.($reason ? " ({$reason})" : '').'. Quitar el ahorro de energía para esta app, dejarla visible y, en una PC, configurar que nunca se suspenda.',
            ];
        }

        if ($this->is_mobile && ($report['location_error'] ?? null) === 'denied') {
            $recommendations[] = [
                'title' => 'Permitir la ubicación',
                'text' => 'Este equipo móvil no tiene permiso de ubicación y no se puede verificar que esté en la sucursal. Permitir la ubicación para el sitio en los ajustes del navegador.',
            ];
        }

        $location = $this->locationStatus();
        if ($location !== null && $location['outside'] && $location['reliable']) {
            $recommendations[] = [
                'title' => 'Volver a la sucursal',
                'text' => "El equipo está a {$location['distance_m']} m de la sucursal (radio de {$location['radius_m']} m). Si se lo llevaron, devolverlo antes de que alguien marque en él.",
            ];
        }

        if ($this->reportedHidden() === true) {
            $recommendations[] = [
                'title' => 'Dejar la app visible',
                'text' => 'La pestaña o la app estaba oculta o minimizada: el navegador la frena y el equipo puede suspenderse. Si el equipo se usa para otra cosa, volver a esta app al terminar.',
            ];
        }

        if ($this->displayKind() === 'browser') {
            $recommendations[] = [
                'title' => 'Abrir como app o en modo kiosko',
                'text' => 'Está abierto en una pestaña del navegador. Instalarlo como app o usar el modo kiosko para que tenga su propia ventana.',
            ];
        }

        $skew = $this->reportedClockSkewSeconds();
        if ($skew !== null && abs($skew) > app(GeneralSettings::class)->terminal_clock_skew_max_seconds) {
            $recommendations[] = [
                'title' => 'Corregir la fecha y hora',
                'text' => "El reloj del equipo difiere del servidor en {$skew} segundos. Activar la fecha y hora automáticas.",
            ];
        }

        if ($this->isAppOutdated()) {
            $recommendations[] = [
                'title' => 'Actualizar la app',
                'text' => 'El equipo tiene una versión anterior. Enviar el comando Recargar app o recargar su página.',
            ];
        }

        return $recommendations;
    }

    /**
     * Indica si el terminal tiene un token Sanctum vigente con ability
     * `terminal:sync`. Usa el flag precargado por `scopeWithSyncTokenFlag()`
     * cuando está disponible (listados: evita una query por fila) y cae a una
     * consulta puntual en caso contrario.
     */
    public function hasActiveSyncToken(): bool
    {
        if (array_key_exists('has_sync_token', $this->attributes)) {
            return (bool) $this->attributes['has_sync_token'];
        }

        return $this->tokens()->where(static::activeSyncTokenConstraint())->exists();
    }

    /**
     * Restricción sobre `personal_access_tokens` que define "token de
     * sincronización vigente": ability `terminal:sync` y no expirado. Única
     * fuente de verdad para el accessor, el flag precargado y los filtros.
     *
     * @return \Closure(Builder|Relation): void
     */
    public static function activeSyncTokenConstraint(): \Closure
    {
        return function ($query): void {
            $query->where('abilities', 'like', '%"'.self::SYNC_ABILITY.'"%')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        };
    }

    /**
     * Precarga `has_sync_token` en una sola subconsulta EXISTS — usar en toda
     * query que liste terminales y muestre `connectivity_status`.
     *
     * @param  Builder<Terminal>  $query
     * @return Builder<Terminal>
     */
    public function scopeWithSyncTokenFlag(Builder $query): Builder
    {
        return $query->withExists(['tokens as has_sync_token' => static::activeSyncTokenConstraint()]);
    }

    /**
     * Terminales con token de sincronización vigente.
     *
     * @param  Builder<Terminal>  $query
     * @return Builder<Terminal>
     */
    public function scopeSyncLinked(Builder $query): Builder
    {
        return $query->whereHas('tokens', static::activeSyncTokenConstraint());
    }

    /**
     * Terminales sin token de sincronización vigente.
     *
     * @param  Builder<Terminal>  $query
     * @return Builder<Terminal>
     */
    public function scopeSyncUnlinked(Builder $query): Builder
    {
        return $query->whereDoesntHave('tokens', static::activeSyncTokenConstraint());
    }

    /**
     * Estado de la cola de sincronización offline del terminal, a partir de lo
     * reportado en el último heartbeat exitoso (`last_pending_events_count`/
     * `last_conflict_events_count`) — complementa `connectivity_status`: un
     * terminal puede verse "en línea" (el heartbeat llega con normalidad) y
     * aun así tener la cola de marcaciones atascada, típicamente por eventos
     * en conflicto que requieren revisión manual (ver `AttendanceMarkFailure`,
     * `failure_type: sync_conflict`).
     * - 'conflict': hay al menos un evento en conflicto.
     * - 'pending': sin conflictos, pero hay eventos pendientes de sincronizar.
     * - 'ok': sin pendientes ni conflictos (o el terminal nunca reportó el dato).
     */
    public function getSyncQueueStatusAttribute(): string
    {
        if (($this->last_conflict_events_count ?? 0) > 0) {
            return 'conflict';
        }

        if (($this->last_pending_events_count ?? 0) > 0) {
            return 'pending';
        }

        return 'ok';
    }

    // =========================================================================
    // HELPERS DE INSTANCIA
    // =========================================================================

    /**
     * Retorna la URL pública de la terminal.
     */
    public function getUrlAttribute(): string
    {
        return route('terminal.show', $this->code);
    }

    /**
     * Estado de la garantía del equipo: `active`, `expiring` (vence en `WARRANTY_EXPIRING_DAYS` o menos), `expired`
     * o `unknown` si nunca se cargó la fecha. Es el único lugar que lo define; `scopeWithWarrantyStatus()` lo replica en SQL.
     */
    public function warrantyStatus(): string
    {
        if (! $this->warranty_until) {
            return 'unknown';
        }

        $today = today();

        if ($this->warranty_until->lt($today)) {
            return 'expired';
        }

        return $this->warranty_until->lte($today->copy()->addDays(self::WARRANTY_EXPIRING_DAYS)) ? 'expiring' : 'active';
    }

    /**
     * Filtra por estado de garantía (misma definición que `warrantyStatus()`; mantener ambos en sincronía).
     *
     * @param  Builder<Terminal>  $query
     * @return Builder<Terminal>
     */
    public function scopeWithWarrantyStatus(Builder $query, string $status): Builder
    {
        $today = today();
        $limit = $today->copy()->addDays(self::WARRANTY_EXPIRING_DAYS);

        return match ($status) {
            'unknown' => $query->whereNull('terminals.warranty_until'),
            'expired' => $query->where('terminals.warranty_until', '<', $today),
            'expiring' => $query->whereBetween('terminals.warranty_until', [$today, $limit]),
            'active' => $query->where('terminals.warranty_until', '>', $limit),
            default => $query,
        };
    }

    /** «Nombre (teléfono)» de quien responde por el equipo, o null si no se cargó ninguno de los dos. */
    public function responsibleContact(): ?string
    {
        $name = trim((string) $this->responsible_name);
        $phone = trim((string) $this->responsible_phone);

        return match (true) {
            $name !== '' && $phone !== '' => "{$name} ({$phone})",
            $name !== '' => $name,
            $phone !== '' => $phone,
            default => null,
        };
    }

    /**
     * Descripción del dispositivo (marca + modelo).
     */
    public function getDeviceDescriptionAttribute(): ?string
    {
        $parts = array_filter([$this->device_brand, $this->device_model]);

        return $parts ? implode(' ', $parts) : null;
    }

    // =========================================================================
    // HELPERS ESTÁTICOS
    // =========================================================================

    /**
     * Genera un código alfanumérico único de 8 caracteres para la terminal.
     */
    public static function generateUniqueCode(): string
    {
        do {
            $code = strtolower(Str::random(8));
        } while (static::where('code', $code)->exists());

        return $code;
    }

    // =========================================================================
    // PROVISIÓN — TOKEN DE CONFIGURACIÓN Y TOKEN SANCTUM
    // =========================================================================

    /** Vigencias (en minutos) que el admin puede elegir para el enlace de configuración. */
    public const SETUP_LINK_EXPIRY_OPTIONS = [30 => '30 minutos', 240 => '4 horas', 1440 => '24 horas'];

    /** Minutos que dura la ventana de vinculación. */
    public const LINK_WINDOW_MINUTES = 15;

    /** Hash con el que se guarda el token de configuración (nunca se persiste en claro). */
    public static function hashSetupToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Genera un token de configuración de un solo uso (para el enlace/QR de
     * provisión) y persiste solo su hash. Invalida cualquier enlace previo,
     * usado o no.
     *
     * @param  int  $expiresInMinutes  Vigencia del enlace, en minutos.
     * @return string El token plano a incluir en el fragmento (`#`) de la URL; no se puede recuperar después.
     */
    public function generateSetupToken(int $expiresInMinutes = 30): string
    {
        $token = Str::random(40);

        $this->forceFill([
            'setup_token' => static::hashSetupToken($token),
            'setup_token_expires_at' => now()->addMinutes($expiresInMinutes),
            'setup_token_consumed_at' => null,
        ])->save();

        return $token;
    }

    /**
     * Estado del token recibido contra el enlace vigente: `valid`, `expired`
     * (coincide pero venció), `consumed` (coincide pero ya se usó) o `invalid`
     * (no coincide: nunca existió o fue reemplazado por uno nuevo).
     */
    public function setupTokenState(string $token): string
    {
        if ($this->setup_token === null || ! hash_equals($this->setup_token, static::hashSetupToken($token))) {
            return 'invalid';
        }

        if ($this->setup_token_consumed_at !== null) {
            return 'consumed';
        }

        if (! ($this->setup_token_expires_at instanceof Carbon) || ! $this->setup_token_expires_at->isFuture()) {
            return 'expired';
        }

        return 'valid';
    }

    /** Indica si el token de configuración recibido es válido (existe, coincide, no se usó y no expiró). */
    public function isSetupTokenValid(string $token): bool
    {
        return $this->setupTokenState($token) === 'valid';
    }

    /** Hay un enlace de configuración generado, sin usar y sin vencer. */
    public function hasPendingSetupLink(): bool
    {
        return $this->setup_token !== null
            && $this->setup_token_consumed_at === null
            && $this->setup_token_expires_at?->isFuture() === true;
    }

    // =========================================================================
    // VENTANA DE VINCULACIÓN
    // =========================================================================

    /** Usuario que abrió la ventana de vinculación. */
    public function linkWindowOpenedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'link_window_opened_by_id');
    }

    /** La ventana de vinculación está abierta (no venció ni se cerró). */
    public function hasOpenLinkWindow(): bool
    {
        return $this->link_window_until?->isFuture() === true;
    }

    /**
     * Abre la ventana de vinculación: durante `LINK_WINDOW_MINUTES` la primera
     * solicitud de código se aprueba sola; se cierra con el primer claim.
     */
    public function openLinkWindow(User $user): void
    {
        $this->forceFill([
            'link_window_until' => now()->addMinutes(self::LINK_WINDOW_MINUTES),
            'link_window_opened_by_id' => $user->id,
        ])->save();

        TerminalEvent::record($this, 'link_window_opened', ['until' => $this->link_window_until->toIso8601String()], $user->id);
    }

    /**
     * Terminales con la ventana de vinculación abierta y vigente.
     *
     * @param  Builder<Terminal>  $query
     * @return Builder<Terminal>
     */
    public function scopeWithOpenLinkWindow(Builder $query): Builder
    {
        return $query->where('link_window_until', '>', now());
    }

    /**
     * Cierra las ventanas de vinculación vencidas sin usarse y avisa a quien las
     * abrió. Una ventana aprovechada o cerrada a mano ya quedó en null, así que
     * toda ventana con fecha pasada venció sin que nadie la usara.
     *
     * @return int Cantidad de ventanas cerradas.
     */
    public static function expireLinkWindows(): int
    {
        $expired = static::query()
            ->whereNotNull('link_window_until')
            ->where('link_window_until', '<=', now())
            ->with('linkWindowOpenedBy')
            ->get();

        foreach ($expired as $terminal) {
            $opener = $terminal->linkWindowOpenedBy;

            $terminal->closeLinkWindow(null, 'expired');

            if (! $opener) {
                continue;
            }

            try {
                $opener->notify(new TerminalLinkWindowExpiredNotification($terminal));
            } catch (\Throwable $e) {
                Log::warning("No se pudo avisar el vencimiento de la ventana de vinculación del terminal '{$terminal->code}': {$e->getMessage()}", [
                    'terminal_id' => $terminal->id,
                ]);
            }
        }

        return $expired->count();
    }

    /** Cierra la ventana de vinculación (a mano, o al primer claim). */
    public function closeLinkWindow(?int $actorId = null, string $reason = 'manual'): void
    {
        if ($this->link_window_until === null) {
            return;
        }

        $this->forceFill(['link_window_until' => null])->save();

        TerminalEvent::record($this, 'link_window_closed', ['reason' => $reason], $actorId);
    }

    /**
     * Consume el token de configuración (single-use) y emite un token Sanctum
     * con la ability de sincronización. Revoca tokens `terminal:sync`
     * previos para que solo quede uno activo por terminal.
     *
     * @param  string|null  $userAgent  User-Agent del dispositivo que provisiona, para diagnóstico
     *                                  y como insumo de DeviceHintsParser (marca/modelo sugeridos, editables).
     * @param  string|null  $clientHintModel  Modelo reportado por Client Hints del navegador
     *                                        (`navigator.userAgentData.getHighEntropyValues(['model'])`), cuando está disponible —
     *                                        ver DeviceHintsParser para el detalle de qué navegadores lo soportan.
     * @param  string|null  $ip  IP desde la que se vinculó el dispositivo (se guarda en `linked_ip`).
     * @param  string  $via  Cómo se vinculó (`setup` = enlace de un solo uso, `pairing` = código aprobado por un admin) — queda en la bitácora.
     * @param  string|null  $deviceId  Identificador aleatorio que genera y guarda el propio dispositivo (`terminal-offline/device-identity.js`), para distinguir equipos que comparten IP y navegador.
     * @return string Token Sanctum en texto plano — solo se retorna una vez, nunca se persiste en claro.
     */
    public function claimSanctumToken(?string $userAgent = null, ?string $clientHintModel = null, ?string $ip = null, string $via = 'setup', ?string $deviceId = null): string
    {
        $replacedDevice = $this->tokens()->where('name', 'like', 'kiosk:%')->exists()
            ? ['previous_ip' => $this->linked_ip, 'previous_online' => $this->isReportingNow(), 'seconds_since_heartbeat' => $this->last_heartbeat_at?->diffInSeconds(now(), true)]
            : null;

        $this->tokens()->where('name', 'like', 'kiosk:%')->delete();

        $attributes = [
            'user_agent' => $userAgent,
            'linked_at' => now(),
            'linked_ip' => $ip,
        ];

        // Solo sugiere marca/modelo si el admin no los cargó ya a mano — nunca pisa una
        // corrección manual previa (ej. una reprovisión del mismo terminal físico).
        if (blank($this->device_brand) && blank($this->device_model)) {
            $guess = DeviceHintsParser::guess($userAgent, $clientHintModel);
            $attributes['device_brand'] = $guess['brand'];
            $attributes['device_model'] = $guess['model'];
        }

        // Un enlace de configuración usado conserva su hash con `consumed_at` (para decir
        // "ya se usó" en vez de "venció"); vincular por otra vía invalida el enlace pendiente.
        if ($via === 'setup') {
            $attributes['setup_token_consumed_at'] = $this->setup_token_consumed_at ?? now();
        } else {
            $attributes['setup_token'] = null;
            $attributes['setup_token_expires_at'] = null;
            $attributes['setup_token_consumed_at'] = null;
        }

        $this->forceFill($attributes)->save();

        // Quién dejó listo este vínculo se calcula antes de cerrar la ventana (que borra su autor).
        $preparedById = $this->linkPreparedById();

        // El primer claim cierra la ventana de vinculación, si había una abierta.
        $this->closeLinkWindow(null, 'claimed');

        // La provisión del terminal ya quedó persistida arriba — un fallo al notificar
        // (ej. mailer mal configurado) no debe convertirse en un 500 que deje al enlace
        // de configuración consumido pero sin token emitido (ver claim() en
        // TerminalSetupController, que retornaría "Server Error" con el setup_token ya
        // invalidado, sin forma de reintentar sin generar un enlace nuevo).
        try {
            User::all()
                ->reject(fn (User $user) => $user->id === $preparedById)
                ->each(fn (User $user) => $user->notify(new TerminalProvisionedNotification($this)));
        } catch (\Throwable $e) {
            Log::warning("No se pudo notificar la provisión del terminal '{$this->code}': {$e->getMessage()}", [
                'terminal_id' => $this->id,
            ]);
        }

        TerminalEvent::record($this, 'linked', ['via' => $via, 'ip' => $ip]);

        $previousDevice = $this->registerDevice($userAgent, $clientHintModel, $ip, $via, $deviceId);

        if ($replacedDevice) {
            $this->recordDeviceReplaced([...$replacedDevice, 'previous_device_id' => $previousDevice?->device_id], $ip, $preparedById, $deviceId);
        }

        return $this->createToken('kiosk:'.$this->code, [self::SYNC_ABILITY])->plainTextToken;
    }

    /** Segundos desde el último latido por debajo de los cuales el dispositivo vinculado se considera en línea (late cada ~90 s). */
    public const HEARTBEAT_ACTIVE_SECONDS = 180;

    /** Indica si el dispositivo vinculado está en línea ahora (último latido de hace menos de `HEARTBEAT_ACTIVE_SECONDS`). */
    public function isReportingNow(): bool
    {
        return $this->last_heartbeat_at instanceof Carbon
            && $this->last_heartbeat_at->gt(now()->subSeconds(self::HEARTBEAT_ACTIVE_SECONDS));
    }

    /**
     * Resumen en texto del dispositivo vinculado hoy (marca y modelo, IP y cuándo se vinculó y lateó por última vez),
     * para decidir con datos antes de reemplazarlo. Sin escapar: quien lo muestre como HTML debe aplicar `e()`.
     */
    public function currentDeviceSummary(): string
    {
        $device = trim(($this->device_brand ?? '').' '.($this->device_model ?? ''));

        return implode(' — ', array_filter([
            $device !== '' ? $device : 'dispositivo sin identificar',
            $this->linked_ip ? 'IP '.$this->linked_ip : null,
            $this->linked_at ? 'vinculado '.$this->linked_at->diffForHumans() : null,
            'último latido '.($this->last_heartbeat_at?->diffForHumans() ?? 'nunca'),
        ]));
    }

    /** Historial de dispositivos que estuvieron vinculados a este terminal (el más reciente primero). */
    public function devices(): HasMany
    {
        return $this->hasMany(TerminalDevice::class)->latest('linked_at')->latest('id');
    }

    /** Dispositivo que hoy tiene acceso al terminal (a lo sumo uno), o null si está sin vincular. */
    public function activeDevice(): HasOne
    {
        return $this->hasOne(TerminalDevice::class)->whereNull('unlinked_at')->latest('linked_at')->latest('id');
    }

    /**
     * Cierra el registro del dispositivo activo (si lo hay) con el motivo indicado y la hora del último latido, para
     * que el historial diga hasta cuándo estuvo en línea.
     *
     * @param  int|null  $replacedById  Id del registro que lo reemplaza, cuando el motivo es un reemplazo.
     * @param  int|null  $userId  Usuario del panel que lo desvinculó, si fue manual.
     * @return TerminalDevice|null El registro cerrado, o null si no había uno activo.
     */
    public function closeActiveDevice(string $reason, ?int $replacedById = null, ?int $userId = null): ?TerminalDevice
    {
        $device = $this->devices()->whereNull('unlinked_at')->first();

        $device?->forceFill([
            'unlinked_at' => now(),
            'unlink_reason' => $reason,
            'unlinked_by_id' => $userId,
            'replaced_by_id' => $replacedById,
            'last_seen_at' => $this->last_heartbeat_at,
        ])->save();

        return $device;
    }

    /**
     * Registra el dispositivo que acaba de vincularse y cierra el anterior como reemplazado. Es el único punto que
     * crea registros activos, para que nunca haya dos a la vez.
     *
     * @return TerminalDevice|null El dispositivo anterior (ya cerrado), si lo había.
     */
    private function registerDevice(?string $userAgent, ?string $clientHintModel, ?string $ip, string $via, ?string $deviceId): ?TerminalDevice
    {
        $previous = $this->devices()->whereNull('unlinked_at')->first();
        $described = DeviceHintsParser::describe($userAgent);
        $guess = DeviceHintsParser::guess($userAgent, $clientHintModel);

        $new = $this->devices()->create([
            'device_id' => $deviceId,
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'device_brand' => $guess['brand'],
            'device_model' => $guess['model'],
            'os' => $described['os'],
            'browser' => $described['browser'],
            'linked_via' => $via === 'setup' ? 'setup' : 'pairing',
            'linked_at' => now(),
        ]);

        if ($previous) {
            $previous->forceFill([
                'unlinked_at' => now(),
                'unlink_reason' => TerminalDevice::REASON_REPLACED,
                'replaced_by_id' => $new->id,
                'last_seen_at' => $this->last_heartbeat_at,
            ])->save();
        }

        return $previous;
    }

    /**
     * Deja en la bitácora que un dispositivo nuevo reemplazó al anterior y, si el anterior seguía en línea, avisa a
     * quienes administran terminales (menos a quien dejó listo el vínculo, que ya lo sabe). Best-effort: un fallo del
     * mailer no debe invalidar una vinculación ya persistida.
     *
     * @param  array{previous_ip: string|null, previous_online: bool, seconds_since_heartbeat: int|float|null, previous_device_id?: string|null}  $previous
     */
    private function recordDeviceReplaced(array $previous, ?string $newIp, ?int $preparedById, ?string $newDeviceId = null): void
    {
        TerminalEvent::record($this, 'device_replaced', array_filter([
            'ip' => $newIp,
            'device_id' => $newDeviceId ? substr($newDeviceId, 0, 8) : null,
            'previous_device_id' => ! empty($previous['previous_device_id']) ? substr($previous['previous_device_id'], 0, 8) : null,
            'previous_ip' => $previous['previous_ip'],
            'previous_online' => $previous['previous_online'],
            'seconds_since_heartbeat' => $previous['seconds_since_heartbeat'] !== null ? (int) $previous['seconds_since_heartbeat'] : null,
        ], fn ($value) => $value !== null));

        if (! $previous['previous_online']) {
            return;
        }

        try {
            static::managers()
                ->reject(fn (User $user) => $user->id === $preparedById)
                ->each(fn (User $user) => $user->notify(new TerminalDeviceReplacedNotification($this, $previous['previous_ip'], $newIp)));
        } catch (\Throwable $e) {
            Log::warning("No se pudo notificar el reemplazo de dispositivo del terminal '{$this->code}': {$e->getMessage()}", ['terminal_id' => $this->id]);
        }
    }

    /**
     * Revoca todos los tokens Sanctum activos del terminal (fuerza re-provisión).
     * Deja registro en la bitácora con el usuario del panel que lo hizo.
     */
    public function revokeSyncTokens(): void
    {
        $revoked = $this->tokens()->delete();

        $this->closeActiveDevice(TerminalDevice::REASON_REVOKED, null, Auth::id());

        if ($revoked > 0) {
            TerminalEvent::record($this, 'revoked', ['tokens' => $revoked], Auth::id());
        }
    }

    /**
     * Usuario que dejó listo el vínculo de este terminal: quien abrió la ventana de vinculación
     * vigente o, si no la hay, quien generó el enlace de configuración o aprobó la solicitud en
     * las últimas 24 h. Se usa para no avisarle de una acción que él mismo hizo.
     */
    public function linkPreparedById(): ?int
    {
        if ($this->link_window_opened_by_id) {
            return (int) $this->link_window_opened_by_id;
        }

        $actorId = TerminalEvent::query()
            ->where('terminal_id', $this->id)
            ->whereIn('type', ['setup_link_generated', 'pairing_approved'])
            ->whereNotNull('actor_id')
            ->where('created_at', '>=', now()->subDay())
            ->latest('id')
            ->value('actor_id');

        return $actorId ? (int) $actorId : null;
    }

    /**
     * Usuarios del panel con permiso para gestionar terminales (`update_terminal`,
     * el mismo que protege el resto de la gestión; Super Admin lo tiene vía
     * `Gate::before`). Son los destinatarios de las solicitudes de vinculación.
     *
     * @return Collection<int, User>
     */
    public static function managers(): Collection
    {
        return User::all()->filter(fn (User $user) => $user->can('update_terminal'))->values();
    }

    /**
     * Guarda el teléfono siempre en el formato único del sistema (ver `PhoneNormalizer`), sea cual sea la vía de carga.
     */
    protected function responsiblePhone(): Attribute
    {
        return Attribute::set(fn (?string $value) => PhoneNormalizer::normalize($value));
    }
}
