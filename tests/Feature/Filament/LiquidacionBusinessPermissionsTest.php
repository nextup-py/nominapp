<?php

use App\Filament\Resources\LiquidacionResource\Pages\ListLiquidaciones;
use App\Filament\Resources\LiquidacionResource\Pages\ViewLiquidacion;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Liquidacion;
use App\Models\Position;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * Crea un empleado con contrato activo, aislado por CI incremental,
 * para pruebas de permisos de negocio de Liquidación.
 */
function makeLiquidacionPermTestEmployee(): Employee
{
    static $ci = 9500000;
    $n = $ci++;

    $company = Company::create(['name' => "EmpLiqPerm {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucLiqPerm {$n}", 'company_id' => $company->id]);
    $department = Department::create(['name' => "DepLiqPerm {$n}", 'company_id' => $company->id]);
    $position = Position::create(['name' => "PosLiqPerm {$n}", 'department_id' => $department->id]);

    $employee = Employee::create([
        'first_name' => 'Test',
        'last_name' => 'LiqPerm',
        'ci' => (string) $n,
        'email' => "liqperm{$n}@test.com",
        'branch_id' => $branch->id,
        'status' => 'active',
    ]);

    Contract::create([
        'employee_id' => $employee->id,
        'type' => 'indefinido',
        'start_date' => Carbon::now()->subYears(3),
        'salary_type' => 'mensual',
        'salary' => 2_550_000,
        'position_id' => $position->id,
        'department_id' => $department->id,
        'status' => 'active',
    ]);

    return $employee->fresh();
}

/**
 * Crea una Liquidación en el estado indicado, siguiendo los campos
 * requeridos reales (ver tests/Feature/LiquidacionServiceTest.php::makeLiquidacion).
 */
function makeLiquidacionPermTest(string $status): Liquidacion
{
    $employee = makeLiquidacionPermTestEmployee();

    return Liquidacion::create([
        'employee_id' => $employee->id,
        'termination_date' => Carbon::create(2026, 3, 15)->toDateString(),
        'termination_type' => 'unjustified_dismissal',
        'preaviso_otorgado' => false,
        'hire_date' => Carbon::now()->subYears(3)->toDateString(),
        'base_salary' => 2_550_000,
        'daily_salary' => round(2_550_000 / 30, 2),
        'salary_type' => 'mensual',
        'status' => $status,
    ]);
}

/**
 * Crea un usuario autenticado con un rol de prueba que tiene exactamente
 * los permisos indicados (aislado, no depende de los roles sembrados).
 */
function actingAsWithLiquidacionPerms(array $permissions): User
{
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $role = Role::create(['name' => 'Test Role '.uniqid(), 'guard_name' => 'web']);
    $role->syncPermissions($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);

    test()->actingAs($user);

    return $user;
}

it('oculta calcular en ViewLiquidacion sin el permiso calculate_liquidacion', function () {
    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion']);
    $liquidacion = makeLiquidacionPermTest('draft');

    Livewire::test(ViewLiquidacion::class, ['record' => $liquidacion->getRouteKey()])
        ->assertActionHidden('calculate');
});

it('muestra calcular en ViewLiquidacion con el permiso calculate_liquidacion y estado draft', function () {
    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion', 'calculate_liquidacion']);
    $liquidacion = makeLiquidacionPermTest('draft');

    Livewire::test(ViewLiquidacion::class, ['record' => $liquidacion->getRouteKey()])
        ->assertActionVisible('calculate');
});

it('oculta recalcular en ViewLiquidacion sin el permiso calculate_liquidacion', function () {
    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion']);
    $liquidacion = makeLiquidacionPermTest('calculated');

    Livewire::test(ViewLiquidacion::class, ['record' => $liquidacion->getRouteKey()])
        ->assertActionHidden('recalculate');
});

it('muestra recalcular en ViewLiquidacion con el permiso calculate_liquidacion y estado calculated', function () {
    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion', 'calculate_liquidacion']);
    $liquidacion = makeLiquidacionPermTest('calculated');

    Livewire::test(ViewLiquidacion::class, ['record' => $liquidacion->getRouteKey()])
        ->assertActionVisible('recalculate');
});

it('oculta cerrar en ViewLiquidacion sin el permiso close_liquidacion', function () {
    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion']);
    $liquidacion = makeLiquidacionPermTest('calculated');

    Livewire::test(ViewLiquidacion::class, ['record' => $liquidacion->getRouteKey()])
        ->assertActionHidden('close');
});

it('muestra cerrar en ViewLiquidacion con el permiso close_liquidacion y estado calculated', function () {
    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion', 'close_liquidacion']);
    $liquidacion = makeLiquidacionPermTest('calculated');

    Livewire::test(ViewLiquidacion::class, ['record' => $liquidacion->getRouteKey()])
        ->assertActionVisible('close');
});

it('oculta exportar en ListLiquidaciones sin el permiso export_liquidacion', function () {
    actingAsWithLiquidacionPerms(['view_any_liquidacion']);

    Livewire::test(ListLiquidaciones::class)
        ->assertActionHidden('export_excel');
});

it('muestra exportar en ListLiquidaciones con el permiso export_liquidacion', function () {
    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'export_liquidacion']);

    Livewire::test(ListLiquidaciones::class)
        ->assertActionVisible('export_excel');
});

// ─── Finiquito: PDF privado y constancia firmada ─────────────────────────────

it('abre el PDF del finiquito desde el disco privado, sin caché', function () {
    Storage::fake('local');
    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion']);
    $liquidacion = makeLiquidacionPermTest('calculated');
    Storage::disk('local')->put('liquidaciones/finiquito.pdf', 'pdf');
    $liquidacion->update(['pdf_path' => 'liquidaciones/finiquito.pdf']);

    $response = test()->get(route('liquidaciones.download', $liquidacion))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('sirve autenticado el PDF que todavía está en el disco público y da 404 si falta', function () {
    Storage::fake('local');
    Storage::fake('public');
    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion']);
    $liquidacion = makeLiquidacionPermTest('calculated');
    $liquidacion->update(['pdf_path' => 'liquidaciones/viejo.pdf']);

    test()->get(route('liquidaciones.download', $liquidacion))->assertNotFound();

    Storage::disk('public')->put('liquidaciones/viejo.pdf', 'pdf');

    test()->get(route('liquidaciones.download', $liquidacion))->assertOk();
});

it('no entrega el PDF ni el finiquito firmado sin el permiso de ver', function () {
    actingAsWithLiquidacionPerms(['view_any_liquidacion']);
    $liquidacion = makeLiquidacionPermTest('calculated');

    test()->get(route('liquidaciones.download', $liquidacion))->assertForbidden();
    test()->get(route('liquidaciones.signed', $liquidacion))->assertForbidden();
});

it('abre el finiquito firmado desde el disco privado y da 404 si no hay archivo', function () {
    Storage::fake('local');
    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion']);
    $liquidacion = makeLiquidacionPermTest('closed');

    test()->get(route('liquidaciones.signed', $liquidacion))->assertNotFound();

    Storage::disk('local')->put('liquidaciones-firmadas/f.pdf', 'pdf');
    $liquidacion->update(['signed_path' => 'liquidaciones-firmadas/f.pdf']);

    $response = test()->get(route('liquidaciones.signed', $liquidacion))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('sube el finiquito firmado con el permiso de editar y deja quién y cuándo', function () {
    Storage::fake('local');
    $user = actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion', 'update_liquidacion']);
    $liquidacion = makeLiquidacionPermTest('closed');

    Livewire::test(ViewLiquidacion::class, ['record' => $liquidacion->getRouteKey()])
        ->callAction('upload_signed', ['signed' => UploadedFile::fake()->create('finiquito.pdf', 100, 'application/pdf')])
        ->assertHasNoActionErrors();

    $liquidacion->refresh();

    expect($liquidacion->hasSignedVoucher())->toBeTrue()
        ->and($liquidacion->signed_uploaded_by_id)->toBe($user->id)
        ->and($liquidacion->signed_uploaded_at)->not->toBeNull();

    Storage::disk('local')->assertExists($liquidacion->signed_path);
});

it('reemplazar el finiquito firmado borra el archivo anterior', function () {
    Storage::fake('local');
    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion', 'update_liquidacion']);
    $liquidacion = makeLiquidacionPermTest('closed');

    Storage::disk('local')->put('liquidaciones-firmadas/a.pdf', 'a');
    Storage::disk('local')->put('liquidaciones-firmadas/b.pdf', 'b');
    $liquidacion->attachSignedVoucher('liquidaciones-firmadas/a.pdf', null);
    $liquidacion->attachSignedVoucher('liquidaciones-firmadas/b.pdf', null);

    Storage::disk('local')->assertMissing('liquidaciones-firmadas/a.pdf');
    Storage::disk('local')->assertExists('liquidaciones-firmadas/b.pdf');
});

it('oculta subir el finiquito firmado en borrador o sin el permiso de editar', function () {
    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion', 'update_liquidacion']);
    $draft = makeLiquidacionPermTest('draft');

    Livewire::test(ViewLiquidacion::class, ['record' => $draft->getRouteKey()])
        ->assertActionHidden('upload_signed');

    actingAsWithLiquidacionPerms(['view_any_liquidacion', 'view_liquidacion']);
    $closed = makeLiquidacionPermTest('closed');

    Livewire::test(ViewLiquidacion::class, ['record' => $closed->getRouteKey()])
        ->assertActionHidden('upload_signed');
});

it('la migración mueve los PDF de liquidaciones al disco privado y es idempotente', function () {
    Storage::fake('local');
    Storage::fake('public');
    $liquidacion = makeLiquidacionPermTest('calculated');
    Storage::disk('public')->put('liquidaciones/m.pdf', 'pdf');
    $liquidacion->update(['pdf_path' => 'liquidaciones/m.pdf']);

    $migration = require database_path('migrations/2026_12_23_120000_move_liquidacion_pdfs_to_private_disk.php');
    $migration->up();
    $migration->up();

    Storage::disk('local')->assertExists('liquidaciones/m.pdf');
    Storage::disk('public')->assertMissing('liquidaciones/m.pdf');
});
