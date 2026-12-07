<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Deduction;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\EmployeePerception;
use App\Models\PayrollPeriod;
use App\Models\Perception;
use App\Models\Position;
use App\Services\DeductionCalculator;
use App\Services\PerceptionCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['min_salary_monthly' => 2_550_328, 'ips_deduction_code' => 'IPS001', 'ips_employee_rate' => 9] as $name => $value) {
        DB::table('settings')->updateOrInsert(['group' => 'payroll', 'name' => $name], ['payload' => json_encode($value)]);
    }
});

/** Empleado mensual con contrato activo y el período de marzo de 2026 (31 días). */
function prorateCase(): array
{
    static $n = 8300000;
    $n++;

    $company = Company::create(['name' => "EmpPR {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucPR {$n}", 'company_id' => $company->id]);
    $department = Department::create(['name' => "DepPR {$n}", 'company_id' => $company->id]);
    $position = Position::create(['name' => "PosPR {$n}", 'department_id' => $department->id]);
    $employee = Employee::create([
        'first_name' => 'Pro', 'last_name' => 'Rrateo', 'ci' => (string) $n, 'email' => "pr{$n}@test.com",
        'branch_id' => $branch->id, 'status' => 'active',
    ]);
    Contract::create([
        'employee_id' => $employee->id, 'type' => 'indefinido', 'start_date' => Carbon::now()->subYear(),
        'salary_type' => 'mensual', 'salary' => 3_000_000, 'payroll_type' => 'monthly',
        'position_id' => $position->id, 'department_id' => $department->id, 'status' => 'active',
    ]);
    $period = PayrollPeriod::create([
        'name' => "Marzo {$n}", 'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'frequency' => 'monthly', 'status' => 'draft',
    ]);

    return [$employee->fresh(), $period];
}

function prorateBonus(): Perception
{
    return Perception::create(['name' => 'Bono prorrateo', 'code' => 'PRB'.random_int(100, 999999), 'calculation' => 'fixed', 'amount' => 1, 'affects_ips' => true, 'is_active' => true]);
}

function prorateDiscount(): Deduction
{
    return Deduction::create(['name' => 'Descuento prorrateo', 'code' => 'PRD'.random_int(100, 999999), 'type' => 'voluntary', 'calculation' => 'fixed', 'amount' => 1, 'is_active' => true]);
}

it('una percepción ajustada a mitad de período paga cada monto por los días que rigió', function () {
    [$employee, $period] = prorateCase();
    $bonus = prorateBonus();
    EmployeePerception::create(['employee_id' => $employee->id, 'perception_id' => $bonus->id, 'start_date' => '2026-01-01', 'end_date' => '2026-03-09', 'custom_amount' => 310_000]);
    EmployeePerception::create(['employee_id' => $employee->id, 'perception_id' => $bonus->id, 'start_date' => '2026-03-10', 'custom_amount' => 620_000]);

    $result = app(PerceptionCalculator::class)->calculate($employee, $period);

    // 310.000 × 9/31 + 620.000 × 22/31 = 90.000 + 440.000
    expect($result['items'])->toHaveCount(1)
        ->and($result['items'][0]['description'])->toBe('Bono prorrateo')
        ->and($result['items'][0]['amount'])->toBe(530_000)
        ->and($result['total'])->toBe(530_000)
        ->and($result['ips_total'])->toBe(530_000);
});

it('una deducción ajustada a mitad de período descuenta cada monto por los días que rigió', function () {
    [$employee, $period] = prorateCase();
    $discount = prorateDiscount();
    EmployeeDeduction::create(['employee_id' => $employee->id, 'deduction_id' => $discount->id, 'start_date' => '2026-01-01', 'end_date' => '2026-03-09', 'custom_amount' => 310_000]);
    EmployeeDeduction::create(['employee_id' => $employee->id, 'deduction_id' => $discount->id, 'start_date' => '2026-03-10', 'custom_amount' => 620_000]);

    $result = app(DeductionCalculator::class)->calculate($employee, $period);

    expect($result['items'])->toHaveCount(1)
        ->and($result['items'][0]['description'])->toBe('Descuento prorrateo')
        ->and($result['items'][0]['amount'])->toBe(530_000.0)
        ->and($result['total'])->toBe(530_000.0);
});

it('una sola asignación que empieza a mitad de período se cobra completa como siempre', function () {
    [$employee, $period] = prorateCase();
    $bonus = prorateBonus();
    EmployeePerception::create(['employee_id' => $employee->id, 'perception_id' => $bonus->id, 'start_date' => '2026-03-20', 'custom_amount' => 300_000]);

    expect(app(PerceptionCalculator::class)->calculate($employee, $period)['total'])->toBe(300_000);
});

it('dos asignaciones que coinciden en el tiempo se cobran completas cada una', function () {
    [$employee, $period] = prorateCase();
    $discount = prorateDiscount();
    EmployeeDeduction::create(['employee_id' => $employee->id, 'deduction_id' => $discount->id, 'start_date' => '2026-01-01', 'custom_amount' => 100_000]);
    EmployeeDeduction::create(['employee_id' => $employee->id, 'deduction_id' => $discount->id, 'start_date' => '2026-02-01', 'custom_amount' => 50_000]);

    $result = app(DeductionCalculator::class)->calculate($employee, $period);

    expect($result['items'])->toHaveCount(2)->and($result['total'])->toBe(150_000.0);
});

it('las asignaciones con saldo no se prorratean', function () {
    [$employee, $period] = prorateCase();
    $discount = prorateDiscount();
    EmployeeDeduction::create(['employee_id' => $employee->id, 'deduction_id' => $discount->id, 'start_date' => '2026-01-01', 'end_date' => '2026-03-09', 'custom_amount' => 100_000, 'total_amount' => 1_000_000]);
    EmployeeDeduction::create(['employee_id' => $employee->id, 'deduction_id' => $discount->id, 'start_date' => '2026-03-10', 'custom_amount' => 200_000, 'total_amount' => 1_000_000]);

    expect(app(DeductionCalculator::class)->calculate($employee, $period)['total'])->toBe(300_000.0);
});

it('los eventos de un solo día del mismo concepto no se prorratean', function () {
    [$employee, $period] = prorateCase();
    $discount = prorateDiscount();
    EmployeeDeduction::create(['employee_id' => $employee->id, 'deduction_id' => $discount->id, 'start_date' => '2026-03-03', 'end_date' => '2026-03-03', 'custom_amount' => 100_000]);
    EmployeeDeduction::create(['employee_id' => $employee->id, 'deduction_id' => $discount->id, 'start_date' => '2026-03-04', 'end_date' => '2026-03-04', 'custom_amount' => 100_000]);

    $result = app(DeductionCalculator::class)->calculate($employee, $period);

    expect($result['items'])->toHaveCount(2)->and($result['total'])->toBe(200_000.0);
});
