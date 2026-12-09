<?php

use App\Filament\Pages\PayrollReadiness;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Deduction;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeBankAccount;
use App\Models\EmployeeDeduction;
use App\Models\Position;
use App\Models\User;
use App\Services\PayrollReadinessService;
use App\Settings\GeneralSettings;
use Carbon\Carbon;
use Database\Seeders\BusinessActionPermissionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new PermissionSeeder)->run();
    (new BusinessActionPermissionSeeder)->run();
    (new RoleSeeder)->run();

    app(GeneralSettings::class)->setup_completed = true;
    app(GeneralSettings::class)->save();

    foreach (['min_salary_monthly' => 2_550_328, 'min_salary_daily_jornal' => 87_950, 'ips_deduction_code' => 'IPS001'] as $name => $value) {
        DB::table('settings')->updateOrInsert(['group' => 'payroll', 'name' => $name], ['payload' => json_encode($value)]);
    }

    Deduction::firstOrCreate(['code' => 'IPS001'], [
        'name' => 'IPS', 'type' => 'legal', 'calculation' => 'percentage', 'is_mandatory' => false, 'is_active' => true, 'affects_irp' => false,
    ]);
});

/** Empleado activo de la empresa con contrato opcional (salario nulo = sin salario). */
function readinessEmployee(Company $company, ?array $contract = [], bool $withIps = true): Employee
{
    static $n = 4700000;
    $n++;

    $branch = Branch::firstOrCreate(['name' => "SucRD {$company->id}", 'company_id' => $company->id]);
    $department = Department::firstOrCreate(['name' => "DepRD {$company->id}", 'company_id' => $company->id]);
    $position = Position::firstOrCreate(['name' => "PosRD {$company->id}", 'department_id' => $department->id]);

    $employee = Employee::create([
        'first_name' => 'Prep', 'last_name' => "Nom{$n}", 'ci' => (string) $n, 'email' => "rd{$n}@test.com",
        'branch_id' => $branch->id, 'status' => 'active',
    ]);

    if ($contract !== null) {
        Contract::create(array_merge([
            'employee_id' => $employee->id, 'type' => 'indefinido', 'start_date' => Carbon::now()->subYear(),
            'salary_type' => 'mensual', 'salary' => 3_000_000, 'payroll_type' => 'monthly', 'payment_method' => 'cash',
            'position_id' => $position->id, 'department_id' => $department->id, 'status' => 'active',
        ], $contract));

        if ($withIps) {
            EmployeeDeduction::create([
                'employee_id' => $employee->id, 'deduction_id' => Deduction::where('code', 'IPS001')->value('id'),
                'start_date' => Carbon::now()->subYear()->toDateString(),
            ]);
        }
    }

    return $employee->fresh();
}

function readinessCompany(): Company
{
    static $n = 4800000;
    $n++;

    return Company::create(['name' => "EmpRD {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
}

function readinessKeys(?int $companyId): array
{
    return collect(app(PayrollReadinessService::class)->sections($companyId))->pluck('count', 'key')->all();
}

it('no muestra secciones cuando todo está en orden', function () {
    $company = readinessCompany();
    readinessEmployee($company);

    expect(readinessKeys($company->id))->toBe([]);
});

it('detecta sin contrato, sin salario, bajo el mínimo, sin IPS y débito sin cuenta', function () {
    $company = readinessCompany();
    readinessEmployee($company, null);
    readinessEmployee($company, ['salary' => null]);
    readinessEmployee($company, ['salary' => 1_000_000]);
    readinessEmployee($company, [], withIps: false);
    readinessEmployee($company, ['payment_method' => 'debit']);

    $keys = readinessKeys($company->id);

    expect($keys['no_contract'])->toBe(1)
        ->and($keys['no_salary'])->toBe(1)
        ->and($keys['below_minimum'])->toBe(1)
        ->and($keys['no_ips'])->toBe(1)
        ->and($keys['no_bank_account'])->toBe(1);
});

it('un jornal se compara contra el mínimo del jornal, no el mensual', function () {
    $company = readinessCompany();
    readinessEmployee($company, ['salary_type' => 'jornal', 'salary' => 90_000]);
    readinessEmployee($company, ['salary_type' => 'jornal', 'salary' => 80_000]);

    $section = collect(app(PayrollReadinessService::class)->sections($company->id))->firstWhere('key', 'below_minimum');

    expect($section['count'])->toBe(1)
        ->and($section['rows'][0]['detail'])->toContain('jornal')->toContain('faltan Gs. 7.950');
});

it('una cuenta principal activa resuelve el aviso de débito', function () {
    $company = readinessCompany();
    $employee = readinessEmployee($company, ['payment_method' => 'debit']);

    EmployeeBankAccount::create([
        'employee_id' => $employee->id, 'bank' => 'Itaú', 'account_number' => '123456', 'account_type' => 'savings',
        'holder_name' => 'Test', 'holder_ci' => '1', 'is_primary' => true, 'status' => 'active',
    ]);

    expect(readinessKeys($company->id))->not->toHaveKey('no_bank_account');
});

it('el filtro por empresa solo cuenta a los de esa empresa', function () {
    $a = readinessCompany();
    $b = readinessCompany();
    readinessEmployee($a, null);
    readinessEmployee($b, null);
    readinessEmployee($b, null);

    expect(readinessKeys($a->id)['no_contract'])->toBe(1)
        ->and(readinessKeys($b->id)['no_contract'])->toBe(2)
        ->and(readinessKeys(null)['no_contract'])->toBe(3);
});

it('los inactivos no aparecen', function () {
    $company = readinessCompany();
    $employee = readinessEmployee($company, null);
    $employee->update(['status' => 'inactive']);

    expect(readinessKeys($company->id))->toBe([]);
});

it('limita las filas pero cuenta el total', function () {
    $company = readinessCompany();

    foreach (range(1, PayrollReadinessService::ROW_LIMIT + 5) as $i) {
        readinessEmployee($company, null);
    }

    $section = collect(app(PayrollReadinessService::class)->sections($company->id))->firstWhere('key', 'no_contract');

    expect($section['count'])->toBe(PayrollReadinessService::ROW_LIMIT + 5)
        ->and($section['rows'])->toHaveCount(PayrollReadinessService::ROW_LIMIT);
});

it('la pantalla la abre quien ve planillas y no quien no tiene el permiso', function () {
    $company = readinessCompany();
    readinessEmployee($company, null);

    $accountant = User::factory()->create();
    $accountant->assignRole('Contador/Nómina');
    $this->actingAs($accountant);

    Livewire::test(PayrollReadiness::class)->assertSuccessful()->assertSee('Sin contrato vigente');

    $nobody = User::factory()->create();
    $nobody->assignRole(Role::create(['name' => 'Sin permisos RD']));
    $this->actingAs($nobody);

    expect(PayrollReadiness::canAccess())->toBeFalse();
});
