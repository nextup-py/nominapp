<?php

use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Position;
use App\Models\Terminal;
use App\Services\AttendanceCalculator;
use App\Services\AttendanceEventSyncService;
use App\Support\HolidayCatalog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.timezone' => 'America/Asuncion']);
});

afterEach(fn () => Carbon::setTestNow());

/** Sucursal con la zona horaria indicada. */
function tzBranch(string $timezone = 'America/Asuncion'): Branch
{
    static $n = 6100000;
    $n++;

    $company = Company::create(['name' => "EmpTz {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);

    return Branch::create(['name' => "SucTz {$n}", 'company_id' => $company->id, 'timezone' => $timezone]);
}

/** Empleado activo con contrato en la sucursal. */
function tzEmployee(Branch $branch): Employee
{
    static $ci = 6200000;
    $ci++;

    $department = Department::create(['name' => "DeptTz {$ci}", 'company_id' => $branch->company_id]);
    $position = Position::create(['name' => "CargoTz {$ci}", 'department_id' => $department->id]);
    $employee = Employee::create(['first_name' => 'Zona', 'last_name' => "Horaria{$ci}", 'ci' => (string) $ci, 'branch_id' => $branch->id, 'status' => 'active']);

    Contract::create([
        'employee_id' => $employee->id, 'type' => 'indefinido', 'start_date' => now()->subYear(), 'salary_type' => 'mensual',
        'salary' => 2_550_000, 'position_id' => $position->id, 'department_id' => $department->id, 'status' => 'active',
    ]);

    return $employee->fresh();
}

it('una sucursal nueva usa la zona de Asunción y una zona inválida vuelve a ella', function () {
    $branch = tzBranch();
    expect($branch->fresh()->timezone)->toBe('America/Asuncion')
        ->and($branch->hasOwnTimezone())->toBeFalse();

    $branch->update(['timezone' => 'Mars/Olympus']);

    expect($branch->fresh()->timezone)->toBe('America/Asuncion');
});

it('la hora local de una sucursal de Chile va una hora atrás de Asunción en invierno', function () {
    Carbon::setTestNow(Carbon::parse('2026-07-15 12:00:00', 'UTC'));
    $chile = tzBranch('America/Santiago');
    $paraguay = tzBranch();

    expect($paraguay->now()->format('H:i'))->toBe('09:00')
        ->and($chile->now()->format('H:i'))->toBe('08:00')
        ->and($chile->toLocal('2026-07-15T12:00:00Z')->format('Y-m-d H:i:s'))->toBe('2026-07-15 08:00:00')
        ->and($chile->hasOwnTimezone())->toBeTrue()
        ->and(Branch::anyOwnTimezone())->toBeTrue();
});

it('en verano Chile y Paraguay comparten la hora', function () {
    $chile = tzBranch('America/Santiago');

    expect($chile->toLocal('2026-12-07T12:00:00Z')->format('H:i'))->toBe('09:00');
});

it('sincronizar guarda la marcación con la hora local de la sucursal del empleado', function () {
    $employee = tzEmployee(tzBranch('America/Santiago'));
    $terminal = Terminal::create(['name' => 'Terminal Chile', 'branch_id' => $employee->branch_id]);
    $clientEventId = (string) Str::uuid();

    app(AttendanceEventSyncService::class)->syncBatch($terminal, [[
        'client_event_id' => $clientEventId,
        'employee_id' => $employee->id,
        'event_type' => 'check_in',
        'recorded_at' => '2026-07-15T12:00:00.000Z',
    ]]);

    $event = AttendanceEvent::where('client_event_id', $clientEventId)->first();

    expect($event->recorded_at->format('Y-m-d H:i:s'))->toBe('2026-07-15 08:00:00');
});

it('la vigilancia del terminal usa la hora local de su sucursal', function () {
    // 10:30 UTC = 07:30 en Asunción y 06:30 en Santiago (invierno).
    Carbon::setTestNow(Carbon::parse('2026-07-15 10:30:00', 'UTC'));

    $window = ['watch_from' => '07:00:00', 'watch_to' => '18:00:00'];
    $inParaguay = Terminal::create(['name' => 'Terminal PY', 'branch_id' => tzBranch()->id, ...$window]);
    $inChile = Terminal::create(['name' => 'Terminal CL', 'branch_id' => tzBranch('America/Santiago')->id, ...$window]);

    expect($inParaguay->fresh()->isWithinWatchWindow())->toBeTrue()
        ->and($inChile->fresh()->isWithinWatchWindow())->toBeFalse();
});

it('un feriado sin sucursales aplica a todas y con sucursales solo a esas', function () {
    $paraguay = tzBranch();
    $chile = tzBranch('America/Santiago');

    Holiday::create(['date' => '2026-12-08', 'name' => 'Inmaculada', 'type' => 'national_fixed']);
    Holiday::create(['date' => '2026-09-29', 'name' => 'Batalla de Boquerón', 'type' => 'national_fixed', 'branch_ids' => [$paraguay->id]]);

    expect(Holiday::isHoliday('2026-12-08', $paraguay->id))->toBeTrue()
        ->and(Holiday::isHoliday('2026-12-08', $chile->id))->toBeTrue()
        ->and(Holiday::isHoliday('2026-09-29', $paraguay->id))->toBeTrue()
        ->and(Holiday::isHoliday('2026-09-29', $chile->id))->toBeFalse()
        ->and(Holiday::isHoliday('2026-09-29'))->toBeTrue()
        ->and(Holiday::forDate('2026-09-29', $chile->id))->toBeNull()
        ->and(Holiday::datesBetween('2026-09-01', '2026-12-31', $chile->id))->toBe(['2026-12-08'])
        ->and(Holiday::datesBetween('2026-09-01', '2026-12-31', $paraguay->id))->toBe(['2026-09-29', '2026-12-08']);
});

it('normaliza las sucursales del feriado y vacío significa todas', function () {
    $holiday = Holiday::create(['date' => '2026-05-01', 'name' => 'Trabajador', 'type' => 'national_fixed', 'branch_ids' => ['2', '1', '1']]);
    expect($holiday->fresh()->branch_ids)->toBe([1, 2]);

    $holiday->update(['branch_ids' => []]);

    expect($holiday->fresh()->branch_ids)->toBeNull()
        ->and($holiday->fresh()->branchesLabel())->toBe('Todas las sucursales');
});

it('copiar los feriados fijos al próximo año conserva las sucursales', function () {
    $branch = tzBranch();
    Holiday::create(['date' => '2026-09-29', 'name' => 'Boquerón', 'type' => 'national_fixed', 'branch_ids' => [$branch->id]]);

    HolidayCatalog::copyFixed(2026);

    expect(Holiday::where('date', '2027-09-29')->first()->branch_ids)->toBe([$branch->id]);
});

it('la jornada de un feriado de otra sucursal no se marca como feriado', function () {
    $paraguay = tzEmployee(tzBranch());
    $chile = tzEmployee(tzBranch('America/Santiago'));
    Holiday::create(['date' => '2026-09-29', 'name' => 'Boquerón', 'type' => 'national_fixed', 'branch_ids' => [$paraguay->branch_id]]);

    $dayFor = function (Employee $employee) {
        $day = AttendanceDay::create(['employee_id' => $employee->id, 'date' => '2026-09-29', 'status' => 'absent']);
        AttendanceCalculator::apply($day);

        return $day->is_holiday;
    };

    expect($dayFor($paraguay))->toBeTrue()
        ->and($dayFor($chile))->toBeFalse();
});
