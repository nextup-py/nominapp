<?php

use App\Filament\Pages\AdvanceReport;
use App\Filament\Resources\AdvanceResource\Pages\ViewAdvance;
use App\Models\Advance;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\ActionGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * Crea un empleado con contrato activo para tests de permisos de negocio de Advance.
 */
function makeAdvancePermEmployee(): Employee
{
    static $ci = 9200000;
    $n = $ci++;

    $company = Company::create(['name' => "EmpAdvPerm {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucAdvPerm {$n}", 'company_id' => $company->id]);
    $department = Department::create(['name' => "DepAdvPerm {$n}", 'company_id' => $company->id]);
    $position = Position::create(['name' => "PosAdvPerm {$n}", 'department_id' => $department->id]);

    $employee = Employee::create([
        'first_name' => 'Test',
        'last_name' => 'AdvPerm',
        'ci' => (string) $n,
        'email' => "advperm{$n}@test.com",
        'branch_id' => $branch->id,
        'status' => 'active',
    ]);

    Contract::create([
        'employee_id' => $employee->id,
        'type' => 'indefinido',
        'start_date' => Carbon::now()->subYear(),
        'salary_type' => 'mensual',
        'salary' => 2_550_000,
        'payroll_type' => 'monthly',
        'position_id' => $position->id,
        'department_id' => $department->id,
        'status' => 'active',
    ]);

    return $employee->fresh();
}

/**
 * Crea un adelanto en el estado dado para el empleado.
 */
function makeAdvancePermAdvance(Employee $employee, string $status = 'pending'): Advance
{
    return Advance::create([
        'employee_id' => $employee->id,
        'amount' => 500_000,
        'status' => $status,
        'payment_method' => 'transfer',
    ]);
}

/**
 * Autentica un usuario con un rol de prueba que tiene los permisos CRUD de Advance
 * (necesarios para acceder al recurso) más los permisos de negocio indicados.
 *
 * @param  array<int, string>  $businessPermissions
 */
function actingAsAdvancePermUser(array $businessPermissions, bool $withCrud = true): User
{
    $crud = $withCrud ? ['view_any_advance', 'view_advance'] : [];

    foreach (array_merge($crud, $businessPermissions) as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $role = Role::create(['name' => 'Test Role '.uniqid(), 'guard_name' => 'web']);
    $role->syncPermissions(array_merge($crud, $businessPermissions));

    $user = User::factory()->create();
    $user->assignRole($role);

    test()->actingAs($user);

    return $user;
}

// ─── approve_advance ───────────────────────────────────────────────────────

it('oculta la acción de aprobar adelanto sin el permiso approve_advance', function () {
    actingAsAdvancePermUser([]);
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'pending');

    Livewire::test(ViewAdvance::class, ['record' => $advance->getRouteKey()])
        ->assertActionHidden('approve');
});

it('muestra la acción de aprobar adelanto con el permiso approve_advance', function () {
    actingAsAdvancePermUser(['approve_advance']);
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'pending');

    Livewire::test(ViewAdvance::class, ['record' => $advance->getRouteKey()])
        ->assertActionVisible('approve');
});

// ─── reject_advance ────────────────────────────────────────────────────────

it('oculta la acción de rechazar adelanto sin el permiso reject_advance', function () {
    actingAsAdvancePermUser([]);
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'pending');

    Livewire::test(ViewAdvance::class, ['record' => $advance->getRouteKey()])
        ->assertActionHidden('reject');
});

it('muestra la acción de rechazar adelanto con el permiso reject_advance', function () {
    actingAsAdvancePermUser(['reject_advance']);
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'pending');

    Livewire::test(ViewAdvance::class, ['record' => $advance->getRouteKey()])
        ->assertActionVisible('reject');
});

// ─── disburse_advance ──────────────────────────────────────────────────────

it('oculta la acción de desembolsar adelanto sin el permiso disburse_advance', function () {
    actingAsAdvancePermUser([]);
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'approved');

    Livewire::test(ViewAdvance::class, ['record' => $advance->getRouteKey()])
        ->assertActionHidden('mark_disbursed');
});

it('muestra la acción de desembolsar adelanto con el permiso disburse_advance', function () {
    actingAsAdvancePermUser(['disburse_advance']);
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'approved');

    Livewire::test(ViewAdvance::class, ['record' => $advance->getRouteKey()])
        ->assertActionVisible('mark_disbursed');
});

// ─── revert_advance ────────────────────────────────────────────────────────

it('oculta la acción de revertir adelanto sin el permiso revert_advance', function () {
    actingAsAdvancePermUser([]);
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'approved');

    Livewire::test(ViewAdvance::class, ['record' => $advance->getRouteKey()])
        ->assertActionHidden('revert_to_pending');
});

it('muestra la acción de revertir adelanto con el permiso revert_advance', function () {
    actingAsAdvancePermUser(['revert_advance']);
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'approved');

    Livewire::test(ViewAdvance::class, ['record' => $advance->getRouteKey()])
        ->assertActionVisible('revert_to_pending');
});

// ─── cancel_advance ────────────────────────────────────────────────────────

it('oculta la acción de cancelar adelanto sin el permiso cancel_advance', function () {
    actingAsAdvancePermUser([]);
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'pending');

    Livewire::test(ViewAdvance::class, ['record' => $advance->getRouteKey()])
        ->assertActionHidden('cancel');
});

it('muestra la acción de cancelar adelanto con el permiso cancel_advance', function () {
    actingAsAdvancePermUser(['cancel_advance']);
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'pending');

    Livewire::test(ViewAdvance::class, ['record' => $advance->getRouteKey()])
        ->assertActionVisible('cancel');
});

// ─── export_advance ────────────────────────────────────────────────────────

it('oculta la acción de exportar adelantos sin el permiso export_advance', function () {
    actingAsAdvancePermUser(['view_any_advance'], withCrud: false);

    Livewire::test(AdvanceReport::class)
        ->assertActionHidden('export');
});

it('muestra la acción de exportar adelantos con el permiso export_advance', function () {
    actingAsAdvancePermUser(['view_any_advance', 'export_advance'], withCrud: false);

    Livewire::test(AdvanceReport::class)
        ->assertActionVisible('export');
});

// ─── Agrupación de acciones y comprobante privado ──────────────────────────

it('la ficha deja Aprobar y Editar a la vista y agrupa el resto con Cancelar al final', function () {
    actingAsAdvancePermUser(['approve_advance', 'reject_advance', 'cancel_advance']);
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'pending');

    $headerActions = Livewire::test(ViewAdvance::class, ['record' => $advance->getRouteKey()])
        ->instance()->getCachedHeaderActions();

    $group = collect($headerActions)->first(fn ($action) => $action instanceof ActionGroup);

    expect($group)->not->toBeNull()
        ->and($group->getLabel())->toBe('Más acciones')
        ->and(collect($group->getFlatActions())->keys()->last())->toBe('cancel')
        ->and(collect($headerActions)->reject(fn ($action) => $action instanceof ActionGroup)->map->getName()->values()->all())
        ->toBe(['approve', 'mark_disbursed', 'edit']);
});

it('sirve el comprobante de entrega desde el disco privado solo a quien puede ver el adelanto', function () {
    Storage::fake('local');
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'disbursed');
    Storage::disk('local')->put('advances/receipts/c.pdf', '%PDF-1.4');
    $advance->update(['transfer_receipt_path' => 'advances/receipts/c.pdf']);

    actingAsAdvancePermUser([]);
    test()->get(route('advances.receipt', $advance))->assertOk();

    test()->actingAs(User::factory()->create())
        ->get(route('advances.receipt', $advance))
        ->assertForbidden();
});

it('responde 404 si el adelanto no tiene comprobante o el archivo falta', function () {
    Storage::fake('local');
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'disbursed');
    actingAsAdvancePermUser([]);

    test()->get(route('advances.receipt', $advance))->assertNotFound();

    $advance->update(['transfer_receipt_path' => 'advances/receipts/falta.pdf']);
    test()->get(route('advances.receipt', $advance))->assertNotFound();
});

it('al revertir un adelanto entregado borra el comprobante del disco privado', function () {
    Storage::fake('local');
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'disbursed');
    Storage::disk('local')->put('advances/receipts/d.pdf', 'x');
    $advance->update(['transfer_receipt_path' => 'advances/receipts/d.pdf']);

    $advance->revertToApproved();

    Storage::disk('local')->assertMissing('advances/receipts/d.pdf');
    expect($advance->fresh()->transfer_receipt_path)->toBeNull();
});

it('la migración mueve los comprobantes del disco público al privado sin duplicar', function () {
    Storage::fake('local');
    Storage::fake('public');
    $advance = makeAdvancePermAdvance(makeAdvancePermEmployee(), 'disbursed');
    Storage::disk('public')->put('advances/receipts/e.pdf', 'contenido');
    $advance->update(['transfer_receipt_path' => 'advances/receipts/e.pdf']);

    $migration = require database_path('migrations/2026_12_20_110000_move_advance_receipts_to_private_disk.php');
    $migration->up();
    $migration->up();

    Storage::disk('local')->assertExists('advances/receipts/e.pdf');
    Storage::disk('public')->assertMissing('advances/receipts/e.pdf');
});
