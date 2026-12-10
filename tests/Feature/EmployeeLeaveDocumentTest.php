<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeLeave;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');

    $this->actingAs($this->admin = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']))));
});

/** Licencia con documento de soporte del empleado nuevo. */
function leaveDocLeave(?string $path = 'employee-leaves/reposo.pdf'): EmployeeLeave
{
    static $n = 9600000;
    $n++;

    $company = Company::create(['name' => "EmpLDoc {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucLDoc {$n}", 'company_id' => $company->id]);
    $employee = Employee::create(['first_name' => 'Doc', 'last_name' => "Reposo{$n}", 'ci' => (string) $n, 'branch_id' => $branch->id, 'status' => 'active']);

    return EmployeeLeave::create([
        'employee_id' => $employee->id, 'type' => 'medical_leave', 'start_date' => '2026-11-02', 'end_date' => '2026-11-04',
        'status' => 'pending', 'document_path' => $path,
    ]);
}

it('sirve el documento desde el disco privado sin dejarlo en caché', function () {
    $leave = leaveDocLeave();
    Storage::disk('local')->put($leave->document_path, 'contenido del reposo');

    $response = $this->get(route('employee-leaves.document', $leave));

    $response->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('responde 404 si la licencia no tiene documento o el archivo falta', function () {
    $this->get(route('employee-leaves.document', leaveDocLeave(null)))->assertNotFound();
    $this->get(route('employee-leaves.document', leaveDocLeave()))->assertNotFound();
});

it('sirve igual, y autenticado, un documento que todavía está en el disco público', function () {
    $leave = leaveDocLeave();
    Storage::disk('public')->put($leave->document_path, 'viejo');

    $this->get(route('employee-leaves.document', $leave))->assertOk();
});

it('niega el documento a quien no puede ver la licencia y a un invitado', function () {
    $leave = leaveDocLeave();
    Storage::disk('local')->put($leave->document_path, 'x');

    $this->actingAs(User::factory()->create())
        ->get(route('employee-leaves.document', $leave))
        ->assertForbidden();

    auth()->logout();

    $this->get(route('employee-leaves.document', $leave))->assertRedirect();
});

it('lo ve quien tiene permiso de ver licencias', function () {
    $leave = leaveDocLeave();
    Storage::disk('local')->put($leave->document_path, 'x');

    $user = User::factory()->create();
    $user->givePermissionTo(collect(['view_employee_leave', 'view_any_employee_leave'])->map(fn ($name) => Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']))->all());

    $this->actingAs($user)->get(route('employee-leaves.document', $leave))->assertOk();
});

it('al eliminar la licencia se borra su documento', function () {
    $leave = leaveDocLeave();
    Storage::disk('local')->put($leave->document_path, 'x');
    Storage::disk('public')->put($leave->document_path, 'copia vieja');

    $leave->delete();

    expect(Storage::disk('local')->exists('employee-leaves/reposo.pdf'))->toBeFalse()
        ->and(Storage::disk('public')->exists('employee-leaves/reposo.pdf'))->toBeFalse();
});

it('la migración mueve los documentos al disco privado y es idempotente', function () {
    $moved = leaveDocLeave('employee-leaves/mover.pdf');
    $already = leaveDocLeave('employee_leaves/ya-privado.pdf');
    $missing = leaveDocLeave('employee-leaves/no-existe.pdf');

    Storage::disk('public')->put('employee-leaves/mover.pdf', 'a mover');
    Storage::disk('local')->put('employee_leaves/ya-privado.pdf', 'privado');

    $migration = require database_path('migrations/2026_12_22_110000_move_leave_documents_to_private_disk.php');
    $migration->up();
    $migration->up();

    expect(Storage::disk('local')->get('employee-leaves/mover.pdf'))->toBe('a mover')
        ->and(Storage::disk('public')->exists('employee-leaves/mover.pdf'))->toBeFalse()
        ->and(Storage::disk('local')->get('employee_leaves/ya-privado.pdf'))->toBe('privado')
        ->and(Storage::disk('local')->exists('employee-leaves/no-existe.pdf'))->toBeFalse()
        ->and([$moved->id, $already->id, $missing->id])->each->toBeInt();
});
