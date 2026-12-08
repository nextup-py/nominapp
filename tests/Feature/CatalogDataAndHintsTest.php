<?php

use App\Filament\Resources\DeductionResource\Pages\CreateDeduction;
use App\Models\Deduction;
use App\Models\Perception;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('detecta un nombre igual o parecido sin importar tildes ni mayúsculas', function (string $typed, bool $similar) {
    Perception::create(['name' => 'Bonificación por Desempeño', 'code' => 'BON-DES', 'type' => 'other', 'calculation' => 'fixed', 'amount' => 1000, 'is_active' => true]);

    expect(Perception::findSimilarName($typed) !== null)->toBe($similar);
})->with([
    'igual sin tildes' => ['bonificacion por desempeno', true],
    'una letra distinta' => ['Bonificacion por Desempenio', true],
    'contenido' => ['Bonificación por Desempeño trimestral', true],
    'otro concepto' => ['Viático de transporte', false],
    'vacío' => ['', false],
]);

it('no se avisa a sí mismo al editar', function () {
    $perception = Perception::create(['name' => 'Aguinaldo extra', 'code' => 'AG-EX', 'type' => 'other', 'calculation' => 'fixed', 'amount' => 1000, 'is_active' => true]);

    expect(Perception::findSimilarName('Aguinaldo extra', $perception->id))->toBeNull()
        ->and(Perception::similarNameHint('Aguinaldo extra'))->toContain('Aguinaldo extra');
});

it('perceptions:sync-ips-flag corrige solo lo que la regla del tipo fija', function () {
    $salary = Perception::create(['name' => 'Comisión', 'code' => 'COM', 'type' => 'salary', 'calculation' => 'fixed', 'amount' => 1000, 'is_active' => true]);
    $viatico = Perception::create(['name' => 'Viático', 'code' => 'VIA', 'type' => 'viaticos', 'calculation' => 'fixed', 'amount' => 1000, 'is_active' => true]);
    $other = Perception::create(['name' => 'Otro', 'code' => 'OTR', 'type' => 'other', 'calculation' => 'fixed', 'amount' => 1000, 'is_active' => true, 'affects_ips' => false]);

    // El guardado fuerza el valor por tipo: se deja el dato viejo con una escritura directa.
    Perception::query()->whereKey($salary->id)->update(['affects_ips' => false]);
    Perception::query()->whereKey($viatico->id)->update(['affects_ips' => true]);

    Artisan::call('perceptions:sync-ips-flag', ['--dry-run' => true]);
    expect((bool) $salary->fresh()->affects_ips)->toBeFalse();

    Artisan::call('perceptions:sync-ips-flag');

    expect((bool) $salary->fresh()->affects_ips)->toBeTrue()
        ->and((bool) $viatico->fresh()->affects_ips)->toBeFalse()
        ->and((bool) $other->fresh()->affects_ips)->toBeFalse();
});

it('exige confirmar al marcar una deducción nueva como obligatoria', function () {
    foreach (['view_any_deduction', 'create_deduction'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }
    $role = Role::create(['name' => 'Rol catálogo', 'guard_name' => 'web']);
    $role->syncPermissions(['view_any_deduction', 'create_deduction']);
    $user = User::factory()->create();
    $user->assignRole($role);
    $this->actingAs($user);

    $data = [
        'name' => 'Seguro obligatorio', 'code' => 'SEG-OB', 'type' => 'voluntary', 'calculation' => 'fixed',
        'amount' => 25000, 'is_mandatory' => true, 'is_active' => true,
    ];

    Livewire::test(CreateDeduction::class)
        ->fillForm($data)
        ->call('create')
        ->assertHasFormErrors(['confirm_mandatory']);

    expect(Deduction::where('code', 'SEG-OB')->exists())->toBeFalse();

    Livewire::test(CreateDeduction::class)
        ->fillForm($data + ['confirm_mandatory' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Deduction::where('code', 'SEG-OB')->value('is_mandatory'))->toBeTruthy();
});
