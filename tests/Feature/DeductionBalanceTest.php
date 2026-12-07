<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\EmployeeDeductionApplication;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Services\DeductionCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Empleado con una deducción fija de 100.000 y un monto total a descontar. */
function balanceCase(?float $total = 250000): array
{
    static $n = 9400000;
    $n++;
    $company = Company::create(['name' => "Empresa Saldo {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "Suc {$n}", 'company_id' => $company->id]);
    $employee = Employee::create(['first_name' => 'Sal', 'last_name' => "Do{$n}", 'ci' => (string) $n, 'branch_id' => $branch->id, 'status' => 'active']);
    $deduction = Deduction::create(['name' => "Cooperativa {$n}", 'code' => "BS{$n}", 'type' => 'voluntary', 'calculation' => 'fixed', 'amount' => 100000, 'is_active' => true]);
    $assignment = EmployeeDeduction::create(['employee_id' => $employee->id, 'deduction_id' => $deduction->id, 'start_date' => '2026-01-01', 'total_amount' => $total]);
    $period = PayrollPeriod::create(['name' => 'P', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'frequency' => 'monthly', 'status' => 'draft', 'company_id' => $company->id]);

    return compact('employee', 'assignment', 'period');
}

/** Recibo con el descuento ya registrado contra la asignación. */
function balancePayroll(array $case, float $amount, string $name = 'Recibo'): Payroll
{
    $period = PayrollPeriod::create(['name' => $name, 'start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'frequency' => 'monthly', 'status' => 'draft', 'company_id' => $case['period']->company_id]);
    $payroll = Payroll::create(['employee_id' => $case['employee']->id, 'payroll_period_id' => $period->id, 'base_salary' => 0, 'gross_salary' => 0, 'total_deductions' => 0, 'total_perceptions' => 0, 'net_salary' => 0, 'status' => 'draft']);
    EmployeeDeductionApplication::create(['employee_deduction_id' => $case['assignment']->id, 'payroll_id' => $payroll->id, 'amount' => $amount]);

    return $payroll;
}

it('calcula el saldo de una asignación a partir de lo descontado en recibos', function () {
    $case = balanceCase(250000);
    expect($case['assignment']->balance())->toBe(250000.0);

    balancePayroll($case, 100000);

    $fresh = $case['assignment']->fresh();
    expect($fresh->balance())->toBe(150000.0)->and($fresh->isSettled())->toBeFalse();
});

it('una asignación sin monto total no lleva saldo', function () {
    $case = balanceCase(null);

    expect($case['assignment']->tracksBalance())->toBeFalse()
        ->and($case['assignment']->balance())->toBeNull()
        ->and($case['assignment']->isSettled())->toBeFalse();
});

it('el calculador descuenta la cuota y registra lo aplicado', function () {
    $case = balanceCase(250000);

    $result = app(DeductionCalculator::class)->calculate($case['employee'], $case['period']);

    expect($result['total'])->toBe(100000.0)
        ->and($result['applications'])->toBe([['employee_deduction_id' => $case['assignment']->id, 'amount' => 100000.0]]);
});

it('la última cuota se recorta al saldo que falta', function () {
    $case = balanceCase(250000);
    balancePayroll($case, 200000);

    $result = app(DeductionCalculator::class)->calculate($case['employee'], $case['period']);

    expect($result['total'])->toBe(50000.0)->and($result['applications'][0]['amount'])->toBe(50000.0);
});

it('una asignación saldada ya no descuenta ni deja renglón', function () {
    $case = balanceCase(250000);
    balancePayroll($case, 250000);

    $result = app(DeductionCalculator::class)->calculate($case['employee'], $case['period']);

    expect($result['total'])->toBe(0.0)->and($result['items'])->toBe([])->and($result['applications'])->toBe([]);
});

it('una asignación sin saldo sigue descontando igual y no registra aplicaciones', function () {
    $case = balanceCase(null);

    $result = app(DeductionCalculator::class)->calculate($case['employee'], $case['period']);

    expect($result['total'])->toBe(100000.0)->and($result['applications'])->toBe([]);
});

it('borrar el recibo devuelve el saldo', function () {
    $case = balanceCase(250000);
    $payroll = balancePayroll($case, 100000);
    expect($case['assignment']->fresh()->balance())->toBe(150000.0);

    $payroll->delete();

    expect($case['assignment']->fresh()->balance())->toBe(250000.0)
        ->and(EmployeeDeductionApplication::count())->toBe(0);
});
