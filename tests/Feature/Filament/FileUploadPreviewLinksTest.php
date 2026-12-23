<?php

use App\Filament\Resources\EmployeeLeaveResource\Pages\EditEmployeeLeaves;
use App\Filament\Resources\EmployeeResource\Pages\ViewEmployee;
use App\Filament\Resources\EmployeeResource\RelationManagers\DocumentsRelationManager;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeLeave;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Filament\Forms\ComponentContainer;
use Filament\Forms\Components\BaseFileUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new PermissionSeeder)->run();
});

/** Busca, en los formularios cacheados de un componente Livewire, el statePath real de un FileUpload por su nombre. */
function findFileUploadStatePath(object $livewire, string $name): ?string
{
    foreach ($livewire->getCachedForms() as $form) {
        if ($path = searchContainerForFileUploadStatePath($form, $name)) {
            return $path;
        }
    }

    return null;
}

function searchContainerForFileUploadStatePath(ComponentContainer $container, string $name): ?string
{
    foreach ($container->getComponents() as $component) {
        if ($component instanceof BaseFileUpload && $component->getName() === $name) {
            return $component->getStatePath();
        }

        foreach ($component->getChildComponentContainers() as $child) {
            if ($path = searchContainerForFileUploadStatePath($child, $name)) {
                return $path;
            }
        }
    }

    return null;
}

it('el enlace que Filament genera para el documento ya subido de una licencia se puede abrir', function () {
    Storage::persistentFake('local', ['serve' => true]);

    $company = Company::create(['name' => 'LeaveDoc', 'ruc' => '80000001-1', 'employer_number' => 1]);
    $branch = Branch::create(['name' => 'Suc LeaveDoc', 'company_id' => $company->id]);
    $employee = Employee::create([
        'first_name' => 'Leave',
        'last_name' => 'Doc',
        'ci' => '9300001',
        'email' => 'leavedoc@test.com',
        'branch_id' => $branch->id,
        'status' => 'active',
    ]);

    $path = 'employee-leaves/comprobante.pdf';
    Storage::disk('local')->put($path, 'contenido');

    $leave = EmployeeLeave::create([
        'employee_id' => $employee->id,
        'type' => 'medical_leave',
        'start_date' => now()->addDays(1),
        'end_date' => now()->addDays(2),
        'status' => 'pending',
        'document_path' => $path,
    ]);

    $role = Role::create(['name' => 'Editor Licencias Doc', 'guard_name' => 'web']);
    $role->syncPermissions(['view_employee_leave', 'view_any_employee_leave', 'update_employee_leave']);
    $user = User::factory()->create();
    $user->assignRole($role);
    $this->actingAs($user);

    $files = Livewire::test(EditEmployeeLeaves::class, ['record' => $leave->getRouteKey()])
        ->instance()
        ->getFormUploadedFiles('data.document_path');

    expect($files)->not->toBeNull();

    $url = collect($files)->first()['url'] ?? null;
    expect($url)->not->toBeNull();

    $this->get($url)->assertOk();
});

function documentsTestEmployee(): Employee
{
    static $ci = 9400000;
    $n = $ci++;

    $company = Company::create(['name' => "EmpDocPreview {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucDocPreview {$n}", 'company_id' => $company->id]);

    return Employee::create([
        'first_name' => 'Doc',
        'last_name' => 'Preview',
        'ci' => (string) $n,
        'branch_id' => $branch->id,
        'status' => 'active',
    ]);
}

it('el enlace que Filament genera para un documento del legajo en el disco privado se puede abrir', function () {
    Storage::persistentFake('local', ['serve' => true]);

    $employee = documentsTestEmployee();
    $path = 'documents/privado.pdf';
    Storage::disk('local')->put($path, 'contenido');

    $document = Document::create([
        'employee_id' => $employee->id,
        'name' => 'Cédula',
        'file_path' => $path,
        'disk' => 'local',
    ]);

    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));
    $this->actingAs($user);

    $livewire = Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $employee, 'pageClass' => ViewEmployee::class])
        ->mountTableAction('edit', $document);

    $statePath = findFileUploadStatePath($livewire->instance(), 'file_path');
    expect($statePath)->not->toBeNull();

    $files = $livewire->instance()->getFormUploadedFiles($statePath);
    $url = collect($files)->first()['url'] ?? null;
    expect($url)->not->toBeNull();

    $this->get($url)->assertOk();
});

it('el enlace que Filament genera para un documento del legajo que todavía está en el disco público se puede abrir', function () {
    // persistentFake (no fake): fake() reemplaza temporaryUrl() con un stub que no sirve para esto;
    // acá hace falta el mecanismo real (serve), con visibility público para no exigir firma, como en producción.
    Storage::persistentFake('public', ['serve' => true, 'visibility' => 'public']);

    // El disco 'public' no registra una ruta storage.public (solo 'serve' => true lo hace, y la config
    // base no lo tiene): en producción lo sirve el enlace simbólico public/storage, no el router de
    // Laravel. Esta ruta simula ese enlace solo para poder pedir la URL en el test.
    Route::get('/storage/{path}', fn (string $path) => response()->file(Storage::disk('public')->path($path)))
        ->where('path', '.*');

    $employee = documentsTestEmployee();
    $path = 'documents/legado.pdf';
    Storage::disk('public')->put($path, 'contenido');

    $document = Document::create([
        'employee_id' => $employee->id,
        'name' => 'Cédula vieja',
        'file_path' => $path,
        'disk' => 'public',
    ]);

    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));
    $this->actingAs($user);

    $livewire = Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $employee, 'pageClass' => ViewEmployee::class])
        ->mountTableAction('edit', $document);

    $statePath = findFileUploadStatePath($livewire->instance(), 'file_path');
    expect($statePath)->not->toBeNull();

    $files = $livewire->instance()->getFormUploadedFiles($statePath);
    $url = collect($files)->first()['url'] ?? null;
    expect($url)->not->toBeNull();

    $this->get($url)->assertOk();
});
