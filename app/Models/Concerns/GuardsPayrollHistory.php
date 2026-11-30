<?php

namespace App\Models\Concerns;

use App\Models\Payroll;
use DomainException;

/**
 * Impide eliminar una asignación de percepción o deducción que ya tuvo efecto en la nómina.
 *
 * El modelo que lo usa debe tener `employee_id`, `start_date` y `end_date`, y puede sobrescribir
 * `isSystemAssignment()` para proteger las asignaciones que gestiona el propio sistema. Para dejar de
 * aplicarla sin perder el historial se usa `deactivate()` (fecha de fin).
 */
trait GuardsPayrollHistory
{
    /** Registra la red de seguridad del borrado a nivel de modelo. */
    protected static function bootGuardsPayrollHistory(): void
    {
        static::deleting(function ($assignment): void {
            if ($blocker = $assignment->deletionBlocker()) {
                throw new DomainException($blocker);
            }
        });
    }

    /** Indica si la asignación la crea y administra un módulo del sistema (no se borra a mano). */
    public function isSystemAssignment(): bool
    {
        return false;
    }

    /**
     * Indica si el empleado tiene un recibo ya generado (no borrador) cuyo período solapa la vigencia.
     *
     * Los borradores no cuentan: se regeneran y `Payroll::booted()` revierte lo que tocaron.
     */
    public function wasUsedInPayroll(): bool
    {
        return Payroll::query()
            ->where('employee_id', $this->employee_id)
            ->where('status', '!=', 'draft')
            ->whereHas('period', function ($query): void {
                $query->whereDate('end_date', '>=', $this->start_date)
                    ->when($this->end_date, fn ($q) => $q->whereDate('start_date', '<=', $this->end_date));
            })
            ->exists();
    }

    /** Motivo por el que no se puede eliminar, o null si se puede. */
    public function deletionBlocker(): ?string
    {
        if ($this->isSystemAssignment()) {
            return 'La asignan y la gestionan los módulos del sistema; no se elimina a mano.';
        }

        if ($this->wasUsedInPayroll()) {
            return 'Ya se aplicó en una nómina generada: no se elimina, se desactiva con fecha de fin para conservar el historial.';
        }

        return null;
    }
}
