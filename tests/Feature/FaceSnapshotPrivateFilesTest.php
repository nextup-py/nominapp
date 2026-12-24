<?php

use App\Filament\Resources\FaceEnrollmentResource\Pages\ListFaceEnrollments;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\FaceEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
});

/** Registro facial de un empleado nuevo, con la ruta de foto indicada. */
function faceSnapEnrollment(?string $path = 'face-snapshots/2026/12/1.jpg'): FaceEnrollment
{
    static $n = 9700000;
    $n++;

    $company = Company::create(['name' => "EmpFS {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucFS {$n}", 'company_id' => $company->id]);
    $employee = Employee::create(['first_name' => 'Rostro', 'last_name' => "Test{$n}", 'ci' => (string) $n, 'branch_id' => $branch->id, 'status' => 'active']);

    return FaceEnrollment::create([
        'employee_id' => $employee->id,
        'token' => null,
        'face_descriptor' => array_fill(0, 128, 0.1),
        'snapshot_path' => $path,
        'source' => 'admin',
        'status' => 'approved',
        'captured_at' => now(),
    ]);
}

/** Usuario con los permisos dados. */
function faceSnapUser(array $permissions): User
{
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $role = Role::create(['name' => 'Rol FS '.uniqid(), 'guard_name' => 'web']);
    $role->syncPermissions($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

// ─── Ruta autenticada ───────────────────────────────────────────────────────

it('sirve la foto desde el disco privado sin dejarla en caché', function () {
    $enrollment = faceSnapEnrollment();
    Storage::disk('local')->put($enrollment->snapshot_path, 'contenido');
    $this->actingAs(faceSnapUser(['view_face_enrollment', 'view_any_face_enrollment']));

    $response = $this->get(route('face-enrollments.snapshot', $enrollment));

    $response->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('sirve igual, y autenticado, una foto que todavía está en el disco público', function () {
    $enrollment = faceSnapEnrollment();
    Storage::disk('public')->put($enrollment->snapshot_path, 'vieja');
    $this->actingAs(faceSnapUser(['view_face_enrollment', 'view_any_face_enrollment']));

    $this->get(route('face-enrollments.snapshot', $enrollment))->assertOk();
});

it('responde 404 si no tiene foto o el archivo falta', function () {
    $this->actingAs(faceSnapUser(['view_face_enrollment', 'view_any_face_enrollment']));

    $this->get(route('face-enrollments.snapshot', faceSnapEnrollment(null)))->assertNotFound();
    $this->get(route('face-enrollments.snapshot', faceSnapEnrollment()))->assertNotFound();
});

it('niega la foto a quien no puede ver el registro facial y a un invitado', function () {
    $enrollment = faceSnapEnrollment();
    Storage::disk('local')->put($enrollment->snapshot_path, 'x');

    $this->actingAs(faceSnapUser(['view_any_face_enrollment']))
        ->get(route('face-enrollments.snapshot', $enrollment))
        ->assertForbidden();

    auth()->logout();

    $this->get(route('face-enrollments.snapshot', $enrollment))->assertRedirect();
});

// ─── Borrado ────────────────────────────────────────────────────────────────

it('al eliminar un registro facial se borra su foto de ambos discos', function () {
    $enrollment = faceSnapEnrollment();
    Storage::disk('local')->put($enrollment->snapshot_path, 'x');
    Storage::disk('public')->put($enrollment->snapshot_path, 'copia vieja');

    $enrollment->delete();

    expect(Storage::disk('local')->exists('face-snapshots/2026/12/1.jpg'))->toBeFalse()
        ->and(Storage::disk('public')->exists('face-snapshots/2026/12/1.jpg'))->toBeFalse();
});

it('al eliminar varios registros faciales con la acción masiva del listado se borra la foto de cada uno', function () {
    $this->actingAs(tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']))));

    $a = faceSnapEnrollment('face-snapshots/2026/12/a.jpg');
    $b = faceSnapEnrollment('face-snapshots/2026/12/b.jpg');
    Storage::disk('local')->put($a->snapshot_path, 'a');
    Storage::disk('local')->put($b->snapshot_path, 'b');

    Livewire::test(ListFaceEnrollments::class)
        ->set('activeTab', 'all')
        ->callTableBulkAction('delete', [$a, $b])
        ->assertHasNoTableBulkActionErrors();

    expect(FaceEnrollment::find($a->id))->toBeNull()
        ->and(FaceEnrollment::find($b->id))->toBeNull()
        ->and(Storage::disk('local')->exists('face-snapshots/2026/12/a.jpg'))->toBeFalse()
        ->and(Storage::disk('local')->exists('face-snapshots/2026/12/b.jpg'))->toBeFalse();
});

it('no borra la foto si otro registro facial todavía usa la misma ruta', function () {
    $shared = 'face-snapshots/2026/12/emp_42.jpg';
    $first = faceSnapEnrollment($shared);
    $second = faceSnapEnrollment($shared);
    Storage::disk('local')->put($shared, 'compartida');

    $first->delete();

    expect(Storage::disk('local')->exists($shared))->toBeTrue();

    $second->delete();

    expect(Storage::disk('local')->exists($shared))->toBeFalse();
});

// ─── Migración ──────────────────────────────────────────────────────────────

it('la migración mueve las fotos al disco privado, es idempotente y corrige copias que quedaron en ambos discos', function () {
    $moved = faceSnapEnrollment('face-snapshots/2026/12/mover.jpg');
    $both = faceSnapEnrollment('face-snapshots/2026/12/ambos.jpg');
    $missing = faceSnapEnrollment('face-snapshots/2026/12/no-existe.jpg');

    Storage::disk('public')->put('face-snapshots/2026/12/mover.jpg', 'a mover');
    Storage::disk('local')->put('face-snapshots/2026/12/ambos.jpg', 'privado');
    Storage::disk('public')->put('face-snapshots/2026/12/ambos.jpg', 'copia vieja que debe borrarse');

    $migration = require database_path('migrations/2026_12_29_100000_move_face_snapshots_to_private_disk.php');
    $migration->up();
    $migration->up();

    expect(Storage::disk('local')->get('face-snapshots/2026/12/mover.jpg'))->toBe('a mover')
        ->and(Storage::disk('public')->exists('face-snapshots/2026/12/mover.jpg'))->toBeFalse()
        ->and(Storage::disk('local')->get('face-snapshots/2026/12/ambos.jpg'))->toBe('privado')
        ->and(Storage::disk('public')->exists('face-snapshots/2026/12/ambos.jpg'))->toBeFalse()
        ->and(Storage::disk('local')->exists('face-snapshots/2026/12/no-existe.jpg'))->toBeFalse()
        ->and([$moved->id, $both->id, $missing->id])->each->toBeInt();
});

it('la migración mueve también fotos huérfanas sin fila en face_enrollments', function () {
    Storage::disk('public')->put('face-snapshots/2026/12/huerfana.jpg', 'sin dueño');

    $migration = require database_path('migrations/2026_12_29_100000_move_face_snapshots_to_private_disk.php');
    $migration->up();

    expect(Storage::disk('local')->get('face-snapshots/2026/12/huerfana.jpg'))->toBe('sin dueño')
        ->and(Storage::disk('public')->exists('face-snapshots/2026/12/huerfana.jpg'))->toBeFalse();
});

// ─── Arquitectura ───────────────────────────────────────────────────────────

it('no hay disk public, Storage url ni asset storage en código que toca capturas faciales', function () {
    $root = dirname(__DIR__, 2);
    $violations = [];
    $forbidden = ["disk('public')", 'Storage::url(', "asset('storage"];

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $source = file_get_contents($file->getPathname());

        if (! str_contains($source, 'face-snapshots') && ! str_contains($source, 'snapshot_path')) {
            continue;
        }

        $relative = str_replace($root.'/', '', $file->getPathname());

        foreach ($forbidden as $pattern) {
            if (str_contains($source, $pattern)) {
                $violations[] = "{$relative} — {$pattern}";
            }
        }
    }

    expect($violations)->toBe([]);
});
