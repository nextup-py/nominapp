<?php

namespace App\Models;

use App\Models\Concerns\GuardsCatalogUse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\HtmlString;
use OwenIt\Auditing\Auditable;

class Perception extends Model implements \OwenIt\Auditing\Contracts\Auditable
{
    use Auditable;
    use GuardsCatalogUse;

    /** @var array<int, string> Campos que quedan en el historial de cambios. */
    protected array $auditInclude = [
        'name', 'code', 'type', 'description', 'calculation', 'amount', 'percent',
        'is_taxable', 'affects_ips', 'affects_irp', 'is_active',
    ];

    protected $fillable = [
        'name',
        'code',
        'type',
        'description',
        'calculation',
        'amount',
        'percent',
        'is_taxable',
        'affects_ips',
        'affects_irp',
        'is_active',
    ];

    protected $casts = [
        'amount' => 'integer',
        'percent' => 'decimal:2',
        'is_taxable' => 'boolean',
        'is_active' => 'boolean',
        'affects_ips' => 'boolean',
        'affects_irp' => 'boolean',
    ];

    /**
     * Fuerza `affects_ips` automáticamente según el tipo al guardar.
     * Los tipos con valor fijo no requieren input del usuario.
     */
    protected static function booted(): void
    {
        static::saving(function (Perception $perception) {
            if ($perception->type === null) {
                return;
            }
            $forced = self::getAffectsIpsForType($perception->type);
            if ($forced !== null) {
                $perception->affects_ips = $forced;
            }
        });
    }

    // -------------------------------------------------------------------------
    // Métodos estáticos — labels, colores, opciones
    // -------------------------------------------------------------------------

    /**
     * Retorna el valor forzado de `affects_ips` para un tipo dado.
     * Retorna null si el tipo permite configuración libre (other).
     */
    public static function getAffectsIpsForType(string $type): ?bool
    {
        return match ($type) {
            'salary' => true,
            'viaticos' => false,
            'subsidy' => false,
            'other' => null,
            default => null,
        };
    }

    /**
     * Opciones para el Select del formulario.
     *
     * @return array<string, string>
     */
    public static function getTypeOptions(): array
    {
        return [
            'salary' => 'Salarial (bono, comisión, etc.)',
            'viaticos' => 'Viáticos y gastos de representación',
            'subsidy' => 'Subsidio (alimentación, transporte, etc.)',
            'other' => 'Otro',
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
            'salary' => 'Salarial',
            'viaticos' => 'Viáticos',
            'subsidy' => 'Subsidio',
            'other' => 'Otro',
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
            'salary' => 'success',
            'viaticos' => 'info',
            'subsidy' => 'warning',
            'other' => 'gray',
        ];
    }

    // -------------------------------------------------------------------------
    // Relaciones
    // -------------------------------------------------------------------------

    /**
     * Empleados activos con esta percepción: ya iniciadas y sin fecha de fin vencida.
     */
    public function activeEmployees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_perceptions')
            ->wherePivot('start_date', '<=', now())
            ->where(fn ($q) => $q
                ->whereNull('employee_perceptions.end_date')
                ->orWhere('employee_perceptions.end_date', '>=', now())
            );
    }

    /**
     * Todos los empleados alguna vez asignados a esta percepción.
     */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_perceptions')
            ->using(EmployeePerception::class)
            ->withPivot(['start_date', 'end_date', 'custom_amount', 'notes'])
            ->withTimestamps();
    }

    /**
     * Historial completo de asignaciones.
     */
    public function employeePerceptions()
    {
        return $this->hasMany(EmployeePerception::class);
    }

    /**
     * Asignaciones activas: ya iniciadas y sin fecha de fin o con fecha de fin futura.
     */
    public function activeEmployeePerceptions()
    {
        return $this->hasMany(EmployeePerception::class)
            ->where('start_date', '<=', now())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()));
    }

    /**
     * Asignaciones inactivas: con fecha de fin ya vencida.
     */
    public function inactiveEmployeePerceptions()
    {
        return $this->hasMany(EmployeePerception::class)
            ->whereNotNull('end_date')
            ->where('end_date', '<', now());
    }

    // -------------------------------------------------------------------------
    // Scopes
    // -------------------------------------------------------------------------

    /**
     * Solo percepciones habilitadas.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Solo percepciones deshabilitadas.
     */
    public function scopeInactive($query)
    {
        return $query->where('is_active', false);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Verificar si el cálculo es de monto fijo.
     */
    public function isFixed(): bool
    {
        return $this->calculation === 'fixed';
    }

    /**
     * Verificar si el cálculo es por porcentaje del salario.
     */
    public function isPercentage(): bool
    {
        return $this->calculation === 'percentage';
    }

    public static function formatPercent(mixed $value): ?string
    {
        return $value !== null ? number_format((float) $value, 2).'%' : null;
    }

    /**
     * Calcular el monto de esta percepción dado un salario base.
     * Prioridad: monto personalizado > porcentaje > monto fijo.
     */
    public function calculateAmount(int|float $baseSalary, ?int $customAmount = null): int
    {
        if ($customAmount !== null) {
            return $customAmount;
        }

        if ($this->isPercentage()) {
            return (int) round($baseSalary * ($this->percent / 100));
        }

        return $this->amount ?? 0;
    }

    /** Asignaciones de la percepción a empleados (historial completo). */
    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeePerception::class);
    }

    /** Nombre con artículo para los mensajes. */
    public function entityLabel(): string
    {
        return 'la percepción';
    }

    /** Valores legibles de los campos auditados. */
    public function formatAuditFieldsForPresentation(string $column, mixed $auditRecord): HtmlString
    {
        $values = $auditRecord->{$column} ?? [];

        if (empty($values)) {
            return new HtmlString('<span class="text-gray-400 text-xs">—</span>');
        }

        $labels = [
            'name' => 'Nombre', 'code' => 'Código', 'type' => 'Tipo', 'description' => 'Descripción', 'calculation' => 'Cálculo',
            'amount' => 'Monto', 'percent' => 'Porcentaje', 'is_taxable' => 'Gravada', 'affects_ips' => 'Afecta IPS',
            'affects_irp' => 'Afecta IRP', 'is_active' => 'Estado',
        ];

        $html = '<ul class="space-y-0.5 text-sm">';

        foreach ($values as $key => $value) {
            $text = match (true) {
                $value === null || $value === '' => '—',
                $key === 'is_active' => (bool) $value ? 'Activa' : 'Inactiva',
                in_array($key, ['is_taxable', 'affects_ips', 'affects_irp'], true) => (bool) $value ? 'Sí' : 'No',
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
