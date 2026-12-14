<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Deduction;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\MerchandiseWithdrawal;
use App\Models\MerchandiseWithdrawalInstallment;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Services\MerchandiseInstallmentCalculator;
use App\Services\PayrollPreflightService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Cuotas vencidas de períodos anteriores: mercadería se cobra con la misma regla que préstamos y, al borrar un recibo,
 * las cuotas de los dos módulos vuelven a pendientes por payroll_id (también las vencidas) con su saldo y estado.
 */

/**
 * Empresa con un empleado mensual de contrato activo y su período de marzo 2026.
 *
 * @return array{employee: Employee, period: PayrollPeriod}
 */
function overdueContext(): array
{
    static $n = 7300000;
    $n++;

    $company = Company::create(['name' => "EmpOv {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucOv {$n}", 'company_id' => $company->id]);
    $department = Department::create(['name' => "DepOv {$n}", 'company_id' => $company->id]);
    $position = Position::create(['name' => "PosOv {$n}", 'department_id' => $department->id]);

    $employee = Employee::create([
        'first_name' => 'Cuota', 'last_name' => 'Vencida', 'ci' => (string) $n,
        'email' => "ov{$n}@test.com", 'branch_id' => $branch->id, 'status' => 'active',
    ]);

    Contract::create([
        'employee_id' => $employee->id, 'type' => 'indefinido', 'start_date' => Carbon::now()->subYear(),
        'salary_type' => 'mensual', 'salary' => 5_000_000, 'payroll_type' => 'monthly',
        'position_id' => $position->id, 'department_id' => $department->id, 'status' => 'active',
    ]);

    $period = PayrollPeriod::create([
        'name' => 'Marzo 2026', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31',
        'frequency' => 'monthly', 'status' => 'draft', 'company_id' => $company->id,
    ]);

    Deduction::firstOrCreate(['code' => 'MER001'], [
        'name' => 'Mercadería', 'type' => 'loan', 'calculation' => 'fixed',
        'is_mandatory' => false, 'is_active' => true, 'affects_irp' => false,
    ]);

    return ['employee' => $employee->fresh(), 'period' => $period];
}

/**
 * Retiro aprobado con una cuota de 100.000 por cada vencimiento indicado.
 *
 * @param  list<string>  $dueDates
 */
function overdueWithdrawal(Employee $employee, array $dueDates): MerchandiseWithdrawal
{
    $total = 100_000 * count($dueDates);

    $withdrawal = MerchandiseWithdrawal::create([
        'employee_id' => $employee->id, 'total_amount' => $total, 'installments_count' => count($dueDates),
        'installment_amount' => 100_000, 'outstanding_balance' => $total, 'status' => 'approved',
    ]);

    foreach ($dueDates as $i => $date) {
        MerchandiseWithdrawalInstallment::create([
            'merchandise_withdrawal_id' => $withdrawal->id, 'installment_number' => $i + 1,
            'amount' => 100_000, 'due_date' => $date, 'status' => 'pending',
        ]);
    }

    return $withdrawal;
}

/**
 * Recibo en borrador del empleado en el período (lo único que se puede borrar).
 */
function overduePayroll(Employee $employee, PayrollPeriod $period): Payroll
{
    return Payroll::create([
        'employee_id' => $employee->id, 'payroll_period_id' => $period->id,
        'base_salary' => 5_000_000, 'total_perceptions' => 0, 'ips_perceptions' => 0, 'gross_salary' => 5_000_000,
        'total_deductions' => 0, 'net_salary' => 5_000_000, 'status' => 'draft',
    ]);
}

it('cobra las cuotas de mercadería vencidas de períodos anteriores en el primer día del período', function () {
    ['employee' => $employee, 'period' => $period] = overdueContext();
    overdueWithdrawal($employee, ['2026-01-10', '2026-02-10', '2026-03-10', '2026-04-10']);

    $result = app(MerchandiseInstallmentCalculator::class)->calculate($employee, $period);

    expect($result['installments'])->toHaveCount(3);

    $deductions = EmployeeDeduction::orderBy('start_date')->get();
    expect($deductions)->toHaveCount(2)
        ->and($deductions[0]->start_date->toDateString())->toBe('2026-03-01')
        ->and((float) $deductions[0]->custom_amount)->toBe(200_000.0)
        ->and($deductions[0]->notes)->toBe('Mercadería - 2 cuotas (2 vencida(s) de períodos anteriores)')
        ->and($deductions[1]->start_date->toDateString())->toBe('2026-03-10')
        ->and($deductions[1]->notes)->toBe('Mercadería - Cuota 3/4');
});

it('avisa en la verificación previa de las cuotas de mercadería vencidas', function () {
    ['employee' => $employee, 'period' => $period] = overdueContext();
    overdueWithdrawal($employee, ['2026-01-10', '2026-03-10']);

    $checks = collect(app(PayrollPreflightService::class)->check($period))->pluck('count', 'key');

    expect($checks['overdue_merchandise_installments'])->toBe(1);
});

it('al borrar el recibo devuelve las cuotas de mercadería, también las vencidas, con saldo y estado', function () {
    ['employee' => $employee, 'period' => $period] = overdueContext();
    $withdrawal = overdueWithdrawal($employee, ['2026-01-10', '2026-03-10']);
    $payroll = overduePayroll($employee, $period);

    $calculator = app(MerchandiseInstallmentCalculator::class);
    $ids = $calculator->calculate($employee, $period)['installments']->pluck('id')->all();
    $calculator->markInstallmentsAsPaid($ids, $payroll->id);

    expect($withdrawal->fresh()->status)->toBe('paid');

    $payroll->delete();

    $withdrawal->refresh();
    expect($withdrawal->status)->toBe('approved')
        ->and((float) $withdrawal->outstanding_balance)->toBe(200_000.0)
        ->and($withdrawal->installments()->where('status', 'pending')->count())->toBe(2)
        ->and($withdrawal->installments()->whereNotNull('payroll_id')->count())->toBe(0)
        ->and(EmployeeDeduction::count())->toBe(0);
});

it('al borrar el recibo devuelve las cuotas de un préstamo entregado, también las vencidas, con saldo y estado', function () {
    ['employee' => $employee, 'period' => $period] = overdueContext();
    $payroll = overduePayroll($employee, $period);

    $loan = Loan::create([
        'employee_id' => $employee->id, 'amount' => 1_000_000, 'installments_count' => 2,
        'installment_amount' => 500_000, 'status' => 'paid', 'outstanding_balance' => 0,
        'granted_at' => Carbon::parse('2025-12-01'),
    ]);
    $loan->installments()->delete();
    foreach ([1 => '2026-01-15', 2 => '2026-03-15'] as $number => $date) {
        LoanInstallment::create([
            'loan_id' => $loan->id, 'installment_number' => $number, 'amount' => 500_000,
            'capital_amount' => 500_000, 'interest_amount' => 0, 'due_date' => $date,
            'status' => 'paid', 'paid_at' => now(), 'payroll_id' => $payroll->id,
        ]);
    }

    $payroll->delete();

    $loan->refresh();
    expect($loan->status)->toBe('disbursed')
        ->and((float) $loan->outstanding_balance)->toBe(1_000_000.0)
        ->and($loan->installments()->where('status', 'pending')->count())->toBe(2);
});

it('al borrar un recibo no toca cuotas descontadas por otro recibo', function () {
    ['employee' => $employee, 'period' => $period] = overdueContext();
    $withdrawal = overdueWithdrawal($employee, ['2026-03-10']);
    $other = PayrollPeriod::create([
        'name' => 'Abril 2026', 'start_date' => '2026-04-01', 'end_date' => '2026-04-30',
        'frequency' => 'monthly', 'status' => 'draft', 'company_id' => $period->company_id,
    ]);
    $otherPayroll = overduePayroll($employee, $other);
    $withdrawal->installments()->update(['status' => 'paid', 'paid_at' => now(), 'payroll_id' => $otherPayroll->id]);

    overduePayroll($employee, $period)->delete();

    expect($withdrawal->installments()->first()->status)->toBe('paid');
});
