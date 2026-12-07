<?php

use App\Filament\Resources\HolidayResource\Pages\ManageHolidays;
use App\Models\Absence;
use App\Models\AttendanceDay;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\User;
use App\Services\HolidayService;
use App\Support\HolidayCatalog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/** Un martes ya pasado (laborable, sin horario cargado). */
const HOLIDAY_RECALC_DATE = '2026-11-10';

/** Sucursal de prueba. */
function recalcBranch(): Branch
{
    static $n = 7400000;
    $n++;

    $company = Company::first() ?? Company::create(['name' => 'Empresa Recalculo', 'ruc' => '7400000-1', 'employer_number' => 7400000]);

    return Branch::create(['name' => "SucRec {$n}", 'company_id' => $company->id]);
}

/** Empleado activo en la sucursal. */
function recalcEmployee(Branch $branch): Employee
{
    static $ci = 7500000;
    $ci++;

    return Employee::create(['first_name' => 'Feriado', 'last_name' => "Prueba{$ci}", 'ci' => (string) $ci, 'branch_id' => $branch->id, 'status' => 'active']);
}

/** Jornada sin marcaciones, ausente (con su ausencia pendiente). */
function recalcAbsentDay(Employee $employee, string $date = HOLIDAY_RECALC_DATE): AttendanceDay
{
    return AttendanceDay::create(['employee_id' => $employee->id, 'date' => $date, 'status' => 'absent', 'is_calculated' => true]);
}

function recalcAdmin(): User
{
    return tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web'])));
}

it('al cargar un feriado rehace la jornada ausente y quita la ausencia pendiente', function () {
    $day = recalcAbsentDay(recalcEmployee(recalcBranch()));
    expect(Absence::where('attendance_day_id', $day->id)->exists())->toBeTrue();

    $holiday = Holiday::create(['date' => HOLIDAY_RECALC_DATE, 'name' => 'Feriado de prueba', 'type' => 'national_fixed']);
    $result = app(HolidayService::class)->recalculateHoliday($holiday);

    expect($result)->toBe(['recalculated' => 1, 'skipped' => 0])
        ->and($day->fresh()->status)->toBe('holiday')
        ->and(Absence::where('attendance_day_id', $day->id)->exists())->toBeFalse();
});

it('al quitar un feriado pasado, quien no marcó queda con una ausencia pendiente', function () {
    $employee = recalcEmployee(recalcBranch());
    $holiday = Holiday::create(['date' => HOLIDAY_RECALC_DATE, 'name' => 'Feriado de prueba', 'type' => 'national_fixed']);
    $day = recalcAbsentDay($employee);
    app(HolidayService::class)->recalculateHoliday($holiday);
    expect($day->fresh()->status)->toBe('holiday');

    $holiday->delete();
    $result = app(HolidayService::class)->recalculateHoliday($holiday);

    expect($result['recalculated'])->toBe(1)
        ->and($day->fresh()->status)->toBe('absent')
        ->and(Absence::where('attendance_day_id', $day->id)->where('status', 'pending')->exists())->toBeTrue();
});

it('solo rehace las sucursales a las que aplica el feriado', function () {
    $a = recalcBranch();
    $b = recalcBranch();
    $dayA = recalcAbsentDay(recalcEmployee($a));
    $dayB = recalcAbsentDay(recalcEmployee($b));

    $holiday = Holiday::create(['date' => HOLIDAY_RECALC_DATE, 'name' => 'Solo A', 'type' => 'national_fixed', 'branch_ids' => [$a->id]]);
    app(HolidayService::class)->recalculateHoliday($holiday);

    expect($dayA->fresh()->status)->toBe('holiday')
        ->and($dayB->fresh()->status)->toBe('absent');
});

it('al cambiar de fecha o de sucursales rehace también lo que quedó fuera', function () {
    $a = recalcBranch();
    $b = recalcBranch();
    $dayA = recalcAbsentDay(recalcEmployee($a));
    $holiday = Holiday::create(['date' => HOLIDAY_RECALC_DATE, 'name' => 'Cambiante', 'type' => 'national_fixed', 'branch_ids' => [$a->id]]);
    app(HolidayService::class)->recalculateHoliday($holiday);
    expect($dayA->fresh()->status)->toBe('holiday');

    $previous = ['date' => HOLIDAY_RECALC_DATE, 'branch_ids' => [$a->id]];
    $holiday->update(['branch_ids' => [$b->id]]);
    app(HolidayService::class)->recalculateHoliday($holiday, $previous);

    expect($dayA->fresh()->status)->toBe('absent');
});

it('omite las jornadas con decisiones de RR.HH. o con nómina', function () {
    $employee = recalcEmployee(recalcBranch());
    $day = recalcAbsentDay($employee);
    $day->forceFill(['manual_adjustment' => true])->save();

    $holiday = Holiday::create(['date' => HOLIDAY_RECALC_DATE, 'name' => 'Con ajuste', 'type' => 'national_fixed']);
    $result = app(HolidayService::class)->recalculateHoliday($holiday);

    expect($result)->toBe(['recalculated' => 0, 'skipped' => 1])
        ->and($day->fresh()->status)->toBe('absent');
});

it('no toca fechas futuras ni la jornada vacía de hoy', function () {
    $employee = recalcEmployee(recalcBranch());
    $today = recalcAbsentDay($employee, today()->toDateString());

    $plan = app(HolidayService::class)->plan(today(), null);
    expect($plan['recalculable'])->toHaveCount(0)->and($plan['skipped'])->toHaveCount(0);

    expect(app(HolidayService::class)->plan(today()->addDays(3), null)['recalculable'])->toHaveCount(0)
        ->and($today->fresh()->status)->toBe('absent');
});

it('la vista previa cuenta jornadas, ausencias y omitidas, y lo describe en texto', function () {
    $branch = recalcBranch();
    recalcAbsentDay(recalcEmployee($branch));
    $protected = recalcAbsentDay(recalcEmployee($branch));
    $protected->forceFill(['manual_adjustment' => true])->save();

    $impact = app(HolidayService::class)->impact(HOLIDAY_RECALC_DATE, [$branch->id]);

    expect($impact['recalculable'])->toBe(1)
        ->and($impact['skipped'])->toBe(1)
        ->and($impact['absences_removed'])->toBe(1)
        ->and($impact['branches'])->toBe($branch->name)
        ->and(HolidayService::describeImpact($impact))->toContain('Se rehacerán 1 jornada(s)')->toContain('dejarán de serlo')->toContain('se omiten');

    $future = app(HolidayService::class)->impact(today()->addMonth(), null);
    expect($future['future'])->toBeTrue()
        ->and(HolidayService::describeImpact($future))->toContain('fecha futura');
});

it('el formulario pide confirmar cuando se rehacen jornadas y las rehace al guardar', function () {
    $day = recalcAbsentDay(recalcEmployee(recalcBranch()));
    $data = ['date' => HOLIDAY_RECALC_DATE, 'name' => 'Con vista previa', 'type' => 'national_fixed', 'branch_ids' => []];

    Livewire::actingAs(recalcAdmin())->test(ManageHolidays::class)
        ->set('activeTab', 'all')
        ->callAction('create', $data)
        ->assertHasActionErrors(['confirm_recalculation']);

    expect(Holiday::count())->toBe(0)->and($day->fresh()->status)->toBe('absent');

    Livewire::actingAs(recalcAdmin())->test(ManageHolidays::class)
        ->set('activeTab', 'all')
        ->callAction('create', $data + ['confirm_recalculation' => true])
        ->assertHasNoActionErrors();

    expect(Holiday::count())->toBe(1)->and($day->fresh()->status)->toBe('holiday');
});

it('eliminar un feriado desde la tabla rehace las jornadas', function () {
    $employee = recalcEmployee(recalcBranch());
    $holiday = Holiday::create(['date' => HOLIDAY_RECALC_DATE, 'name' => 'A quitar', 'type' => 'national_fixed']);
    $day = recalcAbsentDay($employee);
    app(HolidayService::class)->recalculateHoliday($holiday);
    expect($day->fresh()->status)->toBe('holiday');

    Livewire::actingAs(recalcAdmin())->test(ManageHolidays::class)
        ->set('activeTab', 'all')
        ->callTableAction('delete', $holiday);

    expect(Holiday::count())->toBe(0)->and($day->fresh()->status)->toBe('absent');
});

it('cargar los feriados fijos de un año rehace las jornadas ya calculadas', function () {
    $day = recalcAbsentDay(recalcEmployee(recalcBranch()), '2026-05-01');

    HolidayCatalog::load(2026);

    expect($day->fresh()->status)->toBe('holiday');
});
