<?php

namespace App\Services;

use App\Models\Deduction;
use App\Models\Employee;
use App\Models\MerchandiseWithdrawal;
use App\Models\MerchandiseWithdrawalInstallment;
use App\Models\PayrollPeriod;
use App\Services\Concerns\ConsolidatesDayDeductions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Calcula y registra las cuotas de retiros de mercadería que vencen en el período de nómina.
 *
 * Por cada cuota encontrada crea (o actualiza) un registro en `employee_deductions`
 * usando el código MER001, de modo que DeductionCalculator las procese junto al
 * resto de deducciones del empleado.
 *
 * Cobra también las cuotas pendientes con vencimiento anterior al período (por ejemplo, de meses sin nómina
 * generada), con la misma regla que LoanInstallmentCalculator: sin eso quedaban sin cobrar para siempre y el
 * retiro nunca llegaba a Pagado.
 */
class MerchandiseInstallmentCalculator
{
    use ConsolidatesDayDeductions;

    /** @var int|null ID de la deducción MER001, cacheado por instancia. */
    private ?int $merchandiseDeductionId = null;

    /**
     * Identifica cuotas de retiros que vencen hasta el fin del período (incluidas las atrasadas), crea sus EmployeeDeduction
     * y retorna la colección de instancias para trazabilidad posterior.
     *
     * @return array{installments: Collection}
     */
    public function calculate(Employee $employee, PayrollPeriod $period): array
    {
        $processedInstallments = collect();

        $deductionId = $this->getMerchandiseDeductionId();

        if ($deductionId === null) {
            Log::warning("MerchandiseInstallmentCalculator: deducción MER001 no encontrada — cuotas de mercadería omitidas para CI {$employee->ci} {$employee->first_name}. Verificá el seeder.", [
                'employee_id' => $employee->id,
                'period_id' => $period->id,
            ]);

            return ['installments' => $processedInstallments];
        }

        $installments = MerchandiseWithdrawalInstallment::query()
            ->whereHas('withdrawal', fn ($q) => $q
                ->where('employee_id', $employee->id)
                ->where('status', 'approved'))
            ->where('status', 'pending')
            ->whereDate('due_date', '<=', $period->end_date)
            ->with('withdrawal')
            ->orderBy('due_date')
            ->lockForUpdate()
            ->get();

        // Una sola deducción por día: varias cuotas con el mismo vencimiento comparten fila (restricción única).
        // Las vencidas de períodos anteriores (nunca cobradas) se cobran en este período y van en la fila del primer día.
        $periodStart = $period->start_date->toDateString();

        foreach ($installments->groupBy(fn ($installment) => max($installment->due_date->toDateString(), $periodStart)) as $date => $group) {
            $overdue = $group->filter(fn ($installment) => $installment->due_date->toDateString() < $periodStart)->count();
            $notes = $group->count() === 1
                ? "Mercadería - Cuota {$group->first()->installment_number}/{$group->first()->withdrawal->installments_count}"
                : "Mercadería - {$group->count()} cuotas";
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
     * Marca las cuotas como pagadas y actualiza outstanding_balance del retiro.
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

        $installments = MerchandiseWithdrawalInstallment::whereIn('id', $installmentIds)
            ->where('status', 'pending')
            ->with('withdrawal')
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

            if ($installment->withdrawal && $installment->withdrawal->status === 'approved') {
                $installment->withdrawal->decrement('outstanding_balance', (float) $installment->amount);
            }
        }

        // Verificar si algún retiro quedó completamente pagado
        $installments->pluck('merchandise_withdrawal_id')->unique()->each(
            fn (int $id) => MerchandiseWithdrawal::find($id)?->checkIfPaid()
        );

        return $installments->count();
    }

    // =========================================================================
    // HELPERS PRIVADOS
    // =========================================================================

    /**
     * Retorna el ID de la deducción MER001, cacheado para el ciclo de nómina.
     */
    private function getMerchandiseDeductionId(): ?int
    {
        if ($this->merchandiseDeductionId === null) {
            $this->merchandiseDeductionId = Deduction::where('code', 'MER001')->value('id');
        }

        return $this->merchandiseDeductionId;
    }
}
