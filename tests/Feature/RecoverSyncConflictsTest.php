<?php

use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\AttendanceMarkFailure;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Terminal;
use App\Services\SyncConflictRecovery;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function recoveryEmployee(string $status = 'active'): Employee
{
    static $n = 8400000;
    $n++;

    $company = Company::create(['name' => "EmpRC {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucRC {$n}", 'company_id' => $company->id]);

    return Employee::create([
        'first_name' => 'Recupera', 'last_name' => 'Cola', 'ci' => (string) $n, 'email' => "rc{$n}@test.com",
        'branch_id' => $branch->id, 'status' => $status,
    ]);
}

function recoveryDay(Employee $employee, string $date, array $events): AttendanceDay
{
    $day = AttendanceDay::create(['employee_id' => $employee->id, 'date' => $date, 'status' => 'present']);

    foreach ($events as [$type, $time]) {
        $day->events()->create(['event_type' => $type, 'recorded_at' => "{$date} {$time}", 'source' => 'terminal']);
    }

    return $day;
}

function recoveryFailure(Employee $employee, string $type, string $date, string $time, ?Terminal $terminal = null): AttendanceMarkFailure
{
    static $c = 0;
    $c++;

    return AttendanceMarkFailure::record([
        'mode' => 'terminal', 'failure_type' => 'sync_conflict', 'employee_id' => $employee->id,
        'branch_id' => $employee->branch_id, 'attempted_event_type' => $type, 'failure_message' => 'Secuencia no válida.',
        'metadata' => [
            'client_event_id' => '11111111-0000-4000-8000-'.str_pad((string) $c, 12, '0', STR_PAD_LEFT),
            'recorded_at' => Carbon\Carbon::parse("{$date} {$time}", config('app.timezone'))->toIso8601String(),
            'terminal_id' => $terminal?->id,
        ],
    ]);
}

it('recupera descansos y salida que llegaron desordenados cuando la secuencia completa es válida', function () {
    $employee = recoveryEmployee();
    recoveryDay($employee, '2026-11-24', [['check_in', '06:23:09'], ['break_start', '14:11:42'], ['check_out', '17:01:11']]);

    $f1 = recoveryFailure($employee, 'break_start', '2026-11-24', '08:41:31');
    $f2 = recoveryFailure($employee, 'break_end', '2026-11-24', '08:55:15');
    $f3 = recoveryFailure($employee, 'break_end', '2026-11-24', '14:55:58');

    $result = app(SyncConflictRecovery::class)->run(app(SyncConflictRecovery::class)->candidates(), dryRun: false);

    $day = AttendanceDay::where('employee_id', $employee->id)->sole();

    expect($result['recovered_events'])->toBe(3)
        ->and($result['skipped'])->toBe([])
        ->and($day->events()->orderBy('recorded_at')->pluck('event_type')->all())
        ->toBe(['check_in', 'break_start', 'break_end', 'break_start', 'break_end', 'check_out'])
        ->and($f1->fresh()->resolution_status)->toBe('approved')
        ->and($f1->fresh()->resolved_event_id)->not->toBeNull()
        ->and($f1->fresh()->resolution_notes)->toBe(SyncConflictRecovery::NOTE)
        ->and($f3->fresh()->resolution_status)->toBe('approved');
});

it('en simulación no guarda nada pero informa lo que recuperaría', function () {
    $employee = recoveryEmployee();
    recoveryDay($employee, '2026-11-24', [['check_in', '06:23:09'], ['check_out', '17:01:11']]);
    $failure = recoveryFailure($employee, 'break_start', '2026-11-24', '08:41:31');

    $this->artisan('attendance:recover-sync-conflicts', ['--dry-run' => true])
        ->expectsOutputToContain('Se recuperarían: 1 marcaciones en 1 jornadas.')
        ->assertSuccessful();

    expect(AttendanceEvent::count())->toBe(2)
        ->and($failure->fresh()->resolution_status)->toBe('pending');
});

it('el comando carga con --force y deja resuelto el fallo', function () {
    $employee = recoveryEmployee();
    recoveryDay($employee, '2026-11-24', [['check_in', '06:23:09'], ['check_out', '17:01:11']]);
    $failure = recoveryFailure($employee, 'break_start', '2026-11-24', '08:41:31');

    $this->artisan('attendance:recover-sync-conflicts', ['--force' => true])->assertSuccessful();

    expect(AttendanceEvent::count())->toBe(3)
        ->and($failure->fresh()->resolution_status)->toBe('approved');
});

it('no carga el día si la secuencia completa no es válida y lo deja para revisión manual', function () {
    $employee = recoveryEmployee();
    recoveryDay($employee, '2026-11-25', [['check_in', '06:23:00']]);
    // Un fin de descanso sin inicio: aun ordenado por hora, la secuencia no cierra.
    $failure = recoveryFailure($employee, 'break_end', '2026-11-25', '09:00:00');

    $result = app(SyncConflictRecovery::class)->run(app(SyncConflictRecovery::class)->candidates(), dryRun: false);

    expect($result['recovered_events'])->toBe(0)
        ->and($result['skipped'][0]['reason'])->toBe(SyncConflictRecovery::SKIP_INVALID_SEQUENCE)
        ->and($result['skipped'][0]['detail'])->toContain('09:00 break_end*')
        ->and(AttendanceEvent::count())->toBe(1)
        ->and($failure->fresh()->resolution_status)->toBe('pending');
});

it('omite empleados inactivos, nóminas generadas y jornadas con decisiones de RR.HH.', function () {
    $inactive = recoveryEmployee('inactive');
    recoveryDay($inactive, '2026-11-24', [['check_in', '06:00:00']]);
    recoveryFailure($inactive, 'break_start', '2026-11-24', '08:00:00');

    $decided = recoveryEmployee();
    recoveryDay($decided, '2026-11-24', [['check_in', '06:00:00']])->update(['overtime_approved' => true]);
    recoveryFailure($decided, 'break_start', '2026-11-24', '08:00:00');

    $result = app(SyncConflictRecovery::class)->run(app(SyncConflictRecovery::class)->candidates(), dryRun: false);

    expect($result['recovered_events'])->toBe(0)
        ->and(collect($result['skipped'])->pluck('reason')->sort()->values()->all())
        ->toBe(collect([SyncConflictRecovery::SKIP_INACTIVE, SyncConflictRecovery::SKIP_PROTECTED])->sort()->values()->all());
});

it('no duplica una marcación que ya está registrada con ese client_event_id', function () {
    $employee = recoveryEmployee();
    recoveryDay($employee, '2026-11-24', [['check_in', '06:00:00']]);
    $failure = recoveryFailure($employee, 'break_start', '2026-11-24', '08:00:00');
    AttendanceEvent::where('employee_id', $employee->id)->first()->update(['client_event_id' => $failure->metadata['client_event_id']]);

    $result = app(SyncConflictRecovery::class)->run(app(SyncConflictRecovery::class)->candidates(), dryRun: false);

    expect($result['skipped'][0]['reason'])->toBe(SyncConflictRecovery::SKIP_ALREADY_LOADED)
        ->and(AttendanceEvent::count())->toBe(1);
});

it('filtra por terminal y solo toma conflictos pendientes de secuencia', function () {
    $employee = recoveryEmployee();
    $company = Company::first();
    $terminalA = Terminal::create(['name' => 'Terminal RC A', 'branch_id' => $employee->branch_id]);
    $terminalB = Terminal::create(['name' => 'Terminal RC B', 'branch_id' => $employee->branch_id]);
    recoveryDay($employee, '2026-11-24', [['check_in', '06:00:00']]);
    recoveryFailure($employee, 'break_start', '2026-11-24', '08:00:00', $terminalA);
    recoveryFailure($employee, 'break_end', '2026-11-24', '08:30:00', $terminalB)->update(['resolution_status' => 'dismissed']);

    $service = app(SyncConflictRecovery::class);

    expect($service->candidates($terminalA->id))->toHaveCount(1)
        ->and($service->candidates($terminalB->id))->toHaveCount(0)
        ->and($company)->not->toBeNull();
});
