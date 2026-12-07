<?php

use App\Filament\Resources\DeductionResource\Pages\EditDeduction;
use App\Filament\Resources\DeductionResource\Pages\ListDeductions;
use App\Filament\Resources\PerceptionResource\Pages\EditPerception;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Deduction;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\EmployeePerception;
use App\Models\Perception;
use App\Models\Position;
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
    $preview = $service->assignPreview($perception, ['branch_id' => $branch->id]);

    expect($preview)->toMatchArray(['total' => 2, 'eligible' => 1, 'already' => 1]);

    $result = $service->assign($perception, ['branch_id' => $branch->id], 'prueba');

    expect($result)->toMatchArray(['assigned' => 1, 'already' => 1])
        ->and(EmployeePerception::where('perception_id', $perception->id)->count())->toBe(2)
        ->and(EmployeePerception::where('employee_id', $second->id)->first()->notes)->toBe('prueba');

    $again = $service->assign($perception, ['branch_id' => $branch->id], 'prueba');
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

    expect($service->removePreview($deduction, ['branch_id' => $branch->id]))->toBe(['current' => 1, 'scheduled' => 1]);
    expect($service->remove($deduction, ['branch_id' => $branch->id], 'prueba'))->toBe(1);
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

/** Da un contrato vigente de cargo, departamento y tipo dados al empleado. */
function catalogContract(Employee $employee, Position $position, string $type = 'indefinido'): void
{
    Contract::create([
        'employee_id' => $employee->id, 'type' => $type, 'start_date' => '2025-01-01', 'salary_type' => 'mensual', 'salary' => 3_500_000,
        'payroll_type' => 'monthly', 'payment_method' => 'cash', 'position_id' => $position->id, 'department_id' => $position->department_id, 'status' => 'active',
    ]);
}

it('acota el alcance por cargo, departamento y tipo de contrato', function () {
    $branch = catalogBranch();
    $department = Department::create(['name' => 'Depto Alcance', 'company_id' => $branch->company_id]);
    $other = Department::create(['name' => 'Otro Alcance', 'company_id' => $branch->company_id]);
    $cashier = Position::create(['name' => 'Cajero Alcance', 'department_id' => $department->id]);
    $driver = Position::create(['name' => 'Chofer Alcance', 'department_id' => $other->id]);
    $a = catalogEmployee($branch);
    $b = catalogEmployee($branch);
    $c = catalogEmployee($branch);
    catalogContract($a, $cashier);
    catalogContract($b, $cashier, 'plazo_fijo');
    catalogContract($c, $driver);
    $deduction = catalogDeduction();
    $service = new CatalogAssignmentService;

    expect($service->assignPreview($deduction, ['branch_id' => $branch->id])['eligible'])->toBe(3)
        ->and($service->assignPreview($deduction, ['branch_id' => $branch->id, 'position_ids' => [$cashier->id]])['eligible'])->toBe(2)
        ->and($service->assignPreview($deduction, ['branch_id' => $branch->id, 'department_ids' => [$other->id]])['eligible'])->toBe(1)
        ->and($service->assignPreview($deduction, ['branch_id' => $branch->id, 'position_ids' => [$cashier->id], 'contract_types' => ['plazo_fijo']])['eligible'])->toBe(1);

    $service->assign($deduction, ['branch_id' => $branch->id, 'contract_types' => ['plazo_fijo']], 'prueba');

    expect(EmployeeDeduction::where('deduction_id', $deduction->id)->pluck('employee_id')->all())->toBe([$b->id]);
});

it('asigna a empleados seleccionados con fechas y monto propio, omitiendo inactivos y repetidos', function () {
    $branch = catalogBranch();
    $active = catalogEmployee($branch);
    $already = catalogEmployee($branch);
    $inactive = catalogEmployee($branch);
    $inactive->update(['status' => 'inactive']);
    $perception = catalogPerception();
    EmployeePerception::create(['employee_id' => $already->id, 'perception_id' => $perception->id, 'start_date' => now()->toDateString()]);

    $result = (new CatalogAssignmentService)->assignToEmployees(
        $perception, [$active->id, $already->id, $inactive->id], 'selección', '2026-12-01', '2026-12-31', 450000,
    );

    expect($result)->toMatchArray(['assigned' => 1, 'already' => 1]);

    $created = EmployeePerception::where('employee_id', $active->id)->first();
    expect($created->start_date->toDateString())->toBe('2026-12-01')
        ->and($created->end_date->toDateString())->toBe('2026-12-31')
        ->and((int) $created->custom_amount)->toBe(450000)
        ->and(EmployeePerception::where('employee_id', $inactive->id)->exists())->toBeFalse();
});

it('aplica una deducción obligatoria solo a los activos que no la tienen', function () {
    $branch = catalogBranch();
    $with = catalogEmployee($branch);
    $without = catalogEmployee($branch);
    $deduction = catalogDeduction(['is_mandatory' => true]);
    EmployeeDeduction::create(['employee_id' => $with->id, 'deduction_id' => $deduction->id, 'start_date' => now()->subMonth()->toDateString()]);
    $service = new CatalogAssignmentService;

    expect($service->missingEmployeesCount($deduction))->toBe(1);

    $service->applyMissing($deduction, 'faltantes');

    expect($service->missingEmployeesCount($deduction))->toBe(0)
        ->and(EmployeeDeduction::where('employee_id', $without->id)->where('deduction_id', $deduction->id)->exists())->toBeTrue();
});

it('el listado de deducciones muestra cuántos activos no tienen la obligatoria', function () {
    $this->actingAs(catalogAdmin());
    $branch = catalogBranch();
    catalogEmployee($branch);
    $deduction = catalogDeduction(['is_mandatory' => true, 'name' => 'Seguro obligatorio']);

    Livewire::test(ListDeductions::class)
        ->assertTableActionVisible('applyMissing', $deduction)
        ->callTableAction('applyMissing', $deduction)
        ->assertTableActionHidden('applyMissing', $deduction);
});
