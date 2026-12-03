<?php

use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\AttendanceMarkFailure;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Services\MarkFailureNoiseCleaner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

/** Empleado activo con una jornada del día dado (martes 10/11/2026 por defecto). */
function noiseEmployee(string $status = 'active'): Employee
{
    static $n = 9500000;
    $n++;

    $company = Company::create(['name' => "EmpNs {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucNs {$n}", 'company_id' => $company->id]);

    return Employee::create(['first_name' => 'Ns', 'last_name' => "Test{$n}", 'ci' => (string) $n, 'branch_id' => $branch->id, 'status' => $status]);
}

/** Registra eventos manuales del día (sin observadores, para no recalcular la jornada). */
function noiseDay(Employee $employee, array $events, string $date = '2026-11-10'): AttendanceDay
{
    $day = AttendanceDay::create(['employee_id' => $employee->id, 'date' => $date, 'status' => 'present', 'is_calculated' => true]);

    foreach ($events as [$type, $time]) {
        AttendanceEvent::withoutEvents(fn () => AttendanceEvent::create(['attendance_day_id' => $day->id, 'employee_id' => $employee->id, 'event_type' => $type, 'recorded_at' => "{$date} {$time}:00", 'source' => 'terminal']));
    }

    return $day;
}

/** Fallo de conflicto de secuencia pendiente, creado hace dos días (fuera de la espera de 24 h). */
function noiseFailure(Employee $employee, string $type, string $time, string $date = '2026-11-10', array $attributes = []): AttendanceMarkFailure
{
    $failure = AttendanceMarkFailure::create([
        'failure_type' => 'sync_conflict',
        'failure_message' => 'Conflicto de prueba',
        'mode' => 'terminal',
        'employee_id' => $employee->id,
        'attempted_event_type' => $type,
        'occurred_at' => now(),
        'resolution_status' => 'pending',
        'metadata' => ['recorded_at' => Carbon::parse("{$date} {$time}", config('app.timezone'))->toIso8601String(), ...($attributes['metadata'] ?? [])],
    ]);
    $failure->forceFill(['created_at' => now()->subDays(2)])->saveQuietly();

    return $failure;
}

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-12 09:00:00', config('app.timezone')));
});

afterEach(fn () => Carbon::setTestNow());

it('descarta la entrada de más al irse cuando la salida ya está registrada', function () {
    $employee = noiseEmployee();
    noiseDay($employee, [['check_in', '07:18'], ['check_out', '18:07']]);
    $failure = noiseFailure($employee, 'check_in', '18:07');

    $result = app(MarkFailureNoiseCleaner::class)->run(collect([$failure]), dryRun: false);

    expect($result['dismissed'])->toBe(1)
        ->and($result['by_reason'])->toBe([MarkFailureNoiseCleaner::REASON_SHADOWED => 1])
        ->and($failure->fresh()->resolution_status)->toBe('dismissed')
        ->and($failure->fresh()->resolution_notes)->toContain('Descartado automáticamente');
});

it('descarta el doble toque: el mismo tipo ya está registrado cerca', function () {
    $employee = noiseEmployee();
    noiseDay($employee, [['check_in', '07:00'], ['check_out', '18:02']]);
    $failure = noiseFailure($employee, 'check_out', '18:03');

    expect(app(MarkFailureNoiseCleaner::class)->classify($failure))->toBe(MarkFailureNoiseCleaner::REASON_REPEAT);
});

it('descarta una salida que ya se cargó a mano para ese día', function () {
    $employee = noiseEmployee();
    noiseDay($employee, [['check_in', '07:30'], ['check_out', '12:00']]);
    $failure = noiseFailure($employee, 'check_out', '12:01', attributes: ['metadata' => ['missing_entry' => true]]);

    expect(app(MarkFailureNoiseCleaner::class)->classify($failure))->not->toBeNull();
});

it('descarta el fallo de un empleado inactivo', function () {
    $failure = noiseFailure(noiseEmployee('inactive'), 'check_out', '17:00');

    expect(app(MarkFailureNoiseCleaner::class)->classify($failure))->toBe(MarkFailureNoiseCleaner::REASON_INACTIVE);
});

it('no toca una salida sin entrada con el día vacío: necesita una decisión de RR.HH.', function () {
    $employee = noiseEmployee();
    $failure = noiseFailure($employee, 'check_out', '12:00', attributes: ['metadata' => ['missing_entry' => true]]);

    $result = app(MarkFailureNoiseCleaner::class)->run(collect([$failure]), dryRun: false);

    expect($result['dismissed'])->toBe(0)
        ->and($result['review'])->toBe(1)
        ->and($failure->fresh()->resolution_status)->toBe('pending');
});

it('no descarta un fallo si las marcaciones del día quedan lejos de la hora', function () {
    $employee = noiseEmployee();
    noiseDay($employee, [['check_in', '07:00'], ['break_start', '09:00']]);
    $failure = noiseFailure($employee, 'check_out', '17:00');

    expect(app(MarkFailureNoiseCleaner::class)->classify($failure))->toBeNull();
});

it('el comando respeta la espera de 24 horas y --dry-run no guarda nada', function () {
    $employee = noiseEmployee();
    noiseDay($employee, [['check_in', '07:18'], ['check_out', '18:07']]);
    $old = noiseFailure($employee, 'check_in', '18:07');
    $recent = noiseFailure($employee, 'check_in', '18:07');
    $recent->forceFill(['created_at' => now()->subHours(2)])->saveQuietly();

    Artisan::call('attendance:dismiss-noise-failures', ['--dry-run' => true]);

    expect(Artisan::output())->toContain('Se descartarían: 1')
        ->and($old->fresh()->resolution_status)->toBe('pending');

    Artisan::call('attendance:dismiss-noise-failures', ['--force' => true]);

    expect($old->fresh()->resolution_status)->toBe('dismissed')
        ->and($recent->fresh()->resolution_status)->toBe('pending');
});

it('no analiza fallos que no son conflictos de secuencia ni los ya resueltos', function () {
    $employee = noiseEmployee();
    noiseDay($employee, [['check_in', '07:18'], ['check_out', '18:07']]);
    $other = noiseFailure($employee, 'check_in', '18:07');
    $other->forceFill(['failure_type' => 'face_no_match'])->saveQuietly();
    $done = noiseFailure($employee, 'check_in', '18:07');
    $done->forceFill(['resolution_status' => 'approved'])->saveQuietly();

    expect(app(MarkFailureNoiseCleaner::class)->candidates())->toHaveCount(0);
});
