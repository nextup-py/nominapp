<?php

use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\AttendanceMarkFailure;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Schedule;
use App\Models\ScheduleDay;
use App\Models\User;
use App\Services\ScheduleAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

/** Empleado activo con horario de lunes a viernes de 07:30 a 17:30 (o sin horario). */
function suggestionEmployee(bool $withSchedule = true): Employee
{
    static $n = 9800000;
    $n++;

    $company = Company::create(['name' => "EmpSg {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucSg {$n}", 'company_id' => $company->id]);
    $employee = Employee::create(['first_name' => 'Sugiere', 'last_name' => "Salida{$n}", 'ci' => (string) $n, 'branch_id' => $branch->id, 'status' => 'active']);

    if ($withSchedule) {
        $schedule = Schedule::create(['name' => "Horario Sg {$n}", 'shift_type' => 'diurno', 'description' => null]);
        foreach ([1, 2, 3, 4, 5] as $dow) {
            ScheduleDay::create(['schedule_id' => $schedule->id, 'day_of_week' => $dow, 'is_active' => true, 'start_time' => '07:30', 'end_time' => '17:30']);
        }
        ScheduleAssignmentService::assign($employee, $schedule, Carbon::parse('2025-01-01'));
    }

    return $employee->fresh();
}

/** Jornada del miércoles 2/12/2026 con las marcaciones dadas, cargadas sin observadores. */
function suggestionDay(Employee $employee, array $events): AttendanceDay
{
    $day = AttendanceDay::create(['employee_id' => $employee->id, 'date' => '2026-12-02', 'status' => 'present', 'is_calculated' => true]);

    foreach ($events as [$type, $time]) {
        AttendanceEvent::withoutEvents(fn () => AttendanceEvent::create(['attendance_day_id' => $day->id, 'employee_id' => $employee->id, 'event_type' => $type, 'recorded_at' => "2026-12-02 {$time}:00", 'source' => 'terminal']));
    }

    return $day;
}

/** Conflicto de secuencia pendiente de la fecha, con la hora original del dispositivo. */
function suggestionFailure(Employee $employee, string $type, string $time): AttendanceMarkFailure
{
    return AttendanceMarkFailure::create([
        'failure_type' => 'sync_conflict',
        'failure_message' => 'Conflicto de prueba',
        'mode' => 'terminal',
        'employee_id' => $employee->id,
        'attempted_event_type' => $type,
        'occurred_at' => now(),
        'resolution_status' => 'pending',
        'metadata' => ['recorded_at' => Carbon::parse("2026-12-02 {$time}", config('app.timezone'))->toIso8601String()],
    ]);
}

it('sugiere Salida para una entrada tocada al irse con el día abierto', function () {
    $employee = suggestionEmployee();
    suggestionDay($employee, [['check_in', '07:09']]);
    $failure = suggestionFailure($employee, 'check_in', '18:23');

    expect($failure->suggestedEventType())->toBe('check_out')
        ->and($failure->suggestionNotice())->toContain('07:09')->toContain('Salida')
        ->and($failure->getNextStepHint())->toContain('salida tocada como entrada');
});

it('también sugiere Salida cuando el día quedó abierto tras un fin de descanso', function () {
    $employee = suggestionEmployee();
    suggestionDay($employee, [['check_in', '07:20'], ['break_start', '12:00'], ['break_end', '12:30']]);

    expect(suggestionFailure($employee, 'check_in', '17:45')->suggestedEventType())->toBe('check_out');
});

it('no sugiere nada si la hora del fallo está más cerca de la entrada del horario', function () {
    $employee = suggestionEmployee();
    suggestionDay($employee, [['check_in', '07:00']]);

    expect(suggestionFailure($employee, 'check_in', '08:00')->suggestedEventType())->toBeNull();
});

it('no sugiere nada con el día vacío, cerrado o con marcaciones posteriores al fallo', function () {
    $empty = suggestionEmployee();
    expect(suggestionFailure($empty, 'check_in', '18:23')->suggestedEventType())->toBeNull();

    $closed = suggestionEmployee();
    suggestionDay($closed, [['check_in', '07:09'], ['check_out', '17:35']]);
    expect(suggestionFailure($closed, 'check_in', '18:23')->suggestedEventType())->toBeNull();

    $later = suggestionEmployee();
    suggestionDay($later, [['check_in', '07:09'], ['break_start', '18:40']]);
    expect(suggestionFailure($later, 'check_in', '18:23')->suggestedEventType())->toBeNull();
});

it('no sugiere nada sin horario ese día ni para otros tipos de marcación', function () {
    $noSchedule = suggestionEmployee(withSchedule: false);
    suggestionDay($noSchedule, [['check_in', '07:09']]);
    expect(suggestionFailure($noSchedule, 'check_in', '18:23')->suggestedEventType())->toBeNull();

    $employee = suggestionEmployee();
    suggestionDay($employee, [['check_in', '07:09']]);
    expect(suggestionFailure($employee, 'check_out', '18:23')->suggestedEventType())->toBeNull()
        ->and(suggestionFailure($employee, 'break_start', '18:23')->suggestedEventType())->toBeNull();
});

it('no sugiere nada en un fallo ya resuelto', function () {
    $employee = suggestionEmployee();
    suggestionDay($employee, [['check_in', '07:09']]);
    $failure = suggestionFailure($employee, 'check_in', '18:23');
    $failure->update(['resolution_status' => 'dismissed']);

    expect($failure->fresh()->suggestedEventType())->toBeNull();
});

it('aprobar la sugerencia registra la salida y cierra la jornada', function () {
    $employee = suggestionEmployee();
    $day = suggestionDay($employee, [['check_in', '07:09']]);
    $failure = suggestionFailure($employee, 'check_in', '18:23');

    $result = $failure->approve(User::factory()->create()->id, $failure->suggestedEventType());

    expect($result['success'])->toBeTrue()
        ->and($day->events()->orderBy('recorded_at')->pluck('event_type')->all())->toBe(['check_in', 'check_out'])
        ->and($failure->fresh()->resolution_status)->toBe('approved');
});
