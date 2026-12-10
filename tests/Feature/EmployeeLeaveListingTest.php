<?php

use App\Filament\Resources\EmployeeLeaveResource\Pages\ListEmployeeLeaves;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeLeave;
use App\Models\User;
use App\Services\EmployeeLeaveBulkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs($this->admin = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']))));
});

/** Empleado activo mínimo para el listado de licencias. */
function leaveListEmployee(): Employee
{
    static $n = 9500000;
    $n++;

    $company = Company::create(['name' => "EmpLL {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucLL {$n}", 'company_id' => $company->id]);

    return Employee::create(['first_name' => 'Luz', 'last_name' => "Lista{$n}", 'ci' => (string) $n, 'branch_id' => $branch->id, 'status' => 'active']);
}

/** Licencia de día completo del empleado en el estado pedido. */
function leaveListLeave(Employee $employee, string $status = 'pending', array $attributes = []): EmployeeLeave
{
    return EmployeeLeave::create($attributes + [
        'employee_id' => $employee->id, 'type' => 'other', 'start_date' => '2026-11-02', 'end_date' => '2026-11-06',
        'generates_deduction' => false, 'status' => $status,
    ]);
}

it('el listado abre en Pendientes y tiene la pestaña de anuladas con sus conteos', function () {
    leaveListLeave(leaveListEmployee(), 'pending');
    leaveListLeave(leaveListEmployee(), 'approved');
    leaveListLeave(leaveListEmployee(), 'cancelled');

    $page = Livewire::test(ListEmployeeLeaves::class);

    expect($page->instance()->getDefaultActiveTab())->toBe('pending');

    $tabs = $page->instance()->getTabs();
    expect(array_keys($tabs))->toBe(['all', 'pending', 'approved', 'rejected', 'cancelled'])
        ->and($tabs['cancelled']->getBadge())->toBe(1)
        ->and($tabs['pending']->getBadge())->toBe(1)
        ->and($tabs['all']->getBadge())->toBe(3);
});

it('aprueba en bloque, omite lo que no está pendiente e informa lo que se pisa', function () {
    $ana = leaveListEmployee();
    $luis = leaveListEmployee();
    $first = leaveListLeave($ana);
    $notPending = leaveListLeave($luis, 'rejected');
    leaveListLeave($luis, 'approved', ['start_date' => '2026-11-04', 'end_date' => '2026-11-04']);
    $overlapping = leaveListLeave($luis);

    $result = EmployeeLeaveBulkService::approve(EmployeeLeave::whereIn('id', [$first->id, $notPending->id, $overlapping->id])->get(), $this->admin->id);

    expect($result['done'])->toBe(1)
        ->and($result['skipped'])->toBe(1)
        ->and($result['failed'])->toHaveCount(1)
        ->and($result['failed'][0])->toContain('Se pisa con la licencia')
        ->and($first->fresh()->status)->toBe('approved')
        ->and($overlapping->fresh()->status)->toBe('pending')
        ->and(EmployeeLeaveBulkService::summary($result, 'aprobadas'))->toContain('1 licencia(s) aprobadas')->toContain('1 omitida(s)');
});

it('rechaza en bloque con un solo motivo y deja el rastro en cada licencia', function () {
    $a = leaveListLeave(leaveListEmployee());
    $b = leaveListLeave(leaveListEmployee());
    $approved = leaveListLeave(leaveListEmployee(), 'approved');

    $result = EmployeeLeaveBulkService::reject(EmployeeLeave::whereIn('id', [$a->id, $b->id, $approved->id])->get(), $this->admin->id, 'Sin respaldo');

    expect($result['done'])->toBe(2)->and($result['skipped'])->toBe(1)
        ->and($a->fresh()->reject_reason)->toBe('Sin respaldo')
        ->and($b->fresh()->rejected_by_id)->toBe($this->admin->id)
        ->and($approved->fresh()->status)->toBe('approved');
});

it('las acciones masivas del listado aprueban y rechazan las seleccionadas', function () {
    $toApprove = leaveListLeave(leaveListEmployee());
    $toReject = leaveListLeave(leaveListEmployee());

    Livewire::test(ListEmployeeLeaves::class)
        ->callTableBulkAction('approve_selected', [$toApprove])
        ->assertNotified('Aprobación completada');

    Livewire::test(ListEmployeeLeaves::class)
        ->callTableBulkAction('reject_selected', [$toReject], ['reason' => 'No corresponde'])
        ->assertNotified('Rechazo completado');

    expect($toApprove->fresh()->status)->toBe('approved')
        ->and($toReject->fresh()->status)->toBe('rejected')
        ->and($toReject->fresh()->reject_reason)->toBe('No corresponde');
});

it('las acciones masivas piden el permiso de negocio', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(collect(['view_employee_leave', 'view_any_employee_leave'])->map(fn ($name) => Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']))->all());
    leaveListLeave(leaveListEmployee());

    $this->actingAs($user);

    Livewire::test(ListEmployeeLeaves::class)
        ->assertTableBulkActionHidden('approve_selected')
        ->assertTableBulkActionHidden('reject_selected');
});

it('anula una licencia aprobada desde la fila con su motivo', function () {
    $leave = leaveListLeave(leaveListEmployee(), 'approved');

    Livewire::test(ListEmployeeLeaves::class)
        ->set('activeTab', 'approved')
        ->callTableAction('cancel', $leave, ['reason' => 'Error de carga'])
        ->assertNotified('Licencia anulada');

    expect($leave->fresh()->status)->toBe('cancelled')
        ->and($leave->fresh()->cancel_reason)->toBe('Error de carga');
});

it('Anular solo aparece en la fila de una licencia aprobada y con el permiso', function () {
    $pending = leaveListLeave(leaveListEmployee(), 'pending');
    $approved = leaveListLeave(leaveListEmployee(), 'approved');

    Livewire::test(ListEmployeeLeaves::class)
        ->set('activeTab', 'all')
        ->assertTableActionHidden('cancel', $pending)
        ->assertTableActionVisible('cancel', $approved);

    $user = User::factory()->create();
    $user->givePermissionTo(collect(['view_employee_leave', 'view_any_employee_leave'])->map(fn ($name) => Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']))->all());
    $this->actingAs($user);

    Livewire::test(ListEmployeeLeaves::class)
        ->set('activeTab', 'all')
        ->assertTableActionHidden('cancel', $approved);
});
