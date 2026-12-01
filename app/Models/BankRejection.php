<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Renglón rechazado por el banco al confirmar un lote de acreditación.
 *
 * El registro rechazado vuelve a su estado previo sin lote (así puede reintentarse), pero sin esta tabla
 * nadie sabría a quién falta pagar ni por qué. Se resuelve con `BankRejectionService`: reintento en un
 * lote nuevo, pago en efectivo u otra salida (`other`: el registro ya siguió su camino por su cuenta).
 */
class BankRejection extends Model
{
    public const RESOLUTION_RETRIED = 'retried';

    public const RESOLUTION_CASH = 'cash';

    public const RESOLUTION_OTHER = 'other';

    /** @var array<int, string> */
    protected $fillable = [
        'disbursement_batch_id',
        'rejectable_type',
        'rejectable_id',
        'employee_id',
        'amount',
        'reason',
        'resolution',
        'resolved_at',
        'resolved_by_id',
        'retry_batch_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'resolved_at' => 'datetime',
        ];
    }

    /** Lote en el que el banco rechazó el pago. */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(DisbursementBatch::class, 'disbursement_batch_id');
    }

    /** Lote nuevo en el que se reintentó el pago. */
    public function retryBatch(): BelongsTo
    {
        return $this->belongsTo(DisbursementBatch::class, 'retry_batch_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_id');
    }

    /** Adelanto, recibo, préstamo o aguinaldo rechazado. */
    public function rejectable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Rechazos todavía sin resolver.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('bank_rejections.resolved_at');
    }

    public function isPending(): bool
    {
        return $this->resolved_at === null;
    }

    /** Tipo de lote de origen (`advances`, `payroll`, `loan`, `aguinaldo`). */
    public function type(): string
    {
        return $this->batch?->type ?? 'advances';
    }

    /**
     * Motivo legible. Préstamos y aguinaldos no guardan motivo: figuran como «Sin motivo informado».
     */
    public function reasonLabel(): string
    {
        if ($this->reason === null || $this->reason === '') {
            return 'Sin motivo informado';
        }

        return Advance::getBankRejectionReasonLabel($this->reason);
    }

    /**
     * Si la cuenta bancaria principal del empleado fue editada o creada después del rechazo. Reintentar sin
     * ese cambio suele repetir el rechazo.
     */
    public function accountChangedSinceRejection(): bool
    {
        $employee = $this->employee;

        $account = $employee?->relationLoaded('bankAccounts')
            ? $employee->bankAccounts->first(fn (EmployeeBankAccount $a) => $a->is_primary && $a->status === 'active')
            : $employee?->primaryBankAccount();

        return $account !== null && $account->updated_at->gt($this->created_at);
    }

    /** @return array<string, string> */
    public static function getResolutionLabels(): array
    {
        return [
            self::RESOLUTION_RETRIED => 'Reintentado en otro lote',
            self::RESOLUTION_CASH => 'Pasado a efectivo',
            self::RESOLUTION_OTHER => 'Resuelto por otra vía',
        ];
    }
}
