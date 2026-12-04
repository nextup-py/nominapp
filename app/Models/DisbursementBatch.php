<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Lote de acreditación bancaria masiva.
 *
 * Agrupa adelantos (`advances`), recibos de nómina (`payroll`), préstamos (`loan`)
 * o aguinaldos (`aguinaldo`) para generar un único archivo TXT en formato Itaú y
 * registrar el resultado del banco.
 *
 * Ciclo de vida:
 *   pending → confirmed (todos aceptados por el banco)
 *           → partially_confirmed (algunos rechazados)
 *           → cancelled (cancelado antes de enviar al banco)
 */
class DisbursementBatch extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    /** @var array<int, string> Campos auditados en el historial de cambios. */
    protected array $auditInclude = [
        'status',
        'confirmed_at',
        'confirmed_by_id',
        'bank_confirmation_path',
        'notes',
    ];

    protected $fillable = [
        'type',
        'company_id',
        'fecha_credito',
        'status',
        'file_path',
        'bank_confirmation_path',
        'notes',
        'created_by_id',
        'confirmed_by_id',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'fecha_credito' => 'date',
            'confirmed_at' => 'datetime',
        ];
    }

    /** Red de seguridad: un lote es el registro del archivo enviado al banco y nunca se elimina (solo se cancela). */
    protected static function booted(): void
    {
        static::deleting(function (DisbursementBatch $batch): void {
            throw new \DomainException('Un lote bancario no se elimina: si todavía está pendiente se cancela y queda como registro.');
        });
    }

    // =========================================================================
    // RELACIONES
    // =========================================================================

    /** Empresa a la que pertenece el lote. */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Adelantos incluidos en el lote. */
    public function advances(): HasMany
    {
        return $this->hasMany(Advance::class);
    }

    /** Recibos de nómina incluidos en el lote. */
    public function payrolls(): HasMany
    {
        return $this->hasMany(Payroll::class);
    }

    /** Préstamos incluidos en el lote. */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /** Aguinaldos incluidos en el lote. */
    public function aguinaldos(): HasMany
    {
        return $this->hasMany(Aguinaldo::class);
    }

    /** Rechazos del banco registrados al confirmar este lote. */
    public function rejections(): HasMany
    {
        return $this->hasMany(BankRejection::class);
    }

    /**
     * Deja constancia de un renglón rechazado por el banco para poder resolverlo después.
     *
     * @param  Model  $record  Adelanto, recibo, préstamo o aguinaldo rechazado.
     */
    private function recordRejection(Model $record, float|string $amount, ?string $reason): void
    {
        BankRejection::create([
            'disbursement_batch_id' => $this->id,
            'rejectable_type' => $record->getMorphClass(),
            'rejectable_id' => $record->getKey(),
            'employee_id' => $record->employee_id,
            'amount' => $amount,
            'reason' => $reason,
        ]);
    }

    /** Usuario que creó el lote. */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** Usuario que confirmó el resultado bancario. */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_id');
    }

    // =========================================================================
    // VERIFICADORES DE ESTADO
    // =========================================================================

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isConfirmed(): bool
    {
        return $this->status === 'confirmed';
    }

    public function isPartiallyConfirmed(): bool
    {
        return $this->status === 'partially_confirmed';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function isFinalized(): bool
    {
        return in_array($this->status, ['confirmed', 'partially_confirmed', 'cancelled']);
    }

    // =========================================================================
    // HELPERS ESTÁTICOS — ESTADOS
    // =========================================================================

    /**
     * @return array<string, string>
     */
    public static function getStatusOptions(): array
    {
        return [
            'pending' => 'Pendiente',
            'confirmed' => 'Confirmado',
            'partially_confirmed' => 'Parcialmente confirmado',
            'cancelled' => 'Cancelado',
        ];
    }

    public static function getStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pendiente',
            'confirmed' => 'Confirmado',
            'partially_confirmed' => 'Parcial',
            'cancelled' => 'Cancelado',
            default => 'Desconocido',
        };
    }

    public static function getStatusColor(string $status): string
    {
        return match ($status) {
            'pending' => 'warning',
            'confirmed' => 'success',
            'partially_confirmed' => 'info',
            'cancelled' => 'gray',
            default => 'gray',
        };
    }

    public static function getStatusIcon(string $status): string
    {
        return match ($status) {
            'pending' => 'heroicon-o-clock',
            'confirmed' => 'heroicon-o-check-circle',
            'partially_confirmed' => 'heroicon-o-exclamation-circle',
            'cancelled' => 'heroicon-o-minus-circle',
            default => 'heroicon-o-question-mark-circle',
        };
    }

    // =========================================================================
    // HELPERS ESTÁTICOS — TIPO
    // =========================================================================

    /**
     * @return array<string, string>
     */
    public static function getTypeOptions(): array
    {
        return [
            'advances' => 'Adelantos de salario',
            'payroll' => 'Planilla de salarios',
            'loan' => 'Préstamos',
            'aguinaldo' => 'Aguinaldo',
        ];
    }

    public static function getTypeLabel(string $type): string
    {
        return match ($type) {
            'advances' => 'Adelantos',
            'payroll' => 'Planilla',
            'loan' => 'Préstamos',
            'aguinaldo' => 'Aguinaldo',
            default => $type,
        };
    }

    public static function getTypeColor(string $type): string
    {
        return match ($type) {
            'advances' => 'success',
            'payroll' => 'info',
            'loan' => 'warning',
            'aguinaldo' => 'primary',
            default => 'gray',
        };
    }

    // =========================================================================
    // ACCIONES PRINCIPALES
    // =========================================================================

    /**
     * Cancela el lote. Solo posible si está en estado pending.
     *
     * Revierte todos los adelantos del lote a 'approved', limpiando
     * disbursement_batch_id para que puedan incluirse en otro lote.
     *
     * @return array{success: bool, message: string}
     */
    public function cancel(): array
    {
        if (! $this->isPending()) {
            return [
                'success' => false,
                'message' => 'Solo se pueden cancelar lotes en estado Pendiente.',
            ];
        }

        match ($this->type) {
            'payroll' => $this->payrolls()->update(['disbursement_batch_id' => null]),
            'loan' => $this->loans()->update(['disbursement_batch_id' => null]),
            'aguinaldo' => $this->aguinaldos()->update(['disbursement_batch_id' => null]),
            default => $this->advances()->update(['disbursement_batch_id' => null]),
        };

        $this->update(['status' => 'cancelled']);

        $entity = match ($this->type) {
            'payroll' => 'Los recibos volvieron a estar disponibles.',
            'loan' => 'Los préstamos volvieron al estado Aprobado.',
            'aguinaldo' => 'Los aguinaldos volvieron al estado Pendiente.',
            default => 'Los adelantos volvieron al estado Aprobado.',
        };

        return [
            'success' => true,
            'message' => "El lote fue cancelado. {$entity}",
        ];
    }

    /**
     * Confirma el resultado bancario del lote.
     *
     * Marca los adelantos aceptados como 'disbursed' con disbursed_at = fecha_credito.
     * Los adelantos rechazados vuelven a 'approved' con bank_rejection_reason.
     *
     * @param  string  $bankConfirmationPath  Ruta del comprobante bancario (obligatorio).
     * @param  array<int>  $rejectedAdvanceIds  IDs de los adelantos rechazados por el banco.
     * @param  array<int, string>  $rejectionReasons  Mapa id => bank_rejection_reason para los rechazados.
     * @return array{success: bool, message: string}
     */
    /**
     * Confirma el resultado bancario del lote.
     *
     * Para lotes de adelantos: marca los aceptados como 'disbursed'.
     * Para lotes de nómina: marca los aceptados como 'disbursed'.
     * Los rechazados (si los hay) vuelven a 'approved' con bank_rejection_reason.
     *
     * @param  array<int>  $rejectedIds  IDs de registros rechazados por el banco.
     * @param  array<int, string>  $rejectionReasons  Mapa id => bank_rejection_reason.
     * @return array{success: bool, message: string}
     */
    public function confirm(
        int $confirmedById,
        string $bankConfirmationPath,
        array $rejectedIds = [],
        array $rejectionReasons = [],
    ): array {
        if (! $this->isPending()) {
            return [
                'success' => false,
                'message' => 'Solo se pueden confirmar lotes en estado Pendiente.',
            ];
        }

        return match ($this->type) {
            'payroll' => $this->confirmPayrolls($confirmedById, $bankConfirmationPath, $rejectedIds, $rejectionReasons),
            'loan' => $this->confirmLoans($confirmedById, $bankConfirmationPath, $rejectedIds, $rejectionReasons),
            'aguinaldo' => $this->confirmAguinaldos($confirmedById, $bankConfirmationPath, $rejectedIds),
            default => $this->confirmAdvances($confirmedById, $bankConfirmationPath, $rejectedIds, $rejectionReasons),
        };
    }

    /** @param array<int> $rejectedIds @param array<int,string> $rejectionReasons */
    private function confirmAdvances(int $confirmedById, string $bankConfirmationPath, array $rejectedIds, array $rejectionReasons): array
    {
        $advances = $this->advances()->where('status', 'approved')->get();

        foreach ($advances as $advance) {
            if (in_array($advance->id, $rejectedIds)) {
                $advance->update([
                    'disbursement_batch_id' => null,
                    'bank_rejection_reason' => $rejectionReasons[$advance->id] ?? 'otro',
                ]);
                $this->recordRejection($advance, $advance->amount, $advance->bank_rejection_reason);
            } else {
                $advance->update([
                    'status' => 'disbursed',
                    'disbursed_at' => now(),
                    'disbursed_by_id' => $confirmedById,
                    'bank_rejection_reason' => null,
                ]);
            }
        }

        $allRejected = count($rejectedIds) === $advances->count();
        $someRejected = count($rejectedIds) > 0;
        $status = $allRejected ? 'cancelled' : ($someRejected ? 'partially_confirmed' : 'confirmed');
        $disbursedCount = $advances->count() - count($rejectedIds);

        $this->update([
            'status' => $status,
            'bank_confirmation_path' => $bankConfirmationPath,
            'confirmed_by_id' => $confirmedById,
            'confirmed_at' => now(),
        ]);

        return [
            'success' => true,
            'message' => "Se acreditaron {$disbursedCount} adelantos. ".count($rejectedIds).' rechazados por el banco.',
        ];
    }

    /** @param array<int> $rejectedIds @param array<int,string> $rejectionReasons */
    private function confirmPayrolls(int $confirmedById, string $bankConfirmationPath, array $rejectedIds, array $rejectionReasons): array
    {
        $payrolls = $this->payrolls()->where('status', 'approved')->get();

        foreach ($payrolls as $payroll) {
            if (in_array($payroll->id, $rejectedIds)) {
                $payroll->update([
                    'disbursement_batch_id' => null,
                    'bank_rejection_reason' => $rejectionReasons[$payroll->id] ?? 'otro',
                ]);
                $this->recordRejection($payroll, $payroll->net_salary, $payroll->bank_rejection_reason);
            } else {
                $payroll->update([
                    'status' => 'disbursed',
                    'disbursed_at' => now(),
                    'disbursed_by_id' => $confirmedById,
                    'bank_rejection_reason' => null,
                ]);
            }
        }

        $allRejected = count($rejectedIds) === $payrolls->count();
        $someRejected = count($rejectedIds) > 0;
        $status = $allRejected ? 'cancelled' : ($someRejected ? 'partially_confirmed' : 'confirmed');
        $disbursedCount = $payrolls->count() - count($rejectedIds);

        $this->update([
            'status' => $status,
            'bank_confirmation_path' => $bankConfirmationPath,
            'confirmed_by_id' => $confirmedById,
            'confirmed_at' => now(),
        ]);

        return [
            'success' => true,
            'message' => "Se acreditaron {$disbursedCount} recibos de nómina. ".count($rejectedIds).' rechazados por el banco.',
        ];
    }

    /** @param array<int> $rejectedIds @param array<int,string> $rejectionReasons */
    private function confirmLoans(int $confirmedById, string $bankConfirmationPath, array $rejectedIds, array $rejectionReasons): array
    {
        $loans = $this->loans()->where('status', 'approved')->get();

        foreach ($loans as $loan) {
            if (in_array($loan->id, $rejectedIds)) {
                $loan->update([
                    'disbursement_batch_id' => null,
                    'status' => 'approved',
                ]);
                $this->recordRejection($loan, $loan->amount, null);
            } else {
                $loan->disburse($confirmedById);
            }
        }

        $allRejected = count($rejectedIds) === $loans->count();
        $someRejected = count($rejectedIds) > 0;
        $status = $allRejected ? 'cancelled' : ($someRejected ? 'partially_confirmed' : 'confirmed');
        $disbursedCount = $loans->count() - count($rejectedIds);

        $this->update([
            'status' => $status,
            'bank_confirmation_path' => $bankConfirmationPath,
            'confirmed_by_id' => $confirmedById,
            'confirmed_at' => now(),
        ]);

        return [
            'success' => true,
            'message' => "Se desembolsaron {$disbursedCount} préstamos. ".count($rejectedIds).' rechazados por el banco.',
        ];
    }

    /** @param array<int> $rejectedIds */
    private function confirmAguinaldos(int $confirmedById, string $bankConfirmationPath, array $rejectedIds): array
    {
        $aguinaldos = $this->aguinaldos()->where('status', 'pending')->get();

        foreach ($aguinaldos as $aguinaldo) {
            if (in_array($aguinaldo->id, $rejectedIds)) {
                $aguinaldo->update(['disbursement_batch_id' => null]);
                $this->recordRejection($aguinaldo, $aguinaldo->aguinaldo_amount, null);
            } else {
                $aguinaldo->markAsPaid();
            }
        }

        $allRejected = count($rejectedIds) === $aguinaldos->count();
        $someRejected = count($rejectedIds) > 0;
        $status = $allRejected ? 'cancelled' : ($someRejected ? 'partially_confirmed' : 'confirmed');
        $disbursedCount = $aguinaldos->count() - count($rejectedIds);

        $this->update([
            'status' => $status,
            'bank_confirmation_path' => $bankConfirmationPath,
            'confirmed_by_id' => $confirmedById,
            'confirmed_at' => now(),
        ]);

        return [
            'success' => true,
            'message' => "Se acreditaron {$disbursedCount} aguinaldos. ".count($rejectedIds).' rechazados por el banco.',
        ];
    }

    /**
     * Renderiza los valores de un registro de auditoría como HTML legible para el RelationManager.
     *
     * @param  string  $column  'old_values' o 'new_values'
     * @param  mixed  $auditRecord  Instancia del audit
     */
    public function formatAuditFieldsForPresentation(string $column, mixed $auditRecord): HtmlString
    {
        $values = $auditRecord->{$column} ?? [];
        if (empty($values)) {
            return new HtmlString('<span class="text-gray-400 text-xs">—</span>');
        }

        $fieldLabels = [
            'status' => 'Estado',
            'confirmed_at' => 'Fecha de confirmación',
            'confirmed_by_id' => 'Confirmado por',
            'bank_confirmation_path' => 'Comprobante bancario',
            'notes' => 'Notas',
        ];

        $html = '<ul class="space-y-0.5 text-sm">';
        foreach ($values as $key => $value) {
            $label = $fieldLabels[$key] ?? Str::headline($key);
            $formatted = $this->formatAuditValue($key, $value);
            $html .= "<li><span class=\"text-gray-500\">{$label}:</span> <span class=\"font-medium\">{$formatted}</span></li>";
        }
        $html .= '</ul>';

        return new HtmlString($html);
    }

    /** Formatea un valor individual del audit a texto legible. */
    private function formatAuditValue(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($key) {
            'status' => static::getStatusLabel($value),
            'confirmed_by_id' => User::find($value)?->name ?? "ID {$value}",
            'confirmed_at' => Carbon::parse($value)->format('d/m/Y H:i'),
            'bank_confirmation_path' => basename((string) $value),
            'notes' => Str::limit((string) $value, 120),
            default => (string) $value,
        };
    }
}
