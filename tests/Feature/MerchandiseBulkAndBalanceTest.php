<?php

use App\Filament\Pages\MerchandiseBalanceReport;
use App\Filament\Resources\MerchandiseWithdrawalResource\Pages\ListMerchandiseWithdrawals;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Department;
use App\Models\Employee;
use App\Models\MerchandiseWithdrawal;
use App\Models\MerchandiseWithdrawalInstallment;
use App\Models\Position;
use App\Models\User;
use App\Services\MerchandiseBalanceService;
use App\Services\MerchandiseWithdrawalBulkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/** Empleado activo; con `$contract` también tiene contrato vigente (lo exige aprobar un retiro). */
function merchBulkEmployee(bool $contract = true, ?Branch $branch = null): Employee
{
    static $n = 8300000;
    $n++;

    if (! $branch) {
        $company = Company::create(['name' => "EmpMB {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
        $branch = Branch::create(['name' => "SucMB {$n}", 'company_id' => $company->id]);
    }

    $employee = Employee::create([
        'first_name' => 'Compra',
        'last_name' => "Mb{$n}",
        'ci' => (string) $n,
        'email' => "mb{$n}@test.com",
        'branch_id' => $branch->id,
        'status' => 'active',
    ]);

    if ($contract) {
        $department = Department::create(['name' => "DepMB {$n}", 'company_id' => $branch->company_id]);
        $position = Position::create(['name' => "PosMB {$n}", 'department_id' => $department->id]);

        Contract::create([
            'employee_id' => $employee->id,
            'type' => 'indefinido',
            'start_date' => now()->subYear(),
            'salary_type' => 'mensual',
            'salary' => 3_000_000,
            'payroll_type' => 'monthly',
            'position_id' => $position->id,
            'department_id' => $department->id,
            'status' => 'active',
        ]);
    }

    return $employee->fresh();
}

function merchBulkWithdrawal(Employee $employee, string $status = 'pending', int $total = 300_000, int $count = 3): MerchandiseWithdrawal
{
    return MerchandiseWithdrawal::create([
        'employee_id' => $employee->id,
        'total_amount' => $total,
        'installments_count' => $count,
        'installment_amount' => $total / $count,
        'outstanding_balance' => $total,
        'status' => $status,
    ]);
}

/** Retiro aprobado con sus cuotas pendientes en las fechas dadas. */
function merchBulkApproved(Employee $employee, array $dueDates, int $total = 300_000): MerchandiseWithdrawal
{
    $withdrawal = merchBulkWithdrawal($employee, 'approved', $total, count($dueDates));

    foreach ($dueDates as $i => $date) {
        MerchandiseWithdrawalInstallment::create([
            'merchandise_withdrawal_id' => $withdrawal->id,
            'installment_number' => $i + 1,
            'amount' => $total / count($dueDates),
            'due_date' => $date,
            'status' => 'pending',
        ]);
    }

    return $withdrawal;
}

function merchBulkUser(array $permissions): User
{
    $permissions = array_merge(['view_any_merchandise_withdrawal', 'view_merchandise_withdrawal'], $permissions);

    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $role = Role::create(['name' => 'Rol MB '.uniqid(), 'guard_name' => 'web']);
    $role->syncPermissions($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

// ─── Aprobar y rechazar en bloque ────────────────────────────────────────────

it('aprueba en bloque los retiros pendientes, omite los demás e informa el motivo de los que fallan', function () {
    $user = User::factory()->create();
    $ok1 = merchBulkWithdrawal(merchBulkEmployee());
    $ok2 = merchBulkWithdrawal(merchBulkEmployee());
    $already = merchBulkWithdrawal(merchBulkEmployee(), 'approved');
    $noContract = merchBulkWithdrawal(merchBulkEmployee(contract: false));

    $result = MerchandiseWithdrawalBulkService::approve(
        MerchandiseWithdrawal::whereIn('id', [$ok1->id, $ok2->id, $already->id, $noContract->id])->get(),
        $user->id,
    );

    expect($result['done'])->toBe(2)
        ->and($result['skipped'])->toBe(1)
        ->and($result['failed'])->toHaveCount(1)
        ->and($result['failed'][0])->toContain('Compra')->toContain('contrato activo');

    expect($ok1->fresh()->status)->toBe('approved')
        ->and($ok1->fresh()->installments)->toHaveCount(3)
        ->and($noContract->fresh()->status)->toBe('pending');
});

it('rechaza en bloque solo los pendientes y guarda el motivo', function () {
    $user = User::factory()->create();
    $pending = merchBulkWithdrawal(merchBulkEmployee());
    $approved = merchBulkWithdrawal(merchBulkEmployee(), 'approved');

    $result = MerchandiseWithdrawalBulkService::reject(
        MerchandiseWithdrawal::whereIn('id', [$pending->id, $approved->id])->get(),
        $user->id,
        'Sin autorización de la tienda',
    );

    expect($result['done'])->toBe(1)->and($result['skipped'])->toBe(1);
    expect($pending->fresh()->status)->toBe('rejected')
        ->and($pending->fresh()->notes)->toContain('Sin autorización de la tienda')
        ->and($approved->fresh()->status)->toBe('approved');
});

it('el resumen cuenta lo procesado, lo omitido y limita los motivos listados', function () {
    $text = MerchandiseWithdrawalBulkService::summary([
        'done' => 4,
        'skipped' => 2,
        'failed' => ['A: x', 'B: x', 'C: x', 'D: x', 'E: x', 'F: x', 'G: x'],
    ], 'aprobados');

    expect($text)->toContain('4 retiro(s) aprobados.')
        ->toContain('2 omitido(s)')
        ->toContain('No se pudieron procesar 7')
        ->toContain('E: x')
        ->not->toContain('F: x');
});

it('muestra las acciones masivas solo con el permiso de cada una', function () {
    merchBulkUser([]);
    $record = merchBulkWithdrawal(merchBulkEmployee());

    Livewire::test(ListMerchandiseWithdrawals::class)
        ->assertTableBulkActionHidden('approveBulk')
        ->assertTableBulkActionHidden('rejectBulk');

    merchBulkUser(['approve_merchandise_withdrawal']);

    Livewire::test(ListMerchandiseWithdrawals::class)
        ->assertTableBulkActionVisible('approveBulk')
        ->assertTableBulkActionHidden('rejectBulk');
});

it('aprueba en bloque desde el listado con el permiso', function () {
    merchBulkUser(['approve_merchandise_withdrawal']);
    $a = merchBulkWithdrawal(merchBulkEmployee());
    $b = merchBulkWithdrawal(merchBulkEmployee());

    Livewire::test(ListMerchandiseWithdrawals::class)
        ->callTableBulkAction('approveBulk', [$a, $b]);

    expect($a->fresh()->status)->toBe('approved')->and($b->fresh()->status)->toBe('approved');
});

// ─── Saldo por empleado ──────────────────────────────────────────────────────

it('suma por empleado los retiros aprobados con su saldo y el rango de vencimientos', function () {
    $employee = merchBulkEmployee();
    merchBulkApproved($employee, ['2026-12-06', '2027-01-06'], 200_000);
    merchBulkApproved($employee, ['2026-11-06'], 100_000);
    merchBulkWithdrawal($employee, 'pending');
    merchBulkWithdrawal($employee, 'paid');
    $other = merchBulkEmployee();
    merchBulkApproved($other, ['2026-12-20'], 50_000);

    $rows = MerchandiseBalanceService::rows();

    expect($rows)->toHaveCount(2);

    $first = collect($rows)->firstWhere('employee_id', $employee->id);
    expect($first['withdrawals'])->toBe(2)
        ->and($first['total'])->toBe(300_000.0)
        ->and($first['balance'])->toBe(300_000.0)
        ->and($first['pending_installments'])->toBe(3)
        ->and($first['next_due'])->toBe('06/11/2026')
        ->and($first['last_due'])->toBe('06/01/2027');

    expect($rows[0]['employee_id'])->toBe($employee->id);
});

it('filtra el saldo por sucursal', function () {
    $employee = merchBulkEmployee();
    merchBulkApproved($employee, ['2026-12-06']);
    $other = merchBulkEmployee();
    merchBulkApproved($other, ['2026-12-06']);

    $rows = MerchandiseBalanceService::rows(['branch_id' => $employee->branch_id]);

    expect($rows)->toHaveCount(1)->and($rows[0]['employee_id'])->toBe($employee->id);
});

it('informa lo que un empleado ya debe antes de aprobar otro retiro', function () {
    $employee = merchBulkEmployee();

    expect(MerchandiseBalanceService::balanceFor($employee->id))->toBe(['withdrawals' => 0, 'balance' => 0.0]);

    merchBulkApproved($employee, ['2026-12-06'], 120_000);
    merchBulkApproved($employee, ['2026-12-06'], 80_000);

    expect(MerchandiseBalanceService::balanceFor($employee->id))->toBe(['withdrawals' => 2, 'balance' => 200_000.0]);
});

it('el reporte de saldo respeta el permiso y lista a los empleados con deuda', function () {
    $employee = merchBulkEmployee();
    merchBulkApproved($employee, ['2026-12-06']);

    $this->actingAs(User::factory()->create());
    expect(MerchandiseBalanceReport::canAccess())->toBeFalse();

    merchBulkUser([]);
    expect(MerchandiseBalanceReport::canAccess())->toBeTrue();

    Livewire::test(MerchandiseBalanceReport::class)
        ->assertSee("Mb{$employee->ci}")
        ->assertSee('Termina de pagar');
});
