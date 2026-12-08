<?php

use App\Models\Advance;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\MerchandiseWithdrawal;
use App\Models\MerchandiseWithdrawalInstallment;
use App\Models\PayrollPeriod;
use App\Services\AdvanceCalculator;
use App\Services\LoanInstallmentCalculator;
use App\Services\MerchandiseInstallmentCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Cuotas y adelantos del mismo día: `employee_deductions` es única por (empleado, deducción, fecha de inicio),
 * así que cada calculador debe consolidarlos en una sola deducción por día (caso real: 9 retiros con una cuota
 * el mismo vencimiento hacían fallar el recibo del empleado).
 */
function sameDayEmployee(): Employee
{
    static $n = 7100000;
    $n++;

    $company = Company::create(['name' => "EmpSD {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucSD {$n}", 'company_id' => $company->id]);

    return Employee::create([
        'first_name' => 'Mismo',
        'last_name' => 'Dia',
        'ci' => (string) $n,
        'email' => "sd{$n}@test.com",
        'branch_id' => $branch->id,
        'status' => 'active',
    ]);
}

function sameDayPeriod(): PayrollPeriod
{
    return PayrollPeriod::create([
        'name' => 'Noviembre 2026',
        'start_date' => '2026-11-01',
        'end_date' => '2026-11-30',
        'frequency' => 'monthly',
        'status' => 'draft',
    ]);
}

function sameDayDeduction(string $code): Deduction
{
    return Deduction::firstOrCreate(['code' => $code], [
        'name' => $code,
        'type' => 'loan',
        'calculation' => 'fixed',
        'is_mandatory' => false,
        'is_active' => true,
        'affects_irp' => false,
    ]);
}

function sameDayWithdrawal(Employee $employee, string $dueDate, int $amount): MerchandiseWithdrawalInstallment
{
    $withdrawal = MerchandiseWithdrawal::create([
        'employee_id' => $employee->id,
        'total_amount' => $amount,
        'installments_count' => 1,
        'installment_amount' => $amount,
        'outstanding_balance' => $amount,
        'status' => 'approved',
    ]);

    return MerchandiseWithdrawalInstallment::create([
        'merchandise_withdrawal_id' => $withdrawal->id,
        'installment_number' => 1,
        'amount' => $amount,
        'due_date' => $dueDate,
        'status' => 'pending',
    ]);
}

it('consolida en una sola deducción las cuotas de mercadería con el mismo vencimiento', function () {
    $mer = sameDayDeduction('MER001');
    $employee = sameDayEmployee();
    $a = sameDayWithdrawal($employee, '2026-11-06', 214_100);
    $b = sameDayWithdrawal($employee, '2026-11-06', 18_000);
    $c = sameDayWithdrawal($employee, '2026-11-06', 164_000);
    $other = sameDayWithdrawal($employee, '2026-11-25', 28_000);

    $result = app(MerchandiseInstallmentCalculator::class)->calculate($employee, sameDayPeriod());

    expect($result['installments'])->toHaveCount(4);

    $deductions = EmployeeDeduction::where('deduction_id', $mer->id)->orderBy('start_date')->get();
    expect($deductions)->toHaveCount(2)
        ->and((float) $deductions[0]->custom_amount)->toBe(396_100.0)
        ->and($deductions[0]->start_date->toDateString())->toBe('2026-11-06')
        ->and($deductions[0]->notes)->toBe('Mercadería - 3 cuotas')
        ->and((float) $deductions[1]->custom_amount)->toBe(28_000.0)
        ->and($deductions[1]->notes)->toBe('Mercadería - Cuota 1/1');

    expect($a->fresh()->employee_deduction_id)->toBe($deductions[0]->id)
        ->and($b->fresh()->employee_deduction_id)->toBe($deductions[0]->id)
        ->and($c->fresh()->employee_deduction_id)->toBe($deductions[0]->id)
        ->and($other->fresh()->employee_deduction_id)->toBe($deductions[1]->id);
});

it('recalcular el mismo día no duplica ni cambia el monto de la deducción consolidada', function () {
    $mer = sameDayDeduction('MER001');
    $employee = sameDayEmployee();
    sameDayWithdrawal($employee, '2026-11-06', 100_000);
    sameDayWithdrawal($employee, '2026-11-06', 50_000);
    $period = sameDayPeriod();

    $calculator = app(MerchandiseInstallmentCalculator::class);
    $calculator->calculate($employee, $period);
    $calculator->calculate($employee, $period);

    $deductions = EmployeeDeduction::where('deduction_id', $mer->id)->get();
    expect($deductions)->toHaveCount(1)
        ->and((float) $deductions->first()->custom_amount)->toBe(150_000.0);
});

it('toma una deducción suelta del mismo día en vez de chocar con la restricción única', function () {
    $mer = sameDayDeduction('MER001');
    $employee = sameDayEmployee();
    $stale = EmployeeDeduction::create([
        'employee_id' => $employee->id,
        'deduction_id' => $mer->id,
        'start_date' => '2026-11-06',
        'end_date' => '2026-11-06',
        'custom_amount' => 1,
    ]);
    $installment = sameDayWithdrawal($employee, '2026-11-06', 75_000);

    app(MerchandiseInstallmentCalculator::class)->calculate($employee, sameDayPeriod());

    expect(EmployeeDeduction::where('deduction_id', $mer->id)->count())->toBe(1)
        ->and((float) $stale->fresh()->custom_amount)->toBe(75_000.0)
        ->and($installment->fresh()->employee_deduction_id)->toBe($stale->id);
});

it('consolida en una sola deducción las cuotas de préstamos con el mismo vencimiento', function () {
    $pre = sameDayDeduction('PRE001');
    $employee = sameDayEmployee();

    foreach ([300_000, 200_000] as $amount) {
        $loan = Loan::create([
            'employee_id' => $employee->id,
            'amount' => $amount,
            'installments_count' => 1,
            'installment_amount' => $amount,
            'status' => 'disbursed',
            'granted_at' => '2026-10-01',
        ]);
        LoanInstallment::create([
            'loan_id' => $loan->id,
            'installment_number' => 1,
            'amount' => $amount,
            'capital_amount' => $amount,
            'interest_amount' => 0,
            'due_date' => '2026-11-10',
            'status' => 'pending',
        ]);
    }

    $result = app(LoanInstallmentCalculator::class)->calculate($employee, sameDayPeriod());

    $deductions = EmployeeDeduction::where('deduction_id', $pre->id)->get();
    expect($result['installments'])->toHaveCount(2)
        ->and($deductions)->toHaveCount(1)
        ->and((float) $deductions->first()->custom_amount)->toBe(500_000.0)
        ->and($deductions->first()->notes)->toBe('Préstamo - 2 cuotas');
});

it('consolida en una sola deducción los adelantos aprobados el mismo día', function () {
    $ade = sameDayDeduction('ADE001');
    $employee = sameDayEmployee();

    foreach ([400_000, 100_000] as $amount) {
        Advance::create([
            'employee_id' => $employee->id,
            'amount' => $amount,
            'status' => 'disbursed',
            'approved_at' => '2026-11-12 09:00:00',
        ]);
    }

    $result = app(AdvanceCalculator::class)->calculate($employee, sameDayPeriod());

    $deductions = EmployeeDeduction::where('deduction_id', $ade->id)->get();
    expect($result['advances'])->toHaveCount(2)
        ->and($deductions)->toHaveCount(1)
        ->and((float) $deductions->first()->custom_amount)->toBe(500_000.0)
        ->and($deductions->first()->notes)->toBe('Adelanto de Salario - 2 adelantos');
});
