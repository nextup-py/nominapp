<?php

use App\Exports\HolidaysExport;
use App\Filament\Resources\HolidayResource\Pages\ManageHolidays;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Holiday;
use App\Models\User;
use App\Support\HolidayCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/** Sucursal de prueba. */
function holidayTestBranch(): Branch
{
    static $n = 7300000;
    $n++;

    $company = Company::first() ?? Company::create(['name' => 'Empresa Feriados', 'ruc' => '7300000-1', 'employer_number' => 7300000]);

    return Branch::create(['name' => "SucFer {$n}", 'company_id' => $company->id]);
}

function holidayTestAdmin(): User
{
    return tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web'])));
}

it('admite varios feriados en una fecha si no comparten sucursales', function () {
    $paraguay = holidayTestBranch();
    $chile = holidayTestBranch();

    Holiday::create(['date' => '2026-12-08', 'name' => 'Inmaculada', 'type' => 'national_fixed', 'branch_ids' => [$paraguay->id]]);
    expect(Holiday::conflictFor('2026-12-08', [$chile->id]))->toBeNull();

    Holiday::create(['date' => '2026-12-08', 'name' => 'Inmaculada Concepción', 'type' => 'national_fixed', 'branch_ids' => [$chile->id]]);

    expect(Holiday::whereDate('date', '2026-12-08')->count())->toBe(2)
        ->and(Holiday::isHoliday('2026-12-08', $chile->id))->toBeTrue()
        ->and(Holiday::forDate('2026-12-08', $chile->id)->name)->toBe('Inmaculada Concepción');
});

it('detecta el choque cuando alguno rige en todas las sucursales o comparten una', function () {
    $a = holidayTestBranch();
    $b = holidayTestBranch();
    $existing = Holiday::create(['date' => '2026-05-01', 'name' => 'Trabajador', 'type' => 'national_fixed', 'branch_ids' => [$a->id]]);

    expect(Holiday::conflictFor('2026-05-01', null)?->id)->toBe($existing->id)
        ->and(Holiday::conflictFor('2026-05-01', [$a->id, $b->id])?->id)->toBe($existing->id)
        ->and(Holiday::conflictFor('2026-05-01', [$b->id]))->toBeNull()
        ->and(Holiday::conflictFor('2026-05-01', [$a->id], $existing->id))->toBeNull()
        ->and(Holiday::conflictFor('2026-05-02', null))->toBeNull();

    Holiday::create(['date' => '2026-05-14', 'name' => 'Independencia', 'type' => 'national_fixed']);

    expect(Holiday::conflictFor('2026-05-14', [$a->id]))->not->toBeNull();
});

it('el formulario rechaza un feriado que choca y acepta uno de otras sucursales', function () {
    $paraguay = holidayTestBranch();
    $chile = holidayTestBranch();
    Holiday::create(['date' => '2026-12-08', 'name' => 'Inmaculada', 'type' => 'national_fixed', 'branch_ids' => [$paraguay->id]]);

    Livewire::actingAs(holidayTestAdmin())->test(ManageHolidays::class)
        ->callAction('create', ['date' => '2026-12-08', 'name' => 'Otro', 'type' => 'national_fixed', 'branch_ids' => [$paraguay->id]])
        ->assertHasActionErrors(['date']);

    expect(Holiday::whereDate('date', '2026-12-08')->count())->toBe(1);

    Livewire::actingAs(holidayTestAdmin())->test(ManageHolidays::class)
        ->callAction('create', ['date' => '2026-12-08', 'name' => 'Feriado de Chile', 'type' => 'national_fixed', 'branch_ids' => [$chile->id]])
        ->assertHasNoActionErrors();

    expect(Holiday::whereDate('date', '2026-12-08')->count())->toBe(2);
});

it('cargar los fijos y copiarlos al próximo año respeta lo que ya hay en cada fecha', function () {
    $chile = holidayTestBranch();
    Holiday::create(['date' => '2027-12-08', 'name' => 'Inmaculada Chile', 'type' => 'national_fixed', 'branch_ids' => [$chile->id]]);

    HolidayCatalog::load(2027);

    expect(Holiday::whereDate('date', '2027-12-08')->count())->toBe(1);

    Holiday::create(['date' => '2026-09-29', 'name' => 'Boquerón', 'type' => 'national_fixed', 'branch_ids' => [$chile->id]]);
    // La carga de 2027 ya dejó un feriado del 29/09 para todas las sucursales: el de Chile no se copia encima.
    expect(Holiday::whereDate('date', '2027-09-29')->count())->toBe(1);

    expect(HolidayCatalog::copyFixed(2026)['created'])->toBe(0)
        ->and(Holiday::whereDate('date', '2027-09-29')->count())->toBe(1);
});

it('el listado abre en el año en curso y cambia por pestañas con su conteo', function () {
    $year = now()->year;
    $current = Holiday::create(['date' => "{$year}-05-01", 'name' => 'Este año', 'type' => 'national_fixed']);
    $next = Holiday::create(['date' => ($year + 1).'-05-01', 'name' => 'Año siguiente', 'type' => 'national_fixed']);
    $previous = Holiday::create(['date' => ($year - 1).'-05-01', 'name' => 'Año anterior', 'type' => 'national_fixed']);

    $page = Livewire::actingAs(holidayTestAdmin())->test(ManageHolidays::class);

    $page->assertCanSeeTableRecords([$current])->assertCanNotSeeTableRecords([$next, $previous]);

    $tabs = $page->instance()->getTabs();
    expect(array_keys($tabs))->toBe(['current', 'next', 'previous', 'all'])
        ->and($tabs['all']->getBadge())->toBe(3)
        ->and($tabs['next']->getBadge())->toBe(1);

    $page->set('activeTab', 'next')->assertCanSeeTableRecords([$next])->assertCanNotSeeTableRecords([$current]);
    $page->set('activeTab', 'all')->assertCanSeeTableRecords([$current, $next, $previous]);
});

it('exporta a Excel los feriados indicados con a qué sucursales aplican', function () {
    $branch = holidayTestBranch();
    $all = Holiday::create(['date' => '2026-05-01', 'name' => 'Trabajador', 'type' => 'national_fixed']);
    $some = Holiday::create(['date' => '2026-09-29', 'name' => 'Boquerón', 'type' => 'national_fixed', 'branch_ids' => [$branch->id]]);
    Holiday::create(['date' => '2026-12-25', 'name' => 'Navidad', 'type' => 'national_fixed']);

    $export = new HolidaysExport([$all->id, $some->id]);
    $rows = $export->query()->get()->map(fn (Holiday $h) => $export->map($h));

    expect($rows)->toHaveCount(2)
        ->and($rows[0][0])->toBe('01/05/2026')
        ->and($rows[0][2])->toBe('Trabajador')
        ->and($rows[0][4])->toBe('Todas las sucursales')
        ->and($rows[1][4])->toBe($branch->name)
        ->and($export->headings())->toBe(['Fecha', 'Día', 'Nombre', 'Tipo', 'Aplica a']);
});

it('deja en el historial quién creó y cambió un feriado', function () {
    config(['audit.console' => true]);
    $branch = holidayTestBranch();

    $holiday = Holiday::create(['date' => '2026-05-01', 'name' => 'Trabajador', 'type' => 'national_fixed']);
    $holiday->update(['branch_ids' => [$branch->id]]);

    $audits = $holiday->audits()->orderBy('id')->get();

    expect($audits->pluck('event')->all())->toBe(['created', 'updated'])
        ->and(Holiday::describeAuditValues($audits[1]->new_values))->toContain($branch->name)
        ->and(Holiday::describeAuditValues(['type' => 'national_moving', 'name' => 'Jueves Santo']))->toContain('Móvil')->toContain('Jueves Santo');

    Livewire::actingAs(holidayTestAdmin())->test(ManageHolidays::class)
        ->set('activeTab', 'all')
        ->assertTableActionVisible('history', $holiday);
});
