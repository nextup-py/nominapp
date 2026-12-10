<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Department;
use App\Models\DisbursementBatch;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\User;
use App\Services\PayrollPreflightService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Crea una empresa con un empleado mensual de contrato activo y su período de marzo 2026.
 *
 * @return array{employee: Employee, period: PayrollPeriod}
 */
function loanRulesContext(int $salary = 2_550_000): array
{
    static $n = 9100000;
    $n++;

    $company = Company::create(['name' => "EmpR {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucR {$n}", 'company_id' => $company->id]);
    $department = Department::create(['name' => "DepR {$n}", 'company_id' => $company->id]);
    $position = Position::create(['name' => "PosR {$n}", 'department_id' => $department->id]);

    $employee = Employee::create([
        'first_name' => 'Test', 'last_name' => 'Rules', 'ci' => (string) $n,
        'email' => "rules{$n}@test.com", 'branch_id' => $branch->id, 'status' => 'active',
    ]);

    Contract::create([
        'employee_id' => $employee->id, 'type' => 'indefinido', 'start_date' => Carbon::now()->subYear(),
        'salary_type' => 'mensual', 'salary' => $salary, 'payroll_type' => 'monthly',
        'position_id' => $position->id, 'department_id' => $department->id, 'status' => 'active',
    ]);

    $period = PayrollPeriod::create([
        'name' => 'Marzo 2026', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31',
        'frequency' => 'monthly', 'status' => 'draft', 'company_id' => $company->id,
    ]);

    return ['employee' => $employee->fresh(), 'period' => $period];
}

/**
 * Crea un préstamo del empleado en el estado indicado.
 */
function loanRulesLoan(Employee $employee, string $status = 'pending', int $count = 3, int $installment = 500_000): Loan
{
    return Loan::create([
        'employee_id' => $employee->id, 'amount' => $count * $installment, 'installments_count' => $count,
        'installment_amount' => $installment, 'status' => $status, 'granted_at' => Carbon::now()->subMonth(),
    ]);
}

it('exige el motivo para rechazar un préstamo', function () {
    $loan = loanRulesLoan(loanRulesContext()['employee']);

    $result = $loan->reject('   ', User::factory()->create()->id);

    expect($result['success'])->toBeFalse();
    expect($loan->fresh()->status)->toBe('pending');
});

it('guarda motivo, responsable y fecha al rechazar', function () {
    $loan = loanRulesLoan(loanRulesContext()['employee']);
    $user = User::factory()->create();

    $result = $loan->reject('Sin antigüedad suficiente', $user->id);

    $loan->refresh();
    expect($result['success'])->toBeTrue()
        ->and($loan->status)->toBe('rejected')
        ->and($loan->reject_reason)->toBe('Sin antigüedad suficiente')
        ->and($loan->rejected_by_id)->toBe($user->id)
        ->and($loan->rejected_at)->not->toBeNull();
});

it('no permite cancelar un préstamo que pertenece a un lote bancario', function () {
    $employee = loanRulesContext()['employee'];
    $user = User::factory()->create();
    $loan = loanRulesLoan($employee, 'approved');
    $batch = DisbursementBatch::create([
        'type' => 'loan',
        'company_id' => $employee->branch->company_id,
        'fecha_credito' => today()->addDay(),
        'status' => 'pending',
        'created_by_id' => $user->id,
    ]);
    $loan->forceFill(['disbursement_batch_id' => $batch->id])->saveQuietly();

    $result = $loan->fresh()->cancel('Error de carga', $user->id);

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('lote');
    expect($loan->fresh()->status)->toBe('approved');
});

it('genera los vencimientos sin correr el día del mes', function () {
    $loan = loanRulesLoan(loanRulesContext()['employee'], 'approved', count: 3);
    $loan->forceFill(['interest_rate' => 0])->saveQuietly();

    $method = new ReflectionMethod($loan, 'generateInstallments');
    $method->setAccessible(true);
    $method->invoke($loan->fresh(), Carbon::create(2026, 1, 31), 500_000.0);

    expect($loan->installments()->orderBy('installment_number')->pluck('due_date')->map->toDateString()->all())
        ->toBe(['2026-01-31', '2026-02-28', '2026-03-31']);
});

it('avisa de las cuotas vencidas de períodos anteriores', function () {
    ['employee' => $employee, 'period' => $period] = loanRulesContext();
    $loan = loanRulesLoan($employee, 'disbursed');
    $loan->installments()->delete();
    LoanInstallment::create(['loan_id' => $loan->id, 'installment_number' => 1, 'amount' => 500_000, 'capital_amount' => 500_000, 'interest_amount' => 0, 'due_date' => '2026-01-15', 'status' => 'pending']);

    $checks = collect(app(PayrollPreflightService::class)->check($period))->pluck('count', 'key');

    expect($checks['overdue_loan_installments'])->toBe(1);
});

it('avisa cuando las cuotas de la nómina superan el tope legal del salario', function () {
    ['employee' => $employee, 'period' => $period] = loanRulesContext(salary: 2_550_000); // tope 25% = 637.500
    $loan = loanRulesLoan($employee, 'disbursed');
    $loan->installments()->delete();
    foreach ([1 => '2026-02-15', 2 => '2026-03-15'] as $n => $date) {
        LoanInstallment::create(['loan_id' => $loan->id, 'installment_number' => $n, 'amount' => 500_000, 'capital_amount' => 500_000, 'interest_amount' => 0, 'due_date' => $date, 'status' => 'pending']);
    }

    $checks = collect(app(PayrollPreflightService::class)->check($period))->pluck('count', 'key');

    expect($checks['loan_cap_exceeded'])->toBe(1);
});
