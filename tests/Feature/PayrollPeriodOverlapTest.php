<?php

use App\Filament\Resources\PayrollPeriodResource\Pages\CreatePayrollPeriod;
use App\Models\Company;
use App\Models\PayrollPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function overlapCompany(): Company
{
    static $n = 9400000;
    $n++;

    return Company::create(['name' => "Empresa O{$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
}

function overlapPeriod(Company $company, string $start, string $end, string $frequency = 'monthly'): PayrollPeriod
{
    return PayrollPeriod::create([
        'name' => "Planilla {$start}", 'company_id' => $company->id, 'frequency' => $frequency,
        'start_date' => $start, 'end_date' => $end, 'status' => 'draft',
    ]);
}

it('detecta planillas de la misma empresa y frecuencia que se pisan', function (string $start, string $end, bool $clashes) {
    $company = overlapCompany();
    $existing = overlapPeriod($company, '2026-03-01', '2026-03-31');

    $found = PayrollPeriod::findOverlapping($company->id, 'monthly', $start, $end);

    expect($found?->id)->toBe($clashes ? $existing->id : null);
})->with([
    'idéntica' => ['2026-03-01', '2026-03-31', true],
    'pisa el final' => ['2026-03-31', '2026-04-30', true],
    'contenida' => ['2026-03-10', '2026-03-20', true],
    'contigua posterior' => ['2026-04-01', '2026-04-30', false],
    'anterior' => ['2026-02-01', '2026-02-28', false],
]);

it('ignora otra empresa, otra frecuencia y la propia planilla al editar', function () {
    $company = overlapCompany();
    $existing = overlapPeriod($company, '2026-03-01', '2026-03-31');

    expect(PayrollPeriod::findOverlapping(overlapCompany()->id, 'monthly', '2026-03-01', '2026-03-31'))->toBeNull()
        ->and(PayrollPeriod::findOverlapping($company->id, 'weekly', '2026-03-02', '2026-03-08'))->toBeNull()
        ->and(PayrollPeriod::findOverlapping($company->id, 'monthly', '2026-03-01', '2026-03-31', $existing->id))->toBeNull();
});

it('el formulario rechaza fechas que se pisan y nombra la planilla en conflicto', function () {
    $company = overlapCompany();
    overlapPeriod($company, '2026-03-01', '2026-03-31');

    foreach (['view_any_payroll_period', 'create_payroll_period'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }
    $role = Role::create(['name' => 'Rol planillas', 'guard_name' => 'web']);
    $role->syncPermissions(['view_any_payroll_period', 'create_payroll_period']);
    $user = User::factory()->create();
    $user->assignRole($role);
    $this->actingAs($user);

    Livewire::test(CreatePayrollPeriod::class)
        ->fillForm([
            'company_id' => $company->id, 'frequency' => 'monthly',
            'start_date' => '2026-03-15', 'end_date' => '2026-04-14',
        ])
        ->call('create')
        ->assertHasFormErrors(['end_date']);

    expect(PayrollPeriod::count())->toBe(1);
});
