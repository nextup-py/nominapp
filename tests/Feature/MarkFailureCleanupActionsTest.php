<?php

use App\Filament\Actions\MarkFailureCleanupActions;
use App\Filament\Resources\AttendanceMarkFailureResource\Pages\ListAttendanceMarkFailures;
use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\AttendanceMarkFailure;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/** Empleado activo con su sucursal. */
function cleanupEmployee(string $status = 'active'): Employee
{
    static $n = 9700000;
    $n++;

    $company = Company::create(['name' => "EmpCl {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucCl {$n}", 'company_id' => $company->id]);

    return Employee::create(['first_name' => 'Limpia', 'last_name' => "Panel{$n}", 'ci' => (string) $n, 'branch_id' => $branch->id, 'status' => $status]);
}

/** Jornada con marcaciones cargadas sin observadores (no recalcula). */
function cleanupDay(Employee $employee, array $events, string $date = '2026-11-10'): AttendanceDay
{
    $day = AttendanceDay::create(['employee_id' => $employee->id, 'date' => $date, 'status' => 'present', 'is_calculated' => true]);

    foreach ($events as [$type, $time]) {
        AttendanceEvent::withoutEvents(fn () => AttendanceEvent::create(['attendance_day_id' => $day->id, 'employee_id' => $employee->id, 'event_type' => $type, 'recorded_at' => "{$date} {$time}:00", 'source' => 'terminal']));
    }

    return $day;
}

/** Conflicto de secuencia pendiente, recién creado (el botón manual no espera las 24 h). */
function cleanupFailure(Employee $employee, string $type, string $time, string $date = '2026-11-10'): AttendanceMarkFailure
{
    static $c = 0;
    $c++;

    return AttendanceMarkFailure::create([
        'failure_type' => 'sync_conflict',
        'failure_message' => 'Conflicto de prueba',
        'mode' => 'terminal',
        'employee_id' => $employee->id,
        'branch_id' => $employee->branch_id,
        'attempted_event_type' => $type,
        'occurred_at' => now(),
        'resolution_status' => 'pending',
        'metadata' => [
            'client_event_id' => '22222222-0000-4000-8000-'.str_pad((string) $c, 12, '0', STR_PAD_LEFT),
            'recorded_at' => Carbon::parse("{$date} {$time}", config('app.timezone'))->toIso8601String(),
        ],
    ]);
}

function cleanupAsSuperAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));
    test()->actingAs($user);

    return $user;
}

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-12 09:00:00', config('app.timezone')));
});

afterEach(fn () => Carbon::setTestNow());

it('muestra los botones de limpieza solo si hay conflictos pendientes que limpiar', function () {
    cleanupAsSuperAdmin();

    Livewire::test(ListAttendanceMarkFailures::class)
        ->assertActionHidden('recover_sync_conflicts')
        ->assertActionHidden('dismiss_noise_failures');

    cleanupFailure(cleanupEmployee(), 'check_out', '18:00');

    Livewire::test(ListAttendanceMarkFailures::class)
        ->assertActionVisible('recover_sync_conflicts')
        ->assertActionVisible('dismiss_noise_failures');
});

it('oculta los botones a quien puede ver los fallos pero no resolverlos', function () {
    foreach (['view_any_attendance_mark_failure', 'update_attendance_mark_failure'] as $name) {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }
    $this->actingAs(tap(User::factory()->create(), fn (User $u) => $u->givePermissionTo('view_any_attendance_mark_failure')));
    cleanupFailure(cleanupEmployee(), 'check_out', '18:00');

    Livewire::test(ListAttendanceMarkFailures::class)
        ->assertActionHidden('recover_sync_conflicts')
        ->assertActionHidden('dismiss_noise_failures');
});

it('descarta el ruido sin esperar las 24 horas y deja lo que necesita decisión', function () {
    $admin = cleanupAsSuperAdmin();

    $noisy = cleanupEmployee();
    cleanupDay($noisy, [['check_in', '07:18'], ['check_out', '18:07']]);
    $noise = cleanupFailure($noisy, 'check_in', '18:07');

    $needsDecision = cleanupEmployee();
    $decision = cleanupFailure($needsDecision, 'check_out', '18:00');

    Livewire::test(ListAttendanceMarkFailures::class)
        ->callAction('dismiss_noise_failures')
        ->assertNotified();

    expect($noise->fresh()->resolution_status)->toBe('dismissed')
        ->and($noise->fresh()->resolved_by_id)->toBe($admin->id)
        ->and($decision->fresh()->resolution_status)->toBe('pending')
        ->and(AttendanceEvent::count())->toBe(2);
});

it('la vista previa del descarte informa los conteos y los nombres sin guardar nada', function () {
    cleanupAsSuperAdmin();

    $noisy = cleanupEmployee();
    cleanupDay($noisy, [['check_in', '07:18'], ['check_out', '18:07']]);
    $noise = cleanupFailure($noisy, 'check_in', '18:07');
    cleanupFailure(cleanupEmployee(), 'check_out', '18:00');

    $html = (string) MarkFailureCleanupActions::noisePreview();

    expect($html)->toContain('<strong>1</strong> fallo(s)')
        ->toContain('Quedan para revisión: <strong>1</strong>')
        ->toContain($noisy->full_name)
        ->and($noise->fresh()->resolution_status)->toBe('pending');
});

it('recupera las marcaciones que llegaron desordenadas y aprueba sus conflictos', function () {
    $admin = cleanupAsSuperAdmin();

    $employee = cleanupEmployee();
    $day = cleanupDay($employee, [['check_in', '06:23'], ['check_out', '17:01']]);
    $start = cleanupFailure($employee, 'break_start', '08:41');
    $end = cleanupFailure($employee, 'break_end', '08:55');

    $html = (string) MarkFailureCleanupActions::recoverPreview();
    expect($html)->toContain('<strong>2</strong> marcación(es)')
        ->and($start->fresh()->resolution_status)->toBe('pending');

    Livewire::test(ListAttendanceMarkFailures::class)
        ->callAction('recover_sync_conflicts')
        ->assertNotified();

    expect($day->events()->orderBy('recorded_at')->pluck('event_type')->all())->toBe(['check_in', 'break_start', 'break_end', 'check_out'])
        ->and($start->fresh()->resolution_status)->toBe('approved')
        ->and($end->fresh()->resolution_status)->toBe('approved')
        ->and($end->fresh()->resolved_by_id)->toBe($admin->id);
});

it('no carga nada si la secuencia del día completa no es válida', function () {
    cleanupAsSuperAdmin();

    $employee = cleanupEmployee();
    cleanupDay($employee, [['check_in', '07:00']]);
    $failure = cleanupFailure($employee, 'check_out', '18:00', '2026-11-10');
    cleanupFailure($employee, 'check_out', '18:01', '2026-11-10');

    expect((string) MarkFailureCleanupActions::recoverPreview())->toContain('No hay conflictos que se puedan recuperar solos')
        ->toContain('Quedan para revisión manual');

    Livewire::test(ListAttendanceMarkFailures::class)->callAction('recover_sync_conflicts');

    expect($failure->fresh()->resolution_status)->toBe('pending')
        ->and(AttendanceEvent::count())->toBe(1);
});
