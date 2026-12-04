<?php

use App\Filament\Pages\CashPayments;
use App\Models\Aguinaldo;
use App\Models\AguinaldoPeriod;
use App\Models\Branch;
use App\Models\CashPaymentSheet;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\User;
use App\Services\CashPaymentSheetService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * @return array{employee: Employee, company: Company}
 */
function csEmployee(?Company $company = null): array
{
    static $n = 9500000;
    $n++;

    $company ??= Company::create(['name' => "EmpCs {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucCs {$n}", 'company_id' => $company->id]);
    $department = Department::create(['name' => "DepCs {$n}", 'company_id' => $company->id]);
    $position = Position::create(['name' => "PosCs {$n}", 'department_id' => $department->id]);

    $employee = Employee::create([
        'first_name' => 'Test',
        'last_name' => 'Efectivo',
        'ci' => (string) $n,
        'email' => "cs{$n}@test.com",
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
        'payment_method' => 'cash',
    ]);

    return ['employee' => $employee->fresh(), 'company' => $company];
}

function csLoan(Employee $employee, string $method = 'cash'): Loan
{
    return Loan::create([
        'employee_id' => $employee->id,
        'amount' => 1_000_000,
        'interest_rate' => 0,
        'installments_count' => 4,
        'installment_amount' => 250_000,
        'status' => 'approved',
        'payment_method' => $method,
        'reason' => 'personal',
    ]);
}

function csAguinaldo(Employee $employee, Company $company): Aguinaldo
{
    $period = AguinaldoPeriod::firstOrCreate(['company_id' => $company->id, 'year' => 2026], ['status' => 'processing']);

    return Aguinaldo::create([
        'aguinaldo_period_id' => $period->id,
        'employee_id' => $employee->id,
        'total_earned' => 6_000_000,
        'months_worked' => 12,
        'aguinaldo_amount' => 500_000,
        'status' => 'pending',
        'payment_method' => 'cash',
        'generated_at' => now(),
    ]);
}

function csUser(): User
{
    return User::firstOrCreate(['email' => 'csadmin@test.com'], ['name' => 'Cs Admin', 'password' => bcrypt('password')]);
}

it('arma la planilla solo con pagos en efectivo elegibles de la empresa', function () {
    ['employee' => $a, 'company' => $company] = csEmployee();
    ['employee' => $b] = csEmployee($company);
    ['employee' => $other] = csEmployee();
    csLoan($a);
    csLoan($b, 'transfer');
    csLoan($other);

    $sheet = app(CashPaymentSheetService::class)->create('loan', $company->id, null, today()->toDateString(), null, csUser()->id);

    expect($sheet->items)->toHaveCount(1)
        ->and($sheet->items->first()->employee_id)->toBe($a->id)
        ->and((float) $sheet->items->first()->amount)->toBe(1000000.0)
        ->and($sheet->items->first()->concept)->toBe('Préstamo')
        ->and($sheet->status)->toBe('pending');
});

it('no incluye en otra planilla lo que ya está en una pendiente y falla sin elegibles', function () {
    ['employee' => $a, 'company' => $company] = csEmployee();
    csLoan($a);
    $service = app(CashPaymentSheetService::class);

    $service->create('loan', $company->id, null, today()->toDateString(), null, csUser()->id);

    expect(fn () => $service->create('loan', $company->id, null, today()->toDateString(), null, csUser()->id))
        ->toThrow(DomainException::class);
});

it('registra la entrega: cada módulo hace su transición y guarda la planilla firmada', function () {
    ['employee' => $a, 'company' => $company] = csEmployee();
    ['employee' => $b] = csEmployee($company);
    $loanA = csLoan($a);
    $loanB = csLoan($b);
    $service = app(CashPaymentSheetService::class);
    $sheet = $service->create('loan', $company->id, null, today()->toDateString(), null, csUser()->id);
    $itemB = $sheet->items()->where('employee_id', $b->id)->first();

    $result = $service->confirm($sheet, 'cash-sheets/firmada.pdf', [$itemB->id], csUser()->id);

    expect($result)->toBe(['delivered' => 1, 'not_delivered' => 1, 'skipped' => 0])
        ->and($loanA->fresh()->status)->toBe('disbursed')
        ->and($loanB->fresh()->status)->toBe('approved')
        ->and($sheet->fresh()->status)->toBe('paid')
        ->and($sheet->fresh()->signed_path)->toBe('cash-sheets/firmada.pdf')
        ->and($sheet->fresh()->paid_by_id)->toBe(csUser()->id)
        ->and($itemB->fresh()->delivered)->toBeFalse();

    // Quien no cobró vuelve a estar disponible.
    expect($service->eligible('loan', $company->id)->pluck('id')->all())->toBe([$loanB->id]);
});

it('marca como pagado el aguinaldo en efectivo', function () {
    ['employee' => $a, 'company' => $company] = csEmployee();
    $aguinaldo = csAguinaldo($a, $company);
    $service = app(CashPaymentSheetService::class);
    $sheet = $service->create('aguinaldo', $company->id, null, today()->toDateString(), null, csUser()->id);

    $service->confirm($sheet, 'cash-sheets/firmada.pdf', [], csUser()->id);

    expect($aguinaldo->fresh()->status)->toBe('paid')
        ->and($sheet->items->first()->concept)->toBe('Aguinaldo 2026');
});

it('omite al confirmar un registro que ya no corresponde', function () {
    ['employee' => $a, 'company' => $company] = csEmployee();
    $loan = csLoan($a);
    $service = app(CashPaymentSheetService::class);
    $sheet = $service->create('loan', $company->id, null, today()->toDateString(), null, csUser()->id);
    $loan->update(['status' => 'cancelled']);

    $result = $service->confirm($sheet, 'cash-sheets/firmada.pdf', [], csUser()->id);

    expect($result)->toBe(['delivered' => 0, 'not_delivered' => 0, 'skipped' => 1])
        ->and($loan->fresh()->status)->toBe('cancelled');
});

it('exige la planilla firmada y que esté pendiente', function () {
    ['employee' => $a, 'company' => $company] = csEmployee();
    csLoan($a);
    $service = app(CashPaymentSheetService::class);
    $sheet = $service->create('loan', $company->id, null, today()->toDateString(), null, csUser()->id);

    expect(fn () => $service->confirm($sheet, '', [], csUser()->id))->toThrow(DomainException::class);

    $service->confirm($sheet, 'cash-sheets/firmada.pdf', [], csUser()->id);

    expect(fn () => $service->confirm($sheet->fresh(), 'cash-sheets/otra.pdf', [], csUser()->id))->toThrow(DomainException::class)
        ->and(fn () => $service->cancel($sheet->fresh()))->toThrow(DomainException::class);
});

it('cancelar libera los pagos y la planilla no se elimina', function () {
    ['employee' => $a, 'company' => $company] = csEmployee();
    $loan = csLoan($a);
    $service = app(CashPaymentSheetService::class);
    $sheet = $service->create('loan', $company->id, null, today()->toDateString(), null, csUser()->id);

    $service->cancel($sheet);

    expect($sheet->fresh()->status)->toBe('cancelled')
        ->and($service->eligible('loan', $company->id)->pluck('id')->all())->toBe([$loan->id])
        ->and(fn () => $sheet->fresh()->delete())->toThrow(DomainException::class);
});

it('arma la planilla de salarios por período con el neto de cada recibo', function () {
    ['employee' => $a, 'company' => $company] = csEmployee();
    $period = PayrollPeriod::create([
        'name' => 'Noviembre 2026', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30',
        'frequency' => 'monthly', 'status' => 'processing', 'company_id' => $company->id,
    ]);
    $payroll = Payroll::create([
        'employee_id' => $a->id, 'payroll_period_id' => $period->id, 'status' => 'approved',
        'payment_method' => 'cash', 'net_salary' => 2_000_000, 'base_salary' => 2_550_000,
        'total_perceptions' => 2_550_000, 'total_deductions' => 550_000, 'gross_salary' => 2_550_000,
        'generated_at' => now(),
    ]);
    $service = app(CashPaymentSheetService::class);

    $sheet = $service->create('payroll', $company->id, $period->id, today()->toDateString(), null, csUser()->id);

    expect((float) $sheet->items->first()->amount)->toBe(2000000.0)
        ->and($sheet->items->first()->concept)->toBe('Salario - Noviembre 2026');

    $service->confirm($sheet, 'cash-sheets/firmada.pdf', [], csUser()->id);

    expect($payroll->fresh()->status)->toBe('disbursed');
});

it('genera los PDF de planilla y constancias solo con permiso de lotes', function () {
    ['employee' => $a, 'company' => $company] = csEmployee();
    csLoan($a);
    $sheet = app(CashPaymentSheetService::class)->create('loan', $company->id, null, today()->toDateString(), null, csUser()->id);

    $this->actingAs(User::factory()->create())
        ->get(route('cash-sheets.sheet', $sheet))->assertForbidden();

    $admin = User::factory()->create()->assignRole(Role::findOrCreate('Super Admin'));
    $this->actingAs($admin)
        ->get(route('cash-sheets.sheet', $sheet))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get(route('cash-sheets.receipts', $sheet))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get(route('cash-sheets.signed', $sheet))->assertNotFound();
});

it('la página lista las planillas y exige permiso de lotes', function () {
    ['employee' => $a, 'company' => $company] = csEmployee();
    csLoan($a);
    $sheet = app(CashPaymentSheetService::class)->create('loan', $company->id, null, today()->toDateString(), null, csUser()->id);

    $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('Super Admin')));

    Livewire::test(CashPayments::class)->assertCanSeeTableRecords(CashPaymentSheet::all());
    expect(CashPayments::canAccess())->toBeTrue();

    $this->actingAs(User::factory()->create());
    expect(CashPayments::canAccess())->toBeFalse();
});
