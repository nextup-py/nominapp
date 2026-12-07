<?php

namespace App\Models;

use App\Models\Concerns\GuardsPayrollHistory;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable;

class EmployeeDeduction extends Pivot implements \OwenIt\Auditing\Contracts\Auditable
{
    use Auditable;

    /** @var array<int, string> Campos que quedan en el historial de auditoría (incluye el borrado). */
    protected array $auditInclude = [
        'employee_id',
        'deduction_id',
        'start_date',
        'end_date',
        'custom_amount',
        'total_amount',
        'notes',
    ];

    use GuardsPayrollHistory;

    protected $table = 'employee_deductions';

    public $incrementing = true;

    protected $fillable = [
        'employee_id',
        'deduction_id',
        'start_date',
        'end_date',
        'custom_amount',
        'total_amount',
        'settled_at',
        'notes',
        'deactivated_by_system',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'custom_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'settled_at' => 'date',
        'deactivated_by_system' => 'boolean',
    ];

    // -------------------------------------------------------------------------
    // Relaciones
    // -------------------------------------------------------------------------

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function deduction()
    {
        return $this->belongsTo(Deduction::class);
    }

    /** Descuentos que los recibos hicieron de esta asignación (solo si lleva saldo). */
    public function applications(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EmployeeDeductionApplication::class, 'employee_deduction_id');
    }

    /** ¿La asignación tiene un monto total que descontar? */
    public function tracksBalance(): bool
    {
        return $this->total_amount !== null;
    }

    /** Monto ya descontado en recibos (usa `applications_sum_amount` si el listado lo precargó). */
    public function appliedAmount(): float
    {
        return array_key_exists('applications_sum_amount', $this->attributes)
            ? (float) $this->attributes['applications_sum_amount']
            : (float) $this->applications()->sum('amount');
    }

    /** Saldo pendiente de descontar, o null si la asignación no lleva saldo. */
    public function balance(): ?float
    {
        return $this->tracksBalance() ? max(0.0, round((float) $this->total_amount - $this->appliedAmount(), 2)) : null;
    }

    /**
     * Cierra la asignación cuando ya se descontó todo el monto total: `settled_at` y, si no tenía fin, `end_date`
     * = fecha del último descuento. No toca una asignación con fin propio ni una ya cerrada.
     */
    public function closeIfSettled(\Carbon\CarbonInterface $date): void
    {
        if ($this->settled_at !== null || ! $this->isSettled()) {
            return;
        }

        $this->settled_at = $date->toDateString();
        $this->end_date ??= $date->toDateString();
        $this->save();
    }

    /** Reabre una asignación cerrada por saldo cuando un recibo borrado o regenerado le devolvió saldo. */
    public function reopenIfBalance(): void
    {
        if ($this->settled_at === null || $this->isSettled()) {
            return;
        }

        $this->end_date = $this->end_date?->toDateString() === $this->settled_at->toDateString() ? null : $this->end_date;
        $this->settled_at = null;
        $this->save();
    }

    /** ¿Ya se descontó todo el monto total? */
    public function isSettled(): bool
    {
        return $this->tracksBalance() && $this->balance() <= 0;
    }

    /**
     * Relación con el modelo Absence, una deducción puede originarse de una ausencia
     */
    public function absence()
    {
        return $this->hasOne(Absence::class);
    }

    // -------------------------------------------------------------------------
    // Scopes
    // -------------------------------------------------------------------------

    /**
     * Asignaciones activas: ya iniciadas y sin fecha de fin o con fecha de fin futura.
     */
    public function scopeActive($query)
    {
        return $query
            ->where('start_date', '<=', now())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()));
    }

    /**
     * Asignaciones inactivas: con fecha de fin ya vencida.
     */
    public function scopeInactive($query)
    {
        return $query->whereNotNull('end_date')->where('end_date', '<', now());
    }

    /**
     * Asignaciones pendientes: aún no han iniciado.
     */
    public function scopePending($query)
    {
        return $query->where('start_date', '>', now());
    }

    /**
     * Asignaciones que estuvieron activas en algún momento dentro del rango dado.
     */
    public function scopeForPeriod($query, Carbon $from, Carbon $to)
    {
        return $query
            ->where('start_date', '<=', $to)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $from));
    }

    /**
     * Scope para filtrar por empleado.
     */
    public function scopeForEmployee($query, $employeeId)
    {
        return $query->where('employee_id', $employeeId);
    }

    /**
     * Scope para filtrar por deducción.
     */
    public function scopeForDeduction($query, $deductionId)
    {
        return $query->where('deduction_id', $deductionId);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Verificar si la asignación está activa: ya inició y sin fecha de fin o con fecha de fin futura.
     */
    public function isActive(): bool
    {
        return $this->start_date->lte(now())
            && (is_null($this->end_date) || $this->end_date->gte(now()));
    }

    /**
     * Verificar si tiene un monto personalizado definido.
     */
    public function hasCustomAmount(): bool
    {
        return ! is_null($this->custom_amount);
    }

    /**
     * Marcar la asignación como inactiva estableciendo la fecha de fin.
     */
    public function deactivate(?Carbon $endDate = null, bool $bySystem = false): bool
    {
        return $this->update([
            'end_date' => $endDate ?? now(),
            'deactivated_by_system' => $bySystem,
        ]);
    }

    /**
     * Reactivar una asignación con una nueva fecha de inicio y opcionalmente una fecha de fin.
     */
    public function reactivate(?Carbon $startDate = null, ?Carbon $endDate = null): bool
    {
        return $this->update([
            'start_date' => $startDate ?? now(),
            'end_date' => $endDate,
        ]);
    }

    /** Las deducciones de sistema (préstamos, adelantos, ausencias, etc.) las gestiona cada módulo. */
    public function isSystemAssignment(): bool
    {
        return (bool) $this->deduction?->isSystem();
    }
}
