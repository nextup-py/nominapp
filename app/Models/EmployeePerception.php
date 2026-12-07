<?php

namespace App\Models;

use App\Models\Concerns\GuardsPayrollHistory;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable;

class EmployeePerception extends Pivot implements \OwenIt\Auditing\Contracts\Auditable
{
    use Auditable;

    /** @var array<int, string> Campos que quedan en el historial de auditoría (incluye el borrado). */
    protected array $auditInclude = [
        'employee_id',
        'perception_id',
        'start_date',
        'end_date',
        'custom_amount',
        'total_amount',
        'notes',
    ];

    use GuardsPayrollHistory;

    protected $table = 'employee_perceptions';

    public $incrementing = true;

    protected $fillable = [
        'employee_id',
        'perception_id',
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
        'custom_amount' => 'integer',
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

    public function perception()
    {
        return $this->belongsTo(Perception::class);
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
     * Asignaciones activas en una fecha específica.
     */
    public function scopeActiveOn($query, Carbon $date)
    {
        return $query
            ->where('start_date', '<=', $date)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $date));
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
     * Scope para filtrar por percepción.
     */
    public function scopeForPerception($query, $perceptionId)
    {
        return $query->where('perception_id', $perceptionId);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** Pagos que los recibos hicieron de esta asignación (solo si lleva saldo). */
    public function applications(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EmployeePerceptionApplication::class, 'employee_perception_id');
    }

    /** ¿La asignación tiene un monto total a pagar (bono en cuotas o tope acumulado)? */
    public function tracksBalance(): bool
    {
        return $this->total_amount !== null;
    }

    /** Monto ya pagado en recibos (usa `applications_sum_amount` si el listado lo precargó). */
    public function appliedAmount(): float
    {
        return array_key_exists('applications_sum_amount', $this->attributes)
            ? (float) $this->attributes['applications_sum_amount']
            : (float) $this->applications()->sum('amount');
    }

    /** Saldo pendiente de pagar, o null si la asignación no lleva saldo. */
    public function balance(): ?float
    {
        return $this->tracksBalance() ? max(0.0, round((float) $this->total_amount - $this->appliedAmount(), 2)) : null;
    }

    /** ¿Ya se pagó todo el monto total? */
    public function isSettled(): bool
    {
        return $this->tracksBalance() && $this->balance() <= 0;
    }

    /** Cierra la asignación al completar el total: `settled_at` y, si no tenía fin, `end_date` = fecha del último pago. */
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
}
