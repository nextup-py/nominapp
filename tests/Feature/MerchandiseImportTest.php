<?php

use App\Filament\Resources\MerchandiseWithdrawalResource\Pages\ImportMerchandiseWithdrawals;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Department;
use App\Models\Employee;
use App\Models\MerchandiseWithdrawal;
use App\Models\Position;
use App\Models\User;
use App\Services\MerchandiseImportService;
use App\Settings\PayrollSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');

    $settings = app(PayrollSettings::class);
    $settings->merchandise_max_amount = 5_000_000;
    $settings->merchandise_max_installments = 6;
    $settings->merchandise_first_installment_days = 30;
    $settings->save();
});

/** Empleado activo con contrato vigente (opcional). */
function merchImpEmployee(bool $contract = true, string $status = 'active'): Employee
{
    static $n = 8700000;
    $n++;

    $company = Company::create(['name' => "EmpMI {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucMI {$n}", 'company_id' => $company->id]);

    $employee = Employee::create([
        'first_name' => 'Importa', 'last_name' => "Mi{$n}", 'ci' => (string) $n, 'email' => "mi{$n}@test.com",
        'branch_id' => $branch->id, 'status' => $status,
    ]);

    if ($contract) {
        $department = Department::create(['name' => "DepMI {$n}", 'company_id' => $company->id]);
        $position = Position::create(['name' => "PosMI {$n}", 'department_id' => $department->id]);

        Contract::create([
            'employee_id' => $employee->id, 'type' => 'indefinido', 'start_date' => now()->subYear(),
            'salary_type' => 'mensual', 'salary' => 3_000_000, 'payroll_type' => 'monthly',
            'position_id' => $position->id, 'department_id' => $department->id, 'status' => 'active',
        ]);
    }

    return $employee->fresh();
}

/**
 * Guarda un Excel con las filas dadas (sin encabezado: se agrega solo) y devuelve su ruta absoluta.
 *
 * @param  list<list<mixed>>  $rows
 */
function merchImpFile(array $rows): string
{
    $export = new class($rows) implements FromArray, WithHeadings
    {
        public function __construct(private array $rows) {}

        public function array(): array
        {
            return $this->rows;
        }

        public function headings(): array
        {
            return ['Nº', 'CI', 'Código', 'Producto', 'Precio', 'Cantidad', 'Cuotas', 'Primera cuota', 'Notas'];
        }
    };

    Excel::store($export, 'imports/test.xlsx', 'local');

    return Storage::disk('local')->path('imports/test.xlsx');
}

it('agrupa las filas por número de retiro y CI y suma los productos', function () {
    $a = merchImpEmployee();
    $b = merchImpEmployee();

    $path = merchImpFile([
        [1, $a->ci, 'A1', 'Crema', 85000, 2, 3, '', 'Nota A'],
        [1, $a->ci, 'A2', 'Shampoo', 45000, 1, 3, '', ''],
        [2, $b->ci, '', 'Perfume', 150000, 1, 1, '', ''],
    ]);

    $groups = app(MerchandiseImportService::class)->preview($path);

    expect($groups)->toHaveCount(2)
        ->and($groups[0]['total'])->toBe(215000.0)
        ->and($groups[0]['items'])->toHaveCount(2)
        ->and($groups[0]['installments'])->toBe(3)
        ->and($groups[0]['errors'])->toBe([])
        ->and($groups[0]['notes'])->toBe('Nota A')
        ->and($groups[1]['total'])->toBe(150000.0)
        ->and(MerchandiseWithdrawal::count())->toBe(0);
});

it('lee precios escritos con punto de miles o coma decimal', function () {
    $number = new ReflectionMethod(MerchandiseImportService::class, 'number');

    $service = app(MerchandiseImportService::class);

    expect($number->invoke($service, '150.000'))->toBe(150000.0)
        ->and($number->invoke($service, '1.250.000'))->toBe(1250000.0)
        ->and($number->invoke($service, '1.250,50'))->toBe(1250.5)
        ->and($number->invoke($service, '85000'))->toBe(85000.0)
        ->and($number->invoke($service, 85000))->toBe(85000.0)
        ->and($number->invoke($service, 'abc'))->toBeNull()
        ->and($number->invoke($service, ''))->toBeNull();
});

it('marca los errores de cada retiro sin frenar a los demás', function () {
    $ok = merchImpEmployee();
    $noContract = merchImpEmployee(false);
    $inactive = merchImpEmployee(true, 'inactive');

    $path = merchImpFile([
        [1, $ok->ci, '', 'Bueno', 100000, 1, 2, '', ''],
        [2, '9999999', '', 'CI inexistente', 100000, 1, 1, '', ''],
        [3, $noContract->ci, '', 'Sin contrato', 100000, 1, 1, '', ''],
        [4, $inactive->ci, '', 'Inactivo', 100000, 1, 1, '', ''],
        [5, $ok->ci, '', 'Muchas cuotas', 100000, 1, 12, '', ''],
        [6, $ok->ci, '', 'Excede el máximo', 6_000_000, 1, 1, '', ''],
        [7, $ok->ci, '', 'Precio cero', 0, 1, 1, '', ''],
        [8, $ok->ci, '', 'Cantidad con decimales', 1000, 1.5, 1, '', ''],
    ]);

    $groups = collect(app(MerchandiseImportService::class)->preview($path))->keyBy('number');

    expect($groups['1']['errors'])->toBe([])
        ->and($groups['2']['errors'][0])->toContain('No hay un empleado activo')
        ->and($groups['3']['errors'])->toContain('El empleado no tiene un contrato activo.')
        ->and($groups['4']['errors'][0])->toContain('No hay un empleado activo')
        ->and(implode(' ', $groups['5']['errors']))->toContain('superan el máximo configurado')
        ->and(implode(' ', $groups['6']['errors']))->toContain('supera el máximo por retiro')
        ->and(implode(' ', $groups['7']['errors']))->toContain('precio inválido')
        ->and(implode(' ', $groups['8']['errors']))->toContain('cantidad');
});

it('rechaza cuotas o fechas distintas dentro del mismo retiro y fechas pasadas', function () {
    $employee = merchImpEmployee();
    $future = now()->addDays(20)->format('d/m/Y');

    $path = merchImpFile([
        [1, $employee->ci, '', 'Uno', 1000, 1, 2, '', ''],
        [1, $employee->ci, '', 'Dos', 1000, 1, 3, '', ''],
        [2, $employee->ci, '', 'Fecha pasada', 1000, 1, 1, '01/01/2020', ''],
        [3, $employee->ci, '', 'Fecha mala', 1000, 1, 1, 'mañana', ''],
        [4, $employee->ci, '', 'Fecha buena', 1000, 1, 1, $future, ''],
    ]);

    $groups = collect(app(MerchandiseImportService::class)->preview($path))->keyBy('number');

    expect(implode(' ', $groups['1']['errors']))->toContain('Cuotas distintas')
        ->and(implode(' ', $groups['2']['errors']))->toContain('ya pasó')
        ->and(implode(' ', $groups['3']['errors']))->toContain('no es válida')
        ->and($groups['4']['errors'])->toBe([])
        ->and($groups['4']['first_due_date'])->toBe(now()->addDays(20)->toDateString());
});

it('crea solo los retiros válidos en estado Pendiente con sus productos', function () {
    $ok = merchImpEmployee();
    $future = now()->addDays(10)->format('d/m/Y');

    $path = merchImpFile([
        [1, $ok->ci, 'A1', 'Crema', 85000, 2, 3, $future, 'Importado'],
        [1, $ok->ci, 'A2', 'Shampoo', 45000, 1, 3, $future, ''],
        [2, '9999999', '', 'Inválido', 1000, 1, 1, '', ''],
    ]);

    $result = app(MerchandiseImportService::class)->import($path);

    $withdrawal = MerchandiseWithdrawal::with('items')->first();

    expect($result)->toBe(['created' => 1, 'skipped' => 1, 'items' => 2])
        ->and(MerchandiseWithdrawal::count())->toBe(1)
        ->and($withdrawal->status)->toBe('pending')
        ->and((float) $withdrawal->total_amount)->toBe(215000.0)
        ->and($withdrawal->installments_count)->toBe(3)
        ->and($withdrawal->first_due_date->toDateString())->toBe(now()->addDays(10)->toDateString())
        ->and($withdrawal->notes)->toBe('Importado')
        ->and($withdrawal->items)->toHaveCount(2)
        ->and((float) $withdrawal->items->first()->subtotal)->toBe(170000.0);
});

it('avisa del posible duplicado y solo lo importa si se elige', function () {
    $employee = merchImpEmployee();

    MerchandiseWithdrawal::create([
        'employee_id' => $employee->id, 'total_amount' => 100000, 'installments_count' => 1,
        'installment_amount' => 100000, 'outstanding_balance' => 100000, 'status' => 'pending',
    ]);

    $path = merchImpFile([[1, $employee->ci, '', 'Repetido', 100000, 1, 1, '', '']]);
    $service = app(MerchandiseImportService::class);

    expect($service->preview($path)[0]['warnings'])->toHaveCount(1)
        ->and($service->import($path)['created'])->toBe(0)
        ->and(MerchandiseWithdrawal::count())->toBe(1);

    expect($service->import($path, ['1|'.$employee->ci])['created'])->toBe(1)
        ->and(MerchandiseWithdrawal::count())->toBe(2);
});

it('al aprobar usa la fecha fija de la primera cuota y no la de hoy más los días', function () {
    $employee = merchImpEmployee();
    $due = now()->addDays(45)->startOfDay();

    $withdrawal = MerchandiseWithdrawal::create([
        'employee_id' => $employee->id, 'total_amount' => 90000, 'installments_count' => 3,
        'first_due_date' => $due->toDateString(), 'status' => 'pending',
    ]);

    $result = $withdrawal->approve(User::factory()->create()->id);

    expect($result['success'])->toBeTrue()
        ->and($withdrawal->installments()->first()->due_date->toDateString())->toBe($due->toDateString());
});

it('una fecha fija que ya pasó al aprobar se lleva a hoy', function () {
    $employee = merchImpEmployee();

    $withdrawal = MerchandiseWithdrawal::create([
        'employee_id' => $employee->id, 'total_amount' => 30000, 'installments_count' => 1,
        'first_due_date' => now()->subDays(5)->toDateString(), 'status' => 'pending',
    ]);

    $withdrawal->approve(User::factory()->create()->id);

    expect($withdrawal->installments()->first()->due_date->toDateString())->toBe(now()->toDateString());
});

it('sin fecha fija rige first_installment_days, que ahora se guarda', function () {
    $employee = merchImpEmployee();

    $withdrawal = MerchandiseWithdrawal::create([
        'employee_id' => $employee->id, 'total_amount' => 30000, 'installments_count' => 1,
        'first_installment_days' => 10, 'status' => 'pending',
    ]);

    $withdrawal->approve(User::factory()->create()->id);

    expect($withdrawal->fresh()->first_installment_days)->toBe(10)
        ->and($withdrawal->installments()->first()->due_date->toDateString())->toBe(now()->addDays(10)->toDateString());
});

it('la plantilla trae los encabezados que lee la importación', function () {
    $export = new \App\Exports\MerchandiseWithdrawalsTemplateExport;

    expect($export->headings())->toHaveCount(9)
        ->and($export->headings()[0])->toBe('Nº de retiro')
        ->and($export->headings()[1])->toBe('CI')
        ->and($export->array())->not->toBeEmpty();
});

it('solo quien puede crear retiros abre la importación', function (bool $allowed) {
    $user = User::factory()->create();
    $role = Role::create(['name' => 'ImportRole'.(int) $allowed, 'guard_name' => 'web']);

    foreach (['view_any_merchandise_withdrawal', 'view_merchandise_withdrawal'] as $name) {
        $role->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }

    if ($allowed) {
        $role->givePermissionTo(Permission::findOrCreate('create_merchandise_withdrawal', 'web'));
    }

    $user->assignRole($role);
    $this->actingAs($user);

    expect(ImportMerchandiseWithdrawals::canAccess())->toBe($allowed);
})->with([true, false]);
