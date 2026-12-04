<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Renglón de una planilla de entrega en efectivo: un recibo, adelanto, préstamo o aguinaldo con su monto y
 * concepto (copiados al armar la planilla). `delivered` queda en null hasta registrar la entrega; `false` es
 * quien no cobró y vuelve a quedar disponible para otra planilla.
 */
class CashPaymentSheetItem extends Model
{
    /** @var array<int, string> */
    protected $fillable = [
        'cash_payment_sheet_id',
        'payable_type',
        'payable_id',
        'employee_id',
        'concept',
        'amount',
        'delivered',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'delivered' => 'boolean',
        ];
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(CashPaymentSheet::class, 'cash_payment_sheet_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Recibo de nómina, adelanto, préstamo o aguinaldo pagado en efectivo. */
    public function payable(): MorphTo
    {
        return $this->morphTo();
    }
}
