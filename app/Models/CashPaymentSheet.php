<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;

/**
 * Planilla de entrega de pagos en efectivo: lista firmable de lo que se paga en mano (salarios, adelantos,
 * préstamos o aguinaldos) y, al registrar la entrega, la constancia firmada adjunta.
 *
 * Ciclo de vida: `pending` → `paid` (entrega registrada con la planilla firmada) o `cancelled`.
 * Como los lotes bancarios, una planilla no se elimina: queda como registro.
 */
class CashPaymentSheet extends Model implements \OwenIt\Auditing\Contracts\Auditable
{
    use Auditable;

    /** @var array<int, string> Campos que quedan en el historial de auditoría (incluye el borrado). */
    protected array $auditInclude = [
        'type',
        'company_id',
        'payroll_period_id',
        'payment_date',
        'status',
        'signed_path',
        'notes',
        'paid_by_id',
        'paid_at',
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    protected $fillable = [
        'type',
        'company_id',
        'payroll_period_id',
        'payment_date',
        'status',
        'signed_path',
        'notes',
        'created_by_id',
        'paid_by_id',
        'paid_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    /** Red de seguridad: la planilla es el registro de una entrega y nunca se elimina (solo se cancela). */
    protected static function booted(): void
    {
        static::deleting(function (CashPaymentSheet $sheet): void {
            throw new \DomainException('Una planilla de entrega no se elimina: si está pendiente se cancela y queda como registro.');
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CashPaymentSheetItem::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** Suma de los montos de la planilla. */
    public function total(): float
    {
        return (float) $this->items->sum('amount');
    }

    /** @return array<string, string> */
    public static function getStatusLabels(): array
    {
        return [
            self::STATUS_PENDING => 'Pendiente de entrega',
            self::STATUS_PAID => 'Entregada',
            self::STATUS_CANCELLED => 'Cancelada',
        ];
    }

    /** @return array<string, string> */
    public static function getStatusColors(): array
    {
        return [
            self::STATUS_PENDING => 'warning',
            self::STATUS_PAID => 'success',
            self::STATUS_CANCELLED => 'gray',
        ];
    }
}
