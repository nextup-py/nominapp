<?php

use App\Filament\Resources\MerchandiseWithdrawalResource\Pages\CreateMerchandiseWithdrawal;
use App\Filament\Resources\MerchandiseWithdrawalResource\Pages\EditMerchandiseWithdrawal;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Department;
use App\Models\Employee;
use App\Models\MerchandiseWithdrawal;
use App\Models\Position;
use App\Models\User;
use App\Settings\PayrollSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $settings = app(PayrollSettings::class);
    $settings->merchandise_max_installments = 12;
    $settings->merchandise_first_installment_days = 30;
    $settings->save();

    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('Super Admin', 'web'));
    $this->actingAs($admin);
});

/** Empleado activo con contrato vigente. */
function dueEmployee(): Employee
{
    static $n = 9400000;
    $n++;

    $company = Company::create(['name' => "EmpDD {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucDD {$n}", 'company_id' => $company->id]);
    $employee = Employee::create(['first_name' => 'Vence', 'last_name' => "Dd{$n}", 'ci' => (string) $n, 'email' => "dd{$n}@test.com", 'branch_id' => $branch->id, 'status' => 'active']);
    $department = Department::create(['name' => "DepDD {$n}", 'company_id' => $company->id]);
    $position = Position::create(['name' => "PosDD {$n}", 'department_id' => $department->id]);

    Contract::create([
        'employee_id' => $employee->id, 'type' => 'indefinido', 'start_date' => now()->subYear(), 'salary_type' => 'mensual',
        'salary' => 3_000_000, 'payroll_type' => 'monthly', 'position_id' => $position->id, 'department_id' => $department->id, 'status' => 'active',
    ]);

    return $employee->fresh();
}

/** Retiro pendiente con un producto de 300.000 en 3 cuotas. */
function dueWithdrawal(array $attributes = []): MerchandiseWithdrawal
{
    $withdrawal = MerchandiseWithdrawal::create(array_merge([
        'employee_id' => dueEmployee()->id, 'total_amount' => 300000, 'installments_count' => 3,
        'installment_amount' => 100000, 'outstanding_balance' => 300000, 'status' => 'pending',
    ], $attributes));

    $withdrawal->items()->create(['name' => 'Producto', 'price' => 300000, 'quantity' => 1, 'subtotal' => 300000]);

    return $withdrawal->fresh();
}

it('calcula los vencimientos según la separación elegida', function () {
    $first = Carbon::parse('2027-01-31');

    expect(MerchandiseWithdrawal::dueDateFor($first, 1, 'monthly')->toDateString())->toBe('2027-01-31')
        ->and(MerchandiseWithdrawal::dueDateFor($first, 2, 'monthly')->toDateString())->toBe('2027-02-28')
        ->and(MerchandiseWithdrawal::dueDateFor($first, 3, 'monthly')->toDateString())->toBe('2027-03-31')
        ->and(MerchandiseWithdrawal::dueDateFor($first, 3, 'thirty_days')->toDateString())->toBe('2027-04-01')
        ->and(MerchandiseWithdrawal::dueDateFor($first, 3, 'biweekly')->toDateString())->toBe('2027-03-02');
});

it('un retiro sin separación elegida se genera mensual, como antes', function () {
    $withdrawal = dueWithdrawal();

    expect($withdrawal->installment_interval)->toBe('monthly');

    $withdrawal->approve(User::first()->id);

    $dates = $withdrawal->installments()->orderBy('installment_number')->pluck('due_date')->map(fn ($d) => $d->toDateString())->all();
    $first = now()->addDays(30);

    expect($dates)->toBe([
        $first->toDateString(),
        $first->copy()->addMonthsNoOverflow(1)->toDateString(),
        $first->copy()->addMonthsNoOverflow(2)->toDateString(),
    ]);
});

it('genera las cuotas cada 15 o 30 días con una fecha exacta', function (string $interval, int $days) {
    $date = now()->addDays(10)->startOfDay();
    $withdrawal = dueWithdrawal(['first_due_date' => $date, 'installment_interval' => $interval]);

    $withdrawal->approve(User::first()->id);

    $dates = $withdrawal->installments()->orderBy('installment_number')->pluck('due_date')->map(fn ($d) => $d->toDateString())->all();

    expect($dates)->toBe([
        $date->toDateString(),
        $date->copy()->addDays($days)->toDateString(),
        $date->copy()->addDays($days * 2)->toDateString(),
    ]);
})->with([['thirty_days', 30], ['biweekly', 15]]);

it('crea un retiro con fecha exacta y separación elegida', function () {
    $employee = dueEmployee();
    $date = now()->addDays(20)->toDateString();

    Livewire::test(CreateMerchandiseWithdrawal::class)
        ->fillForm([
            'employee_id' => $employee->id, 'installments_count' => 3, 'installment_interval' => 'biweekly',
            'first_due_mode' => 'date', 'first_due_date' => $date,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $withdrawal = MerchandiseWithdrawal::latest('id')->first();

    expect($withdrawal->first_due_date->toDateString())->toBe($date)
        ->and($withdrawal->installment_interval)->toBe('biweekly');
});

it('con «En X días» no guarda fecha exacta', function () {
    $employee = dueEmployee();

    Livewire::test(CreateMerchandiseWithdrawal::class)
        ->fillForm([
            'employee_id' => $employee->id, 'installments_count' => 2, 'installment_interval' => 'monthly',
            'first_due_mode' => 'days', 'first_installment_days' => 15,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $withdrawal = MerchandiseWithdrawal::latest('id')->first();

    expect($withdrawal->first_due_date)->toBeNull()
        ->and($withdrawal->first_installment_days)->toBe(15);
});

it('rechaza una fecha pasada o a más de un año', function (string $date) {
    $employee = dueEmployee();

    Livewire::test(CreateMerchandiseWithdrawal::class)
        ->fillForm([
            'employee_id' => $employee->id, 'installments_count' => 2, 'installment_interval' => 'monthly',
            'first_due_mode' => 'date', 'first_due_date' => $date,
        ])
        ->call('create')
        ->assertHasFormErrors(['first_due_date']);
})->with([
    'pasada' => fn () => now()->subDay()->toDateString(),
    'a más de un año' => fn () => now()->addYear()->addDays(2)->toDateString(),
]);

it('el vencimiento se puede cambiar mientras el retiro está pendiente', function () {
    $withdrawal = dueWithdrawal();
    $date = now()->addDays(40)->toDateString();

    Livewire::test(EditMerchandiseWithdrawal::class, ['record' => $withdrawal->getRouteKey()])
        ->fillForm(['first_due_mode' => 'date', 'first_due_date' => $date, 'installment_interval' => 'thirty_days'])
        ->call('save')
        ->assertHasNoFormErrors();

    $withdrawal->refresh();

    expect($withdrawal->first_due_date->toDateString())->toBe($date)
        ->and($withdrawal->installment_interval)->toBe('thirty_days');

    Livewire::test(EditMerchandiseWithdrawal::class, ['record' => $withdrawal->getRouteKey()])
        ->fillForm(['first_due_mode' => 'days', 'first_installment_days' => 20])
        ->call('save');

    expect($withdrawal->fresh()->first_due_date)->toBeNull();
});

it('registra el cambio de vencimiento en el historial', function () {
    config(['audit.console' => true]);
    $withdrawal = dueWithdrawal();

    $withdrawal->update(['installment_interval' => 'biweekly', 'first_due_date' => now()->addDays(5)]);

    $audit = $withdrawal->audits()->latest('id')->first();

    expect($audit->new_values)->toHaveKeys(['installment_interval', 'first_due_date']);
});

it('la separación inicial sale de Configuración de nómina', function () {
    $settings = app(PayrollSettings::class);
    $settings->merchandise_installment_interval = 'biweekly';
    $settings->save();

    Livewire::test(CreateMerchandiseWithdrawal::class)
        ->assertFormSet(['installment_interval' => 'biweekly']);
});
