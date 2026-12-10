<?php

use App\Filament\Resources\EmployeeLeaveResource\Pages\CreateEmployeeLeaves;
use App\Filament\Resources\EmployeeLeaveResource\Pages\ViewEmployeeLeaves;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeLeave;
use App\Models\User;
use App\Models\Vacation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs($this->admin = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']))));
});

/** Empleado activo mínimo para las reglas de licencias. */
function leaveRulesEmployee(): Employee
{
    static $n = 9400000;
    $n++;

    $company = Company::create(['name' => "EmpLR {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucLR {$n}", 'company_id' => $company->id]);

    return Employee::create(['first_name' => 'Rosa', 'last_name' => "Regla{$n}", 'ci' => (string) $n, 'branch_id' => $branch->id, 'status' => 'active']);
}

/** Licencia del empleado con valores por defecto (día completo, pendiente). */
function leaveRulesLeave(Employee $employee, array $attributes = []): EmployeeLeave
{
    return EmployeeLeave::create($attributes + [
        'employee_id' => $employee->id, 'type' => 'other', 'start_date' => '2026-11-02', 'end_date' => '2026-11-06',
        'generates_deduction' => false, 'status' => 'pending',
    ]);
}

it('rechazar exige el motivo y registra quién y cuándo', function () {
    $leave = leaveRulesLeave(leaveRulesEmployee());

    $blank = $leave->reject($this->admin->id, '   ');
    expect($blank['success'])->toBeFalse()->and($leave->fresh()->status)->toBe('pending');

    $result = $leave->reject($this->admin->id, 'Sin documento de respaldo');

    $leave->refresh();
    expect($result['success'])->toBeTrue()
        ->and($leave->status)->toBe('rejected')
        ->and($leave->reject_reason)->toBe('Sin documento de respaldo')
        ->and($leave->rejected_by_id)->toBe($this->admin->id)
        ->and($leave->rejected_at)->not->toBeNull();
});

it('solo se rechaza una licencia pendiente', function () {
    $leave = leaveRulesLeave(leaveRulesEmployee(), ['status' => 'approved']);

    expect($leave->reject($this->admin->id, 'Tarde')['success'])->toBeFalse()
        ->and($leave->fresh()->status)->toBe('approved');
});

it('la ficha pide el motivo al rechazar y lo muestra en el detalle', function () {
    $leave = leaveRulesLeave(leaveRulesEmployee());

    Livewire::test(ViewEmployeeLeaves::class, ['record' => $leave->getKey()])
        ->callAction('reject', ['reason' => ''])
        ->assertHasActionErrors(['reason' => 'required']);

    expect($leave->fresh()->status)->toBe('pending');

    Livewire::test(ViewEmployeeLeaves::class, ['record' => $leave->getKey()])
        ->callAction('reject', ['reason' => 'Fechas no autorizadas'])
        ->assertNotified();

    Livewire::test(ViewEmployeeLeaves::class, ['record' => $leave->getKey()])
        ->assertSee('Motivo del rechazo')
        ->assertSee('Fechas no autorizadas');
});

it('no aprueba una licencia que ya no está pendiente', function () {
    $leave = leaveRulesLeave(leaveRulesEmployee(), ['status' => 'rejected']);

    $result = $leave->approve($this->admin->id);

    expect($result['blocked'])->toBe('Solo se pueden aprobar licencias pendientes.')
        ->and($leave->fresh()->status)->toBe('rejected');
});

it('no aprueba una licencia que se pisa con otra aprobada', function () {
    $employee = leaveRulesEmployee();
    leaveRulesLeave($employee, ['status' => 'approved', 'start_date' => '2026-11-04', 'end_date' => '2026-11-10']);
    $leave = leaveRulesLeave($employee);

    $result = $leave->approve($this->admin->id);

    expect($result['blocked'])->toContain('Se pisa con la licencia')->toContain('04/11/2026')
        ->and($leave->fresh()->status)->toBe('pending');
});

it('no aprueba una licencia que se pisa con vacaciones aprobadas', function () {
    $employee = leaveRulesEmployee();
    Vacation::create([
        'employee_id' => $employee->id, 'start_date' => '2026-11-03', 'end_date' => '2026-11-05', 'return_date' => '2026-11-06',
        'payment_method' => 'immediate', 'status' => 'approved', 'business_days' => 3,
    ]);

    $result = leaveRulesLeave($employee)->approve($this->admin->id);

    expect($result['blocked'])->toContain('vacaciones aprobadas');
});

it('una licencia rechazada o anulada no cuenta como superposición', function () {
    $employee = leaveRulesEmployee();
    leaveRulesLeave($employee, ['status' => 'rejected']);
    leaveRulesLeave($employee, ['status' => 'cancelled']);

    expect(leaveRulesLeave($employee)->approve($this->admin->id)['blocked'])->toBeNull();
});

it('los permisos por horas solo chocan si sus horas se cruzan', function () {
    $employee = leaveRulesEmployee();
    leaveRulesLeave($employee, ['status' => 'approved', 'start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'start_time' => '08:00', 'end_time' => '10:00']);

    $apart = leaveRulesLeave($employee, ['start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'start_time' => '10:00', 'end_time' => '12:00']);
    $crossing = leaveRulesLeave($employee, ['start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'start_time' => '09:30', 'end_time' => '11:00']);
    $fullDay = leaveRulesLeave($employee, ['start_date' => '2026-11-02', 'end_date' => '2026-11-02']);

    expect($apart->overlapBlocker(['approved']))->toBeNull()
        ->and($crossing->overlapBlocker(['approved']))->not->toBeNull()
        ->and($fullDay->overlapBlocker(['approved']))->not->toBeNull();
});

it('el formulario de alta bloquea fechas que se pisan con otra licencia', function () {
    $employee = leaveRulesEmployee();
    leaveRulesLeave($employee, ['status' => 'approved', 'start_date' => '2026-11-02', 'end_date' => '2026-11-06']);

    Livewire::test(CreateEmployeeLeaves::class)
        ->fillForm(['employee_id' => $employee->id, 'type' => 'other', 'start_date' => '2026-11-05', 'end_date' => '2026-11-09'])
        ->call('create')
        ->assertNotified('Las fechas se pisan con otra licencia');

    expect(EmployeeLeave::where('employee_id', $employee->id)->count())->toBe(1);

    Livewire::test(CreateEmployeeLeaves::class)
        ->fillForm(['employee_id' => $employee->id, 'type' => 'other', 'start_date' => '2026-11-09', 'end_date' => '2026-11-10'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(EmployeeLeave::where('employee_id', $employee->id)->count())->toBe(2);
});
