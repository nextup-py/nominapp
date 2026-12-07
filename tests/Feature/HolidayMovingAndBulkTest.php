<?php

use App\Filament\Resources\HolidayResource\Pages\ManageHolidays;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Holiday;
use App\Models\User;
use App\Notifications\MovingHolidaysMissingNotification;
use App\Services\HolidayBulkImport;
use App\Services\MovingHolidayService;
use App\Support\HolidayCatalog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function movingAdmin(): User
{
    return tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web'])));
}

function movingBranch(string $name): Branch
{
    $company = Company::first() ?? Company::create(['name' => 'Empresa Moviles', 'ruc' => '7600000-1', 'employer_number' => 7600000]);

    return Branch::create(['name' => $name, 'company_id' => $company->id]);
}

it('calcula la Pascua y Semana Santa', function () {
    expect(HolidayCatalog::easter(2026)->toDateString())->toBe('2026-04-05')
        ->and(HolidayCatalog::easter(2027)->toDateString())->toBe('2027-03-28')
        ->and(HolidayCatalog::easter(2025)->toDateString())->toBe('2025-04-20')
        ->and(collect(HolidayCatalog::holyWeek(2026))->pluck('date')->all())->toBe(['2026-04-02', '2026-04-03']);
});

it('lista Semana Santa faltante solo dentro de los 60 días y no si ya está cargada', function () {
    $service = new MovingHolidayService;

    expect($service->missing(2026, Carbon::parse('2026-01-01')))->toBe([])
        ->and($service->missing(2026, Carbon::parse('2026-02-15')))->toHaveCount(2);

    Holiday::create(['date' => '2026-04-02', 'name' => 'Jueves Santo', 'type' => 'national_moving']);

    expect($service->missing(2026, Carbon::parse('2026-02-15')))->toHaveCount(1)
        ->and($service->missing(2026, Carbon::parse('2026-04-10')))->toBe([]);
});

it('avisa de los móviles faltantes una sola vez mientras el aviso siga sin leer', function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-02-15 09:00'));
    $user = movingAdmin();

    $this->artisan('holidays:notify-moving')->assertSuccessful();

    Notification::assertSentToTimes($user, MovingHolidaysMissingNotification::class, 1);
});

it('interpreta la lista pegada: válidas, con error y choques', function () {
    $branch = movingBranch('Casa Central');
    Holiday::create(['date' => '2026-05-11', 'name' => 'Existente', 'type' => 'national_moving']);

    $rows = (new HolidayBulkImport)->parse(implode("\n", [
        '02/04/2026;Jueves Santo',
        '2026-04-03;Viernes Santo;fijo',
        '11/05/2026;Traslado;no laborable',
        '99/99/2026;Mala',
        '10/06/2026;Sin sucursal;móvil;Inexistente',
        '12/06/2026;Propia;móvil;Casa Central',
        '12/06/2026;Repetida;móvil;Casa Central',
    ]));

    expect($rows)->toHaveCount(7)
        ->and($rows[0]['error'])->toBeNull()
        ->and($rows[0]['type'])->toBe('national_moving')
        ->and($rows[1]['type'])->toBe('national_fixed')
        ->and($rows[2]['error'])->toContain('Existente')
        ->and($rows[3]['error'])->toContain('Fecha no válida')
        ->and($rows[4]['error'])->toContain('Sucursal no encontrada')
        ->and($rows[5]['branch_ids'])->toBe([$branch->id])
        ->and($rows[6]['error'])->toContain('línea 6');
});

it('carga los feriados válidos desde la acción Cargar varios', function () {
    $this->actingAs(movingAdmin());

    Livewire::test(ManageHolidays::class)
        ->callAction('import_list', ['lines' => "02/04/2026;Jueves Santo\n03/04/2026;Viernes Santo"])
        ->assertHasNoActionErrors();

    expect(Holiday::whereIn('name', ['Jueves Santo', 'Viernes Santo'])->count())->toBe(2);
});

it('rechaza la lista sin ninguna línea válida', function () {
    $this->actingAs(movingAdmin());

    Livewire::test(ManageHolidays::class)
        ->callAction('import_list', ['lines' => '99/99/2026;Mala'])
        ->assertHasActionErrors(['lines']);

    expect(Holiday::count())->toBe(0);
});

it('el calendario ofrece el filtro por sucursal con varias sucursales', function () {
    $this->actingAs(movingAdmin());
    movingBranch('Sucursal Uno');
    movingBranch('Sucursal Dos');
    Holiday::create(['date' => now()->year.'-05-11', 'name' => 'Solo uno', 'type' => 'national_moving', 'branch_ids' => [Branch::first()->id]]);

    Livewire::test(ManageHolidays::class)
        ->mountAction('calendar')
        ->assertSee('Sucursal Uno')
        ->assertSee('Solo algunas sucursales');
});
