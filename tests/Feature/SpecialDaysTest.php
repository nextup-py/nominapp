<?php

use App\Filament\Resources\SpecialDayResource\Pages\ManageSpecialDays;
use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Schedule;
use App\Models\ScheduleDay;
use App\Models\SpecialDay;
use App\Models\User;
use App\Notifications\MassLatenessNotification;
use App\Services\AttendanceCalculator;
use App\Services\MassLatenessService;
use App\Services\ScheduleAssignmentService;
use App\Services\SpecialDayService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-02 12:00:00', config('app.timezone')));
});

afterEach(fn () => Carbon::setTestNow());

/** Empleado con horario 07:30–17:30 de lunes a viernes. */
function rainEmployee(?Branch $branch = null): Employee
{
    static $n = 9500000;
    $n++;

    if (! $branch) {
        $company = Company::create(['name' => "EmpLl {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
        $branch = Branch::create(['name' => "SucLl {$n}", 'company_id' => $company->id]);
    }

    $employee = Employee::create(['first_name' => 'Lluvia', 'last_name' => "Test{$n}", 'ci' => (string) $n, 'branch_id' => $branch->id, 'status' => 'active']);

    $schedule = Schedule::create(['name' => "Horario Ll {$n}", 'shift_type' => 'diurno', 'description' => null]);
    foreach ([1, 2, 3, 4, 5] as $dow) {
        ScheduleDay::create(['schedule_id' => $schedule->id, 'day_of_week' => $dow, 'is_active' => true, 'start_time' => '07:30', 'end_time' => '17:30']);
    }
    ScheduleAssignmentService::assign($employee, $schedule, Carbon::parse('2025-01-01'));

    return $employee->fresh();
}

/** Jornada del 2026-12-02 (miércoles) con entrada a la hora dada, calculada. */
function rainDay(Employee $employee, string $in = '08:30'): AttendanceDay
{
    $day = AttendanceDay::create(['employee_id' => $employee->id, 'date' => '2026-12-02', 'status' => 'present', 'is_calculated' => false]);
    AttendanceEvent::create(['attendance_day_id' => $day->id, 'employee_id' => $employee->id, 'event_type' => 'check_in', 'recorded_at' => Carbon::parse("2026-12-02 {$in}", config('app.timezone')), 'source' => 'terminal']);
    $day = $day->fresh();
    AttendanceCalculator::apply($day);
    $day->save();

    return $day->fresh();
}

function rainSpecialDay(Employee $employee, array $attrs = []): SpecialDay
{
    return SpecialDay::create(array_merge([
        'company_id' => $employee->branch->company_id, 'date' => '2026-12-02', 'reason' => 'Temporal',
    ], $attrs));
}

it('sin día especial la llegada tarde cuenta; con día especial queda en 0 y guarda el motivo', function () {
    $employee = rainEmployee();

    expect((int) rainDay($employee)->late_minutes)->toBe(60);

    AttendanceDay::query()->delete();
    $special = rainSpecialDay($employee);
    $day = rainDay($employee);

    expect((int) $day->late_minutes)->toBe(0)->and($day->special_day_id)->toBe($special->id);
});

it('un día especial de sucursales elegidas no alcanza a otra sucursal de la empresa', function () {
    $employee = rainEmployee();
    $other = rainEmployee(Branch::create(['name' => 'Otra Ll', 'company_id' => $employee->branch->company_id]));
    rainSpecialDay($employee, ['branch_ids' => [$employee->branch_id]]);

    expect((int) rainDay($employee)->late_minutes)->toBe(0)
        ->and((int) rainDay($other)->late_minutes)->toBe(60);
});

it('un día especial de toda la empresa no alcanza a otra empresa', function () {
    $employee = rainEmployee();
    $foreign = rainEmployee();
    rainSpecialDay($employee);

    expect((int) rainDay($foreign)->late_minutes)->toBe(60)
        ->and(SpecialDayService::forEmployee($employee, '2026-12-02'))->not->toBeNull()
        ->and(SpecialDayService::forEmployee($foreign, '2026-12-02'))->toBeNull();
});

it('al cargar el día recalcula las jornadas ya calculadas, salvo las protegidas', function () {
    $normal = rainEmployee();
    $protected = rainEmployee(Branch::create(['name' => 'Prot Ll', 'company_id' => $normal->branch->company_id]));
    $normalDay = rainDay($normal);
    $protectedDay = rainDay($protected);
    $protectedDay->update(['tardiness_deduction_approved' => true]);

    $special = rainSpecialDay($normal);
    $result = app(SpecialDayService::class)->recalculate($special);

    expect($result)->toBe(['recalculated' => 1, 'skipped' => 1])
        ->and((int) $normalDay->fresh()->late_minutes)->toBe(0)
        ->and((int) $protectedDay->fresh()->late_minutes)->toBe(60);
});

it('al eliminar el día especial las llegadas tarde vuelven a contar', function () {
    $employee = rainEmployee();
    $special = rainSpecialDay($employee);
    $day = rainDay($employee);

    $special->delete();
    app(SpecialDayService::class)->recalculate($special);

    expect((int) $day->fresh()->late_minutes)->toBe(60)->and($day->fresh()->special_day_id)->toBeNull();
});

it('detecta sucursales con llegadas tarde masivas y no si hay día especial', function () {
    $first = rainEmployee();
    $branch = $first->branch;
    $employees = collect([$first, rainEmployee($branch), rainEmployee($branch), rainEmployee($branch), rainEmployee($branch)]);
    $employees->each(fn ($e) => rainDay($e, '09:00'));
    rainDay(rainEmployee($branch), '07:30');

    $rows = app(MassLatenessService::class)->find();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['late'])->toBe(5)
        ->and($rows[0]['marked'])->toBe(6);

    rainSpecialDay($first);
    expect(app(MassLatenessService::class)->find())->toHaveCount(0);
});

it('no avisa con pocas personas tarde', function () {
    $first = rainEmployee();
    rainDay($first, '09:00');
    rainDay(rainEmployee($first->branch), '09:00');

    expect(app(MassLatenessService::class)->find())->toHaveCount(0);
});

it('avisa una vez por día a quien ve asistencias y respeta --dry-run', function () {
    $first = rainEmployee();
    foreach ([$first, rainEmployee($first->branch), rainEmployee($first->branch), rainEmployee($first->branch)] as $e) {
        rainDay($e, '09:00');
    }

    $viewer = User::create(['name' => 'RRHH', 'email' => 'rrhh-ll@test.com', 'password' => bcrypt('secret')]);
    $viewer->givePermissionTo(Permission::firstOrCreate(['name' => 'view_any_attendance_day', 'guard_name' => 'web']));
    $other = User::create(['name' => 'Otro', 'email' => 'otro-ll@test.com', 'password' => bcrypt('secret')]);

    $this->artisan('attendance:notify-mass-lateness', ['--dry-run' => true])->assertSuccessful();
    expect($viewer->notifications()->count())->toBe(0);

    $this->artisan('attendance:notify-mass-lateness')->assertSuccessful();
    $this->artisan('attendance:notify-mass-lateness')->assertSuccessful();

    expect($viewer->notifications()->where('type', MassLatenessNotification::class)->count())->toBe(1)
        ->and($other->notifications()->count())->toBe(0);
});

it('el listado de días especiales crea con alcance y recalcula', function () {
    $employee = rainEmployee();
    $day = rainDay($employee);

    $admin = User::factory()->create();
    $admin->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));
    $this->actingAs($admin);

    Livewire::test(ManageSpecialDays::class)
        ->callAction('create', ['date' => '2026-12-02', 'reason' => 'Temporal', 'company_id' => $employee->branch->company_id, 'branch_ids' => []])
        ->assertHasNoActionErrors();

    $special = SpecialDay::first();

    expect($special->branch_ids)->toBeNull()
        ->and($special->created_by_id)->toBe($admin->id)
        ->and((int) $day->fresh()->late_minutes)->toBe(0);
});
