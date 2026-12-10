<?php

use App\Exports\AdvanceBalanceExport;
use App\Filament\Pages\AdvanceBalanceReport;
use App\Models\Advance;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\AdvanceBalanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/** Empleado activo en una sucursal nueva (o en la dada). */
function balanceEmployee(?Branch $branch = null, string $first = 'Saldo'): Employee
{
    static $n = 9300000;
    $n++;

    if (! $branch) {
        $company = Company::create(['name' => "EmpAB {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
        $branch = Branch::create(['name' => "SucAB {$n}", 'company_id' => $company->id]);
    }

    return Employee::create([
        'first_name' => $first, 'last_name' => "Ab{$n}", 'ci' => (string) $n, 'email' => "ab{$n}@test.com",
        'branch_id' => $branch->id, 'status' => 'active',
    ]);
}

/** Adelanto con el estado dado y fecha de entrega hace N días. */
function balanceAdvance(Employee $employee, float $amount = 500_000, string $status = 'disbursed', int $daysAgo = 10, string $method = 'cash'): Advance
{
    return Advance::create([
        'employee_id' => $employee->id, 'amount' => $amount, 'status' => $status, 'payment_method' => $method,
        'disbursed_at' => $status === 'disbursed' ? Carbon::today()->subDays($daysAgo) : null,
    ]);
}

/** Usuario con el rol que ve adelantos. */
function balanceUser(): User
{
    foreach (['view_any_advance', 'view_advance'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $role = Role::create(['name' => 'Rol AB '.uniqid(), 'guard_name' => 'web']);
    $role->syncPermissions(['view_any_advance', 'view_advance']);

    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

it('suma por empleado solo los adelantos entregados y sin nómina', function () {
    $employee = balanceEmployee();
    balanceAdvance($employee, 300_000, daysAgo: 40);
    balanceAdvance($employee, 200_000, daysAgo: 5);
    balanceAdvance($employee, 100_000, 'pending');
    balanceAdvance($employee, 100_000, 'approved');
    balanceAdvance($employee, 100_000, 'paid');

    $other = balanceEmployee();
    $period = PayrollPeriod::create(['name' => 'Dic', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'frequency' => 'monthly', 'status' => 'draft']);
    $payroll = Payroll::create([
        'employee_id' => $other->id, 'payroll_period_id' => $period->id, 'status' => 'draft',
        'base_salary' => 1, 'gross_salary' => 1, 'net_salary' => 1, 'total_deductions' => 0, 'total_perceptions' => 0,
    ]);
    $descontado = balanceAdvance($other, 150_000);
    $descontado->update(['payroll_id' => $payroll->id]);

    $rows = AdvanceBalanceService::rows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['employee_id'])->toBe($employee->id)
        ->and($rows[0]['count'])->toBe(2)
        ->and($rows[0]['total'])->toBe(500_000.0)
        ->and($rows[0]['days'])->toBe(40)
        ->and($rows[0]['advances'])->toHaveCount(2)
        ->and($rows[0]['advances'][0]['days'])->toBe(40);
});

it('ordena por mayor monto y filtra por sucursal, método y antigüedad', function () {
    $big = balanceEmployee();
    balanceAdvance($big, 900_000, daysAgo: 60, method: 'transfer');
    $small = balanceEmployee();
    balanceAdvance($small, 100_000, daysAgo: 3);

    expect(collect(AdvanceBalanceService::rows())->pluck('employee_id')->all())->toBe([$big->id, $small->id])
        ->and(AdvanceBalanceService::rows(['branch_id' => $small->branch_id]))->toHaveCount(1)
        ->and(collect(AdvanceBalanceService::rows(['payment_method' => 'transfer']))->pluck('employee_id')->all())->toBe([$big->id])
        ->and(collect(AdvanceBalanceService::rows(['min_days' => 30]))->pluck('employee_id')->all())->toBe([$big->id])
        ->and(AdvanceBalanceService::rows(['company_id' => $big->branch->company_id]))->toHaveCount(1);
});

it('busca por nombre, apellido o CI', function () {
    $ana = balanceEmployee(first: 'Anabel');
    balanceAdvance($ana);
    $otro = balanceEmployee(first: 'Zacarias');
    balanceAdvance($otro);

    expect(collect(AdvanceBalanceService::rows(['search' => 'anab']))->pluck('employee_id')->all())->toBe([$ana->id])
        ->and(collect(AdvanceBalanceService::rows(['search' => $otro->ci]))->pluck('employee_id')->all())->toBe([$otro->id]);
});

it('el reporte respeta el permiso y muestra a los empleados con saldo', function () {
    $employee = balanceEmployee();
    balanceAdvance($employee);

    $this->actingAs(User::factory()->create());
    expect(AdvanceBalanceReport::canAccess())->toBeFalse();

    balanceUser();
    expect(AdvanceBalanceReport::canAccess())->toBeTrue();

    Livewire::test(AdvanceBalanceReport::class)
        ->assertSee($employee->ci)
        ->assertSee('Monto sin descontar');
});

it('con una sola empresa activa no ofrece el filtro de empresa', function () {
    balanceEmployee();
    balanceUser();

    Livewire::test(AdvanceBalanceReport::class)->assertDontSee('Todas las empresas');

    Company::create(['name' => 'Otra empresa', 'ruc' => '999-1', 'employer_number' => 999]);

    Livewire::test(AdvanceBalanceReport::class)->assertSee('Todas las empresas');
});

it('el Excel trae las hojas Resumen y Detalle', function () {
    $employee = balanceEmployee();
    balanceAdvance($employee, 250_000);
    balanceAdvance($employee, 150_000);

    $sheets = (new AdvanceBalanceExport)->sheets();

    expect($sheets)->toHaveCount(2)
        ->and($sheets[0]->title())->toBe('Resumen')
        ->and($sheets[0]->array())->toHaveCount(1)
        ->and($sheets[0]->array()[0][4])->toBe(400_000.0)
        ->and($sheets[1]->title())->toBe('Detalle')
        ->and($sheets[1]->array())->toHaveCount(2);
});
