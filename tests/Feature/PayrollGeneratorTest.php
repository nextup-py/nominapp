<?php

use App\Filament\Pages\PayrollGenerator;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\User;
use App\Services\PayrollGeneratorProgress;
use App\Services\PayrollGeneratorService;
use App\Services\PayrollPreflightService;
use App\Services\PayrollService;
use App\Settings\GeneralSettings;
use Carbon\Carbon;
use Database\Seeders\BusinessActionPermissionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new PermissionSeeder)->run();
    (new BusinessActionPermissionSeeder)->run();
    (new RoleSeeder)->run();

    app(GeneralSettings::class)->setup_completed = true;
    app(GeneralSettings::class)->save();

    $settings = [
        'monthly_hours' => 240, 'monthly_hours_nocturno' => 210, 'monthly_hours_mixto' => 225,
        'daily_hours' => 8, 'daily_hours_nocturno' => 7, 'daily_hours_mixto' => 7.5, 'days_per_month' => 30,
        'overtime_multiplier_diurno' => 1.5, 'overtime_multiplier_nocturno' => 2.6,
        'overtime_multiplier_holiday' => 2.0, 'overtime_multiplier_nocturno_holiday' => 2.6,
        'overtime_max_daily_hours' => 3, 'ips_employee_rate' => 9, 'indemnizacion_days_per_year' => 15,
        'vacation_min_consecutive_days' => 6, 'vacation_min_years_service' => 1,
        'vacation_business_days' => [1, 2, 3, 4, 5, 6], 'ips_deduction_code' => 'IPS001',
        'min_salary_monthly' => 2_550_328, 'min_salary_daily_jornal' => 87_950, 'family_bonus_percentage' => 5.0,
    ];

    foreach ($settings as $name => $value) {
        DB::table('settings')->updateOrInsert(['group' => 'payroll', 'name' => $name], ['payload' => json_encode($value)]);
    }
});

/** Empresa con un empleado mensualizado de contrato activo. */
function genCompany(): Company
{
    static $n = 4800000;
    $n++;

    $company = Company::create(['name' => "EmpGen {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucGen {$n}", 'company_id' => $company->id]);
    $department = Department::create(['name' => "DepGen {$n}", 'company_id' => $company->id]);
    $position = Position::create(['name' => "PosGen {$n}", 'department_id' => $department->id]);

    $employee = Employee::create([
        'first_name' => 'Genera', 'last_name' => 'Dor', 'ci' => (string) $n, 'email' => "gen{$n}@test.com",
        'branch_id' => $branch->id, 'status' => 'active',
    ]);

    Contract::create([
        'employee_id' => $employee->id, 'type' => 'indefinido', 'start_date' => Carbon::now()->subYear(),
        'salary_type' => 'mensual', 'salary' => 3_000_000, 'payroll_type' => 'monthly', 'payment_method' => 'cash',
        'position_id' => $position->id, 'department_id' => $department->id, 'status' => 'active',
    ]);

    return $company;
}

function genPeriod(Company $company, string $status = 'draft', int $year = 2026): PayrollPeriod
{
    return PayrollPeriod::create([
        'company_id' => $company->id, 'name' => "Marzo {$year}", 'start_date' => "{$year}-03-01", 'end_date' => "{$year}-03-31",
        'frequency' => 'monthly', 'status' => $status,
    ]);
}

function genAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    test()->actingAs($admin);

    return $admin;
}

// ─── Rango del período ───────────────────────────────────────────────────────

it('arma el rango según la frecuencia', function (string $frequency, ?string $month, ?int $half, ?string $from, ?string $to, string $start, string $end) {
    [$s, $e] = PayrollGeneratorService::range($frequency, $month, $half, $from, $to);

    expect($s->toDateString())->toBe($start)->and($e->toDateString())->toBe($end);
})->with([
    'mensual' => ['monthly', '2026-02-10', null, null, null, '2026-02-01', '2026-02-28'],
    'primera quincena' => ['biweekly', '2026-03-20', 1, null, null, '2026-03-01', '2026-03-15'],
    'segunda quincena' => ['biweekly', '2026-03-01', 2, null, null, '2026-03-16', '2026-03-31'],
    'semanal' => ['weekly', null, null, '2026-03-02', '2026-03-08', '2026-03-02', '2026-03-08'],
]);

it('rechaza un rango incompleto o inválido', function (string $frequency, ?string $month, ?int $half, ?string $from, ?string $to) {
    PayrollGeneratorService::range($frequency, $month, $half, $from, $to);
})->throws(InvalidArgumentException::class)->with([
    'mensual sin mes' => ['monthly', null, null, null, null],
    'quincenal sin quincena' => ['biweekly', '2026-03-01', null, null, null],
    'semanal sin fechas' => ['weekly', null, null, null, null],
    'semanal al revés' => ['weekly', null, null, '2026-03-08', '2026-03-02'],
    'frecuencia desconocida' => ['daily', '2026-03-01', null, null, null],
]);

// ─── Crear o retomar la planilla ─────────────────────────────────────────────

it('crea la planilla en Borrador y la retoma al pedir el mismo período', function () {
    $company = genCompany();
    $generator = app(PayrollGeneratorService::class);

    $first = $generator->resolve($company->id, 'monthly', Carbon::create(2026, 3, 1), Carbon::create(2026, 3, 31));
    $second = $generator->resolve($company->id, 'monthly', Carbon::create(2026, 3, 1), Carbon::create(2026, 3, 31));

    expect($first['created'])->toBeTrue()
        ->and($first['period']->status)->toBe('draft')
        ->and($first['period']->name)->toBe('Marzo 2026')
        ->and($second['created'])->toBeFalse()
        ->and($second['period']->id)->toBe($first['period']->id)
        ->and(PayrollPeriod::count())->toBe(1);
});

it('no crea una planilla que se pisa con otra de la misma empresa y frecuencia', function () {
    $company = genCompany();
    genPeriod($company);

    app(PayrollGeneratorService::class)->resolve($company->id, 'monthly', Carbon::create(2026, 3, 15), Carbon::create(2026, 4, 14));
})->throws(DomainException::class, 'se superpone');

it('sin permiso para crear solo retoma una planilla existente', function () {
    $company = genCompany();

    expect(fn () => app(PayrollGeneratorService::class)->resolve($company->id, 'monthly', Carbon::create(2026, 3, 1), Carbon::create(2026, 3, 31), canCreate: false))
        ->toThrow(DomainException::class, 'no se tiene permiso');

    $existing = genPeriod($company);

    $resolved = app(PayrollGeneratorService::class)->resolve($company->id, 'monthly', Carbon::create(2026, 3, 1), Carbon::create(2026, 3, 31), canCreate: false);
    expect($resolved['period']->id)->toBe($existing->id);
});

// ─── Avance ──────────────────────────────────────────────────────────────────

it('deduce la etapa del estado de la planilla', function () {
    $company = genCompany();
    $period = genPeriod($company);

    expect(PayrollGeneratorProgress::stage(null))->toBe('period')
        ->and(PayrollGeneratorProgress::stage($period))->toBe('verify');

    app(PayrollService::class)->generateForPeriod($period, withPdf: false);
    expect(PayrollGeneratorProgress::stage($period->fresh()))->toBe('generate');

    $period->update(['status' => 'processing']);
    expect(PayrollGeneratorProgress::stage($period->fresh()))->toBe('review');

    $period->update(['status' => 'closed']);
    expect(PayrollGeneratorProgress::stage($period->fresh()))->toBe('done');
});

it('marca los pasos anteriores a la etapa como hechos y el activo como actual', function () {
    $company = genCompany();
    $period = genPeriod($company);

    $states = collect(PayrollGeneratorProgress::steps($period, 'simulate'))->pluck('state', 'key')->all();

    expect($states)->toBe(['period' => 'done', 'verify' => 'pending', 'simulate' => 'current', 'generate' => 'pending', 'review' => 'pending']);

    app(PayrollService::class)->generateForPeriod($period, withPdf: false);
    $period->update(['status' => 'processing']);

    $states = collect(PayrollGeneratorProgress::steps($period->fresh()))->pluck('state', 'key')->all();

    expect($states)->toBe(['period' => 'done', 'verify' => 'done', 'simulate' => 'done', 'generate' => 'done', 'review' => 'current']);
});

// ─── Verificación ────────────────────────────────────────────────────────────

it('separa los avisos de asistencia y pagos de los informativos', function () {
    expect(PayrollPreflightService::RESOLVE_FIRST)->toContain('pending_absences', 'missing_check_out', 'no_bank_account')
        ->not->toContain('no_ips', 'below_minimum', 'plus_without_ips', 'no_contract');

    $company = genCompany();
    $period = genPeriod($company);
    Employee::query()->where('branch_id', Branch::where('company_id', $company->id)->value('id'))->first()->activeContract->update(['status' => 'draft']);

    $grouped = app(PayrollPreflightService::class)->grouped($period);

    expect($grouped['resolve'])->toBe([])
        ->and(collect($grouped['info'])->pluck('key')->all())->toContain('no_contract');
});

// ─── Pantalla ────────────────────────────────────────────────────────────────

it('solo quien ve planillas de nómina abre el generador', function (string $role, bool $allowed) {
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));
    $this->actingAs($user);

    expect(PayrollGenerator::canAccess())->toBe($allowed);
})->with([
    'Super Admin' => ['Super Admin', true],
    'Contador/Nómina' => ['Contador/Nómina', true],
    'RRHH' => ['RRHH', false],
]);

it('el paso 1 crea la planilla y pasa a verificar', function () {
    $company = genCompany();
    $year = now()->year;
    genAdmin();

    Livewire::test(PayrollGenerator::class)
        ->fillForm(['company_id' => $company->id, 'frequency' => 'monthly', 'month_number' => 3, 'year' => $year])
        ->call('startPeriod')
        ->assertSet('error', null)
        ->assertSet('step', 'verify')
        ->assertSee('Verificar antes de generar');

    $period = PayrollPeriod::first();
    expect($period)->not->toBeNull()
        ->and($period->status)->toBe('draft')
        ->and($period->start_date->toDateString())->toBe("{$year}-03-01")
        ->and($period->end_date->toDateString())->toBe("{$year}-03-31");
});

it('retoma la planilla existente en vez de crear otra', function () {
    $company = genCompany();
    $year = now()->year;
    $period = genPeriod($company, year: $year);
    genAdmin();

    Livewire::test(PayrollGenerator::class)
        ->fillForm(['company_id' => $company->id, 'frequency' => 'monthly', 'month_number' => 3, 'year' => $year])
        ->call('startPeriod')
        ->assertSet('periodId', $period->id)
        ->assertSet('step', 'verify');

    expect(PayrollPeriod::count())->toBe(1);
});

it('muestra el error cuando el período se pisa con otra planilla', function () {
    $company = genCompany();
    PayrollPeriod::create([
        'company_id' => $company->id, 'name' => 'Semana 1', 'start_date' => '2026-03-02', 'end_date' => '2026-03-08',
        'frequency' => 'weekly', 'status' => 'draft',
    ]);
    genAdmin();

    Livewire::test(PayrollGenerator::class)
        ->fillForm(['company_id' => $company->id, 'frequency' => 'weekly', 'from' => '2026-03-05', 'to' => '2026-03-11'])
        ->call('startPeriod')
        ->assertSet('step', 'period')
        ->assertSet('periodId', null)
        ->assertSeeText('se superpone');

    expect(PayrollPeriod::count())->toBe(1);
});

it('retoma una planilla con ?planilla= y respeta la etapa', function () {
    $company = genCompany();
    $period = genPeriod($company);
    genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])
        ->test(PayrollGenerator::class)
        ->assertSet('periodId', $period->id)
        ->assertSet('step', 'verify');

    app(PayrollService::class)->generateForPeriod($period, withPdf: false);
    $period->update(['status' => 'processing']);

    Livewire::withQueryParams(['planilla' => $period->id])
        ->test(PayrollGenerator::class)
        ->assertSet('step', 'review')
        ->assertSee('Abrir la planilla');
});

it('con avisos de «resolver antes» exige confirmar para pasar a simular', function () {
    $company = genCompany();
    $period = genPeriod($company);
    genAdmin();

    $this->partialMock(PayrollPreflightService::class, fn ($mock) => $mock
        ->shouldReceive('grouped')
        ->andReturn(['resolve' => [['key' => 'pending_absences', 'label' => 'ausencias del período sin revisar', 'count' => 3]], 'info' => []]));

    Livewire::withQueryParams(['planilla' => $period->id])
        ->test(PayrollGenerator::class)
        ->assertSee('Resolver antes de generar')
        ->call('goTo', 'simulate')
        ->assertSet('step', 'verify')
        ->assertSeeText('Hay avisos para resolver antes de generar')
        ->set('acknowledged', true)
        ->call('goTo', 'simulate')
        ->assertSet('step', 'simulate')
        ->assertSet('error', null);
});

it('simula la planilla sin dejar recibos y ofrece el Excel', function () {
    $company = genCompany();
    $period = genPeriod($company);
    genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])
        ->test(PayrollGenerator::class)
        ->call('goTo', 'simulate')
        ->call('runSimulation')
        ->assertSet('error', null)
        ->assertSee('Totales de la simulación')
        ->assertSee('Descargar Excel')
        ->assertDontSee('Revisar antes de generar');

    expect(Payroll::count())->toBe(0)
        ->and($period->fresh()->status)->toBe('draft');
});

it('con recibos ya generados no se puede volver a verificar ni simular', function () {
    $company = genCompany();
    $period = genPeriod($company);
    app(PayrollService::class)->generateForPeriod($period, withPdf: false);
    genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])
        ->test(PayrollGenerator::class)
        ->assertSet('step', 'generate')
        ->call('goTo', 'simulate')
        ->assertSet('step', 'generate')
        ->assertSeeText('solo se hacen antes de generar');
});
