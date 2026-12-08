<?php

namespace App\Services;

use App\Models\Company;
use App\Models\DisbursementBatch;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Arma el lote de pago bancario de una planilla: única definición de qué recibos entran (aprobados, por
 * transferencia y sin lote) y de quiénes quedan fuera por no tener cuenta principal activa. La usan la pantalla
 * de la planilla y el generador de salarios guiado.
 */
class PayrollBankBatchService
{
    /**
     * Recibos de la planilla que se pueden incluir en un lote, de una empresa o de todas.
     *
     * @return Builder<Payroll>
     */
    public function eligible(PayrollPeriod $period, ?int $companyId = null): Builder
    {
        return Payroll::query()
            ->where('payroll_period_id', $period->id)
            ->where('status', 'approved')
            ->where('payment_method', 'transfer')
            ->whereNull('disbursement_batch_id')
            ->when($companyId, fn (Builder $q) => $q->whereHas('employee.branch', fn ($q) => $q->where('company_id', $companyId)));
    }

    /**
     * Empresas con recibos elegibles para un lote (id => nombre).
     *
     * @return array<int, string>
     */
    public function companyOptions(PayrollPeriod $period): array
    {
        return Company::query()
            ->whereHas('branches.employees.payrolls', fn ($q) => $q
                ->where('payroll_period_id', $period->id)
                ->where('status', 'approved')
                ->where('payment_method', 'transfer')
                ->whereNull('disbursement_batch_id'))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Recibos elegibles cuyo empleado no tiene cuenta bancaria principal activa: quedan fuera del lote.
     *
     * @return Collection<int, Payroll>
     */
    public function missingAccounts(PayrollPeriod $period, ?int $companyId = null): Collection
    {
        return $this->eligible($period, $companyId)
            ->whereDoesntHave('employee.bankAccounts', fn ($q) => $q->where('is_primary', true)->where('status', 'active'))
            ->with('employee')
            ->get();
    }

    /**
     * Cuántos recibos hay para el lote, cuántos faltan de cuenta y el neto a transferir (de todas las empresas).
     *
     * @return array{eligible: int, missing_accounts: int, total: float}
     */
    public function summary(PayrollPeriod $period): array
    {
        $eligible = $this->eligible($period);

        return [
            'eligible' => (clone $eligible)->count(),
            'missing_accounts' => $this->missingAccounts($period)->count(),
            'total' => (float) (clone $eligible)->sum('net_salary'),
        ];
    }

    /**
     * Crea el lote pendiente y le asigna los recibos elegibles de la empresa.
     *
     * @throws DomainException si hay empleados sin cuenta o no hay recibos para el lote.
     */
    public function create(PayrollPeriod $period, int $companyId, string $fechaCredito, ?string $notes, ?int $userId): DisbursementBatch
    {
        return DB::transaction(function () use ($period, $companyId, $fechaCredito, $notes, $userId): DisbursementBatch {
            if ($this->missingAccounts($period, $companyId)->isNotEmpty()) {
                throw new DomainException('Hay empleados sin cuenta bancaria activa. Registrar las cuentas faltantes antes de crear el lote.');
            }

            if (! $this->eligible($period, $companyId)->exists()) {
                throw new DomainException('No hay recibos aprobados por transferencia sin lote asignado.');
            }

            $batch = DisbursementBatch::create([
                'type' => 'payroll',
                'company_id' => $companyId,
                'fecha_credito' => $fechaCredito,
                'status' => 'pending',
                'notes' => $notes,
                'created_by_id' => $userId,
            ]);

            $this->eligible($period, $companyId)->update(['disbursement_batch_id' => $batch->id]);

            return $batch;
        });
    }
}
