<?php

use App\Filament\Resources\DeductionResource\Pages\EditDeduction;
use App\Filament\Resources\DeductionResource\Pages\ListDeductions;
use App\Filament\Resources\PerceptionResource\Pages\EditPerception;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\EmployeePerception;
use App\Models\Perception;
use App\Models\User;
use App\Services\CatalogAssignmentService;
use App\Settings\PayrollSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/** Sucursal de prueba. */
function catalogBranch(): Branch
{
    static $n = 8100000;
    $n++;
    $company = Company::first() ?? Company::create(['name' => 'Empresa Catalogos', 'ruc' => '8100000-1', 'employer_number' => 8100000]);

    return Branch::create(['name' => "SucCat {$n}", 'company_id' => $company->id]);
}

/** Empleado activo. */
function catalogEmployee(?Branch $branch = null): Employee
{
    static $ci = 8200000;
    $ci++;

    return Employee::create(['first_name' => 'Cat', 'last_name' => "Prueba{$ci}", 'ci' => (string) $ci, 'branch_id' => ($branch ?? catalogBranch())->id, 'status' => 'active']);
}

function catalogDeduction(array $attributes = []): Deduction
{
    static $n = 0;
    $n++;

    return Deduction::create($attributes + ['name' => "Deducción {$n}", 'code' => "CD{$n}", 'type' => 'voluntary', 'calculation' => 'fixed', 'amount' => 1000, 'is_active' => true]);
}

function catalogPerception(array $attributes = []): Perception
{
    static $n = 0;
    $n++;

    return Perception::create($attributes + ['name' => "Percepción {$n}", 'code' => "CP{$n}", 'type' => 'other', 'calculation' => 'fixed', 'amount' => 1000, 'is_active' => true]);
}

function catalogAdmin(): User
{
    return tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web'])));
}

it('no elimina una deducción con asignaciones, ni siquiera finalizadas', function () {
    $deduction = catalogDeduction();
    EmployeeDeduction::create(['employee_id' => catalogEmployee()->id, 'deduction_id' => $deduction->id, 'start_date' => '2025-01-01', 'end_date' => '2025-02-01']);

    expect($deduction->deletionBlockers())->not->toBe([]);
    expect(fn () => $deduction->delete())->toThrow(DomainException::class);
});

it('elimina una deducción que nunca se asignó', function () {
    $deduction = catalogDeduction();

    expect($deduction->deletionBlockers())->toBe([]);
    $deduction->delete();
    expect(Deduction::find($deduction->id))->toBeNull();
});

it('no desactiva con asignaciones vigentes o futuras pero sí con solo historial', function () {
    $perception = catalogPerception();
    $assignment = EmployeePerception::create(['employee_id' => catalogEmployee()->id, 'perception_id' => $perception->id, 'start_date' => now()->subMonth()->toDateString()]);

    expect(fn () => $perception->update(['is_active' => false]))->toThrow(DomainException::class);

    $assignment->update(['end_date' => now()->subDay()->toDateString()]);
    $perception->update(['is_active' => false]);

    expect($perception->fresh()->is_active)->toBeFalse();
});

it('protege las deducciones de sistema y la de IPS de nómina', function () {
    $system = catalogDeduction(['code' => 'PRE001', 'name' => 'Préstamos', 'type' => 'loan']);
    $ips = catalogDeduction(['code' => app(PayrollSettings::class)->ips_deduction_code, 'name' => 'IPS', 'type' => 'legal', 'calculation' => 'percentage', 'percent' => 9, 'amount' => null]);

    foreach ([$system, $ips] as $deduction) {
        expect($deduction->isCodeLocked())->toBeTrue()
            ->and(fn () => $deduction->update(['is_active' => false]))->toThrow(DomainException::class)
            ->and(fn () => $deduction->delete())->toThrow(DomainException::class);
    }
});

it('bloquea el código de un concepto ya asignado', function () {
    $deduction = catalogDeduction();
    expect($deduction->isCodeLocked())->toBeFalse();

    EmployeeDeduction::create(['employee_id' => catalogEmployee()->id, 'deduction_id' => $deduction->id, 'start_date' => now()->toDateString()]);

    expect($deduction->fresh()->isCodeLocked())->toBeTrue()
        ->and($deduction->fresh()->codeLockReason())->toContain('asignado');
});

it('asigna a todos por modelo, sin duplicar y con vista previa', function () {
    $branch = catalogBranch();
    $first = catalogEmployee($branch);
    $second = catalogEmployee($branch);
    $perception = catalogPerception();
    EmployeePerception::create(['employee_id' => $first->id, 'perception_id' => $perception->id, 'start_date' => now()->toDateString()]);

    $service = new CatalogAssignmentService;
    $preview = $service->assignPreview($perception, null, $branch->id);

    expect($preview)->toMatchArray(['total' => 2, 'eligible' => 1, 'already' => 1]);

    $result = $service->assign($perception, null, $branch->id, 'prueba');

    expect($result)->toMatchArray(['assigned' => 1, 'already' => 1])
        ->and(EmployeePerception::where('perception_id', $perception->id)->count())->toBe(2)
        ->and(EmployeePerception::where('employee_id', $second->id)->first()->notes)->toBe('prueba');

    $again = $service->assign($perception, null, $branch->id, 'prueba');
    expect($again['assigned'])->toBe(0);
});

it('remueve cerrando la vigencia hoy y no toca lo que empieza más adelante', function () {
    $branch = catalogBranch();
    $current = catalogEmployee($branch);
    $future = catalogEmployee($branch);
    $deduction = catalogDeduction();
    $live = EmployeeDeduction::create(['employee_id' => $current->id, 'deduction_id' => $deduction->id, 'start_date' => now()->subMonth()->toDateString()]);
    $scheduled = EmployeeDeduction::create(['employee_id' => $future->id, 'deduction_id' => $deduction->id, 'start_date' => now()->addMonth()->toDateString()]);

    $service = new CatalogAssignmentService;

    expect($service->removePreview($deduction, null, $branch->id))->toBe(['current' => 1, 'scheduled' => 1]);
    expect($service->remove($deduction, null, $branch->id, 'prueba'))->toBe(1);
    expect($live->fresh()->end_date->toDateString())->toBe(now()->toDateString())
        ->and($scheduled->fresh()->end_date)->toBeNull();
});

it('oculta Eliminar en la edición cuando el concepto ya se asignó', function () {
    $this->actingAs(catalogAdmin());
    $used = catalogDeduction();
    EmployeeDeduction::create(['employee_id' => catalogEmployee()->id, 'deduction_id' => $used->id, 'start_date' => now()->toDateString()]);
    $unused = catalogPerception();

    Livewire::test(EditDeduction::class, ['record' => $used->getKey()])->assertActionHidden('delete');
    Livewire::test(EditPerception::class, ['record' => $unused->getKey()])->assertActionVisible('delete');
});

it('el listado de deducciones abre en las activas y separa las inactivas', function () {
    $this->actingAs(catalogAdmin());
    $active = catalogDeduction(['name' => 'Activa visible']);
    $inactive = catalogDeduction(['name' => 'Inactiva oculta', 'is_active' => false]);

    Livewire::test(ListDeductions::class)
        ->assertCanSeeTableRecords([$active])
        ->assertCanNotSeeTableRecords([$inactive])
        ->set('activeTab', 'inactive')
        ->assertCanSeeTableRecords([$inactive]);
});

it('registra en el historial los cambios del catálogo', function () {
    config(['audit.console' => true]);
    $deduction = catalogDeduction();

    $deduction->update(['amount' => 2500]);

    expect($deduction->audits()->where('event', 'updated')->count())->toBe(1);
});
