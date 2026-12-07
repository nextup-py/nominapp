<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Monto que un recibo descontó de una asignación con saldo. Se elimina con el recibo (FK en cascada). */
class EmployeeDeductionApplication extends Model
{
    protected $fillable = ['employee_deduction_id', 'payroll_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(EmployeeDeduction::class, 'employee_deduction_id');
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    /** Borra lo que un recibo descontó, devuelve el saldo y reabre las asignaciones que se habían cerrado por saldo. */
    public static function releaseForPayroll(int $payrollId): void
    {
        $assignmentIds = static::query()->where('payroll_id', $payrollId)->pluck('employee_deduction_id');
        static::query()->where('payroll_id', $payrollId)->delete();

        EmployeeDeduction::query()->whereIn('id', $assignmentIds)->whereNotNull('settled_at')->get()
            ->each->reopenIfBalance();
    }
}
