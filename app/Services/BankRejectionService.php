<?php

namespace App\Services;

use App\Models\Advance;
use App\Models\Aguinaldo;
use App\Models\BankRejection;
use App\Models\DisbursementBatch;
use App\Models\Loan;
use App\Models\Payroll;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Resuelve los rechazos del banco: reintento en un lote nuevo (solo con lo rechazado) o pago en efectivo.
 *
 * El registro rechazado ya volvió a su estado previo sin lote; acá solo se lo vuelve a poner en juego. Un rechazo
 * cuyo registro ya siguió su camino (otro lote, pagado, cancelado) se cierra como `other` y se cuenta como omitido.
 */
class BankRejectionService
{
    /** Estado en que cada tipo de registro puede entrar en un lote o pagarse en efectivo. */
    private const ELIGIBLE_STATUS = [
        'advances' => 'approved',
        'payroll' => 'approved',
        'loan' => 'approved',
        'aguinaldo' => 'pending',
    ];

    /**
     * Arma un lote nuevo con los rechazos indicados.
     *
     * Todos deben ser del mismo tipo y empresa. Se omiten los que ya no son elegibles o no tienen cuenta
     * bancaria principal activa. Si ninguno califica no se crea el lote.
     *
     * @param  Collection<int, BankRejection>  $rejections
     * @return array{batch: DisbursementBatch|null, retried: int, skipped: int, missing_account: int}
     *
     * @throws DomainException Con tipos o empresas mezclados.
     */
    public function retry(Collection $rejections, string $fechaCredito, ?string $notes, int $userId): array
    {
        $rejections = $rejections->filter->isPending()->load(['batch', 'rejectable', 'employee']);

        if ($rejections->isEmpty()) {
            return ['batch' => null, 'retried' => 0, 'skipped' => 0, 'missing_account' => 0];
        }

        $types = $rejections->map->type()->unique();
        $companies = $rejections->map(fn (BankRejection $r) => $r->batch->company_id)->unique();

        if ($types->count() > 1 || $companies->count() > 1) {
            throw new DomainException('Un lote es de un solo tipo y una sola empresa: seleccionar rechazos del mismo tipo y empresa.');
        }

        $type = $types->first();
        $skipped = 0;
        $missingAccount = 0;
        $eligible = collect();

        foreach ($rejections as $rejection) {
            $record = $rejection->rejectable;

            if (! $this->isEligible($record, $type)) {
                $this->resolve($rejection, BankRejection::RESOLUTION_OTHER, $userId);
                $skipped++;

                continue;
            }

            if ($rejection->employee->primaryBankAccount() === null) {
                $missingAccount++;

                continue;
            }

            $eligible->push($rejection);
        }

        if ($eligible->isEmpty()) {
            return ['batch' => null, 'retried' => 0, 'skipped' => $skipped, 'missing_account' => $missingAccount];
        }

        $batch = DB::transaction(function () use ($eligible, $type, $companies, $fechaCredito, $notes, $userId): DisbursementBatch {
            $batch = DisbursementBatch::create([
                'type' => $type,
                'company_id' => $companies->first(),
                'fecha_credito' => $fechaCredito,
                'status' => 'pending',
                'notes' => $notes,
                'created_by_id' => $userId,
            ]);

            foreach ($eligible as $rejection) {
                $attributes = ['disbursement_batch_id' => $batch->id];

                if (in_array($type, ['advances', 'payroll'], true)) {
                    $attributes['bank_rejection_reason'] = null;
                }

                $rejection->rejectable->update($attributes);
                $this->resolve($rejection, BankRejection::RESOLUTION_RETRIED, $userId, $batch->id);
            }

            return $batch;
        });

        return ['batch' => $batch, 'retried' => $eligible->count(), 'skipped' => $skipped, 'missing_account' => $missingAccount];
    }

    /**
     * Pasa los rechazos a pago en efectivo: cambia el método de pago del registro y cierra el rechazo.
     * El pago en sí sigue el circuito normal de efectivo de cada módulo.
     *
     * @param  Collection<int, BankRejection>  $rejections
     * @return array{cash: int, skipped: int}
     */
    public function payInCash(Collection $rejections, int $userId): array
    {
        $cash = 0;
        $skipped = 0;

        foreach ($rejections->filter->isPending()->load(['batch', 'rejectable']) as $rejection) {
            $record = $rejection->rejectable;

            if (! $this->isEligible($record, $rejection->type())) {
                $this->resolve($rejection, BankRejection::RESOLUTION_OTHER, $userId);
                $skipped++;

                continue;
            }

            $attributes = ['payment_method' => 'cash'];

            if (in_array($rejection->type(), ['advances', 'payroll'], true)) {
                $attributes['bank_rejection_reason'] = null;
            }

            $record->update($attributes);
            $this->resolve($rejection, BankRejection::RESOLUTION_CASH, $userId);
            $cash++;
        }

        return ['cash' => $cash, 'skipped' => $skipped];
    }

    /**
     * El registro puede volver a un lote o pagarse en efectivo: sigue existiendo, está en el estado esperado
     * del tipo, no pertenece a otro lote y se paga por transferencia.
     */
    private function isEligible(?Model $record, string $type): bool
    {
        if ($record === null || ! in_array($record::class, [Advance::class, Payroll::class, Loan::class, Aguinaldo::class], true)) {
            return false;
        }

        return $record->status === (self::ELIGIBLE_STATUS[$type] ?? null)
            && $record->payment_method === 'transfer'
            && $record->disbursement_batch_id === null;
    }

    private function resolve(BankRejection $rejection, string $resolution, int $userId, ?int $retryBatchId = null): void
    {
        $rejection->update([
            'resolution' => $resolution,
            'resolved_at' => now(),
            'resolved_by_id' => $userId,
            'retry_batch_id' => $retryBatchId,
        ]);
    }
}
