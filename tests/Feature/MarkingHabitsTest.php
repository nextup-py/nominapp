<?php

use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\AttendanceMarkFailure;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\MarkingHabitsNotification;
use App\Services\MarkingHabitService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 0));
});

afterEach(fn () => Carbon::setTestNow());

function habitEmployee(): Employee
{
    static $n = 9400000;
    $n++;

    $company = Company::create(['name' => "EmpHab {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucHab {$n}", 'company_id' => $company->id]);

    return Employee::create([
        'first_name' => 'Habito', 'last_name' => "Test{$n}", 'ci' => (string) $n, 'email' => "hab{$n}@test.com",
        'branch_id' => $branch->id, 'status' => 'active',
    ]);
}

/** Fecha Y-m-d de hace N días respecto de hoy (2026-12-07). */
function habitDate(int $daysAgo): string
{
    return now()->subDays($daysAgo)->toDateString();
}

function habitFailure(Employee $employee, int $daysAgo, array $attrs = [], array $metadata = []): AttendanceMarkFailure
{
    return AttendanceMarkFailure::create(array_merge([
        'employee_id' => $employee->id,
        'failure_type' => 'sync_conflict',
        'failure_message' => 'x',
        'attempted_event_type' => 'check_out',
        'occurred_at' => now()->subDays($daysAgo),
        'resolution_status' => 'pending',
        'metadata' => $metadata,
    ], $attrs));
}

function habitOpenDay(Employee $employee, int $daysAgo): void
{
    $day = AttendanceDay::create(['employee_id' => $employee->id, 'date' => habitDate($daysAgo), 'status' => 'present']);
    AttendanceEvent::create(['attendance_day_id' => $day->id, 'employee_id' => $employee->id, 'event_type' => 'check_in', 'recorded_at' => now()->subDays($daysAgo)->setTime(8, 0), 'source' => 'terminal']);
}

it('detecta salida sin entrada repetida en 3 de las últimas 4 semanas', function () {
    $habit = habitEmployee();
    $isolated = habitEmployee();

    foreach ([2, 9, 16] as $ago) {
        habitFailure($habit, $ago, [], ['missing_entry' => true]);
    }
    habitFailure($isolated, 2, [], ['missing_entry' => true]);
    habitFailure($isolated, 3, [], ['missing_entry' => true]);

    $found = app(MarkingHabitService::class)->find();

    expect($found->pluck('employee.id'))->toContain($habit->id)->not->toContain($isolated->id)
        ->and($found->firstWhere('employee.id', $habit->id)['habits'])->toHaveKey(MarkingHabitService::HABIT_MISSING_ENTRY);
});

it('dos fallos la misma semana cuentan como una sola semana', function () {
    $employee = habitEmployee();

    foreach ([1, 2, 3] as $ago) {
        habitFailure($employee, $ago, [], ['missing_entry' => true]);
    }

    expect(app(MarkingHabitService::class)->find()->pluck('employee.id'))->not->toContain($employee->id);
});

it('detecta jornadas abiertas repetidas', function () {
    $employee = habitEmployee();

    foreach ([2, 9, 16] as $ago) {
        habitOpenDay($employee, $ago);
    }

    $row = app(MarkingHabitService::class)->find()->firstWhere('employee.id', $employee->id);

    expect($row['habits'])->toHaveKey(MarkingHabitService::HABIT_OPEN_SHIFT)
        ->and($row['habits'][MarkingHabitService::HABIT_OPEN_SHIFT])->toHaveCount(3);
});

it('detecta entradas tarde de más de una hora, no las cortas', function () {
    $long = habitEmployee();
    $short = habitEmployee();

    foreach ([2, 9, 16] as $ago) {
        AttendanceDay::create(['employee_id' => $long->id, 'date' => habitDate($ago), 'status' => 'present', 'late_minutes' => 90]);
        AttendanceDay::create(['employee_id' => $short->id, 'date' => habitDate($ago), 'status' => 'present', 'late_minutes' => 20]);
    }

    $ids = app(MarkingHabitService::class)->find()->pluck('employee.id');

    expect($ids)->toContain($long->id)->not->toContain($short->id);
});

it('detecta toques equivocados solo en fallos descartados automáticamente', function () {
    $tapper = habitEmployee();
    $manual = habitEmployee();

    foreach ([2, 9, 16] as $ago) {
        habitFailure($tapper, $ago, ['resolution_status' => 'dismissed', 'resolution_notes' => 'Descartado automáticamente: x (attendance:dismiss-noise-failures).']);
        habitFailure($manual, $ago, ['resolution_status' => 'dismissed', 'resolution_notes' => 'Lo descartó RR.HH.']);
    }

    $ids = app(MarkingHabitService::class)->find()->pluck('employee.id');

    expect($ids)->toContain($tapper->id)->not->toContain($manual->id);
});

it('ignora lo anterior a la ventana de 4 semanas y a los empleados inactivos', function () {
    $old = habitEmployee();
    $inactive = habitEmployee();
    $inactive->update(['status' => 'inactive']);

    foreach ([30, 37, 44] as $ago) {
        habitFailure($old, $ago, [], ['missing_entry' => true]);
    }
    foreach ([2, 9, 16] as $ago) {
        habitFailure($inactive, $ago, [], ['missing_entry' => true]);
    }

    $ids = app(MarkingHabitService::class)->find()->pluck('employee.id');

    expect($ids)->not->toContain($old->id)->not->toContain($inactive->id);
});

it('avisa a quien ve asistencias, no repite mientras haya uno sin leer y respeta --dry-run', function () {
    $employee = habitEmployee();

    foreach ([2, 9, 16] as $ago) {
        habitFailure($employee, $ago, [], ['missing_entry' => true]);
    }

    $viewer = User::create(['name' => 'RRHH', 'email' => 'rrhh-hab@test.com', 'password' => bcrypt('secret')]);
    $viewer->givePermissionTo(Permission::firstOrCreate(['name' => 'view_any_attendance_day', 'guard_name' => 'web']));
    $other = User::create(['name' => 'Otro', 'email' => 'otro-hab@test.com', 'password' => bcrypt('secret')]);

    $this->artisan('attendance:notify-marking-habits', ['--dry-run' => true])->assertSuccessful();
    expect($viewer->notifications()->count())->toBe(0);

    $this->artisan('attendance:notify-marking-habits')->assertSuccessful();

    $notification = $viewer->notifications()->where('type', MarkingHabitsNotification::class)->first();

    expect($notification)->not->toBeNull()
        ->and($notification->data['marking_habits_count'])->toBe(1)
        ->and($notification->data['body'])->toContain($employee->first_name)->toContain('solo la salida')
        ->and($other->notifications()->count())->toBe(0);

    $this->artisan('attendance:notify-marking-habits')->assertSuccessful();
    expect($viewer->notifications()->count())->toBe(1);
});

it('no avisa nada si nadie repite hábitos', function () {
    habitEmployee();

    $this->artisan('attendance:notify-marking-habits')->assertSuccessful();

    expect(DatabaseNotification::count())->toBe(0);
});
