<?php

namespace App\Services;

use App\Models\Advance;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Services\Concerns\ConsolidatesDayDeductions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Procesa adelantos de salario pendientes de descuento en el período de nómina.
 *
 * Flujo de integración con nómina:
 *  1. calculate()             → crea EmployeeDeduction con ADE001 para cada adelanto aprobado sin payroll_id.
 *  2. DeductionCalculator     → procesa la EmployeeDeduction junto al resto de deducciones.
 *  3. markAdvancesAsPaid()    → marca el adelanto como pagado y registra el payroll_id.
 *
 * Los préstamos en cuotas son manejados por LoanInstallmentCalculator.
 */
class AdvanceCalculator
{
    use ConsolidatesDayDeductions;

    /** @var int|null ID de la deducción ADE001 (Adelanto de Salario), cacheado por instancia. */
    private ?int $advanceDeductionId = null;

    /**
     * Identifica adelantos aprobados pendientes de descuento, crea sus EmployeeDeduction
     * y retorna la colección para trazabilidad posterior.
     *
     * Solo procesa adelantos con status='disbursed' y payroll_id IS NULL.
     *
     * @return array{advances: Collection}
     */
    public function calculate(Employee $employee, PayrollPeriod $period): array
    {
        $processedAdvances = collect();

        $deductionId = $this->getAdvanceDeductionId();

        if ($deductionId === null) {
            Log::warning("AdvanceCalculator: deducción ADE001 no encontrada — adelantos omitidos para CI {$employee->ci} {$employee->first_name}. Verificar el seeder.", [
                'employee_id' => $employee->id,
                'period_id' => $period->id,
            ]);

            return ['advances' => $processedAdvances];
        }

        // Adelantos entregados al empleado (disbursed), sin nómina asignada aún
        $advances = Advance::query()
            ->where('employee_id', $employee->id)
            ->where('status', 'disbursed')
            ->whereNull('payroll_id')
            ->lockForUpdate()
            ->get();

        // Una sola deducción por día: varios adelantos aprobados el mismo día comparten fila (restricción única).
        foreach ($advances->groupBy(fn ($advance) => $advance->approved_at?->toDateString() ?? now()->toDateString()) as $date => $group) {
            $notes = $group->count() === 1
                ? 'Adelanto de Salario'
                : "Adelanto de Salario - {$group->count()} adelantos";

            $employeeDeduction = $this->syncDayDeduction(
                $employee->id, $deductionId, $date, (float) $group->sum(fn ($advance) => (float) $advance->amount), $notes
            );

            foreach ($group as $advance) {
                $advance->update(['employee_deduction_id' => $employeeDeduction->id]);
                $processedAdvances->push($advance);
            }
        }

        return ['advances' => $processedAdvances];
    }

    /**
     * Marca los adelantos como pagados una vez creada la nómina.
     *
     * Llamado por PayrollService después de crear el registro de nómina.
     *
     * @param  array  $advanceIds  IDs de los adelantos a marcar como pagados.
     * @param  int  $payrollId  ID de la nómina que cubre estos adelantos.
     * @return int Número de adelantos marcados como pagados.
     */
    public function markAdvancesAsPaid(array $advanceIds, int $payrollId): int
    {
        if (empty($advanceIds)) {
            return 0;
        }

        $advances = Advance::whereIn('id', $advanceIds)
            ->where('status', 'disbursed')
            ->get();

        foreach ($advances as $advance) {
            $advance->markAsPaid($payrollId);
        }

        return $advances->count();
    }

    // =========================================================================
    // HELPERS PRIVADOS
    // =========================================================================

    /**
     * Retorna el ID de la deducción ADE001, cacheado para el ciclo de nómina.
     */
    private function getAdvanceDeductionId(): ?int
    {
        if ($this->advanceDeductionId === null) {
            $this->advanceDeductionId = Deduction::where('code', 'ADE001')->value('id');
        }

        return $this->advanceDeductionId;
    }
}
