<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Monto que un recibo pagó de una asignación de percepción con saldo. Se elimina con el recibo. */
class EmployeePerceptionApplication extends Model
{
    protected $fillable = ['employee_perception_id', 'payroll_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(EmployeePerception::class, 'employee_perception_id');
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    /** Borra lo que un recibo pagó, devuelve el saldo y reabre las asignaciones que se habían cerrado por saldo. */
    public static function releaseForPayroll(int $payrollId): void
    {
        $assignmentIds = static::query()->where('payroll_id', $payrollId)->pluck('employee_perception_id');
        static::query()->where('payroll_id', $payrollId)->delete();

        EmployeePerception::query()->whereIn('id', $assignmentIds)->whereNotNull('settled_at')->get()
            ->each->reopenIfBalance();
    }
}
