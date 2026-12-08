<?php

namespace App\Services\Concerns;

use App\Models\EmployeeDeduction;

/**
 * Crea la deducción puntual de un día para los calculadores de créditos (préstamos, adelantos, mercadería).
 *
 * `employee_deductions` tiene una restricción única (empleado, deducción, fecha de inicio), así que un
 * empleado con varias cuotas o adelantos que caen el mismo día no puede tener una deducción por cada uno:
 * se guarda **una sola** por día con la suma de los montos y todos los registros del día se enlazan a ella.
 */
trait ConsolidatesDayDeductions
{
    /**
     * Crea o actualiza la única deducción puntual del empleado para ese día.
     *
     * Es idempotente: recalcular el mismo día actualiza la misma fila con el monto sumado en vez de duplicarla,
     * y toma una fila ya existente aunque ningún registro la tenga enlazada.
     *
     * @param  string  $date  Fecha del día en formato AAAA-MM-DD.
     */
    private function syncDayDeduction(int $employeeId, int $deductionId, string $date, float $amount, string $notes): EmployeeDeduction
    {
        return EmployeeDeduction::updateOrCreate(
            [
                'employee_id' => $employeeId,
                'deduction_id' => $deductionId,
                'start_date' => $date,
            ],
            [
                'end_date' => $date,
                'custom_amount' => $amount,
                'notes' => $notes,
            ],
        );
    }
}
