<?php

use App\Filament\Resources\WarningResource\Pages\ListWarnings;
use App\Filament\Resources\WarningResource\Pages\ViewWarning;
use App\Models\User;
use App\Models\Warning;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

require_once __DIR__.'/../Support/SuspensionHelpers.php';

/** Amonestación del tipo dado, opcionalmente con suspensión, documento firmado o anulada. */
function warnScreenWarning(int $employeeId, string $type = 'written', array $extra = []): Warning
{
    return Warning::create(array_merge([
        'employee_id' => $employeeId,
        'type' => $type,
        'reason' => 'tardanza',
        'description' => 'Hecho de prueba',
        'issued_at' => Carbon::today()->subDays(3)->toDateString(),
        'issued_by_id' => User::factory()->create()->id,
    ], $extra));
}

/** Usuario con los permisos dados, ya autenticado. */
function warnScreenUser(array $permissions): User
{
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $role = Role::create(['name' => 'Rol WS '.uniqid(), 'guard_name' => 'web']);
    $role->syncPermissions($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

// ─── Documento firmado: disco privado y ruta autenticada ────────────────────

it('sirve el documento firmado desde el disco privado, sin caché', function () {
    Storage::fake(Warning::SIGNED_DISK);
    warnScreenUser(['view_any_warning', 'view_warning']);
    $warning = warnScreenWarning(makeSuspEmployee()->id, 'written', ['document_path' => 'warnings/firmada.pdf']);
    Storage::disk(Warning::SIGNED_DISK)->put('warnings/firmada.pdf', '%PDF-1.4 prueba');

    $response = $this->get(route('warnings.signed', $warning))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('da 404 si el documento firmado no existe o la amonestación no tiene', function () {
    Storage::fake(Warning::SIGNED_DISK);
    Storage::fake('public');
    warnScreenUser(['view_any_warning', 'view_warning']);
    $conArchivoFaltante = warnScreenWarning(makeSuspEmployee()->id, 'written', ['document_path' => 'warnings/nada.pdf']);
    $sinDocumento = warnScreenWarning(makeSuspEmployee()->id);

    $this->get(route('warnings.signed', $conArchivoFaltante))->assertNotFound();
    $this->get(route('warnings.signed', $sinDocumento))->assertNotFound();
});

it('sirve autenticado un documento que todavía está en el disco público', function () {
    Storage::fake(Warning::SIGNED_DISK);
    Storage::fake('public');
    warnScreenUser(['view_any_warning', 'view_warning']);
    $warning = warnScreenWarning(makeSuspEmployee()->id, 'written', ['document_path' => 'warnings/vieja.pdf']);
    Storage::disk('public')->put('warnings/vieja.pdf', '%PDF-1.4 vieja');

    $this->get(route('warnings.signed', $warning))->assertOk();
});

it('exige permiso de ver la amonestación para abrir el documento firmado', function () {
    Storage::fake(Warning::SIGNED_DISK);
    warnScreenUser([]);
    $warning = warnScreenWarning(makeSuspEmployee()->id, 'written', ['document_path' => 'warnings/firmada.pdf']);
    Storage::disk(Warning::SIGNED_DISK)->put('warnings/firmada.pdf', '%PDF-1.4 prueba');

    $this->get(route('warnings.signed', $warning))->assertForbidden();
});

it('la migración mueve los documentos del disco público al privado y es idempotente', function () {
    Storage::fake('public');
    Storage::fake('local');
    $warning = warnScreenWarning(makeSuspEmployee()->id, 'written', ['document_path' => 'warnings/mover.pdf']);
    Storage::disk('public')->put('warnings/mover.pdf', '%PDF-1.4 mover');

    $migration = require base_path('database/migrations/2026_12_26_100000_move_warning_documents_to_private_disk.php');
    $migration->up();
    $migration->up();

    expect(Storage::disk('local')->exists('warnings/mover.pdf'))->toBeTrue()
        ->and(Storage::disk('public')->exists('warnings/mover.pdf'))->toBeFalse()
        ->and($warning->fresh()->document_path)->toBe('warnings/mover.pdf');
});

// ─── Pestañas por estado ────────────────────────────────────────────────────

it('las pestañas separan vigentes, con suspensión, sin firmar y anuladas con sus conteos', function () {
    warnScreenUser(['view_any_warning', 'view_warning']);
    $employee = makeSuspEmployee();

    $vigente = warnScreenWarning($employee->id, 'verbal');
    $sinFirmar = warnScreenWarning($employee->id, 'written');
    $firmada = warnScreenWarning($employee->id, 'severe', ['document_path' => 'warnings/f.pdf']);
    $conSuspension = makeSuspWarning($employee, 2);
    $anulada = warnScreenWarning($employee->id, 'written');
    $anulada->cancel('Error de carga');

    $component = Livewire::test(ListWarnings::class);
    $tabs = $component->instance()->getTabs();

    expect($component->instance()->getDefaultActiveTab())->toBe('active')
        ->and($tabs['active']->getBadge())->toBe(4)
        ->and($tabs['with_suspension']->getBadge())->toBe(1)
        ->and($tabs['unsigned']->getBadge())->toBe(2)
        ->and($tabs['cancelled']->getBadge())->toBe(1)
        ->and($tabs['all']->getBadge())->toBe(5);

    $component->assertCanSeeTableRecords([$vigente, $sinFirmar, $firmada, $conSuspension])
        ->assertCanNotSeeTableRecords([$anulada]);

    $component->set('activeTab', 'cancelled')
        ->assertCanSeeTableRecords([$anulada])
        ->assertCanNotSeeTableRecords([$vigente]);

    $component->set('activeTab', 'with_suspension')
        ->assertCanSeeTableRecords([$conSuspension])
        ->assertCanNotSeeTableRecords([$vigente, $sinFirmar]);

    $component->set('activeTab', 'unsigned')
        ->assertCanSeeTableRecords([$sinFirmar, $conSuspension])
        ->assertCanNotSeeTableRecords([$vigente, $firmada, $anulada]);

    $component->set('activeTab', 'all')
        ->assertCanSeeTableRecords([$vigente, $anulada]);
});

// ─── Acciones agrupadas ─────────────────────────────────────────────────────

it('la ficha muestra el documento firmado solo si existe y mantiene anular y descargar', function () {
    warnScreenUser(['view_any_warning', 'view_warning', 'cancel_warning']);
    $sin = warnScreenWarning(makeSuspEmployee()->id);
    $con = warnScreenWarning(makeSuspEmployee()->id, 'written', ['document_path' => 'warnings/f.pdf']);

    Livewire::test(ViewWarning::class, ['record' => $sin->getKey()])
        ->assertActionHidden('download_signed')
        ->assertActionVisible('export_pdf')
        ->assertActionVisible('cancel_warning');

    Livewire::test(ViewWarning::class, ['record' => $con->getKey()])
        ->assertActionVisible('download_signed')
        ->assertSee('Abrir documento firmado');
});
