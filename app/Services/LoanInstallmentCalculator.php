<?php

namespace App\Services;

use App\Models\Deduction;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\PayrollPeriod;
use App\Services\Concerns\ConsolidatesDayDeductions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Calcula y registra las cuotas de préstamos que vencen en el período de nómina.
 *
 * Por cada cuota encontrada crea (o actualiza) un registro en `employee_deductions`
 * usando el código PRE001, de modo que DeductionCalculator las procese junto al
 * resto de deducciones del empleado.
 *
 * Cobra también las cuotas pendientes con vencimiento anterior al período (por ejemplo, de meses sin nómina
 * generada): sin eso quedaban vencidas para siempre y el préstamo nunca llegaba a Pagado.
 *
 * Los adelantos de salario son manejados por AdvanceCalculator.
 */
class LoanInstallmentCalculator
{
    use ConsolidatesDayDeductions;

    /** @var int|null ID de la deducción PRE001 (Cuota de Préstamo), cacheado por instancia. */
    private ?int $loanDeductionId = null;

    /**
     * Identifica cuotas de préstamos vencidas en el período, crea sus EmployeeDeduction
     * y retorna la colección de instancias para trazabilidad posterior.
     *
     * @return array{installments: Collection}
     */
    public function calculate(Employee $employee, PayrollPeriod $period): array
    {
        $processedInstallments = collect();

        $deductionId = $this->getLoanDeductionId();

        if ($deductionId === null) {
            Log::warning("LoanInstallmentCalculator: deducción PRE001 no encontrada — cuotas de préstamos omitidas para CI {$employee->ci} {$employee->first_name}. Verificar el seeder.", [
                'employee_id' => $employee->id,
                'period_id' => $period->id,
            ]);

            return ['installments' => $processedInstallments];
        }

        $installments = LoanInstallment::query()
            ->whereHas('loan', fn ($q) => $q
                ->where('employee_id', $employee->id)
                ->where('status', 'disbursed'))
            ->where('status', 'pending')
            ->whereDate('due_date', '<=', $period->end_date)
            ->with('loan')
            ->orderBy('due_date')
            ->lockForUpdate()
            ->get();

        // Una sola deducción por día: varias cuotas con el mismo vencimiento comparten fila (restricción única).
        // Las vencidas de períodos anteriores (nunca cobradas) se cobran en este período y van en la fila del primer día.
        $periodStart = $period->start_date->toDateString();

        foreach ($installments->groupBy(fn ($installment) => max($installment->due_date->toDateString(), $periodStart)) as $date => $group) {
            $overdue = $group->filter(fn ($installment) => $installment->due_date->toDateString() < $periodStart)->count();
            $notes = $group->count() === 1
                ? "Préstamo - Cuota {$group->first()->installment_number}/{$group->first()->loan->installments_count}"
                : "Préstamo - {$group->count()} cuotas";
            if ($overdue > 0) {
                $notes .= " ({$overdue} vencida(s) de períodos anteriores)";
            }

            $employeeDeduction = $this->syncDayDeduction(
                $employee->id, $deductionId, $date, (float) $group->sum(fn ($installment) => (float) $installment->amount), $notes
            );

            foreach ($group as $installment) {
                $installment->update(['employee_deduction_id' => $employeeDeduction->id]);
                $processedInstallments->push($installment);
            }
        }

        return ['installments' => $processedInstallments];
    }

    /**
     * Marca las cuotas como pagadas y actualiza outstanding_balance del préstamo.
     *
     * Llamado por PayrollService después de crear la nómina.
     *
     * @param  array  $installmentIds  IDs de las cuotas a marcar como pagadas.
     * @param  int|null  $payrollId  ID de la nómina que cubre estas cuotas.
     * @return int Número de cuotas marcadas como pagadas.
     */
    public function markInstallmentsAsPaid(array $installmentIds, ?int $payrollId = null): int
    {
        if (empty($installmentIds)) {
            return 0;
        }

        $installments = LoanInstallment::whereIn('id', $installmentIds)
            ->where('status', 'pending')
            ->with('loan')
            ->get();

        $now = now();

        foreach ($installments as $installment) {
            $notes = ($installment->notes ? $installment->notes."\n" : '')
                .'Pagado automáticamente vía nómina.';

            $installment->update([
                'status' => 'paid',
                'paid_at' => $now,
                'notes' => $notes,
                'payroll_id' => $payrollId,
            ]);

            // Decrementar outstanding_balance por el capital pagado en esta cuota
            if ($installment->loan && $installment->loan->status === 'disbursed') {
                $installment->loan->decrement('outstanding_balance', (float) $installment->capital_amount);
            }
        }

        // Verificar una sola vez por préstamo si ya está completamente pagado
        $installments->pluck('loan_id')->unique()->each(
            fn (int $loanId) => Loan::find($loanId)?->checkIfPaid()
        );

        return $installments->count();
    }

    // =========================================================================
    // HELPERS PRIVADOS
    // =========================================================================

    /**
     * Retorna el ID de la deducción PRE001, cacheado para el ciclo de nómina.
     */
    private function getLoanDeductionId(): ?int
    {
        if ($this->loanDeductionId === null) {
            $this->loanDeductionId = Deduction::where('code', 'PRE001')->value('id');
        }

        return $this->loanDeductionId;
    }
}
