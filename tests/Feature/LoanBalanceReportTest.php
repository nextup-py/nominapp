<?php

use App\Exports\LoanBalanceExport;
use App\Filament\Pages\LoanBalanceReport;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\User;
use App\Services\LoanBalanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/** Empleado activo en una sucursal nueva (o en la dada). */
function loanBalEmployee(?Branch $branch = null, string $first = 'Saldo'): Employee
{
    static $n = 9400000;
    $n++;

    if (! $branch) {
        $company = Company::create(['name' => "EmpLB {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
        $branch = Branch::create(['name' => "SucLB {$n}", 'company_id' => $company->id]);
    }

    return Employee::create([
        'first_name' => $first, 'last_name' => "Lb{$n}", 'ci' => (string) $n, 'email' => "lb{$n}@test.com",
        'branch_id' => $branch->id, 'status' => 'active',
    ]);
}

/**
 * Préstamo con una cuota pendiente por cada fecha de vencimiento dada (relativa a hoy, en días).
 *
 * @param  list<int>  $dueOffsets
 */
function loanBalLoan(Employee $employee, array $dueOffsets, string $status = 'disbursed', string $method = 'cash', int $amount = 500_000): Loan
{
    $loan = Loan::create([
        'employee_id' => $employee->id, 'amount' => $amount * count($dueOffsets), 'installments_count' => count($dueOffsets),
        'installment_amount' => $amount, 'status' => $status, 'payment_method' => $method, 'granted_at' => Carbon::today()->subMonths(3),
    ]);

    foreach ($dueOffsets as $i => $offset) {
        LoanInstallment::create([
            'loan_id' => $loan->id, 'installment_number' => $i + 1, 'amount' => $amount, 'capital_amount' => $amount,
            'interest_amount' => 0, 'due_date' => Carbon::today()->addDays($offset), 'status' => 'pending',
        ]);
    }

    return $loan;
}

/** Usuario con el rol que ve préstamos. */
function loanBalUser(): User
{
    foreach (['view_any_loan', 'view_loan'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $role = Role::create(['name' => 'Rol LB '.uniqid(), 'guard_name' => 'web']);
    $role->syncPermissions(['view_any_loan', 'view_loan']);

    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

it('suma el saldo y las cuotas vencidas de los préstamos entregados', function () {
    $employee = loanBalEmployee();
    loanBalLoan($employee, [-40, -10, 20, 50]);
    loanBalLoan(loanBalEmployee(), [10], status: 'approved');
    loanBalLoan(loanBalEmployee(), [10], status: 'paid');

    $rows = LoanBalanceService::rows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['employee_id'])->toBe($employee->id)
        ->and($rows[0]['loans_count'])->toBe(1)
        ->and($rows[0]['pending_count'])->toBe(4)
        ->and($rows[0]['balance'])->toBe(2_000_000.0)
        ->and($rows[0]['overdue_count'])->toBe(2)
        ->and($rows[0]['overdue_amount'])->toBe(1_000_000.0)
        ->and($rows[0]['next_due'])->toBe(Carbon::today()->addDays(20)->format('d/m/Y'))
        ->and($rows[0]['installments'][0]['days_late'])->toBe(40);
});

it('una cuota que vence hoy todavía no está vencida', function () {
    loanBalLoan(loanBalEmployee(), [0, 30]);

    $rows = LoanBalanceService::rows();

    expect($rows[0]['overdue_count'])->toBe(0)
        ->and($rows[0]['next_due'])->toBe(Carbon::today()->format('d/m/Y'));
});

it('ordena por mayor saldo y filtra por sucursal, método y solo vencidas', function () {
    $big = loanBalEmployee();
    loanBalLoan($big, [-5, 30, 60], method: 'transfer', amount: 900_000);
    $small = loanBalEmployee();
    loanBalLoan($small, [30], amount: 100_000);

    expect(collect(LoanBalanceService::rows())->pluck('employee_id')->all())->toBe([$big->id, $small->id])
        ->and(LoanBalanceService::rows(['branch_id' => $small->branch_id]))->toHaveCount(1)
        ->and(collect(LoanBalanceService::rows(['payment_method' => 'transfer']))->pluck('employee_id')->all())->toBe([$big->id])
        ->and(collect(LoanBalanceService::rows(['only_overdue' => true]))->pluck('employee_id')->all())->toBe([$big->id])
        ->and(LoanBalanceService::rows(['company_id' => $big->branch->company_id]))->toHaveCount(1);
});

it('busca por nombre, apellido o CI', function () {
    $ana = loanBalEmployee(first: 'Anabel');
    loanBalLoan($ana, [10]);
    $otro = loanBalEmployee(first: 'Zacarias');
    loanBalLoan($otro, [10]);

    expect(collect(LoanBalanceService::rows(['search' => 'anab']))->pluck('employee_id')->all())->toBe([$ana->id])
        ->and(collect(LoanBalanceService::rows(['search' => $otro->ci]))->pluck('employee_id')->all())->toBe([$otro->id]);
});

it('el reporte respeta el permiso y muestra a los empleados con saldo', function () {
    $employee = loanBalEmployee();
    loanBalLoan($employee, [-3, 30]);

    $this->actingAs(User::factory()->create());
    expect(LoanBalanceReport::canAccess())->toBeFalse();

    loanBalUser();
    expect(LoanBalanceReport::canAccess())->toBeTrue();

    Livewire::test(LoanBalanceReport::class)
        ->assertSee($employee->ci)
        ->assertSee('Saldo pendiente');
});

it('con una sola empresa activa no ofrece el filtro de empresa', function () {
    loanBalEmployee();
    loanBalUser();

    Livewire::test(LoanBalanceReport::class)->assertDontSee('Todas las empresas');

    Company::create(['name' => 'Otra empresa', 'ruc' => '999-2', 'employer_number' => 998]);

    Livewire::test(LoanBalanceReport::class)->assertSee('Todas las empresas');
});

it('el Excel trae las hojas Resumen y Detalle', function () {
    loanBalLoan(loanBalEmployee(), [-3, 30]);

    $sheets = (new LoanBalanceExport)->sheets();

    expect($sheets)->toHaveCount(2)
        ->and($sheets[0]->title())->toBe('Resumen')
        ->and($sheets[1]->title())->toBe('Detalle')
        ->and($sheets[0]->array())->toHaveCount(1)
        ->and($sheets[1]->array())->toHaveCount(2);
});
