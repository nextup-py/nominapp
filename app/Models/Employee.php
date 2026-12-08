<?php

namespace App\Models;

use App\Notifications\MobileDeviceLinkedNotification;
use App\Notifications\MobileDeviceRelinkedNotification;
use App\Services\DeviceHintsParser;
use App\Services\RestDayCalculator;
use App\Settings\GeneralSettings;
use App\Settings\PayrollSettings;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\HasApiTokens;

/**
 * Implementa `Authenticatable` (no solo `HasApiTokens`) por el mismo motivo
 * que `Terminal`: el empleado es el "usuario" autenticado en la API de
 * marcación offline por dispositivo (`routes/api.php`, prefijo `v1/mobile`) — sin
 * esto, `$request->user()` funciona en producción igual, pero el helper de
 * test `Sanctum::actingAs()` exige el contrato con tipado estricto.
 */
class Employee extends Model implements AuthenticatableContract
{
    use Authenticatable, HasApiTokens, HasFactory;

    /** Ability Sanctum requerida para consumir la API de sincronización móvil del propio empleado. */
    public const MOBILE_SYNC_ABILITY = 'mobile:sync';

    /**
     * Cuando es true, el EmployeeObserver omite la asignación automática de deducciones obligatorias.
     * Usado por CreateEmployee para controlar cuáles se asignan según la selección del formulario.
     */
    public static bool $skipMandatoryDeductions = false;

    protected $fillable = [
        'work_location',
        'location_radius_m',
        'photo',
        'photo_thumbnail',
        'first_name',
        'last_name',
        'ci',
        'birth_date',
        'maternity_protection_until',
        'phone',
        'email',
        'gender',
        'marital_status',
        'nationality',
        'branch_id',
        'reports_to_id',
        'schedule_id',
        'status',
        'face_descriptor',
        'mobile_linked_at',
        'mobile_last_heartbeat_at',
        'mobile_marking_allowed',
        'overtime_allowed',
        'overtime_request_required',
    ];

    protected $casts = [
        'work_location' => 'array',
        'birth_date' => 'date',
        'maternity_protection_until' => 'date',
        'face_descriptor' => 'array',
        'mobile_linked_at' => 'datetime',
        'mobile_last_heartbeat_at' => 'datetime',
        'mobile_marking_allowed' => 'boolean',
        'overtime_allowed' => 'boolean',
        'overtime_request_required' => 'boolean',
    ];

    // ───────────────────────────────────────────
    // Accessors delegados al contrato activo
    // ───────────────────────────────────────────

    public function getHireDateAttribute(): ?Carbon
    {
        $contract = $this->activeContract;

        return $contract?->seniority_from
            ?? $contract?->start_date
            ?? $this->contracts()->oldest('start_date')->first()?->start_date;
    }

    public function getPaymentMethodAttribute(): ?string
    {
        return $this->activeContract?->payment_method;
    }

    public function getPositionIdAttribute(): ?int
    {
        return $this->activeContract?->position_id;
    }

    public function getPositionAttribute()
    {
        return $this->activeContract?->position;
    }

    public function getBaseSalaryAttribute(): ?float
    {
        $c = $this->activeContract;

        return ($c && $c->salary_type === 'mensual') ? (float) $c->salary : null;
    }

    public function getDailyRateAttribute(): ?float
    {
        $c = $this->activeContract;

        return ($c && $c->salary_type === 'jornal') ? (float) $c->salary : null;
    }

    public function getPayrollTypeAttribute(): ?string
    {
        return $this->activeContract?->payroll_type;
    }

    public function getEmploymentTypeAttribute(): ?string
    {
        $st = $this->activeContract?->salary_type;

        return $st ? ($st === 'jornal' ? 'day_laborer' : 'full_time') : null;
    }

    /**
     * Relación con el modelo Branch, un empleado pertenece a una sucursal
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** Superior directo del empleado. */
    public function reportsTo(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reports_to_id');
    }

    /** Subordinados directos del empleado. */
    public function subordinates(): HasMany
    {
        return $this->hasMany(Employee::class, 'reports_to_id');
    }

    /**
     * Obtiene la empresa del empleado (a través de la sucursal)
     */
    public function getCompanyAttribute(): ?Company
    {
        return $this->branch?->company;
    }

    /**
     * Deducciones aplicadas al empleado
     */
    public function deductions(): BelongsToMany
    {
        return $this->belongsToMany(Deduction::class, 'employee_deductions')
            ->using(EmployeeDeduction::class)
            ->withPivot('start_date', 'end_date', 'custom_amount', 'notes')
            ->withTimestamps();
    }

    /**
     * Todas las percepciones asignadas al empleado (historial completo).
     */
    public function perceptions(): BelongsToMany
    {
        return $this->belongsToMany(Perception::class, 'employee_perceptions')
            ->using(EmployeePerception::class)
            ->withPivot('start_date', 'end_date', 'custom_amount', 'notes')
            ->withTimestamps();
    }

    /**
     * Percepciones activas del empleado: ya iniciadas y sin fecha de fin o con fecha de fin futura.
     */
    public function activePerceptions(): BelongsToMany
    {
        return $this->belongsToMany(Perception::class, 'employee_perceptions')
            ->using(EmployeePerception::class)
            ->withPivot('start_date', 'end_date', 'custom_amount', 'notes')
            ->withTimestamps()
            ->wherePivot('start_date', '<=', now())
            ->where(fn ($q) => $q
                ->whereNull('employee_perceptions.end_date')
                ->orWhere('employee_perceptions.end_date', '>=', now())
            );
    }

    /**
     * Historial completo de asignaciones de deducciones.
     */
    public function employeeDeductions(): HasMany
    {
        return $this->hasMany(EmployeeDeduction::class);
    }

    /**
     * Asignaciones de deducciones activas: ya iniciadas y sin fecha de fin o con fecha de fin futura.
     */
    public function activeEmployeeDeductions(): HasMany
    {
        return $this->hasMany(EmployeeDeduction::class)
            ->where('start_date', '<=', now())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()));
    }

    /**
     * Asignaciones de deducciones inactivas: con fecha de fin ya vencida.
     */
    public function inactiveEmployeeDeductions(): HasMany
    {
        return $this->hasMany(EmployeeDeduction::class)
            ->whereNotNull('end_date')
            ->where('end_date', '<', now());
    }

    /**
     * Historial completo de asignaciones de percepciones.
     */
    public function employeePerceptions(): HasMany
    {
        return $this->hasMany(EmployeePerception::class);
    }

    /**
     * Asignaciones de percepciones activas: ya iniciadas y sin fecha de fin o con fecha de fin futura.
     */
    public function activeEmployeePerceptions(): HasMany
    {
        return $this->hasMany(EmployeePerception::class)
            ->where('start_date', '<=', now())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()));
    }

    /**
     * Asignaciones de percepciones inactivas: con fecha de fin ya vencida.
     */
    public function inactiveEmployeePerceptions(): HasMany
    {
        return $this->hasMany(EmployeePerception::class)
            ->whereNotNull('end_date')
            ->where('end_date', '<', now());
    }

    /** Montos cobrados cargados a mano o por Excel para el aguinaldo (meses sin nómina del sistema). */
    public function aguinaldoManualEarnings(): HasMany
    {
        return $this->hasMany(AguinaldoManualEarning::class);
    }

    public function payrolls(): HasMany
    {
        return $this->hasMany(Payroll::class);
    }

    // Relación con el modelo Attendance, un empleado puede tener muchas asistencias
    public function attendanceDays(): HasMany
    {
        return $this->hasMany(AttendanceDay::class);
    }

    /**
     * Relación con el modelo Absence, un empleado puede tener muchas ausencias
     */
    public function absences(): HasMany
    {
        return $this->hasMany(Absence::class);
    }

    /**
     * Relación con el modelo Loan, un empleado puede tener muchos préstamos
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /** Adelantos de salario del empleado. */
    public function advances(): HasMany
    {
        return $this->hasMany(Advance::class);
    }

    /**
     * Relación con el modelo Liquidacion, un empleado puede tener varias liquidaciones
     */
    public function liquidaciones(): HasMany
    {
        return $this->hasMany(Liquidacion::class);
    }

    /** Amonestaciones laborales emitidas al empleado. */
    public function warnings(): HasMany
    {
        return $this->hasMany(Warning::class);
    }

    /** Direcciones postales del empleado. */
    public function addresses(): HasMany
    {
        return $this->hasMany(EmployeeAddress::class);
    }

    /** Todos los hijos registrados del empleado. */
    public function children(): HasMany
    {
        return $this->hasMany(EmployeeChild::class);
    }

    /**
     * Hijos que generan bonificación familiar en la fecha dada (Arts. 253-262 CLT): menores de 18 años a esa
     * fecha y con cédula del menor o certificado adjunto. Usa la relación `children` (precargable).
     *
     * @return Collection<int, EmployeeChild>
     */
    public function eligibleChildrenAt(CarbonInterface $date): Collection
    {
        return $this->children->filter(fn (EmployeeChild $child) => $child->isEligibleAt($date))->values();
    }

    // Obtener todos los eventos de asistencia a través de los días
    public function attendanceEvents(): HasManyThrough
    {
        return $this->hasManyThrough(
            AttendanceEvent::class,
            AttendanceDay::class,
            'employee_id',        // FK en attendance_days
            'attendance_day_id',   // FK en attendance_events
            'id',                  // PK en employees
            'id'                   // PK en attendance_days
        );
    }

    /**
     * Horario asignado directamente al empleado (campo legacy, usar getScheduleForDate()).
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /**
     * Historial completo de asignaciones de horario del empleado.
     */
    public function scheduleAssignments(): HasMany
    {
        return $this->hasMany(EmployeeScheduleAssignment::class);
    }

    /**
     * Historial completo de asignaciones de patrón rotativo del empleado.
     */
    public function rotationAssignments(): HasMany
    {
        return $this->hasMany(RotationAssignment::class);
    }

    /**
     * Overrides puntuales de turno del empleado.
     */
    public function shiftOverrides(): HasMany
    {
        return $this->hasMany(ShiftOverride::class);
    }

    /**
     * Retorna el horario vigente del empleado para una fecha dada.
     * Prioriza la tabla de asignaciones; si no existe, cae al campo legacy schedule_id.
     *
     * @param  Carbon|null  $date  Fecha de consulta (por defecto hoy).
     */
    public function getScheduleForDate(?Carbon $date = null): ?Schedule
    {
        $date ??= Carbon::today();

        $assignment = $this->scheduleAssignments()
            ->where('valid_from', '<=', $date)
            ->where(fn ($q) => $q
                ->whereNull('valid_until')
                ->orWhere('valid_until', '>=', $date)
            )
            ->latest('valid_from')
            ->first();

        return $assignment?->schedule ?? $this->schedule;
    }

    /**
     * Relación con el modelo Document, un empleado puede tener muchos documentos
     */
    public function documents()
    {
        return $this->hasMany(Document::class);
    }

    /**
     * Relación con el modelo Vacation, un empleado puede tener muchas vacaciones
     */
    public function vacations(): HasMany
    {
        return $this->hasMany(Vacation::class);
    }

    /** Cuentas bancarias del empleado. */
    public function bankAccounts(): HasMany
    {
        return $this->hasMany(EmployeeBankAccount::class);
    }

    /** Cuenta bancaria principal activa del empleado, si existe. */
    public function primaryBankAccount(): ?EmployeeBankAccount
    {
        return $this->bankAccounts()
            ->where('is_primary', true)
            ->where('status', 'active')
            ->first();
    }

    /**
     * Relación con el modelo VacationBalance, un empleado puede tener balances por año
     */
    public function vacationBalances(): HasMany
    {
        return $this->hasMany(VacationBalance::class);
    }

    /**
     * Relación con el modelo EmployeeLeave, un empleado puede tener muchos permisos
     */
    public function leaves(): HasMany
    {
        return $this->hasMany(EmployeeLeave::class);
    }

    /**
     * Relación con el modelo Contract, un empleado puede tener muchos contratos (historial)
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /**
     * Relación con registros de enrolamiento facial
     */
    public function faceEnrollments(): HasMany
    {
        return $this->hasMany(FaceEnrollment::class);
    }

    /**
     * Empleados con un contrato vencido y sin ningún contrato vigente (activo o suspendido): el vencimiento automático
     * (`contracts:expire`) no los desactiva, así que quedan activos hasta que RR.HH. renueve o termine el contrato.
     * Desactivarlos solos sería incorrecto: cierra el horario y da de baja percepciones y deducciones, y quien sigue
     * trabajando tras el vencimiento de un plazo fijo pasa a ser indefinido.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithExpiredContract($query)
    {
        return $query
            ->whereExists(fn ($sub) => $sub->select(DB::raw(1))
                ->from('contracts as expired_contracts')
                ->whereColumn('expired_contracts.employee_id', 'employees.id')
                ->where('expired_contracts.status', 'expired'))
            ->whereNotExists(fn ($sub) => $sub->select(DB::raw(1))
                ->from('contracts as valid_contracts')
                ->whereColumn('valid_contracts.employee_id', 'employees.id')
                ->whereIn('valid_contracts.status', ['active', 'suspended']));
    }

    /**
     * Obtiene el contrato vigente del empleado (activo o suspendido).
     * Un contrato suspendido sigue siendo el contrato vigente — el vínculo laboral continúa.
     */
    public function activeContract()
    {
        return $this->hasOne(Contract::class)
            ->whereIn('status', ['active', 'suspended'])
            ->latest('start_date');
    }

    public function getTodayScheduledCheckInAttribute()
    {
        $today = Carbon::now()->dayOfWeekIso;
        $scheduleDay = $this->getScheduleForDate(Carbon::today())?->days()->where('day_of_week', $today)->first();

        return $scheduleDay?->start_time;
    }

    public function getTodayScheduledCheckOutAttribute()
    {
        $today = Carbon::now()->dayOfWeekIso;
        $scheduleDay = $this->getScheduleForDate(Carbon::today())?->days()->where('day_of_week', $today)->first();

        return $scheduleDay?->end_time;
    }

    public function getTodayExpectedBreakMinutesAttribute()
    {
        $today = Carbon::now()->dayOfWeekIso;
        $scheduleDay = $this->getScheduleForDate(Carbon::today())?->days()->where('day_of_week', $today)->first();

        return $scheduleDay?->total_break_minutes;
    }

    public function scopeWithPayrollTypeAndSalary($query, string $type)
    {
        return $query->whereHas('activeContract', fn ($q) => $q->where('payroll_type', $type)->whereNotNull('salary')
        );
    }

    /**
     * Scope para filtrar empleados activos
     */
    /**
     * Motivo por el que no se puede (re)activar al empleado, o null si se puede: necesita un contrato vigente
     * (activo o suspendido); sin él quedaría «activo sin contrato» y fuera de nómina y asistencia.
     */
    public function activationBlocker(): ?string
    {
        if ($this->contracts()->whereIn('status', ['active', 'suspended'])->exists()) {
            return null;
        }

        return 'No tiene un contrato vigente: usá «Reingresar» si ya tuvo contratos, o cargá uno desde su ficha.';
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /** Días hacia atrás en que un turno planificado (override del Planificador) cuenta como "tiene turno". */
    public const PLANNED_SHIFT_LOOKBACK_DAYS = 14;

    /**
     * Empleados sin horario, rotación ni turnos planificados en la fecha (hoy por defecto): ni asignación de
     * horario fijo vigente, ni horario legacy (`schedule_id`), ni patrón rotativo, ni turnos puntuales del
     * Planificador (overrides) en los últimos `PLANNED_SHIFT_LOOKBACK_DAYS` días o a futuro. Sin nada de eso no
     * se calculan horas esperadas, tardanzas ni ausencias automáticas. Es la única definición de "sin horario";
     * no filtra por estado del empleado.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithoutSchedule($query, ?Carbon $date = null)
    {
        $day = ($date ?? Carbon::today())->toDateString();

        return $query
            ->whereNull('employees.schedule_id')
            ->whereNotExists(fn ($sub) => $sub->select(DB::raw(1))
                ->from('employee_schedule_assignments as esa')
                ->whereColumn('esa.employee_id', 'employees.id')
                ->where('esa.valid_from', '<=', $day)
                ->where(fn ($w) => $w->whereNull('esa.valid_until')->orWhere('esa.valid_until', '>=', $day)))
            ->whereNotExists(fn ($sub) => $sub->select(DB::raw(1))
                ->from('rotation_assignments as ra')
                ->whereColumn('ra.employee_id', 'employees.id')
                ->where('ra.valid_from', '<=', $day)
                ->where(fn ($w) => $w->whereNull('ra.valid_until')->orWhere('ra.valid_until', '>=', $day)))
            ->whereNotExists(fn ($sub) => $sub->select(DB::raw(1))
                ->from('shift_overrides as so')
                ->whereColumn('so.employee_id', 'employees.id')
                ->where('so.override_date', '>=', Carbon::parse($day)->subDays(self::PLANNED_SHIFT_LOOKBACK_DAYS)->toDateString()));
    }

    /**
     * Scope para filtrar empleados inactivos
     */
    public function scopeInactive($query)
    {
        return $query->where('status', 'inactive');
    }

    /**
     * Obtiene el nombre completo del empleado con CI
     */
    public function getFullNameWithCiAttribute(): string
    {
        return "{$this->first_name} {$this->last_name} (CI: {$this->ci})";
    }

    /**
     * Obtiene el nombre completo del empleado
     */
    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    /**
     * URL del avatar generado automáticamente con las iniciales del empleado
     */
    public function getAvatarUrlAttribute(): string
    {
        $initials = mb_strtoupper(mb_substr(trim((string) $this->first_name), 0, 1).mb_substr(trim((string) $this->last_name), 0, 1));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" fill="#0d9488"/>'
            .'<text x="50" y="50" dy=".35em" text-anchor="middle" font-family="Arial, sans-serif" font-size="40" fill="#ffffff">'
            .e($initials).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * Calcula el monto de deducción por un día de ausencia
     * - Tiempo completo: salario_base / 30
     * - Jornalero: tarifa_diaria (daily_rate)
     */
    public function getAbsenceDeductionAmount(): float
    {
        if ($this->employment_type === 'day_laborer') {
            return (float) $this->daily_rate;
        }

        // Tiempo completo: dividir salario base entre 30 días
        return (float) ($this->base_salary / 30);
    }

    /**
     * Scope para filtrar empleados con rostro registrado
     */
    public function scopeWithFace($query)
    {
        return $query->whereNotNull('face_descriptor');
    }

    /**
     * Empleados a quienes les falta un requisito de ficha (ver `EmployeeProfileCompleteness`). Misma condición que
     * `EmployeeProfileCompleteness::missing()` en SQL, sin mirar qué exige cada empresa.
     */
    public function scopeMissingProfileItem($query, string $key)
    {
        return match ($key) {
            'phone' => $query->where(fn ($q) => $q->whereNull('employees.phone')->orWhere('employees.phone', '')),
            'birth_date' => $query->whereNull('employees.birth_date'),
            'address' => $query->whereDoesntHave('addresses'),
            'photo' => $query->where(fn ($q) => $q->whereNull('employees.photo')->orWhere('employees.photo', '')),
            'face' => $query->whereNull('employees.face_descriptor'),
            'email' => $query->where(fn ($q) => $q->whereNull('employees.email')->orWhere('employees.email', '')),
            'bank_account' => $query->whereHas('activeContract', fn ($c) => $c->where('payment_method', 'transfer'))->whereDoesntHave('bankAccounts'),
            'signed_contract' => $query->whereHas('activeContract', fn ($c) => $c->where(fn ($d) => $d->whereNull('document_path')->orWhere('document_path', ''))),
            default => $query,
        };
    }

    /**
     * Scope para filtrar empleados sin rostro registrado
     */
    public function scopeWithoutFace($query)
    {
        return $query->whereNull('face_descriptor');
    }

    /**
     * Scope para filtrar empleados enrolados con descriptor de calidad baja o sin score registrado.
     * Identifica empleados que no tienen ningún enrollment aprobado con face_score >= 0.70.
     * Cubre: score bajo (< 0.70), score nulo (enrolados antes de registrar la métrica) y
     * casos sin enrollment aprobado vinculado.
     */
    public function scopeWithWeakFaceDescriptor($query)
    {
        return $query->whereNotNull('face_descriptor')
            ->whereDoesntHave('faceEnrollments', fn ($e) => $e
                ->where('status', 'approved')
                ->where('face_score', '>=', 0.70)
            );
    }

    /**
     * Obtiene los conteos de empleados por estado y rostro de forma optimizada
     */
    public static function getTabCounts(): array
    {
        $statusCounts = static::selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        $faceCounts = static::selectRaw('
            SUM(CASE WHEN face_descriptor IS NOT NULL THEN 1 ELSE 0 END) as with_face,
            SUM(CASE WHEN face_descriptor IS NULL THEN 1 ELSE 0 END) as without_face
        ')
            ->first();

        return [
            'all' => static::count(),
            'active' => $statusCounts['active'] ?? 0,
            'inactive' => $statusCounts['inactive'] ?? 0,
            'with_face' => $faceCounts->with_face ?? 0,
            'without_face' => $faceCounts->without_face ?? 0,
            'weak_face' => static::active()->withWeakFaceDescriptor()->count(),
        ];
    }

    /**
     * Obtiene el salario base formateado
     */
    public function getBaseSalaryFormattedAttribute()
    {
        if ($this->base_salary === null) {
            return null;
        }

        return number_format((int) $this->base_salary, 0, '', '.');
    }

    /**
     * Obtiene la tarifa diaria formateada
     */
    public function getDailyRateFormattedAttribute()
    {
        if ($this->daily_rate === null) {
            return null;
        }

        return number_format((int) $this->daily_rate, 0, '', '.');
    }

    /**
     * Obtiene la URL de la foto del empleado o la imagen por defecto
     */
    public function getPhotoUrlAttribute(): string
    {
        return $this->photo ?: url('/images/default-avatar.png');
    }

    /**
     * Obtiene las opciones de tipo de empleo para filtros y selects
     */
    public static function getEmploymentTypeOptions(): array
    {
        return [
            'full_time' => 'Tiempo Completo',
            'day_laborer' => 'Jornalero',
        ];
    }

    /**
     * Obtiene las opciones de tipo de nómina para filtros y selects
     */
    public static function getPayrollTypeOptions(): array
    {
        return [
            'monthly' => 'Mensual',
            'biweekly' => 'Quincenal',
            'weekly' => 'Semanal',
        ];
    }

    /**
     * Obtiene las opciones de método de pago para filtros y selects
     */
    public static function getPaymentMethodOptions(): array
    {
        return [
            'debit' => 'Tarjeta de Débito',
            'cash' => 'Efectivo',
            'check' => 'Cheque',
        ];
    }

    /**
     * Obtiene las opciones de estado para filtros y selects
     */
    public static function getStatusOptions(): array
    {
        return [
            'active' => 'Activo',
            'inactive' => 'Inactivo',
        ];
    }

    /**
     * Obtiene las opciones de género para filtros y selects.
     *
     * @return array<string, string>
     */
    public static function getGenderOptions(): array
    {
        return [
            'masculino' => 'Masculino',
            'femenino' => 'Femenino',
        ];
    }

    /**
     * Obtiene los colores de badge por género.
     *
     * @return array<string, string>
     */
    public static function getGenderColors(): array
    {
        return [
            'masculino' => 'info',
            'femenino' => 'primary',
        ];
    }

    /**
     * Obtiene los íconos por género.
     *
     * @return array<string, string>
     */
    public static function getGenderIcons(): array
    {
        return [
            'masculino' => 'heroicon-o-user',
            'femenino' => 'heroicon-o-user',
        ];
    }

    /**
     * Obtiene la etiqueta formateada del género del empleado.
     */
    public function getGenderLabelAttribute(): ?string
    {
        return self::getGenderOptions()[$this->gender] ?? null;
    }

    /**
     * Obtiene el color del badge para el género del empleado.
     */
    public function getGenderColorAttribute(): string
    {
        return self::getGenderColors()[$this->gender] ?? 'gray';
    }

    /**
     * Opciones de estado civil para formularios.
     *
     * @return array<string, string>
     */
    public static function getMaritalStatusOptions(): array
    {
        return [
            'soltero' => 'Soltero/a',
            'casado' => 'Casado/a',
            'divorciado' => 'Divorciado/a',
            'viudo' => 'Viudo/a',
            'union_libre' => 'Unión libre',
        ];
    }

    /**
     * Etiqueta formateada del estado civil del empleado.
     */
    public function getMaritalStatusLabelAttribute(): ?string
    {
        return self::getMaritalStatusOptions()[$this->marital_status] ?? null;
    }

    /**
     * Obtiene las opciones de meses para filtros
     */
    public static function getMonthOptions(): array
    {
        return [
            1 => 'Enero',
            2 => 'Febrero',
            3 => 'Marzo',
            4 => 'Abril',
            5 => 'Mayo',
            6 => 'Junio',
            7 => 'Julio',
            8 => 'Agosto',
            9 => 'Septiembre',
            10 => 'Octubre',
            11 => 'Noviembre',
            12 => 'Diciembre',
        ];
    }

    /**
     * Obtiene el color del badge para el tipo de empleo
     */
    public function getEmploymentTypeColorAttribute(): string
    {
        return match ($this->employment_type) {
            'full_time' => 'success',
            'day_laborer' => 'warning',
            default => 'gray',
        };
    }

    /**
     * Obtiene el ícono para el tipo de empleo
     */
    public function getEmploymentTypeIconAttribute(): string
    {
        return match ($this->employment_type) {
            'full_time' => 'heroicon-o-clock',
            'day_laborer' => 'heroicon-o-calendar-days',
            default => 'heroicon-o-question-mark-circle',
        };
    }

    /**
     * Obtiene la etiqueta formateada del tipo de empleo
     */
    public function getEmploymentTypeLabelAttribute(): ?string
    {
        return self::getEmploymentTypeOptions()[$this->employment_type] ?? $this->employment_type;
    }

    /**
     * Obtiene el color del badge para el tipo de nómina
     */
    public function getPayrollTypeColorAttribute(): string
    {
        return match ($this->payroll_type) {
            'monthly' => 'info',
            'biweekly' => 'success',
            'weekly' => 'warning',
            default => 'gray',
        };
    }

    /**
     * Obtiene el ícono para el tipo de nómina
     */
    public function getPayrollTypeIconAttribute(): string
    {
        return match ($this->payroll_type) {
            'monthly' => 'heroicon-o-calendar',
            'biweekly' => 'heroicon-o-calendar-days',
            'weekly' => 'heroicon-o-clock',
            default => 'heroicon-o-question-mark-circle',
        };
    }

    /**
     * Obtiene la etiqueta formateada del tipo de nómina
     */
    public function getPayrollTypeLabelAttribute(): ?string
    {
        return self::getPayrollTypeOptions()[$this->payroll_type] ?? $this->payroll_type;
    }

    /**
     * Obtiene el color del badge para el estado del empleado
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'active' => 'success',
            'inactive' => 'danger',
            default => 'gray',
        };
    }

    /**
     * Obtiene el ícono para el estado del empleado
     */
    public function getStatusIconAttribute(): string
    {
        return match ($this->status) {
            'active' => 'heroicon-o-check-circle',
            'inactive' => 'heroicon-o-x-circle',
            default => 'heroicon-o-question-mark-circle',
        };
    }

    /**
     * Obtiene la etiqueta formateada del estado del empleado
     */
    public function getStatusLabelAttribute(): string
    {
        return self::getStatusOptions()[$this->status] ?? $this->status;
    }

    /**
     * Obtiene la URL de contacto (WhatsApp o Email)
     */
    public function getContactUrlAttribute(): ?string
    {
        if ($this->phone) {
            return 'https://api.whatsapp.com/send?phone=595'.ltrim($this->phone, '0');
        }

        if ($this->email) {
            return 'mailto:'.$this->email;
        }

        return null;
    }

    /**
     * Obtiene el texto de contacto formateado
     */
    public function getContactTextAttribute(): string
    {
        return $this->phone ?: 'Sin datos';
    }

    /**
     * Verifica si el empleado tiene rostro registrado
     */
    public function getHasFaceAttribute(): bool
    {
        return filled($this->face_descriptor);
    }

    /**
     * Obtiene el tooltip para el rostro
     */
    public function getFaceTooltipAttribute(): string
    {
        return $this->has_face ? 'Rostro registrado' : 'Sin rostro registrado';
    }

    /**
     * Obtiene la descripción de antigüedad
     */
    public function getAntiquityDescriptionAttribute(): string
    {
        return $this->hire_date
            ? $this->hire_date->diffForHumans(null, true).' en la empresa'
            : 'Sin fecha de ingreso';
    }

    /**
     * Obtiene la descripción de la edad
     */
    public function getAgeDescriptionAttribute(): string
    {
        return $this->birth_date ? $this->birth_date->age.' años' : '';
    }

    /**
     * Indica si la empleada está en período de protección de maternidad (Ley 5508/15).
     * Devuelve true si maternity_protection_until existe y es hoy o en el futuro.
     */
    public function isUnderMaternityProtection(): bool
    {
        return $this->maternity_protection_until !== null
            && $this->maternity_protection_until->isFuture();
    }

    /**
     * Calcula el salario devengado de referencia para adelantos.
     * - Mensual: salario base fijo del contrato activo.
     * - Jornalero: (días efectivamente trabajados en el período actual × jornal diario) más el
     *   descanso semanal remunerado devengado, calculado con la misma regla que la nómina
     *   (`RestDayCalculator`). El adelanto solo puede solicitarse sobre trabajo ya realizado (Art. MTESS).
     */
    public function getAdvanceReferenceSalary(): ?float
    {
        if ($this->base_salary && $this->base_salary > 0) {
            return (float) $this->base_salary;
        }

        if ($this->daily_rate && $this->daily_rate > 0) {
            $today = Carbon::today()->toDateString();

            $period = PayrollPeriod::where('frequency', $this->payroll_type)
                ->where('start_date', '<=', $today)
                ->where('end_date', '>=', $today)
                ->first();

            if (! $period) {
                return null;
            }

            $workedDays = $this->attendanceDays()
                ->whereBetween('date', [$period->start_date, $period->end_date])
                ->where('status', 'present')
                ->count();

            if ($workedDays === 0) {
                return null;
            }

            $restDay = app(RestDayCalculator::class)->calculateForRange($this, $period->start_date, $period->end_date)['total'];

            return (float) ($workedDays * $this->daily_rate) + $restDay;
        }

        return null;
    }

    /**
     * Calcula el monto máximo de adelanto según el porcentaje configurado en PayrollSettings.
     *
     * @return float|null Monto máximo en Gs., o null si el empleado no tiene salario definido.
     */
    public function getMaxAdvanceAmount(): ?float
    {
        $reference = $this->getAdvanceReferenceSalary();

        if (! $reference) {
            return null;
        }

        $percent = app(PayrollSettings::class)->advance_max_percent;

        return round($reference * $percent / 100, 2);
    }

    /**
     * Verifica si el empleado puede solicitar un adelanto
     */
    public function canRequestAdvance(): bool
    {
        // Debe tener salario de referencia definido (mensual o jornalero)
        if (! $this->getAdvanceReferenceSalary()) {
            return false;
        }

        // Debe estar activo
        if ($this->status !== 'active') {
            return false;
        }

        // No debe tener un adelanto activo o pendiente
        return Loan::getActiveLoanForEmployee($this->id, 'advance') === null;
    }

    /**
     * Obtiene el color del badge para el método de pago
     */
    public function getPaymentMethodColorAttribute(): string
    {
        return match ($this->payment_method) {
            'debit' => 'success',
            'cash' => 'warning',
            'check' => 'info',
            default => 'gray',
        };
    }

    /**
     * Obtiene el ícono para el método de pago
     */
    public function getPaymentMethodIconAttribute(): string
    {
        return match ($this->payment_method) {
            'debit' => 'heroicon-o-credit-card',
            'cash' => 'heroicon-o-banknotes',
            'check' => 'heroicon-o-document-text',
            default => 'heroicon-o-question-mark-circle',
        };
    }

    /**
     * Obtiene la etiqueta formateada del método de pago
     */
    public function getPaymentMethodLabelAttribute(): ?string
    {
        return self::getPaymentMethodOptions()[$this->payment_method] ?? $this->payment_method;
    }

    /**
     * Obtiene la descripción formateada de created_at
     */
    public function getCreatedAtDescriptionAttribute(): string
    {
        return $this->created_at->format('d/m/Y H:i');
    }

    /**
     * Obtiene la fecha formateada tipo SINCE de created_at
     */
    public function getCreatedAtSinceAttribute(): string
    {
        return $this->created_at->diffForHumans();
    }

    /**
     * Obtiene la descripción formateada de updated_at
     */
    public function getUpdatedAtDescriptionAttribute(): string
    {
        return $this->updated_at->format('d/m/Y H:i');
    }

    /**
     * Obtiene la fecha formateada tipo SINCE de updated_at
     */
    public function getUpdatedAtSinceAttribute(): string
    {
        return $this->updated_at->diffForHumans();
    }

    /**
     * Sanitiza y normaliza los datos del formulario de empleado
     */
    public static function sanitizeFormData(array $data, bool $isCreating = false): array
    {
        // Convertir nombres y apellidos a mayúsculas
        if (isset($data['first_name'])) {
            $data['first_name'] = mb_strtoupper($data['first_name'], 'UTF-8');
        }

        if (isset($data['last_name'])) {
            $data['last_name'] = mb_strtoupper($data['last_name'], 'UTF-8');
        }

        // Convertir email a minúsculas y limpiar espacios
        if (isset($data['email'])) {
            $data['email'] = strtolower(trim($data['email']));
        }

        // Limpiar CI: eliminar ceros a la izquierda y espacios
        if (isset($data['ci'])) {
            $data['ci'] = ltrim(str_replace(' ', '', $data['ci']), '0') ?: '0';
        }

        // Teléfono al formato único del sistema (ver PhoneNormalizer)
        if (isset($data['phone'])) {
            $data['phone'] = PhoneNormalizer::normalize($data['phone']);
        }

        // Si es creación, asegurar que face_descriptor sea null
        if ($isCreating) {
            $data['face_descriptor'] = null;
        }

        return $data;
    }

    /**
     * Asigna todas las deducciones obligatorias activas que el empleado aún no tenga.
     * Si se pasa $restrictToIds, solo asigna las que estén en ese array.
     *
     * @param  array<int>|null  $restrictToIds  IDs de deducciones a asignar; null = todas las obligatorias activas.
     * @return int Cantidad de deducciones asignadas (0 si ya las tenía todas)
     */
    public function assignMandatoryDeductions(?array $restrictToIds = null): int
    {
        $query = Deduction::mandatoryAssignable();

        if ($restrictToIds !== null) {
            $query->whereIn('id', $restrictToIds);
        }

        $mandatoryIds = $query->pluck('id');

        if ($mandatoryIds->isEmpty()) {
            return 0;
        }

        $alreadyActiveIds = $this->employeeDeductions()
            ->whereIn('deduction_id', $mandatoryIds)
            ->where('start_date', '<=', now())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()))
            ->pluck('deduction_id');

        $toAssignIds = $mandatoryIds->diff($alreadyActiveIds);

        if ($toAssignIds->isEmpty()) {
            return 0;
        }

        $now = now();
        $today = $now->toDateString();

        // Reactivar registros que ya tienen start_date=hoy (evita violar el unique key)
        $reactivateIds = $this->employeeDeductions()
            ->whereIn('deduction_id', $toAssignIds)
            ->whereDate('start_date', $today)
            ->pluck('deduction_id');

        if ($reactivateIds->isNotEmpty()) {
            $this->employeeDeductions()
                ->whereIn('deduction_id', $reactivateIds)
                ->whereDate('start_date', $today)
                ->update(['end_date' => null, 'updated_at' => $now]);
        }

        // Insertar solo los que realmente no tienen registro hoy
        $newIds = $toAssignIds->diff($reactivateIds);

        if ($newIds->isNotEmpty()) {
            $this->employeeDeductions()->insert(
                $newIds->map(fn ($id) => [
                    'employee_id' => $this->id,
                    'deduction_id' => $id,
                    'start_date' => $today,
                    'end_date' => null,
                    'custom_amount' => null,
                    'notes' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->values()->toArray()
            );
        }

        return $toAssignIds->count();
    }

    // =========================================================================
    // MARCACIÓN OFFLINE POR DISPOSITIVO — VINCULACIÓN Y TOKEN SANCTUM
    // =========================================================================

    /** Historial completo de dispositivos vinculados (uno por cada vinculación real). */
    public function devices(): HasMany
    {
        return $this->hasMany(EmployeeDevice::class)->latest('linked_at');
    }

    /** Aceptaciones del aviso de privacidad de la empresa (más reciente primero). */
    public function privacyConsents(): HasMany
    {
        return $this->hasMany(PrivacyConsent::class)->latest('accepted_at')->latest('id');
    }

    /**
     * Estado del consentimiento frente al aviso vigente de la empresa: `no_notice` (la empresa no cargó uno),
     * `current` (aceptó la versión vigente), `outdated` (aceptó una versión anterior) o `none` (nunca aceptó).
     * Requiere `branch.company` cargado; si el listado trajo `latest_consent_version` (ver
     * `scopeWithLatestConsentVersion()`) no consulta por fila.
     *
     * @return 'no_notice'|'current'|'outdated'|'none'
     */
    public function privacyConsentStatus(): string
    {
        $company = $this->branch?->company;

        if (! $company || ! $company->hasPrivacyNotice()) {
            return 'no_notice';
        }

        $latest = array_key_exists('latest_consent_version', $this->attributes)
            ? $this->attributes['latest_consent_version']
            : $this->privacyConsents()->max('notice_version');

        return match (true) {
            $latest === null => 'none',
            (int) $latest >= (int) $company->privacy_notice_version => 'current',
            default => 'outdated',
        };
    }

    /** @return array<string, string> */
    public static function getPrivacyConsentStatusLabels(): array
    {
        return ['current' => 'Vigente', 'outdated' => 'Desactualizado', 'none' => 'Sin registro', 'no_notice' => 'Sin aviso'];
    }

    /** @return array<string, string> */
    public static function getPrivacyConsentStatusColors(): array
    {
        return ['current' => 'success', 'outdated' => 'warning', 'none' => 'danger', 'no_notice' => 'gray'];
    }

    /**
     * Agrega `latest_consent_version`: la versión más alta del aviso que el empleado aceptó (null si nunca).
     *
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public function scopeWithLatestConsentVersion(Builder $query): Builder
    {
        if (empty($query->getQuery()->columns)) {
            $query->select('employees.*');
        }

        return $query->addSelect([
            'latest_consent_version' => PrivacyConsent::query()
                ->selectRaw('max(notice_version)')
                ->whereColumn('privacy_consents.employee_id', 'employees.id'),
        ]);
    }

    /**
     * Filtra por estado de consentimiento (`current`, `outdated`, `none`) solo entre empleados cuya empresa tiene
     * un aviso cargado.
     *
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public function scopePrivacyConsentStatus(Builder $query, string $status): Builder
    {
        $latest = '(select max(pc.notice_version) from privacy_consents pc where pc.employee_id = employees.id)';
        $version = '(select c.privacy_notice_version from branches b join companies c on c.id = b.company_id where b.id = employees.branch_id)';
        $hasNotice = "(select (coalesce(c.privacy_notice, '') <> '' or coalesce(c.privacy_policy_url, '') <> '') from branches b join companies c on c.id = b.company_id where b.id = employees.branch_id) = 1";

        return $query->whereRaw($hasNotice)->whereRaw(match ($status) {
            'current' => "$latest >= $version",
            'outdated' => "$latest is not null and $latest < $version",
            default => "$latest is null",
        });
    }

    /** Dispositivo actualmente vinculado (unlinked_at null) — a lo sumo uno por empleado. */
    public function activeDevice(): HasOne
    {
        return $this->hasOne(EmployeeDevice::class)->whereNull('unlinked_at')->latest('linked_at');
    }

    /**
     * Emite un token Sanctum (ability `mobile:sync`) para el dispositivo personal
     * del empleado, tras validarse con CI + fecha de nacimiento (ver
     * `MobileLinkController`). Revoca cualquier token móvil previo — un solo
     * dispositivo vinculado a la vez, igual que `Terminal::claimSanctumToken()`.
     *
     * @param  string|null  $clientHintModel  Modelo reportado por Client Hints del navegador
     *                                        (`navigator.userAgentData.getHighEntropyValues(['model'])`), cuando está disponible —
     *                                        ver DeviceHintsParser para el detalle de qué navegadores lo soportan.
     * @return string Token Sanctum en texto plano — solo se retorna una vez, nunca se persiste en claro.
     */
    public function claimMobileToken(?string $userAgent = null, ?string $clientHintModel = null): string
    {
        // Se evalúa antes de pisar mobile_linked_at — distingue una vinculación
        // nueva (informativa) de una re-vinculación (ver MobileDeviceRelinkedNotification:
        // CI+fecha es una credencial débil, esto da visibilidad a un admin ante un
        // posible acoso/DoS dirigido).
        $isRelink = $this->hasMobileLinked();
        $linkedAt = now();

        $this->tokens()->where('name', 'like', 'mobile:%')->delete();

        // Cierra el dispositivo activo anterior (si había) antes de abrir uno
        // nuevo — nunca quedan dos registros con unlinked_at null a la vez.
        $this->activeDevice?->update(['unlinked_at' => $linkedAt]);
        // Marca/modelo sugeridos (best-effort, editables) a partir del User-Agent
        // y, si el navegador lo soporta, de Client Hints — ver DeviceHintsParser.
        // Siempre se aplican acá: cada vinculación crea un EmployeeDevice nuevo,
        // no hay un valor manual previo que pisar (a diferencia de Terminal, que
        // reutiliza el mismo registro entre reprovisiones).
        $guess = DeviceHintsParser::guess($userAgent, $clientHintModel);
        $newDevice = $this->devices()->create([
            'linked_at' => $linkedAt,
            'user_agent' => $userAgent,
            'device_brand' => $guess['brand'],
            'device_model' => $guess['model'],
        ]);
        // setRelation en vez de dejar que quede cacheado el activeDevice anterior (o
        // null) en esta misma instancia — sin esto, $employee->activeDevice después de
        // llamar a este método devolvería el valor viejo hasta un refresh() explícito.
        $this->setRelation('activeDevice', $newDevice);

        $this->forceFill(['mobile_linked_at' => $linkedAt])->save();

        $notification = $isRelink
            ? new MobileDeviceRelinkedNotification($this, $userAgent)
            : new MobileDeviceLinkedNotification($this, $userAgent);

        // La vinculación ya quedó persistida arriba — un fallo al notificar (ej. mailer
        // mal configurado) no debe convertirse en un 500 que deje el enlace/CI+fecha
        // consumido sin token emitido (mismo gotcha corregido en
        // Terminal::claimSanctumToken()).
        try {
            User::all()->each(fn (User $user) => $user->notify($notification));
        } catch (\Throwable $e) {
            Log::warning("No se pudo notificar la vinculación de dispositivo móvil del empleado #{$this->id}: {$e->getMessage()}", [
                'employee_id' => $this->id,
            ]);
        }

        return $this->createToken('mobile:'.$this->id, [self::MOBILE_SYNC_ABILITY])->plainTextToken;
    }

    /** Revoca el token móvil del empleado (dispositivo perdido/robado, o desvinculación manual desde Filament). */
    public function revokeMobileToken(): void
    {
        $this->tokens()->where('name', 'like', 'mobile:%')->delete();
        $this->activeDevice?->update(['unlinked_at' => now()]);
        $this->setRelation('activeDevice', null);
        $this->forceFill(['mobile_linked_at' => null, 'mobile_last_heartbeat_at' => null])->save();
    }

    /**
     * Indica si el empleado puede marcar desde su celular: el valor propio, si no el de su
     * sucursal, si no el de su empresa, si no el global de Configuración General.
     */
    public function canMarkFromMobile(): bool
    {
        return $this->mobileMarkingSource()['allowed'];
    }

    /**
     * Permiso efectivo de marcación móvil y el nivel que lo define.
     *
     * @return array{allowed: bool, source: 'employee'|'position'|'branch'|'company'|'general'}
     */
    public function mobileMarkingSource(): array
    {
        foreach ([
            'employee' => $this,
            'position' => $this->activeContract?->position,
            'branch' => $this->branch,
            'company' => $this->branch?->company,
        ] as $source => $model) {
            if ($model?->mobile_marking_allowed !== null) {
                return ['allowed' => (bool) $model->mobile_marking_allowed, 'source' => $source];
            }
        }

        return ['allowed' => (bool) app(GeneralSettings::class)->attendance_mobile_marking_default, 'source' => 'general'];
    }

    /**
     * Indica si el empleado marca descanso: false cuando el cargo de su contrato vigente tiene `marks_breaks = false`
     * (ej. repartidores en ruta). Sin cargo o sin contrato, marca. Mantener en sincronía con `scopeCargoWithoutBreaks()`.
     */
    public function marksBreaks(): bool
    {
        return $this->activeContract?->position?->marks_breaks !== false;
    }

    /** Empleados cuyo cargo (contrato vigente: activo o suspendido, el más reciente) no marca descanso. */
    public function scopeCargoWithoutBreaks(Builder $query): Builder
    {
        return $query->whereRaw(
            '(SELECT p.marks_breaks FROM contracts ct JOIN positions p ON p.id = ct.position_id WHERE ct.employee_id = employees.id AND ct.status IN (\'active\', \'suspended\') ORDER BY ct.start_date DESC, ct.id DESC LIMIT 1) = 0'
        );
    }

    /** @return array<string, string> Nivel que define el permiso → etiqueta para mostrar «(de la sucursal)», etc. */
    public static function getMobileMarkingSourceLabels(): array
    {
        return ['employee' => 'propio', 'position' => 'del cargo', 'branch' => 'de la sucursal', 'company' => 'de la empresa', 'general' => 'general'];
    }

    /** Permiso de marcación desde el celular con su origen, por ejemplo «Sí» o «No (de la sucursal)». */
    public function mobileMarkingLabel(): string
    {
        $info = $this->mobileMarkingSource();
        $origin = $info['source'] === 'employee' ? '' : ' ('.self::getMobileMarkingSourceLabels()[$info['source']].')';

        return ($info['allowed'] ? 'Sí' : 'No').$origin;
    }

    /**
     * Indica si el empleado está autorizado a hacer horas extra: el valor propio, si no el de su cargo, su sucursal,
     * su empresa, y por último el general de Configuración General.
     */
    public function canWorkOvertime(): bool
    {
        return $this->overtimeAllowedSource()['allowed'];
    }

    /**
     * Permiso efectivo de horas extra y el nivel que lo define (el primer valor no nulo gana).
     *
     * @return array{allowed: bool, source: 'employee'|'position'|'branch'|'company'|'general'}
     */
    public function overtimeAllowedSource(): array
    {
        foreach ([
            'employee' => $this,
            'position' => $this->activeContract?->position,
            'branch' => $this->branch,
            'company' => $this->branch?->company,
        ] as $source => $model) {
            if ($model?->overtime_allowed !== null) {
                return ['allowed' => (bool) $model->overtime_allowed, 'source' => $source];
            }
        }

        return ['allowed' => (bool) app(GeneralSettings::class)->attendance_overtime_allowed_default, 'source' => 'general'];
    }

    /**
     * Indica si las horas extra de este empleado exigen un pedido previo aprobado: valor propio, cargo, sucursal,
     * empresa y, por último, el general.
     */
    public function overtimeRequestRequired(): bool
    {
        return $this->overtimeRequestRequiredSource()['required'];
    }

    /**
     * Exigencia efectiva de pedido previo y el nivel que la define (el primer valor no nulo gana).
     *
     * @return array{required: bool, source: 'employee'|'position'|'branch'|'company'|'general'}
     */
    public function overtimeRequestRequiredSource(): array
    {
        foreach ([
            'employee' => $this,
            'position' => $this->activeContract?->position,
            'branch' => $this->branch,
            'company' => $this->branch?->company,
        ] as $source => $model) {
            if ($model?->overtime_request_required !== null) {
                return ['required' => (bool) $model->overtime_request_required, 'source' => $source];
            }
        }

        return ['required' => (bool) app(GeneralSettings::class)->attendance_overtime_request_required_default, 'source' => 'general'];
    }

    /**
     * Usuarios vinculados a la ficha del superior directo («Reporta a»): quienes reciben el pedido del equipo.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public function bossUsers(): \Illuminate\Support\Collection
    {
        return $this->reports_to_id ? User::query()->where('employee_id', $this->reports_to_id)->get() : collect();
    }

    /** Permiso de horas extra con su origen, por ejemplo «Sí» o «No (del cargo)». */
    public function overtimeAllowedLabel(): string
    {
        $info = $this->overtimeAllowedSource();
        $origin = $info['source'] === 'employee' ? '' : ' ('.self::getMobileMarkingSourceLabels()[$info['source']].')';

        return ($info['allowed'] ? 'Sí' : 'No').$origin;
    }

    /** Habilita la marcación desde el celular para este empleado (valor propio: gana sobre sucursal, empresa y general). */
    public function enableMobileMarking(): void
    {
        $this->update(['mobile_marking_allowed' => true]);
    }

    /**
     * Enlace de WhatsApp con el mensaje para que el empleado vincule su celular (`/vincular-dispositivo`, con su
     * cédula y fecha de nacimiento), o null si no tiene teléfono cargado.
     */
    public function mobileLinkWhatsappUrl(): ?string
    {
        if (blank($this->phone)) {
            return null;
        }

        $message = "Hola {$this->first_name}, ya podés marcar tu asistencia desde el celular. Abrí este enlace, ingresá tu cédula y tu fecha de nacimiento y seguí los pasos para vincularlo: ".route('device-link.show');

        return 'https://api.whatsapp.com/send?phone=595'.ltrim($this->phone, '0').'&text='.urlencode($message);
    }

    /**
     * Filtra por el permiso de marcación móvil efectivo (misma cadena que `canMarkFromMobile()`),
     * resuelta en SQL para el filtro del listado y la revocación masiva.
     *
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public function scopeMobileMarking(Builder $query, bool $allowed = true): Builder
    {
        $default = app(GeneralSettings::class)->attendance_mobile_marking_default ? 1 : 0;

        return $query->whereRaw(
            'COALESCE(employees.mobile_marking_allowed, '
            .'(SELECT p.mobile_marking_allowed FROM contracts ct JOIN positions p ON p.id = ct.position_id WHERE ct.employee_id = employees.id AND ct.status IN (\'active\', \'suspended\') ORDER BY ct.start_date DESC, ct.id DESC LIMIT 1), '
            .'(SELECT b.mobile_marking_allowed FROM branches b WHERE b.id = employees.branch_id), '
            .'(SELECT c.mobile_marking_allowed FROM branches b2 JOIN companies c ON c.id = b2.company_id WHERE b2.id = employees.branch_id), '
            .'?) = ?',
            [$default, $allowed ? 1 : 0],
        );
    }

    /**
     * Empleados que pueden marcar en el terminal de una sucursal: los de esa sucursal más los que ocupan un cargo
     * con acceso a cualquier sucursal (`all`) o a esa en particular (`selected`).
     * Mantener en sincronía con `canMarkAtBranch()`.
     */
    public function scopeMarkableAtBranch(Builder $query, int $branchId): Builder
    {
        return $query->where(function (Builder $q) use ($branchId) {
            $q->where('employees.branch_id', $branchId)
                ->orWhereRaw(
                    'EXISTS (SELECT 1 FROM contracts ct JOIN positions p ON p.id = ct.position_id '
                    ."WHERE ct.employee_id = employees.id AND ct.status IN ('active', 'suspended') AND ("
                    ."p.terminal_access = 'all' OR (p.terminal_access = 'selected' AND EXISTS ("
                    .'SELECT 1 FROM position_terminal_branch ptb WHERE ptb.position_id = p.id AND ptb.branch_id = ?))))',
                    [$branchId],
                );
        });
    }

    /** Si el empleado puede marcar en el terminal de la sucursal (propia o permitida por su cargo). */
    public function canMarkAtBranch(?int $branchId): bool
    {
        if ($branchId === null || $branchId === $this->branch_id) {
            return true;
        }

        $position = $this->activeContract?->position;

        return match ($position?->terminal_access) {
            Position::TERMINAL_ALL => true,
            Position::TERMINAL_SELECTED => $position->terminalBranches()->whereKey($branchId)->exists(),
            default => false,
        };
    }

    /** Indica si el empleado tiene un dispositivo vinculado actualmente. */
    public function hasMobileLinked(): bool
    {
        return $this->mobile_linked_at !== null;
    }

    /** Días sin conectarse a partir de los cuales un celular vinculado se considera sin uso reciente. */
    public const MOBILE_INACTIVE_DAYS = 7;

    /**
     * Estado del celular personal: no habilitado, habilitado sin vincular, vinculado sin conexión todavía, activo
     * (se conectó en los últimos `MOBILE_INACTIVE_DAYS` días) o sin uso reciente. No hay alertas: un celular duerme
     * y solo informa mientras la app está abierta, así que "sin conexión" es lo normal y no una falla.
     *
     * @return 'not_enabled'|'pending_link'|'never_connected'|'active'|'inactive'
     */
    public function mobileStatus(): string
    {
        if (! $this->hasMobileLinked()) {
            return $this->canMarkFromMobile() ? 'pending_link' : 'not_enabled';
        }

        if ($this->mobile_last_heartbeat_at === null) {
            return 'never_connected';
        }

        return $this->mobile_last_heartbeat_at->lt(now()->subDays(self::MOBILE_INACTIVE_DAYS)) ? 'inactive' : 'active';
    }

    /** @return array<string, string> */
    public static function getMobileStatusLabels(): array
    {
        return [
            'not_enabled' => 'No habilitado',
            'pending_link' => 'Habilitado, sin vincular',
            'never_connected' => 'Vinculado, sin conexión',
            'active' => 'Activo',
            'inactive' => 'Sin uso reciente',
        ];
    }

    /** @return array<string, string> */
    public static function getMobileStatusColors(): array
    {
        return [
            'not_enabled' => 'gray',
            'pending_link' => 'warning',
            'never_connected' => 'warning',
            'active' => 'success',
            'inactive' => 'info',
        ];
    }

    /**
     * Filtra por el estado del celular (misma definición que `mobileStatus()`, resuelta en SQL).
     *
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public function scopeMobileStatus(Builder $query, string $status): Builder
    {
        $cutoff = now()->subDays(self::MOBILE_INACTIVE_DAYS);

        return match ($status) {
            'pending_link' => $query->whereNull('employees.mobile_linked_at')->mobileMarking(true),
            'never_connected' => $query->whereNotNull('employees.mobile_linked_at')->whereNull('employees.mobile_last_heartbeat_at'),
            'active' => $query->whereNotNull('employees.mobile_linked_at')->where('employees.mobile_last_heartbeat_at', '>=', $cutoff),
            'inactive' => $query->whereNotNull('employees.mobile_linked_at')->where('employees.mobile_last_heartbeat_at', '<', $cutoff),
            default => $query->whereNull('employees.mobile_linked_at')->mobileMarking(false),
        };
    }

    /** Días hacia atrás con los que se calcula por qué canal marca un empleado. */
    public const MARK_CHANNEL_DAYS = 30;

    /** @return array<string, string> */
    public static function getMarkChannelLabels(): array
    {
        return [
            'terminal' => 'Terminal',
            'mobile' => 'Celular',
            'both' => 'Ambos',
            'none' => 'Ninguno',
            'new' => 'Nuevo',
        ];
    }

    /** @return array<string, string> */
    public static function getMarkChannelColors(): array
    {
        return [
            'terminal' => 'success',
            'mobile' => 'info',
            'both' => 'primary',
            'none' => 'warning',
            'new' => 'gray',
        ];
    }

    /**
     * Agrega `terminal_marks` y `mobile_marks`: marcaciones del empleado por canal en los últimos
     * `MARK_CHANNEL_DAYS` días (las manuales no cuentan). Evita una consulta por fila en el listado.
     *
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public function scopeWithMarkChannelCounts(Builder $query): Builder
    {
        if (empty($query->getQuery()->columns)) {
            $query->select('employees.*');
        }

        $since = now()->subDays(self::MARK_CHANNEL_DAYS);
        $count = fn (string $source) => AttendanceEvent::query()
            ->selectRaw('count(*)')
            ->whereColumn('attendance_events.employee_id', 'employees.id')
            ->where('attendance_events.source', $source)
            ->where('attendance_events.recorded_at', '>=', $since);

        return $query->addSelect(['terminal_marks' => $count('terminal'), 'mobile_marks' => $count('mobile')]);
    }

    /**
     * Marcaciones del empleado por canal en los últimos `MARK_CHANNEL_DAYS` días.
     *
     * @return array{terminal: int, mobile: int, manual: int}
     */
    public function markCounts(): array
    {
        $counts = AttendanceEvent::query()
            ->where('employee_id', $this->id)
            ->where('recorded_at', '>=', now()->subDays(self::MARK_CHANNEL_DAYS))
            ->selectRaw('source, count(*) as total')
            ->groupBy('source')
            ->pluck('total', 'source');

        return [
            'terminal' => (int) ($counts['terminal'] ?? 0),
            'mobile' => (int) ($counts['mobile'] ?? 0),
            'manual' => (int) ($counts['manual'] ?? 0),
        ];
    }

    /**
     * Canal con el que realmente marca en los últimos `MARK_CHANNEL_DAYS` días: `terminal`, `mobile`, `both` o
     * `none`; `new` si no marcó nada y su contrato vigente empezó dentro de esa ventana. Misma definición que
     * `scopeMarkChannel()` (mantener ambas en sincronía). Usa `scopeWithMarkChannelCounts()` si el listado la trajo.
     *
     * @return 'terminal'|'mobile'|'both'|'none'|'new'
     */
    public function markChannel(): string
    {
        if (array_key_exists('terminal_marks', $this->attributes) && array_key_exists('mobile_marks', $this->attributes)) {
            $terminal = (int) $this->attributes['terminal_marks'];
            $mobile = (int) $this->attributes['mobile_marks'];
        } else {
            ['terminal' => $terminal, 'mobile' => $mobile] = $this->markCounts();
        }

        if ($terminal > 0 && $mobile > 0) {
            return 'both';
        }

        if ($terminal > 0) {
            return 'terminal';
        }

        if ($mobile > 0) {
            return 'mobile';
        }

        $start = $this->activeContract?->start_date;

        return $start !== null && $start->gt(now()->subDays(self::MARK_CHANNEL_DAYS)) ? 'new' : 'none';
    }

    /**
     * Filtra por el canal con el que marca (misma definición que `markChannel()`, resuelta en SQL).
     *
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public function scopeMarkChannel(Builder $query, string $channel): Builder
    {
        $since = now()->subDays(self::MARK_CHANNEL_DAYS);
        $marked = fn (string $source) => fn ($sub) => $sub->selectRaw('1')->from('attendance_events')
            ->whereColumn('attendance_events.employee_id', 'employees.id')
            ->where('attendance_events.source', $source)
            ->where('attendance_events.recorded_at', '>=', $since);
        $newContract = fn ($sub) => $sub->selectRaw('1')->from('contracts')
            ->whereColumn('contracts.employee_id', 'employees.id')
            ->whereIn('contracts.status', ['active', 'suspended'])
            ->where('contracts.start_date', '>', $since->toDateString());

        return match ($channel) {
            'terminal' => $query->whereExists($marked('terminal'))->whereNotExists($marked('mobile')),
            'mobile' => $query->whereNotExists($marked('terminal'))->whereExists($marked('mobile')),
            'both' => $query->whereExists($marked('terminal'))->whereExists($marked('mobile')),
            'new' => $query->whereNotExists($marked('terminal'))->whereNotExists($marked('mobile'))->whereExists($newContract),
            default => $query->whereNotExists($marked('terminal'))->whereNotExists($marked('mobile'))->whereNotExists($newContract),
        };
    }

    /** Última marcación del empleado por el canal indicado (`terminal` o `mobile`), con su terminal. */
    public function lastMark(string $source): ?AttendanceEvent
    {
        return AttendanceEvent::query()
            ->with('terminal')
            ->where('employee_id', $this->id)
            ->where('source', $source)
            ->latest('recorded_at')
            ->first();
    }

    /** Indica si marcó con el celular en la ventana pero hoy no tiene el celular habilitado (típico de antes del modo opcional). */
    public function hasMobileMarkMismatch(): bool
    {
        return ! $this->canMarkFromMobile() && $this->markCounts()['mobile'] > 0;
    }

    /**
     * Guarda el teléfono siempre en el formato único del sistema (ver `PhoneNormalizer`), sea cual sea la vía de carga.
     */
    protected function phone(): Attribute
    {
        return Attribute::set(fn (?string $value) => PhoneNormalizer::normalize($value));
    }
}
