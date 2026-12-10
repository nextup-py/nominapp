<?php

use App\Filament\Resources\WarningResource;
use App\Filament\Resources\WarningResource\Pages\CreateWarning;
use App\Filament\Resources\WarningResource\Pages\EditWarning;
use App\Filament\Resources\WarningResource\Pages\ViewWarning;
use App\Models\EmployeeDeduction;
use App\Models\User;
use App\Models\Warning;
use App\Models\WarningSuspensionDay;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

require_once __DIR__.'/../Support/SuspensionHelpers.php';

/** Amonestación sin suspensión con la fecha y el tipo dados (la fecha es relativa a hoy, en días). */
function warnCancelWarning(int $employeeId, int $daysAgo = 5, string $type = 'written'): Warning
{
    return Warning::create([
        'employee_id' => $employeeId,
        'type' => $type,
        'reason' => 'tardanza',
        'description' => 'Hecho de prueba',
        'issued_at' => Carbon::today()->subDays($daysAgo)->toDateString(),
        'issued_by_id' => User::factory()->create()->id,
    ]);
}

/** Usuario con los permisos dados. */
function warnCancelUser(array $permissions): User
{
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $role = Role::create(['name' => 'Rol WC '.uniqid(), 'guard_name' => 'web']);
    $role->syncPermissions($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

// ─── Anulación ──────────────────────────────────────────────────────────────

it('exige el motivo para anular y no cambia nada sin él', function () {
    $warning = warnCancelWarning(makeSuspEmployee()->id);

    $result = $warning->cancel('   ');

    expect($result['success'])->toBeFalse()
        ->and($warning->fresh()->isCancelled())->toBeFalse();
});

it('anula guardando motivo, quién y cuándo y conserva el registro', function () {
    $user = User::factory()->create();
    $warning = warnCancelWarning(makeSuspEmployee()->id);

    $result = $warning->cancel('  Se cargó al empleado equivocado ', $user->id);
    $fresh = $warning->fresh();

    expect($result['success'])->toBeTrue()
        ->and($fresh->isCancelled())->toBeTrue()
        ->and($fresh->cancel_reason)->toBe('Se cargó al empleado equivocado')
        ->and($fresh->cancelled_by_id)->toBe($user->id)
        ->and($fresh->cancelled_at)->not->toBeNull()
        ->and(Warning::count())->toBe(1);
});

it('no se puede anular dos veces', function () {
    $warning = warnCancelWarning(makeSuspEmployee()->id);
    $warning->cancel('Primera');

    expect($warning->cancel('Segunda')['success'])->toBeFalse()
        ->and($warning->fresh()->cancel_reason)->toBe('Primera');
});

it('al anular una amonestación con suspensión elimina sus descuentos', function () {
    $employee = makeSuspEmployee();
    $warning = makeSuspWarning($employee, 2);

    expect(EmployeeDeduction::count())->toBe(2);

    $warning->cancel('Error de carga');

    expect(EmployeeDeduction::count())->toBe(0)
        ->and(WarningSuspensionDay::count())->toBe(0);
});

it('no anula si la suspensión ya tiene nómina de esas fechas', function () {
    $employee = makeSuspEmployee();
    $warning = makeSuspWarning($employee, 2);
    makeSuspPayroll($employee);

    $result = $warning->cancel('Error de carga');

    expect($result['success'])->toBeFalse()
        ->and($warning->fresh()->isCancelled())->toBeFalse()
        ->and(EmployeeDeduction::count())->toBe(2);
});

// ─── Guarda de eliminación ──────────────────────────────────────────────────

it('solo se elimina lo que nunca tuvo efecto', function () {
    $employee = makeSuspEmployee();

    $plain = warnCancelWarning($employee->id);
    expect($plain->deletionBlocker())->toBeNull();
    $plain->delete();
    expect(Warning::count())->toBe(0);

    $withDocument = warnCancelWarning($employee->id);
    $withDocument->update(['document_path' => 'warnings/firmada.pdf']);
    expect($withDocument->deletionBlocker())->not->toBeNull()
        ->and(fn () => $withDocument->delete())->toThrow(DomainException::class);

    $cancelled = warnCancelWarning($employee->id);
    $cancelled->cancel('Error');
    expect(fn () => $cancelled->fresh()->delete())->toThrow(DomainException::class);

    $withSuspension = makeSuspWarning($employee, 2);
    expect(fn () => $withSuspension->delete())->toThrow(DomainException::class);

    expect(Warning::count())->toBe(3);
});

it('scopeActive deja afuera las anuladas', function () {
    $employee = makeSuspEmployee();
    $vigente = warnCancelWarning($employee->id);
    warnCancelWarning($employee->id)->cancel('Error');

    expect(Warning::active()->pluck('id')->all())->toBe([$vigente->id]);
});

// ─── Antecedentes ───────────────────────────────────────────────────────────

it('resume las amonestaciones vigentes de los últimos 12 meses', function () {
    $employee = makeSuspEmployee();
    warnCancelWarning($employee->id, 10, 'verbal');
    warnCancelWarning($employee->id, 40, 'written');
    warnCancelWarning($employee->id, 90, 'written');
    warnCancelWarning($employee->id, 500, 'severe');
    warnCancelWarning($employee->id, 20, 'severe')->cancel('Error');

    $summary = Warning::recentSummaryFor($employee->id);

    expect($summary['total'])->toBe(3)
        ->and($summary['by_type'])->toBe(['verbal' => 1, 'written' => 2])
        ->and($summary['last_date']->toDateString())->toBe(Carbon::today()->subDays(10)->toDateString());
});

it('los antecedentes ignoran la amonestación que se está editando', function () {
    $employee = makeSuspEmployee();
    $first = warnCancelWarning($employee->id, 10);
    warnCancelWarning($employee->id, 30);

    expect(Warning::recentSummaryFor($employee->id, $first->id)['total'])->toBe(1)
        ->and(Warning::describeRecentSummary(makeSuspEmployee()->id))->toBeNull();
});

it('el formulario muestra los antecedentes del empleado elegido', function () {
    warnCancelUser(['view_any_warning', 'view_warning', 'create_warning']);
    $employee = makeSuspEmployee();

    Livewire::test(CreateWarning::class)
        ->fillForm(['employee_id' => $employee->id])
        ->assertSee('Sin amonestaciones vigentes');

    warnCancelWarning($employee->id, 12, 'written');

    Livewire::test(CreateWarning::class)
        ->fillForm(['employee_id' => $employee->id])
        ->assertSee('1 amonestación vigente');
});

// ─── Pantallas ──────────────────────────────────────────────────────────────

it('el alta usa la fecha de emisión elegida y no admite fechas futuras', function () {
    warnCancelUser(['view_any_warning', 'view_warning', 'create_warning']);
    $employee = makeSuspEmployee();

    $data = ['employee_id' => $employee->id, 'type' => 'verbal', 'reason' => 'tardanza', 'description' => 'Hecho'];

    Livewire::test(CreateWarning::class)
        ->fillForm($data + ['issued_at' => Carbon::today()->addDay()->toDateString()])
        ->call('create')
        ->assertHasFormErrors(['issued_at']);

    Livewire::test(CreateWarning::class)
        ->fillForm($data + ['issued_at' => '2026-09-15'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Warning::first()->issued_at->toDateString())->toBe('2026-09-15');
});

it('anula desde la ficha con el permiso de anular y deja el motivo', function () {
    $user = warnCancelUser(['view_any_warning', 'view_warning', 'cancel_warning']);
    $warning = warnCancelWarning(makeSuspEmployee()->id);

    Livewire::test(ViewWarning::class, ['record' => $warning->getKey()])
        ->assertActionVisible('cancel_warning')
        ->callAction('cancel_warning', ['reason' => 'Error de carga'])
        ->assertNotified('Amonestación anulada');

    $fresh = $warning->fresh();

    expect($fresh->isCancelled())->toBeTrue()
        ->and($fresh->cancelled_by_id)->toBe($user->id)
        ->and($fresh->cancel_reason)->toBe('Error de carga');
});

it('oculta anular sin el permiso y en una amonestación ya anulada', function () {
    warnCancelUser(['view_any_warning', 'view_warning']);
    $warning = warnCancelWarning(makeSuspEmployee()->id);

    Livewire::test(ViewWarning::class, ['record' => $warning->getKey()])
        ->assertActionHidden('cancel_warning');

    warnCancelUser(['view_any_warning', 'view_warning', 'cancel_warning']);
    $warning->cancel('Error');

    Livewire::test(ViewWarning::class, ['record' => $warning->getKey()])
        ->assertActionHidden('cancel_warning')
        ->assertSee('Error');
});

it('una amonestación anulada no se edita', function () {
    warnCancelUser(['view_any_warning', 'view_warning', 'update_warning']);
    $warning = warnCancelWarning(makeSuspEmployee()->id);

    expect(WarningResource::canEdit($warning))->toBeTrue();

    $warning->cancel('Error');

    expect(WarningResource::canEdit($warning->fresh()))->toBeFalse();
});

it('la edición ofrece eliminar solo si la amonestación nunca tuvo efecto', function () {
    warnCancelUser(['view_any_warning', 'view_warning', 'update_warning', 'delete_warning']);
    $employee = makeSuspEmployee();
    $plain = warnCancelWarning($employee->id);
    $withDocument = warnCancelWarning($employee->id);
    $withDocument->update(['document_path' => 'warnings/firmada.pdf']);

    Livewire::test(EditWarning::class, ['record' => $plain->getKey()])->assertActionVisible('delete');
    Livewire::test(EditWarning::class, ['record' => $withDocument->getKey()])->assertActionHidden('delete');
});
