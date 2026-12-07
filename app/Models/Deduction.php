<?php

namespace App\Models;

use App\Models\Concerns\GuardsCatalogUse;
use App\Settings\PayrollSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\HtmlString;
use OwenIt\Auditing\Auditable;

class Deduction extends Model implements \OwenIt\Auditing\Contracts\Auditable
{
    use Auditable;
    use GuardsCatalogUse;

    /** @var array<int, string> Campos que quedan en el historial de cambios. */
    protected array $auditInclude = [
        'name', 'code', 'type', 'apply_judicial_limit', 'description', 'calculation',
        'amount', 'percent', 'is_mandatory', 'is_active', 'affects_irp',
    ];

    /** Código de la deducción generada por suspensiones disciplinarias. */
    public const CODE_DISCIPLINARY_SUSPENSION = 'SUS-DIS';

    /** Código de la deducción generada por licencias con descuento (permisos parciales o días sin goce de sueldo). */
    public const CODE_LEAVE = 'LIC001';

    /** Código de la deducción generada por ausencias injustificadas. */
    public const CODE_UNJUSTIFIED_ABSENCE = 'AUS-INJ';

    /**
     * Códigos de deducciones de sistema: las crean y gestionan los módulos (ausencias, suspensión,
     * préstamos, adelantos, mercadería) con un EmployeeDeduction puntual por evento. Nunca deben ser
     * obligatorias: asignarlas a un empleado como deducción permanente genera líneas en cero en cada nómina.
     *
     * @var array<int, string>
     */
    public const SYSTEM_CODES = [
        self::CODE_UNJUSTIFIED_ABSENCE,
        self::CODE_DISCIPLINARY_SUSPENSION,
        self::CODE_LEAVE,
        'PRE001',
        'ADE001',
        'MER001',
    ];

    protected $fillable = [
        'name',
        'code',
        'type',
        'apply_judicial_limit',
        'description',
        'calculation',
        'amount',
        'percent',
        'is_mandatory',
        'is_active',
        'affects_irp',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'percent' => 'decimal:2',
        'is_mandatory' => 'boolean',
        'is_active' => 'boolean',
        'affects_irp' => 'boolean',
        'apply_judicial_limit' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (Deduction $deduction) {
            if ($deduction->isSystem()) {
                $deduction->is_mandatory = false;
            }
        });
    }

    /** Indica si es una deducción de sistema (ver `SYSTEM_CODES`). */
    public function isSystem(): bool
    {
        return in_array($this->code, self::SYSTEM_CODES, true);
    }

    /**
     * Deducciones activas que se asignan automáticamente a empleados nuevos:
     * obligatorias, activas y que no sean de sistema.
     */
    public function scopeMandatoryAssignable(Builder $query): Builder
    {
        return $query
            ->where('is_mandatory', true)
            ->where('is_active', true)
            ->whereNotIn('code', self::SYSTEM_CODES);
    }

    /**
     * Todos los empleados con esta deducción (historial completo).
     */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_deductions')
            ->using(EmployeeDeduction::class)
            ->withPivot(['start_date', 'end_date', 'custom_amount', 'notes'])
            ->withTimestamps();
    }

    /**
     * Empleados activos con esta deducción: ya iniciadas y sin fecha de fin vencida.
     */
    public function activeEmployees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_deductions')
            ->using(EmployeeDeduction::class)
            ->withPivot(['start_date', 'end_date', 'custom_amount', 'notes'])
            ->withTimestamps()
            ->wherePivot('start_date', '<=', now())
            ->where(fn ($q) => $q
                ->whereNull('employee_deductions.end_date')
                ->orWhere('employee_deductions.end_date', '>=', now())
            );
    }

    /**
     * Relación directa con la tabla pivot EmployeeDeduction
     * Útil para acceder al historial completo y hacer queries complejas
     */
    public function employeeDeductions()
    {
        return $this->hasMany(EmployeeDeduction::class);
    }

    /**
     * Obtener solo las asignaciones activas.
     */
    public function activeEmployeeDeductions()
    {
        return $this->hasMany(EmployeeDeduction::class)
            ->where('start_date', '<=', now())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()));
    }

    /**
     * Obtener solo las asignaciones inactivas: con fecha de fin ya vencida.
     */
    public function inactiveEmployeeDeductions()
    {
        return $this->hasMany(EmployeeDeduction::class)
            ->whereNotNull('end_date')
            ->where('end_date', '<', now());
    }

    // -------------------------------------------------------------------------
    // Métodos estáticos — labels, colores, opciones
    // -------------------------------------------------------------------------

    /**
     * Opciones para el Select del formulario.
     *
     * @return array<string, string>
     */
    public static function getTypeOptions(): array
    {
        return [
            'legal' => 'Legal (IPS, IRP)',
            'judicial' => 'Judicial (alimentaria, embargo)',
            'voluntary' => 'Voluntaria (seguros, cooperativas)',
            'loan' => 'Préstamo / Adelanto',
            'other' => 'Otros',
        ];
    }

    /**
     * Labels cortos para badges y columnas de tabla.
     *
     * @return array<string, string>
     */
    public static function getTypeLabels(): array
    {
        return [
            'legal' => 'Legal',
            'judicial' => 'Judicial',
            'voluntary' => 'Voluntaria',
            'loan' => 'Préstamo/Adelanto',
            'other' => 'Otros',
        ];
    }

    /**
     * Colores semánticos para badges de Filament.
     *
     * @return array<string, string>
     */
    public static function getTypeColors(): array
    {
        return [
            'legal' => 'danger',
            'judicial' => 'warning',
            'voluntary' => 'info',
            'loan' => 'primary',
            'other' => 'gray',
        ];
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    public function isFixed(): bool
    {
        return $this->calculation === 'fixed';
    }

    public function isPercentage(): bool
    {
        return $this->calculation === 'percentage';
    }

    public static function formatPercent(mixed $value): ?string
    {
        return $value !== null ? number_format((float) $value, 2).'%' : null;
    }

    public function calculateAmount(int|float $salaryBase, mixed $customAmount = null): float
    {
        if ($customAmount !== null) {
            return (float) $customAmount;
        }

        if ($this->isPercentage()) {
            return round($salaryBase * ((float) $this->percent / 100), 2);
        }

        return (float) ($this->amount ?? 0);
    }

    /** Obtiene (o crea a demanda) la deducción LIC001 de las licencias con descuento. */
    public static function leaveDeduction(): self
    {
        return self::firstOrCreate(
            ['code' => self::CODE_LEAVE],
            [
                'name' => 'Descuento por Licencia',
                'type' => 'voluntary',
                'description' => 'Descuento por permiso parcial o por días de licencia sin goce de sueldo. El monto se calcula automáticamente según el salario.',
                'calculation' => 'fixed',
                'is_mandatory' => false,
                'is_active' => true,
                'affects_irp' => false,
                'apply_judicial_limit' => false,
            ]
        );
    }

    /** Asignaciones de la deducción a empleados (historial completo). */
    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeDeduction::class);
    }

    /** Nombre con artículo para los mensajes. */
    public function entityLabel(): string
    {
        return 'la deducción';
    }

    /** Código de la deducción de IPS que usa la nómina, o null si no se puede leer la configuración. */
    private static function configuredIpsCode(): ?string
    {
        try {
            return app(PayrollSettings::class)->ips_deduction_code;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Si es la deducción de IPS configurada en Configuración de nómina. */
    public function isConfiguredIps(): bool
    {
        return $this->exists && self::configuredIpsCode() !== null && $this->getOriginal('code') === self::configuredIpsCode();
    }

    /**
     * Las deducciones de sistema y la de IPS de nómina no se eliminan.
     *
     * @return array<string, int>
     */
    protected function extraDeletionBlockers(): array
    {
        return array_filter([
            'deducción de sistema (la gestiona un módulo)|deducción de sistema (la gestiona un módulo)' => (int) $this->isSystem(),
            'deducción de IPS configurada en nómina|deducción de IPS configurada en nómina' => (int) $this->isConfiguredIps(),
        ]);
    }

    /**
     * Las deducciones de sistema y la de IPS de nómina no se desactivan: los módulos y el cálculo dependen de ellas.
     *
     * @return array<string, int>
     */
    protected function extraDeactivationBlockers(): array
    {
        return $this->extraDeletionBlockers();
    }

    /**
     * Motivos por los que el código queda fijo.
     *
     * @return array<int, string>
     */
    protected function extraCodeLockReasons(): array
    {
        return array_values(array_filter([
            $this->isSystem() ? 'es una deducción de sistema' : null,
            $this->isConfiguredIps() ? 'es la deducción de IPS de la configuración de nómina' : null,
        ]));
    }

    /** Código y nombre de los campos auditados, con los valores legibles. */
    public function formatAuditFieldsForPresentation(string $column, mixed $auditRecord): HtmlString
    {
        $values = $auditRecord->{$column} ?? [];

        if (empty($values)) {
            return new HtmlString('<span class="text-gray-400 text-xs">—</span>');
        }

        $labels = [
            'name' => 'Nombre', 'code' => 'Código', 'type' => 'Tipo', 'apply_judicial_limit' => 'Tope legal Art. 245',
            'description' => 'Descripción', 'calculation' => 'Cálculo', 'amount' => 'Monto', 'percent' => 'Porcentaje',
            'is_mandatory' => 'Obligatoria', 'is_active' => 'Estado', 'affects_irp' => 'Afecta IRP',
        ];

        $html = '<ul class="space-y-0.5 text-sm">';

        foreach ($values as $key => $value) {
            $text = match (true) {
                $value === null || $value === '' => '—',
                $key === 'is_active' => (bool) $value ? 'Activa' : 'Inactiva',
                in_array($key, ['is_mandatory', 'apply_judicial_limit', 'affects_irp'], true) => (bool) $value ? 'Sí' : 'No',
                $key === 'type' => self::getTypeLabels()[$value] ?? $value,
                $key === 'calculation' => $value === 'fixed' ? 'Monto fijo' : 'Porcentaje',
                $key === 'amount' => 'Gs. '.number_format((float) $value, 0, ',', '.'),
                $key === 'percent' => self::formatPercent($value) ?? $value,
                default => $value,
            };

            $html .= '<li><span class="font-medium">'.e($labels[$key] ?? $key).':</span> '.e((string) $text).'</li>';
        }

        return new HtmlString($html.'</ul>');
    }
}
