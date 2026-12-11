<?php

use App\Exports\WarningReportExport;
use App\Filament\Pages\ReportsIndex;
use App\Filament\Pages\WarningReport;
use App\Models\User;
use App\Models\Warning;
use App\Services\WarningReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

require_once __DIR__.'/../Support/SuspensionHelpers.php';

beforeEach(function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 21, 10, 0));
});

afterEach(fn () => Carbon::setTestNow());

/** Amonestación emitida hace `$daysAgo` días con el tipo, motivo y suspensión dados. */
function warnRepWarning(int $employeeId, int $daysAgo = 5, string $type = 'written', string $reason = 'tardanza', int $suspension = 0): Warning
{
    return Warning::create([
        'employee_id' => $employeeId,
        'type' => $type,
        'reason' => $reason,
        'description' => 'Hecho de prueba',
        'issued_at' => Carbon::today()->subDays($daysAgo)->toDateString(),
        'issued_by_id' => User::factory()->create()->id,
    ]);
}

/** Usuario con los permisos dados, ya autenticado. */
function warnRepUser(array $permissions): User
{
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $role = Role::create(['name' => 'Rol WR '.uniqid(), 'guard_name' => 'web']);
    $role->syncPermissions($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

it('cuenta amonestaciones por tipo y motivo y deja afuera las anuladas', function () {
    $a = makeSuspEmployee();
    $b = makeSuspEmployee();
    warnRepWarning($a->id, 5, 'verbal', 'tardanza');
    warnRepWarning($a->id, 10, 'written', 'ausencia');
    warnRepWarning($b->id, 3, 'written', 'tardanza');
    warnRepWarning($b->id, 4, 'severe', 'conducta')->cancel('Error de carga');

    $totals = WarningReportService::totals();
    $byType = collect(WarningReportService::summaryByType())->pluck('count', 'key');
    $byReason = collect(WarningReportService::summaryByReason())->pluck('count', 'key');

    expect($totals['count'])->toBe(3)
        ->and($totals['employees'])->toBe(2)
        ->and($totals['cancelled'])->toBe(0)
        ->and($byType->all())->toBe(['written' => 2, 'verbal' => 1])
        ->and($byReason['tardanza'])->toBe(2)
        ->and($byReason->has('conducta'))->toBeFalse();
});

it('incluye las anuladas solo si se pide y no suman en los resúmenes', function () {
    $employee = makeSuspEmployee();
    warnRepWarning($employee->id);
    warnRepWarning($employee->id, 6)->cancel('Error de carga');

    $rows = WarningReportService::rows(['include_cancelled' => true]);

    expect($rows)->toHaveCount(2)
        ->and(collect($rows)->where('cancelled', true))->toHaveCount(1)
        ->and(WarningReportService::totals(['include_cancelled' => true])['count'])->toBe(1)
        ->and(WarningReportService::totals(['include_cancelled' => true])['cancelled'])->toBe(1)
        ->and(WarningReportService::rows())->toHaveCount(1);
});

it('marca reincidente con 2 o más vigentes en 12 meses y ni las anuladas ni las viejas cuentan', function () {
    $repeat = makeSuspEmployee();
    $single = makeSuspEmployee();
    $old = makeSuspEmployee();
    $withCancelled = makeSuspEmployee();

    warnRepWarning($repeat->id, 10);
    warnRepWarning($repeat->id, 100);
    warnRepWarning($single->id, 10);
    warnRepWarning($old->id, 10);
    warnRepWarning($old->id, 500);
    warnRepWarning($withCancelled->id, 10);
    warnRepWarning($withCancelled->id, 20)->cancel('Error');

    $byEmployee = collect(WarningReportService::byEmployee(['from' => Carbon::today()->subYears(3)->toDateString()]))
        ->keyBy('employee_id');

    expect($byEmployee[$repeat->id]['repeat'])->toBeTrue()
        ->and($byEmployee[$single->id]['repeat'])->toBeFalse()
        ->and($byEmployee[$old->id]['repeat'])->toBeFalse()
        ->and($byEmployee[$withCancelled->id]['repeat'])->toBeFalse();
});

it('la reincidencia no depende de los filtros de tipo ni de motivo', function () {
    $employee = makeSuspEmployee();
    warnRepWarning($employee->id, 10, 'verbal', 'tardanza');
    warnRepWarning($employee->id, 20, 'written', 'ausencia');

    $rows = WarningReportService::rows(['type' => 'verbal']);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['repeat'])->toBeTrue();
});

it('filtra solo reincidentes, solo con suspensión, por fechas y por búsqueda', function () {
    $repeat = makeSuspEmployee();
    $single = makeSuspEmployee();
    $suspended = makeSuspEmployee();
    warnRepWarning($repeat->id, 10);
    warnRepWarning($repeat->id, 20);
    warnRepWarning($single->id, 400);
    makeSuspWarning($suspended, 2);

    expect(collect(WarningReportService::rows(['only_repeat' => true]))->pluck('employee_id')->unique()->all())->toBe([$repeat->id])
        ->and(WarningReportService::rows(['from' => Carbon::today()->subDays(30)->toDateString()]))->toHaveCount(2)
        ->and(WarningReportService::rows(['search' => (string) $repeat->ci]))->toHaveCount(2)
        ->and(WarningReportService::rows(['only_suspension' => true]))->toHaveCount(1)
        ->and(WarningReportService::totals(['only_suspension' => true])['suspension_days'])->toBe(2);
});

it('agrupa el detalle por empleado con cantidad por tipo y suspensión', function () {
    $employee = makeSuspEmployee();
    warnRepWarning($employee->id, 5, 'verbal');
    warnRepWarning($employee->id, 8, 'severe');

    $row = WarningReportService::byEmployee()[0];

    expect($row['employee_id'])->toBe($employee->id)
        ->and($row['total'])->toBe(2)
        ->and($row['verbal'])->toBe(1)
        ->and($row['severe'])->toBe(1)
        ->and($row['written'])->toBe(0)
        ->and($row['warnings'])->toHaveCount(2);
});

it('el Excel trae las cuatro hojas y respeta los filtros', function () {
    $employee = makeSuspEmployee();
    warnRepWarning($employee->id, 5, 'verbal', 'tardanza');
    warnRepWarning($employee->id, 8, 'severe', 'conducta');

    $sheets = (new WarningReportExport(['type' => 'verbal']))->sheets();

    expect($sheets)->toHaveCount(4)
        ->and(collect($sheets)->map->title()->all())->toBe(['Por empleado', 'Amonestaciones', 'Por tipo', 'Por motivo'])
        ->and($sheets[1]->array())->toHaveCount(1)
        ->and($sheets[0]->array()[0][4])->toBe(1);
});

it('la página abre en el año en curso, filtra y exige permiso de ver amonestaciones', function () {
    warnRepUser(['view_any_warning', 'view_warning']);
    $employee = makeSuspEmployee();
    warnRepWarning($employee->id, 5, 'verbal');
    warnRepWarning($employee->id, 9, 'written');

    $component = Livewire::test(WarningReport::class)
        ->assertSet('from', '2026-01-01')
        ->assertSee('Reincidente');

    expect($component->instance()->totals()['count'])->toBe(2);

    $component->set('type', 'verbal');
    expect($component->instance()->totals()['count'])->toBe(1);

    $component->set('onlyRepeat', true)->assertSee('Solo reincidentes');

    warnRepUser([]);
    expect(WarningReport::canAccess())->toBeFalse();
});

it('el catálogo de reportes ofrece el reporte de amonestaciones', function () {
    expect(ReportsIndex::reportPages())->toContain(WarningReport::class);
});
