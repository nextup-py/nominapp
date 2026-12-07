<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Evento de bitácora de un terminal: solo cambios de estado (vinculación
 * solicitada/aprobada/rechazada/reclamada, revocación...), nunca un registro
 * por heartbeat. `actor_id` es el usuario del panel que provocó el cambio
 * (null cuando lo origina el propio dispositivo o un comando programado).
 */
class TerminalEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['terminal_id', 'type', 'payload', 'actor_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    /** Terminal al que pertenece el evento. */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    /** Usuario del panel que originó el evento, si lo hubo. */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Registra un evento del terminal.
     *
     * @param  array<string, mixed>|null  $payload
     */
    public static function record(Terminal $terminal, string $type, ?array $payload = null, ?int $actorId = null): self
    {
        return static::create([
            'terminal_id' => $terminal->id,
            'type' => $type,
            'payload' => $payload,
            'actor_id' => $actorId,
        ]);
    }

    /**
     * Etiquetas en español de cada tipo de evento de la bitácora.
     *
     * @return array<string, string>
     */
    public static function getTypeLabels(): array
    {
        return [
            'pairing_requested' => 'Solicitud de vinculación',
            'pairing_approved' => 'Vinculación aprobada',
            'pairing_auto_approved' => 'Vinculación aprobada por ventana',
            'pairing_denied' => 'Vinculación rechazada',
            'pairing_claimed' => 'Código canjeado por el dispositivo',
            'link_window_opened' => 'Ventana de vinculación abierta',
            'link_window_closed' => 'Ventana de vinculación cerrada',
            'setup_link_generated' => 'Enlace de configuración generado',
            'linked' => 'Dispositivo vinculado',
            'revoked' => 'Dispositivo desvinculado',
            'link_lost' => 'El dispositivo perdió el vínculo',
            'device_replaced' => 'Dispositivo reemplazado',
            'multiple_devices' => 'Dos equipos usan el mismo terminal',
            'sync_conflicts' => 'Marcaciones en conflicto',
            'recurrent_outages' => 'Se corta todos los días',
            'health_offline_reminder' => 'Sigue sin conexión',
            'health_no_charger' => 'Sin cargador',
            'health_charger_ok' => 'Cargador conectado',
            'health_outside_branch' => 'Fuera de la sucursal',
            'health_back_in_branch' => 'De vuelta en la sucursal',
            'health_offline' => 'Sin conexión',
            'health_recovered' => 'Reconectado',
            'health_unlinked' => 'Quedó sin vincular',
            'health_queue_stuck' => 'Cola de marcaciones atascada',
            'health_queue_recovered' => 'Cola de marcaciones normalizada',
            'health_battery_low' => 'Batería baja',
            'health_battery_low_reminder' => 'Sigue con la batería baja',
            'health_battery_ok' => 'Batería recuperada',
            'health_no_enrolled' => 'Sucursal sin empleados enrolados',
            'health_enrolled_ok' => 'Sucursal con empleados enrolados',
            'health_cache_empty' => 'Caché de empleados vacía',
            'health_cache_ok' => 'Caché de empleados normalizada',
            'health_clock_skew' => 'Reloj desajustado',
            'health_clock_ok' => 'Reloj normalizado',
            'health_app_outdated' => 'App desactualizada',
            'health_app_ok' => 'App actualizada',
            'health_not_installed' => 'Abierto en una pestaña',
            'health_installed_ok' => 'Ya no corre en una pestaña',
            'health_tab_hidden' => 'Pestaña oculta',
            'health_tab_ok' => 'Pestaña visible',
            'monitoring_configured' => 'Monitoreo configurado',
            'admin_pin_changed' => 'PIN de administrador definido',
            'admin_pin_removed' => 'PIN de administrador quitado',
            'command_sent' => 'Comando enviado',
            'command_done' => 'Comando ejecutado',
            'command_failed' => 'Comando falló',
            'command_expired' => 'Comando vencido',
        ];
    }

    /**
     * Colores de badge por tipo de evento.
     *
     * @return array<string, string>
     */
    public static function getTypeColors(): array
    {
        return [
            'pairing_requested' => 'warning',
            'pairing_approved' => 'success',
            'pairing_auto_approved' => 'success',
            'pairing_denied' => 'danger',
            'pairing_claimed' => 'info',
            'link_window_opened' => 'warning',
            'link_window_closed' => 'gray',
            'setup_link_generated' => 'info',
            'linked' => 'success',
            'revoked' => 'danger',
            'link_lost' => 'danger',
            'device_replaced' => 'warning',
            'multiple_devices' => 'warning',
            'sync_conflicts' => 'danger',
            'recurrent_outages' => 'warning',
            'health_offline_reminder' => 'danger',
            'health_no_charger' => 'warning',
            'health_charger_ok' => 'success',
            'health_outside_branch' => 'danger',
            'health_back_in_branch' => 'success',
            'health_offline' => 'danger',
            'health_recovered' => 'success',
            'health_unlinked' => 'danger',
            'health_queue_stuck' => 'warning',
            'health_queue_recovered' => 'success',
            'health_battery_low' => 'warning',
            'health_battery_low_reminder' => 'danger',
            'health_battery_ok' => 'success',
            'health_no_enrolled' => 'warning',
            'health_enrolled_ok' => 'success',
            'health_cache_empty' => 'warning',
            'health_cache_ok' => 'success',
            'health_clock_skew' => 'warning',
            'health_clock_ok' => 'success',
            'health_app_outdated' => 'warning',
            'health_app_ok' => 'success',
            'health_not_installed' => 'warning',
            'health_installed_ok' => 'success',
            'health_tab_hidden' => 'warning',
            'health_tab_ok' => 'success',
            'monitoring_configured' => 'info',
            'admin_pin_changed' => 'info',
            'admin_pin_removed' => 'gray',
            'command_sent' => 'info',
            'command_done' => 'success',
            'command_failed' => 'danger',
            'command_expired' => 'gray',
        ];
    }

    /** Detalle legible del evento (IP, vigencia, motivo...) a partir de su payload. */
    public function getDetailAttribute(): ?string
    {
        $payload = $this->payload ?? [];
        $parts = [];

        if (isset($payload['command'])) {
            $parts[] = 'Comando: '.(TerminalCommand::getCommandLabels()[$payload['command']] ?? $payload['command']);
        }
        if (! empty($payload['message'])) {
            $parts[] = $payload['message'];
        }
        if (isset($payload['via'])) {
            $parts[] = 'Vía '.($payload['via'] === 'setup' ? 'enlace de configuración' : 'código de emparejamiento');
        }
        if (isset($payload['expires_in_minutes'])) {
            $parts[] = 'Vigencia: '.(Terminal::SETUP_LINK_EXPIRY_OPTIONS[$payload['expires_in_minutes']] ?? $payload['expires_in_minutes'].' minutos');
        }
        if (isset($payload['reason'])) {
            $parts[] = 'Motivo: '.(['manual' => 'cerrada a mano', 'auto_approved' => 'la aprovechó un dispositivo', 'claimed' => 'se entregó el acceso', 'expired' => 'venció sin usarse'][$payload['reason']] ?? $payload['reason']);
        }
        if (isset($payload['bad_days'], $payload['window_days'])) {
            $parts[] = "Cortes repetidos en {$payload['bad_days']} de los últimos {$payload['window_days']} días".(isset($payload['max_outages']) ? " (hasta {$payload['max_outages']} en un día)" : '');
        }
        if (! empty($payload['late'])) {
            $parts[] = 'Confirmado con retraso';
        }
        if (! empty($payload['linked_elsewhere']['name'])) {
            $parts[] = 'El equipo ya es el terminal «'.$payload['linked_elsewhere']['name'].'»';
        }
        if (isset($payload['conflicts'])) {
            $parts[] = $payload['conflicts'].' marcaciones rechazadas por conflicto'.(isset($payload['date']) ? ' el '.Carbon::parse($payload['date'])->format('d/m/Y') : '');
        }
        if (isset($payload['devices'])) {
            $parts[] = $payload['devices'].' equipos distintos en 24 horas';
        }
        if (isset($payload['distance_m'])) {
            $parts[] = 'A '.$payload['distance_m'].' m de la sucursal'.(isset($payload['radius_m']) ? ' (radio de '.$payload['radius_m'].' m)' : '');
        }
        if (isset($payload['hours_offline'])) {
            $parts[] = 'Sin conexión hace '.$payload['hours_offline'].' horas';
        }
        if (! empty($payload['previous_ip'])) {
            $parts[] = 'Dispositivo anterior: IP '.$payload['previous_ip'];
        }
        if (array_key_exists('previous_online', $payload)) {
            $parts[] = $payload['previous_online'] ? 'El anterior estaba en línea' : 'El anterior no estaba en línea';
        }
        if (isset($payload['lost_reason'])) {
            $parts[] = 'Motivo informado: '.(['no_token' => 'sin token en el navegador', 'revoked' => 'acceso rechazado por el servidor', 'other_terminal' => 'el navegador pertenecía a otro terminal'][$payload['lost_reason']] ?? $payload['lost_reason']);
        }
        if (($payload['storage_available'] ?? null) === false) {
            $parts[] = 'El navegador no conserva datos';
        }
        if (! empty($payload['pending_events'])) {
            $parts[] = 'Marcaciones sin enviar en el dispositivo: '.(int) $payload['pending_events'];
        }
        if (! empty($payload['had_marker'])) {
            $parts[] = 'El navegador recordaba haber estado vinculado';
        }
        if (isset($payload['seconds_since_heartbeat'])) {
            $parts[] = 'Último latido hace '.max(1, (int) round($payload['seconds_since_heartbeat'] / 60)).' min';
        }
        if (! empty($payload['replaces_active_device'])) {
            $parts[] = 'Reemplaza al dispositivo actual';
        }
        if (! empty($payload['tokens'])) {
            $parts[] = 'Accesos revocados: '.$payload['tokens'];
        }
        if (isset($payload['stale_after_minutes'])) {
            $parts[] = 'Umbral: '.$payload['stale_after_minutes'].' min';
        }
        if (isset($payload['pending']) || isset($payload['conflicts'])) {
            $parts[] = ($payload['pending'] ?? 0).' pendientes, '.($payload['conflicts'] ?? 0).' en conflicto';
        }
        if (isset($payload['seconds'])) {
            $parts[] = 'Desfase: '.($payload['seconds'] > 0 ? '+' : '').$payload['seconds'].' s';
        }
        if (isset($payload['enrolled'])) {
            $parts[] = $payload['enrolled'].' empleado(s) enrolado(s)';
        }
        if (isset($payload['level'])) {
            $parts[] = 'Nivel: '.$payload['level'].'%';
        }
        if (! empty($payload['ip'])) {
            $parts[] = 'IP '.$payload['ip'];
        }

        return $parts ? implode(' · ', $parts) : null;
    }
}
