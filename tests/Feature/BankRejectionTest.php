<?php

use App\Filament\Pages\BankRejections;
use App\Models\Aguinaldo;
use App\Models\AguinaldoPeriod;
use App\Models\BankRejection;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Department;
use App\Models\DisbursementBatch;
use App\Models\Employee;
use App\Models\EmployeeBankAccount;
use App\Models\Loan;
use App\Models\Position;
use App\Models\User;
use App\Services\BankRejectionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * Empleado con empresa, contrato por transferencia y, opcionalmente, cuenta bancaria principal activa.
 *
 * @return array{employee: Employee, company: Company}
 */
function brEmployee(bool $withAccount = true, ?Company $company = null): array
{
    static $n = 9400000;
    $n++;

    $company ??= Company::create(['name' => "EmpBr {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucBr {$n}", 'company_id' => $company->id]);
    $department = Department::create(['name' => "DepBr {$n}", 'company_id' => $company->id]);
    $position = Position::create(['name' => "PosBr {$n}", 'department_id' => $department->id]);

    $employee = Employee::create([
        'first_name' => 'Test',
        'last_name' => 'Rechazo',
        'ci' => (string) $n,
        'email' => "br{$n}@test.com",
        'branch_id' => $branch->id,
        'status' => 'active',
    ]);

    Contract::create([
        'employee_id' => $employee->id,
        'type' => 'indefinido',
        'start_date' => Carbon::now()->subYear(),
        'salary_type' => 'mensual',
        'salary' => 2_550_000,
        'payroll_type' => 'monthly',
        'position_id' => $position->id,
        'department_id' => $department->id,
        'status' => 'active',
        'payment_method' => 'transfer',
    ]);

    if ($withAccount) {
        EmployeeBankAccount::create([
            'employee_id' => $employee->id,
            'bank' => 'itau',
            'account_number' => (string) (1000000 + $n),
            'account_type' => 'savings',
            'holder_name' => 'Test Rechazo',
            'holder_ci' => (string) $n,
            'is_primary' => true,
            'status' => 'active',
        ]);
    }

    return ['employee' => $employee->fresh(), 'company' => $company];
}

function brLoan(Employee $employee, int $amount = 1_000_000): Loan
{
    return Loan::create([
        'employee_id' => $employee->id,
        'amount' => $amount,
        'interest_rate' => 0,
        'installments_count' => 4,
        'installment_amount' => $amount / 4,
        'status' => 'approved',
        'payment_method' => 'transfer',
        'reason' => 'personal',
    ]);
}

function brUser(): User
{
    return User::firstOrCreate(['email' => 'bradmin@test.com'], ['name' => 'Br Admin', 'password' => bcrypt('password')]);
}

/** Confirma un lote de préstamos con los ids rechazados indicados. */
function brConfirmLoanBatch(Company $company, array $loans, array $rejected): DisbursementBatch
{
    $batch = DisbursementBatch::create([
        'type' => 'loan',
        'company_id' => $company->id,
        'fecha_credito' => today()->addDay(),
        'status' => 'pending',
        'created_by_id' => brUser()->id,
    ]);
    Loan::whereIn('id', collect($loans)->pluck('id'))->update(['disbursement_batch_id' => $batch->id]);
    $batch->confirm(brUser()->id, 'comprobante.pdf', $rejected);

    return $batch->fresh();
}

it('registra cada rechazo del banco con su monto, empleado y lote', function () {
    ['employee' => $a, 'company' => $company] = brEmployee();
    ['employee' => $b] = brEmployee(true, $company);
    $loanA = brLoan($a, 800_000);
    $loanB = brLoan($b, 600_000);

    $batch = brConfirmLoanBatch($company, [$loanA, $loanB], [$loanA->id]);

    $rejection = BankRejection::sole();
    expect($rejection->disbursement_batch_id)->toBe($batch->id)
        ->and($rejection->employee_id)->toBe($a->id)
        ->and((float) $rejection->amount)->toBe(800000.0)
        ->and($rejection->isPending())->toBeTrue()
        ->and($rejection->type())->toBe('loan')
        ->and($rejection->reasonLabel())->toBe('Sin motivo informado');
});

it('reintenta solo lo rechazado en un lote nuevo y cierra el rechazo', function () {
    ['employee' => $a, 'company' => $company] = brEmployee();
    $loan = brLoan($a);
    brConfirmLoanBatch($company, [$loan], [$loan->id]);

    $result = app(BankRejectionService::class)->retry(BankRejection::all(), today()->addDays(2)->toDateString(), 'reintento', brUser()->id);

    expect($result['retried'])->toBe(1)
        ->and($result['batch'])->toBeInstanceOf(DisbursementBatch::class)
        ->and($result['batch']->type)->toBe('loan')
        ->and($result['batch']->status)->toBe('pending');

    expect($loan->fresh()->disbursement_batch_id)->toBe($result['batch']->id);

    $rejection = BankRejection::sole();
    expect($rejection->isPending())->toBeFalse()
        ->and($rejection->resolution)->toBe(BankRejection::RESOLUTION_RETRIED)
        ->and($rejection->retry_batch_id)->toBe($result['batch']->id);
});

it('no reintenta a quien no tiene cuenta bancaria principal activa y lo deja pendiente', function () {
    ['employee' => $a, 'company' => $company] = brEmployee(false);
    $loan = brLoan($a);
    brConfirmLoanBatch($company, [$loan], [$loan->id]);

    $result = app(BankRejectionService::class)->retry(BankRejection::all(), today()->addDay()->toDateString(), null, brUser()->id);

    expect($result['batch'])->toBeNull()
        ->and($result['missing_account'])->toBe(1)
        ->and(BankRejection::sole()->isPending())->toBeTrue()
        ->and(DisbursementBatch::count())->toBe(1);
});

it('rechaza reintentar rechazos de tipos o empresas distintas en un solo lote', function () {
    ['employee' => $a, 'company' => $companyA] = brEmployee();
    ['employee' => $b, 'company' => $companyB] = brEmployee();
    $loanA = brLoan($a);
    $loanB = brLoan($b);
    brConfirmLoanBatch($companyA, [$loanA], [$loanA->id]);
    brConfirmLoanBatch($companyB, [$loanB], [$loanB->id]);

    app(BankRejectionService::class)->retry(BankRejection::all(), today()->addDay()->toDateString(), null, brUser()->id);
})->throws(DomainException::class);

it('pasa los rechazos a efectivo y cierra el rechazo', function () {
    ['employee' => $a, 'company' => $company] = brEmployee();
    $loan = brLoan($a);
    brConfirmLoanBatch($company, [$loan], [$loan->id]);

    $result = app(BankRejectionService::class)->payInCash(BankRejection::all(), brUser()->id);

    expect($result)->toBe(['cash' => 1, 'skipped' => 0])
        ->and($loan->fresh()->payment_method)->toBe('cash')
        ->and(BankRejection::sole()->resolution)->toBe(BankRejection::RESOLUTION_CASH);
});

it('cierra como resuelto por otra vía un rechazo cuyo registro ya siguió su camino', function () {
    ['employee' => $a, 'company' => $company] = brEmployee();
    $loan = brLoan($a);
    brConfirmLoanBatch($company, [$loan], [$loan->id]);
    $loan->update(['status' => 'cancelled']);

    $result = app(BankRejectionService::class)->payInCash(BankRejection::all(), brUser()->id);

    expect($result)->toBe(['cash' => 0, 'skipped' => 1])
        ->and(BankRejection::sole()->resolution)->toBe(BankRejection::RESOLUTION_OTHER)
        ->and($loan->fresh()->payment_method)->toBe('transfer');
});

it('registra también los aguinaldos rechazados', function () {
    ['employee' => $a, 'company' => $company] = brEmployee();
    $period = AguinaldoPeriod::create(['company_id' => $company->id, 'year' => 2026, 'status' => 'processing']);
    $aguinaldo = Aguinaldo::create([
        'aguinaldo_period_id' => $period->id,
        'employee_id' => $a->id,
        'total_earned' => 6_000_000,
        'months_worked' => 12,
        'aguinaldo_amount' => 500_000,
        'status' => 'pending',
        'payment_method' => 'transfer',
        'generated_at' => now(),
    ]);
    $batch = DisbursementBatch::create([
        'type' => 'aguinaldo',
        'company_id' => $company->id,
        'fecha_credito' => today()->addDay(),
        'status' => 'pending',
        'created_by_id' => brUser()->id,
    ]);
    $aguinaldo->update(['disbursement_batch_id' => $batch->id]);

    $batch->confirm(brUser()->id, 'comprobante.pdf', [$aguinaldo->id]);

    expect((float) BankRejection::sole()->amount)->toBe(500000.0)
        ->and(BankRejection::sole()->type())->toBe('aguinaldo');
});

it('detecta si la cuenta se actualizó desde el rechazo', function () {
    ['employee' => $a, 'company' => $company] = brEmployee();
    $loan = brLoan($a);
    brConfirmLoanBatch($company, [$loan], [$loan->id]);
    $rejection = BankRejection::sole();

    expect($rejection->accountChangedSinceRejection())->toBeFalse();

    $this->travel(1)->hours();
    $a->bankAccounts()->first()->update(['account_number' => '7777777']);

    expect($rejection->fresh()->accountChangedSinceRejection())->toBeTrue();
});

it('la bandeja lista solo los rechazos pendientes y exige permiso de lotes', function () {
    ['employee' => $a, 'company' => $company] = brEmployee();
    ['employee' => $b] = brEmployee(true, $company);
    $loanA = brLoan($a);
    $loanB = brLoan($b);
    brConfirmLoanBatch($company, [$loanA, $loanB], [$loanA->id, $loanB->id]);
    BankRejection::where('employee_id', $b->id)->update(['resolved_at' => now(), 'resolution' => 'cash']);

    $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('Super Admin')));

    Livewire::test(BankRejections::class)
        ->assertCanSeeTableRecords(BankRejection::pending()->get())
        ->assertCountTableRecords(1);

    expect(BankRejections::canAccess())->toBeTrue();

    $this->actingAs(User::factory()->create());
    expect(BankRejections::canAccess())->toBeFalse();
});
