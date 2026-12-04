<?php

use App\Exports\BranchesExport;
use App\Filament\Resources\BranchResource\Pages\CreateBranch;
use App\Filament\Resources\BranchResource\Pages\ListBranches;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * Sucursales fuera de Paraguay: `branches.country` (Paraguay por defecto), ciudad en texto libre y teléfono
 * internacional. El catálogo de departamentos y ciudades solo existe para Paraguay.
 */
function countryAdmin(): void
{
    test()->actingAs(tap(User::factory()->create(), fn (User $user) => $user->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']))));
    config(['filament-google-maps.keys.web_key' => 'test-key']);
}

function countryBranch(array $attrs = []): Branch
{
    static $n = 0;
    $n++;

    return Branch::create($attrs + ['name' => "Sucursal país {$n}", 'company_id' => Company::factory()->create()->id]);
}

it('una sucursal nueva nace en Paraguay', function () {
    $branch = countryBranch();

    expect($branch->fresh()->country)->toBe('Paraguay')
        ->and($branch->isForeign())->toBeFalse();
});

it('una sucursal de otro país conserva el teléfono internacional y una paraguaya lo normaliza', function () {
    $chile = countryBranch(['country' => 'Chile', 'phone' => '  +56 9  1234 5678 ']);
    $local = countryBranch(['phone' => '0981 123-456']);

    expect($chile->fresh()->phone)->toBe('+56 9 1234 5678')
        ->and($chile->isForeign())->toBeTrue()
        ->and($local->fresh()->phone)->toBe('0981123456');
});

it('phones:normalize no toca el teléfono de una sucursal fuera de Paraguay', function () {
    $chile = countryBranch(['country' => 'Chile', 'phone' => '+56 9 1234 5678']);

    $this->artisan('phones:normalize')->assertSuccessful();

    expect($chile->fresh()->phone)->toBe('+56 9 1234 5678');
});

it('crea una sucursal en Chile con la ciudad escrita a mano y teléfono internacional', function () {
    countryAdmin();
    $company = Company::factory()->create();

    Livewire::test(CreateBranch::class)
        ->fillForm([
            'company_id' => $company->id,
            'name' => 'Santiago',
            'country' => 'Chile',
            'city' => 'Santiago',
            'phone' => '+56 9 1234 5678',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $branch = Branch::where('name', 'Santiago')->first();

    expect($branch->country)->toBe('Chile')
        ->and($branch->city)->toBe('Santiago')
        ->and($branch->phone)->toBe('+56 9 1234 5678');
});

it('fuera de Paraguay el teléfono exige el prefijo internacional y en Paraguay el formato local', function () {
    countryAdmin();
    $company = Company::factory()->create();

    Livewire::test(CreateBranch::class)
        ->fillForm(['company_id' => $company->id, 'name' => 'Sin prefijo', 'country' => 'Chile', 'phone' => '912345678'])
        ->call('create')
        ->assertHasFormErrors(['phone']);

    Livewire::test(CreateBranch::class)
        ->fillForm(['company_id' => $company->id, 'name' => 'Con prefijo en PY', 'country' => 'Paraguay', 'phone' => '+56 9 1234 5678'])
        ->call('create')
        ->assertHasFormErrors(['phone']);
});

it('con un país distinto de Paraguay se oculta el departamento', function () {
    countryAdmin();

    Livewire::test(CreateBranch::class)
        ->assertFormFieldIsVisible('department')
        ->fillForm(['country' => 'Chile'])
        ->assertFormFieldIsHidden('department');
});

it('la columna y el filtro de país solo aparecen si hay una sucursal fuera de Paraguay', function () {
    countryAdmin();
    countryBranch();

    $table = Livewire::test(ListBranches::class)->instance()->getTable();
    expect($table->getColumn('country')->isVisible())->toBeFalse()
        ->and($table->getFilter('country')->isVisible())->toBeFalse();

    countryBranch(['country' => 'Chile']);

    $table = Livewire::test(ListBranches::class)->instance()->getTable();
    expect($table->getColumn('country')->isVisible())->toBeTrue()
        ->and($table->getFilter('country')->isVisible())->toBeTrue();
});

it('la exportación suma la columna País solo con sucursales fuera de Paraguay', function () {
    $company = Company::factory()->create();
    countryBranch(['company_id' => $company->id]);

    expect((new BranchesExport($company->id))->headings())->not->toContain('País');

    $chile = countryBranch(['company_id' => $company->id, 'country' => 'Chile', 'city' => 'Santiago']);
    $export = new BranchesExport($company->id);

    expect($export->headings())->toContain('País')
        ->and($export->map($chile))->toContain('Chile');
});

it('el cambio de país queda en el historial de la sucursal', function () {
    config(['audit.console' => true]);
    $branch = countryBranch();

    $branch->update(['country' => 'Chile']);

    expect($branch->audits()->latest()->first()->new_values)->toHaveKey('country');
});
