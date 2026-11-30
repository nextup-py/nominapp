<?php

use App\Models\Absence;
use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function attGuardEmployee(): Employee
{
    static $n = 9500000;
    $n++;
    $company = Company::create(['name' => "Empresa A{$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "Sucursal A{$n}", 'company_id' => $company->id]);

    return Employee::create([
        'first_name' => 'Asistencia', 'last_name' => 'Test', 'ci' => (string) $n,
        'email' => "a{$n}@test.com", 'branch_id' => $branch->id, 'status' => 'active',
    ]);
}

function attGuardDay(Employee $employee, string $date = '2026-03-10', array $extra = []): AttendanceDay
{
    return AttendanceDay::create(array_merge([
        'employee_id' => $employee->id, 'date' => $date, 'status' => 'present', 'is_calculated' => true,
    ], $extra));
}

function attGuardEvent(AttendanceDay $day): AttendanceEvent
{
    return AttendanceEvent::create([
        'attendance_day_id' => $day->id, 'employee_id' => $day->employee_id,
        'event_type' => 'check_in', 'recorded_at' => $day->date->copy()->setTime(8, 0), 'source' => 'manual',
    ]);
}

function attGuardPayroll(Employee $employee, string $status = 'draft'): Payroll
{
    $period = PayrollPeriod::create([
        'name' => 'Marzo', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31',
        'frequency' => 'monthly', 'status' => 'draft',
    ]);

    return Payroll::create([
        'employee_id' => $employee->id, 'payroll_period_id' => $period->id, 'status' => $status,
        'base_salary' => 1, 'gross_salary' => 1, 'net_salary' => 1, 'total_deductions' => 0, 'total_perceptions' => 0,
    ]);
}

it('elimina una marcación de un día sin nómina generada', function () {
    $event = attGuardEvent(attGuardDay(attGuardEmployee()));

    expect($event->deletionBlocker())->toBeNull();
    $event->delete();
    expect(AttendanceEvent::count())->toBe(0);
});

it('no elimina una marcación de un día cubierto por una nómina generada', function () {
    $employee = attGuardEmployee();
    $event = attGuardEvent(attGuardDay($employee));
    attGuardPayroll($employee);

    expect($event->deletionBlocker())->toContain('nómina');
    expect(fn () => $event->delete())->toThrow(DomainException::class);
    expect(AttendanceEvent::count())->toBe(1);
});

it('una nómina de otro período no bloquea la marcación', function () {
    $employee = attGuardEmployee();
    $event = attGuardEvent(attGuardDay($employee, '2026-05-10'));
    attGuardPayroll($employee);

    expect($event->deletionBlocker())->toBeNull();
});

it('no elimina una jornada con nómina generada ni con decisiones de RR.HH.', function () {
    $employee = attGuardEmployee();
    $withDecision = attGuardDay($employee, '2026-05-11', ['overtime_approved' => true]);
    $covered = attGuardDay($employee, '2026-03-12');
    attGuardPayroll($employee);

    expect($withDecision->deletionBlocker())->toContain('RR.HH.');
    expect(fn () => $withDecision->delete())->toThrow(DomainException::class);
    expect($covered->deletionBlocker())->toContain('nómina');
    expect(fn () => $covered->delete())->toThrow(DomainException::class);
});

it('elimina una jornada sin nómina ni decisiones', function () {
    $day = attGuardDay(attGuardEmployee());

    expect($day->deletionBlocker())->toBeNull();
    $day->delete();
    expect(AttendanceDay::count())->toBe(0);
});

it('elimina ausencias pendientes o justificadas sin descuento', function (string $status) {
    $employee = attGuardEmployee();
    $absence = Absence::create([
        'employee_id' => $employee->id, 'attendance_day_id' => attGuardDay($employee)->id, 'status' => $status,
    ]);

    expect($absence->deletionBlocker())->toBeNull();
    $absence->delete();
    expect(Absence::count())->toBe(0);
})->with(['pending', 'justified']);

it('no elimina una ausencia injustificada', function () {
    $employee = attGuardEmployee();
    $absence = Absence::create([
        'employee_id' => $employee->id, 'attendance_day_id' => attGuardDay($employee)->id, 'status' => 'unjustified',
    ]);

    expect($absence->deletionBlocker())->toContain('injustificada');
    expect(fn () => $absence->delete())->toThrow(DomainException::class);
});
