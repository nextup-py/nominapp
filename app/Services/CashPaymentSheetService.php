<?php

namespace App\Services;

use App\Models\Advance;
use App\Models\Aguinaldo;
use App\Models\CashPaymentSheet;
use App\Models\CashPaymentSheetItem;
use App\Models\Loan;
use App\Models\Payroll;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Arma y cierra las planillas de entrega de pagos en efectivo.
 *
 * Elegible = registro con método de pago Efectivo, en el estado previo a la entrega de su módulo y que no esté
 * ya en otra planilla pendiente. Al registrar la entrega cada módulo hace su propia transición (la misma que
 * hacía el botón individual): recibos y adelantos pasan a «entregado», préstamos a «desembolsado» y
 * aguinaldos a «pagado».
 */
class CashPaymentSheetService
{
    /** @var array<string, class-string<Model>> */
    private const MODELS = [
        'payroll' => Payroll::class,
        'advances' => Advance::class,
        'loan' => Loan::class,
        'aguinaldo' => Aguinaldo::class,
    ];

    /** Estado en que cada tipo espera la entrega. */
    private const AWAITING_STATUS = [
        'payroll' => 'approved',
        'advances' => 'approved',
        'loan' => 'approved',
        'aguinaldo' => 'pending',
    ];

    /** @return array<string, string> */
    public static function typeOptions(): array
    {
        return [
            'payroll' => 'Planilla de salarios',
            'advances' => 'Adelantos de salario',
            'loan' => 'Préstamos',
            'aguinaldo' => 'Aguinaldo',
        ];
    }

    public static function typeLabel(string $type): string
    {
        return self::typeOptions()[$type] ?? $type;
    }

    /**
     * Registros del tipo listos para entregarse en efectivo en la empresa (y, en planilla, el período dado).
     *
     * @return Builder<Model>
     */
    public function eligible(string $type, int $companyId, ?int $payrollPeriodId = null): Builder
    {
        $class = self::MODELS[$type] ?? throw new DomainException('Tipo de pago desconocido.');

        return $class::query()
            ->where('status', self::AWAITING_STATUS[$type])
            ->where('payment_method', 'cash')
            ->whereNull('disbursement_batch_id')
            ->whereHas('employee.branch', fn (Builder $q) => $q->where('company_id', $companyId))
            ->whereNotIn('id', $this->pendingIds($class))
            ->when($type === 'payroll' && $payrollPeriodId, fn (Builder $q) => $q->where('payroll_period_id', $payrollPeriodId));
    }

    /**
     * Crea una planilla pendiente con todo lo elegible del tipo, empresa y período.
     *
     * @throws DomainException Sin registros elegibles o planilla sin período en el tipo planilla.
     */
    public function create(string $type, int $companyId, ?int $payrollPeriodId, string $paymentDate, ?string $notes, int $userId): CashPaymentSheet
    {
        if ($type === 'payroll' && ! $payrollPeriodId) {
            throw new DomainException('Elegir el período de nómina de la planilla.');
        }

        $records = $this->eligible($type, $companyId, $payrollPeriodId)->get();

        if ($records->isEmpty()) {
            throw new DomainException('No hay pagos en efectivo pendientes de entrega para esa selección.');
        }

        return DB::transaction(function () use ($type, $companyId, $payrollPeriodId, $paymentDate, $notes, $userId, $records): CashPaymentSheet {
            $sheet = CashPaymentSheet::create([
                'type' => $type,
                'company_id' => $companyId,
                'payroll_period_id' => $type === 'payroll' ? $payrollPeriodId : null,
                'payment_date' => $paymentDate,
                'status' => CashPaymentSheet::STATUS_PENDING,
                'notes' => $notes,
                'created_by_id' => $userId,
            ]);

            foreach ($records as $record) {
                $sheet->items()->create([
                    'payable_type' => $record->getMorphClass(),
                    'payable_id' => $record->getKey(),
                    'employee_id' => $record->employee_id,
                    'concept' => $this->concept($type, $record),
                    'amount' => $this->amount($type, $record),
                ]);
            }

            return $sheet;
        });
    }

    /**
     * Registra la entrega con la planilla firmada. Los renglones indicados en `$notDeliveredIds` (quienes no
     * cobraron) quedan sin pagar y vuelven a estar disponibles; el resto pasa por la transición de su módulo.
     * Un registro que ya no está en el estado esperado (se canceló o se pagó por otra vía) se cuenta como omitido.
     *
     * @param  array<int>  $notDeliveredIds  Ids de `CashPaymentSheetItem` que no se entregaron.
     * @return array{delivered: int, not_delivered: int, skipped: int}
     *
     * @throws DomainException Si la planilla no está pendiente o falta la planilla firmada.
     */
    public function confirm(CashPaymentSheet $sheet, string $signedPath, array $notDeliveredIds, int $userId): array
    {
        if (! $sheet->isPending()) {
            throw new DomainException('Solo se puede registrar la entrega de planillas pendientes.');
        }

        if ($signedPath === '') {
            throw new DomainException('Adjuntar la planilla firmada como constancia.');
        }

        $delivered = 0;
        $notDelivered = 0;
        $skipped = 0;

        DB::transaction(function () use ($sheet, $signedPath, $notDeliveredIds, $userId, &$delivered, &$notDelivered, &$skipped): void {
            foreach ($sheet->items()->with('payable')->get() as $item) {
                if (in_array($item->id, $notDeliveredIds, true)) {
                    $item->update(['delivered' => false]);
                    $notDelivered++;

                    continue;
                }

                if (! $this->deliver($sheet->type, $item->payable, $userId)) {
                    $item->update(['delivered' => false]);
                    $skipped++;

                    continue;
                }

                $item->update(['delivered' => true]);
                $delivered++;
            }

            $sheet->update([
                'status' => CashPaymentSheet::STATUS_PAID,
                'signed_path' => $signedPath,
                'paid_by_id' => $userId,
                'paid_at' => now(),
            ]);
        });

        return ['delivered' => $delivered, 'not_delivered' => $notDelivered, 'skipped' => $skipped];
    }

    /** Cancela una planilla pendiente: sus registros quedan disponibles para otra. */
    public function cancel(CashPaymentSheet $sheet): void
    {
        if (! $sheet->isPending()) {
            throw new DomainException('Solo se pueden cancelar planillas pendientes.');
        }

        $sheet->update(['status' => CashPaymentSheet::STATUS_CANCELLED]);
    }

    /**
     * Aplica la transición de entrega del módulo. Devuelve false si el registro ya no corresponde.
     */
    private function deliver(string $type, ?Model $record, int $userId): bool
    {
        if ($record === null || $record->status !== self::AWAITING_STATUS[$type]) {
            return false;
        }

        return match ($type) {
            'payroll' => $record->markAsDisbursed($userId)['success'],
            'advances' => $record->markAsDisbursed(null, $userId)['success'],
            'loan' => $record->disburse($userId)['success'],
            'aguinaldo' => (function () use ($record): bool {
                $record->markAsPaid();

                return true;
            })(),
            default => false,
        };
    }

    /**
     * Ids de registros de la clase que ya están en una planilla pendiente.
     *
     * @param  class-string<Model>  $class
     * @return array<int, int>
     */
    private function pendingIds(string $class): array
    {
        return CashPaymentSheetItem::query()
            ->where('payable_type', (new $class)->getMorphClass())
            ->whereHas('sheet', fn (Builder $q) => $q->where('status', CashPaymentSheet::STATUS_PENDING))
            ->pluck('payable_id')
            ->all();
    }

    private function concept(string $type, Model $record): string
    {
        return match ($type) {
            'payroll' => 'Salario - '.($record->period?->name ?? 'período'),
            'advances' => 'Adelanto de salario',
            'loan' => 'Préstamo',
            'aguinaldo' => 'Aguinaldo '.($record->period?->year ?? ''),
            default => $type,
        };
    }

    private function amount(string $type, Model $record): float
    {
        return (float) match ($type) {
            'payroll' => $record->net_salary,
            'aguinaldo' => $record->aguinaldo_amount,
            default => $record->amount,
        };
    }
}
