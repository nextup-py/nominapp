<?php

use App\Filament\Pages\PayrollGenerator;
use App\Mail\PayrollReceiptMail;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CompanyBankAccount;
use App\Models\Contract;
use App\Models\Department;
use App\Models\DisbursementBatch;
use App\Models\Employee;
use App\Models\EmployeeBankAccount;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\User;
use App\Services\PayrollBankBatchService;
use App\Services\PayrollGeneratorProgress;
use App\Services\PayrollGeneratorService;
use App\Services\PayrollPDFGenerator;
use App\Services\PayrollPreflightService;
use App\Services\PayrollReceiptDeliveryService;
use App\Services\PayrollService;
use App\Settings\GeneralSettings;
use App\Settings\PayrollSettings;
use Carbon\Carbon;
use Database\Seeders\BusinessActionPermissionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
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

// ─── Planillas en curso ──────────────────────────────────────────────────────

it('lista solo las planillas en Borrador o En Proceso y retoma la elegida', function () {
    $company = genCompany();
    $draft = genPeriod($company);
    $processing = PayrollPeriod::create([
        'company_id' => $company->id, 'name' => 'Abril 2026', 'start_date' => '2026-04-01', 'end_date' => '2026-04-30',
        'frequency' => 'monthly', 'status' => 'processing',
    ]);
    PayrollPeriod::create([
        'company_id' => $company->id, 'name' => 'Febrero 2026', 'start_date' => '2026-02-01', 'end_date' => '2026-02-28',
        'frequency' => 'monthly', 'status' => 'closed',
    ]);
    genAdmin();

    expect(app(PayrollGeneratorService::class)->openPeriods()->pluck('id')->all())->toBe([$processing->id, $draft->id]);

    Livewire::test(PayrollGenerator::class)
        ->assertSee('Planillas en curso')
        ->assertDontSee('Febrero 2026')
        ->call('openPeriod', $draft->id)
        ->assertSet('periodId', $draft->id)
        ->assertSet('step', 'verify');
});

// ─── Quién entra y comparación ───────────────────────────────────────────────

it('cuenta quién entra en la nómina y quién queda afuera', function () {
    $company = genCompany();
    $period = genPeriod($company);
    $branch = Branch::where('company_id', $company->id)->first();

    expect(app(PayrollGeneratorService::class)->coverage($period))->toBe(['included' => 1, 'no_contract' => 0, 'other_frequency' => 0, 'no_salary' => 0]);

    Employee::create(['first_name' => 'Sin', 'last_name' => 'Contrato', 'ci' => '4999001', 'email' => 'sc@test.com', 'branch_id' => $branch->id, 'status' => 'active']);
    Employee::query()->where('branch_id', $branch->id)->where('ci', '!=', '4999001')->first()->activeContract->update(['payroll_type' => 'weekly']);

    expect(app(PayrollGeneratorService::class)->coverage($period))->toBe(['included' => 0, 'no_contract' => 1, 'other_frequency' => 1, 'no_salary' => 0]);
});

it('compara con la última planilla cerrada anterior de la misma empresa y frecuencia', function () {
    $company = genCompany();
    $employee = Employee::query()->where('branch_id', Branch::where('company_id', $company->id)->first()->id)->first();
    $previous = PayrollPeriod::create([
        'company_id' => $company->id, 'name' => 'Febrero 2026', 'start_date' => '2026-02-01', 'end_date' => '2026-02-28',
        'frequency' => 'monthly', 'status' => 'closed',
    ]);
    Payroll::create([
        'employee_id' => $employee->id, 'payroll_period_id' => $previous->id, 'base_salary' => 3_000_000, 'gross_salary' => 3_000_000,
        'total_deductions' => 270_000, 'total_perceptions' => 0, 'net_salary' => 2_730_000, 'status' => 'paid',
    ]);
    $period = genPeriod($company);

    expect(app(PayrollGeneratorService::class)->previousSummary($period))->toBe(['name' => 'Febrero 2026', 'employees' => 1, 'net' => 2_730_000.0]);

    genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])
        ->test(PayrollGenerator::class)
        ->call('goTo', 'simulate')
        ->call('runSimulation')
        ->assertSee('Comparación con Febrero 2026')
        ->assertSee('Neto total');
});

it('avisa cuando no hay una planilla cerrada anterior para comparar', function () {
    $company = genCompany();
    $period = genPeriod($company);
    genAdmin();

    expect(app(PayrollGeneratorService::class)->previousSummary($period))->toBeNull();

    Livewire::withQueryParams(['planilla' => $period->id])
        ->test(PayrollGenerator::class)
        ->call('goTo', 'simulate')
        ->call('runSimulation')
        ->assertSee('No hay una planilla cerrada anterior');
});

// ─── Período sin terminar ────────────────────────────────────────────────────

it('avisa que la asistencia es parcial solo si el período todavía no terminó', function () {
    $company = genCompany();
    $running = PayrollPeriod::create([
        'company_id' => $company->id, 'name' => 'En curso', 'start_date' => today()->startOfMonth()->toDateString(),
        'end_date' => today()->endOfMonth()->toDateString(), 'frequency' => 'monthly', 'status' => 'draft',
    ]);
    $finishedStart = today()->subMonths(3)->startOfMonth();
    $finished = PayrollPeriod::create([
        'company_id' => $company->id, 'name' => 'Terminada', 'start_date' => $finishedStart->toDateString(),
        'end_date' => $finishedStart->copy()->endOfMonth()->toDateString(), 'frequency' => 'monthly', 'status' => 'draft',
    ]);
    genAdmin();

    Livewire::withQueryParams(['planilla' => $running->id])->test(PayrollGenerator::class)
        ->assertSee('todavía no existe');

    Livewire::withQueryParams(['planilla' => $finished->id])->test(PayrollGenerator::class)
        ->assertDontSee('todavía no existe');
});

// ─── Historial y enlaces ─────────────────────────────────────────────────────

it('deja en el historial que se siguió con avisos, una sola vez por conjunto de avisos', function () {
    $company = genCompany();
    $period = genPeriod($company);
    genAdmin();
    config(['audit.console' => true]);

    $this->partialMock(PayrollPreflightService::class, fn ($mock) => $mock
        ->shouldReceive('grouped')
        ->andReturn(['resolve' => [['key' => 'pending_absences', 'label' => 'ausencias del período sin revisar', 'count' => 3]], 'info' => []]));

    Livewire::withQueryParams(['planilla' => $period->id])
        ->test(PayrollGenerator::class)
        ->set('acknowledged', true)
        ->call('goTo', 'simulate')
        ->call('goTo', 'verify')
        ->set('acknowledged', true)
        ->call('goTo', 'simulate');

    $events = $period->audits()->where('event', 'updated')->get();

    expect($events)->toHaveCount(1)
        ->and($events->first()->new_values['warnings_acknowledged'])->toContain('3 ausencias del período sin revisar');
});

it('no deja nada en el historial si no había avisos de resolver antes', function () {
    $company = genCompany();
    $period = genPeriod($company);
    genAdmin();
    config(['audit.console' => true]);

    Livewire::withQueryParams(['planilla' => $period->id])
        ->test(PayrollGenerator::class)
        ->call('goTo', 'simulate')
        ->assertSet('step', 'simulate');

    expect($period->audits()->where('event', 'updated')->count())->toBe(0);
});

it('los enlaces de la verificación llevan las fechas de la planilla', function () {
    $company = genCompany();
    $period = genPeriod($company);
    genAdmin();

    $page = Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)->instance();

    expect(urldecode($page->warningUrl('pending_absences')))->toContain('tableFilters[absence_date][absence_from]=2026-03-01')->toContain('tableFilters[absence_date][absence_until]=2026-03-31')
        ->and(urldecode($page->warningUrl('missing_check_out')))->toContain('tableFilters[missing_check_out][isActive]=1')->toContain('tableFilters[date][from]=2026-03-01')
        ->and(urldecode($page->warningUrl('pending_mark_failures')))->toContain('tableFilters[occurred_at][from]=2026-03-01')
        ->and($page->warningUrl('clave_desconocida'))->toBeNull();
});

it('descarga en Excel los avisos de la verificación', function () {
    $company = genCompany();
    $period = genPeriod($company);
    genAdmin();
    Excel::fake();

    $this->get(route('payroll-generator.verification', $period))->assertOk();

    Excel::assertDownloaded('verificacion_nomina_'.$period->id.'.xlsx');
});

it('sin permiso para ver planillas no se descarga la verificación', function () {
    $company = genCompany();
    $period = genPeriod($company);
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'RRHH', 'guard_name' => 'web']));
    $this->actingAs($user);

    $this->get(route('payroll-generator.verification', $period))->assertForbidden();
});

// ─── Pasos 4 y 5: generar, aprobar, pagar y cerrar ───────────────────────────

/** Recibo de la planilla para un empleado nuevo de la empresa, en el estado y con el neto indicados. */
function genPayroll(PayrollPeriod $period, string $status = 'draft', float $net = 3_000_000, string $method = 'cash'): Payroll
{
    static $ci = 4900000;
    $ci++;

    $employee = Employee::create([
        'first_name' => 'Recibo', 'last_name' => "N{$ci}", 'ci' => (string) $ci, 'email' => "rec{$ci}@test.com",
        'branch_id' => Branch::where('company_id', $period->company_id)->value('id'), 'status' => 'active',
    ]);

    return Payroll::create([
        'employee_id' => $employee->id, 'payroll_period_id' => $period->id, 'status' => $status,
        'base_salary' => 3_000_000, 'gross_salary' => 3_000_000, 'net_salary' => $net,
        'total_deductions' => 3_000_000 - $net, 'total_perceptions' => 0, 'payment_method' => $method,
    ]);
}

/** Usuario con solo los permisos indicados más acceso a planillas. */
function genUserWith(array $permissions): User
{
    static $n = 0;
    $n++;

    $role = Role::create(['name' => "GenRole{$n}", 'guard_name' => 'web']);
    $role->givePermissionTo(array_merge(['view_any_payroll_period', 'view_payroll_period'], $permissions));
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

it('genera los recibos por tandas desde el generador y pasa a revisar', function () {
    $company = genCompany();
    $period = genPeriod($company);
    genAdmin();

    $component = Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->assertSet('step', 'verify')
        ->call('goTo', 'generate')
        ->assertSee('Generar recibos')
        ->call('startBatchGeneration')
        ->assertSet('batchRunning', true);

    for ($i = 0; $i < 5 && $component->get('batchRunning'); $i++) {
        $component->call('generateNextBatch');
    }

    $component->assertSet('batchRunning', false)->assertSet('step', 'review');

    expect($period->payrolls()->count())->toBe(1)
        ->and($period->fresh()->status)->toBe('processing');
});

it('no deja generar desde el generador sin el permiso generate_payrolls_period', function () {
    $period = genPeriod(genCompany());
    genUserWith([]);

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->call('startBatchGeneration')
        ->assertForbidden();

    expect($period->payrolls()->count())->toBe(0);
});

it('ofrece continuar cuando la generación quedó a medias', function () {
    $company = genCompany();
    $period = genPeriod($company);
    genPayroll($period);
    genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->assertSet('step', 'generate')
        ->assertSee('Continuar generando');
});

it('aprueba los borradores sin alertas y deja los de neto bajo para revisar', function () {
    $period = genPeriod(genCompany(), 'processing');
    $clean = genPayroll($period);
    $negative = genPayroll($period, 'draft', -50_000);
    $admin = genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->assertSee('Netos bajos o negativos')
        ->call('approveAll');

    expect($clean->fresh()->status)->toBe('approved')
        ->and($clean->fresh()->approved_by_id)->toBe($admin->id)
        ->and($negative->fresh()->status)->toBe('draft');
});

it('no aprueba desde el generador sin el permiso approve_payroll', function () {
    $period = genPeriod(genCompany(), 'processing');
    genPayroll($period);
    genUserWith([]);

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->call('approveAll')
        ->assertForbidden();
});

it('marca el efectivo aprobado como pagado con trazabilidad', function () {
    $period = genPeriod(genCompany(), 'processing');
    $cash = genPayroll($period, 'approved');
    $transfer = genPayroll($period, 'approved', 3_000_000, 'transfer');
    $admin = genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)->call('markCashPaid');

    expect($cash->fresh()->status)->toBe('paid')
        ->and($cash->fresh()->paid_by_id)->toBe($admin->id)
        ->and($transfer->fresh()->status)->toBe('approved');
});

it('no cierra la planilla mientras haya recibos sin resolver y la cierra cuando no queda ninguno', function () {
    $period = genPeriod(genCompany(), 'processing');
    $payroll = genPayroll($period, 'approved');
    genAdmin();

    $component = Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)->call('closePeriod');

    expect($period->fresh()->status)->toBe('processing');

    $payroll->markAsPaid(null);

    $component->call('closePeriod');

    expect($period->fresh()->status)->toBe('closed')
        ->and($period->fresh()->closed_at)->not->toBeNull();
});

it('no cierra desde el generador sin el permiso close_payroll_period', function () {
    $period = genPeriod(genCompany(), 'processing');
    genPayroll($period, 'paid');
    genUserWith([]);

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->call('closePeriod')
        ->assertForbidden();

    expect($period->fresh()->status)->toBe('processing');
});

it('lista a los empleados que quedaron sin recibo en la revisión', function () {
    $company = genCompany();
    $period = genPeriod($company, 'processing');
    genPayroll($period);
    genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->assertSee('Empleados sin recibo')
        ->assertSee('Dor, Genera');
});

// ─── Paso 5: pago por banco y regenerar borradores ──────────────────────────

/** Da al empleado del recibo una cuenta bancaria principal activa. */
function genBankAccount(Payroll $payroll): void
{
    EmployeeBankAccount::factory()->create(['employee_id' => $payroll->employee_id, 'is_primary' => true, 'status' => 'active']);
}

it('crea el lote bancario desde el generador con los recibos aprobados por transferencia', function () {
    $period = genPeriod($company = genCompany(), 'processing');
    $transfer = genPayroll($period, 'approved', 3_000_000, 'transfer');
    $cash = genPayroll($period, 'approved');
    $draft = genPayroll($period, 'draft', 3_000_000, 'transfer');
    genBankAccount($transfer);
    genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->assertSee('Pago por banco')
        ->set('bankDate', today()->toDateString())
        ->call('createBankBatch');

    $batch = DisbursementBatch::first();

    expect($batch)->not->toBeNull()
        ->and($batch->type)->toBe('payroll')
        ->and($batch->company_id)->toBe($company->id)
        ->and($transfer->fresh()->disbursement_batch_id)->toBe($batch->id)
        ->and($cash->fresh()->disbursement_batch_id)->toBeNull()
        ->and($draft->fresh()->disbursement_batch_id)->toBeNull();
});

it('no crea el lote y lista a los empleados sin cuenta bancaria principal', function () {
    $period = genPeriod(genCompany(), 'processing');
    $payroll = genPayroll($period, 'approved', 3_000_000, 'transfer');
    genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->assertSee('sin cuenta bancaria principal activa')
        ->assertSee($payroll->employee->ci)
        ->call('createBankBatch');

    expect(DisbursementBatch::count())->toBe(0)
        ->and($payroll->fresh()->disbursement_batch_id)->toBeNull();
});

it('no crea el lote con fecha de acreditación pasada', function () {
    $period = genPeriod(genCompany(), 'processing');
    genBankAccount(genPayroll($period, 'approved', 3_000_000, 'transfer'));
    genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->set('bankDate', today()->subDay()->toDateString())
        ->call('createBankBatch');

    expect(DisbursementBatch::count())->toBe(0);
});

it('no crea el lote sin el permiso create_disbursement_batch', function () {
    $period = genPeriod(genCompany(), 'processing');
    genBankAccount(genPayroll($period, 'approved', 3_000_000, 'transfer'));
    genUserWith([]);

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->call('createBankBatch')
        ->assertForbidden();
});

it('muestra el enlace al TXT del lote pendiente y el TXT se descarga con permiso', function () {
    $period = genPeriod($company = genCompany(), 'processing');
    $payroll = genPayroll($period, 'approved', 3_000_000, 'transfer');
    genBankAccount($payroll);
    genAdmin();
    CompanyBankAccount::factory()->create(['company_id' => $company->id, 'is_primary' => true, 'status' => 'active', 'bank_company_id' => '12345']);

    app(PayrollBankBatchService::class)->create($period, $company->id, today()->toDateString(), null, auth()->id());
    $batch = DisbursementBatch::first();

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->assertSee('Descargar TXT');

    $this->get(route('disbursement-batches.txt', $batch))->assertOk()->assertHeader('Content-Disposition');
    expect($batch->fresh()->file_path)->not->toBeNull();
});

it('el TXT responde 422 con el motivo si la empresa no tiene cuenta principal', function () {
    $period = genPeriod($company = genCompany(), 'processing');
    genBankAccount(genPayroll($period, 'approved', 3_000_000, 'transfer'));
    genAdmin();
    app(PayrollBankBatchService::class)->create($period, $company->id, today()->toDateString(), null, auth()->id());

    $this->get(route('disbursement-batches.txt', DisbursementBatch::first()))->assertStatus(422);
});

it('regenera por tandas solo los recibos en borrador', function () {
    $period = genPeriod(genCompany(), 'processing');
    $draft = genPayroll($period);
    $approved = genPayroll($period, 'approved');
    genAdmin();

    $component = Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->assertSee('Regenerar borradores')
        ->call('startRegeneration')
        ->assertSet('regenTotal', 1);

    for ($i = 0; $i < 3 && $component->get('regenQueue') !== []; $i++) {
        $component->call('regenerateNext');
    }

    expect($component->get('regenQueue'))->toBe([])
        ->and($approved->fresh()->status)->toBe('approved')
        ->and($approved->fresh()->updated_at->equalTo($approved->updated_at))->toBeTrue();
});

it('no regenera desde el generador sin el permiso regenerate_payroll', function () {
    $period = genPeriod(genCompany(), 'processing');
    genPayroll($period);
    genUserWith([]);

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->call('startRegeneration')
        ->assertForbidden();
});

// ─── Paso 5: entrega de recibos (ZIP, PDF único y correo) ────────────────────

/** Deja el correo del panel configurado para que se pueda enviar. */
function genEnableMail(): void
{
    $general = app(GeneralSettings::class);
    $general->mail_enabled = true;
    $general->mail_host = 'smtp.test';
    $general->mail_from_address = 'rrhh@test.com';
    $general->save();
}

it('descarga el ZIP y el PDF único solo con recibos aprobados en adelante', function () {
    $period = genPeriod(genCompany(), 'processing');
    genPayroll($period, 'draft');
    genAdmin();

    $this->get(route('payroll-receipts.zip', $period))->assertStatus(422);
    $this->get(route('payroll-receipts.pdf', $period))->assertStatus(422);

    genPayroll($period, 'approved');

    $this->get(route('payroll-receipts.zip', $period))->assertOk()->assertHeader('content-type', 'application/zip');
    $this->get(route('payroll-receipts.pdf', $period))->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('al armar el ZIP y el PDF único deja los límites del proceso como estaban', function () {
    $period = genPeriod(genCompany(), 'processing');
    genPayroll($period, 'approved');
    $memory = ini_get('memory_limit');

    // En consola no hay límite de tiempo: si quedara en 300 s, cortaría todo lo que corre después en el proceso.
    set_time_limit(0);
    $service = app(PayrollReceiptDeliveryService::class);
    @unlink($service->zip($period));
    $service->mergedPdf($period);

    expect((int) ini_get('max_execution_time'))->toBe(0)
        ->and(ini_get('memory_limit'))->toBe($memory);
});

it('no descarga los recibos sin permiso para ver planillas', function () {
    $period = genPeriod(genCompany(), 'processing');
    genPayroll($period, 'approved');
    $user = User::factory()->create();
    test()->actingAs($user);

    $this->get(route('payroll-receipts.zip', $period))->assertForbidden();
    $this->get(route('payroll-receipts.pdf', $period))->assertForbidden();
});

it('arma la clave del PDF según el modo', function () {
    $period = genPeriod(genCompany(), 'processing');
    $payroll = genPayroll($period, 'approved');
    $payroll->employee->update(['birth_date' => '1990-03-07']);
    $service = app(PayrollReceiptDeliveryService::class);

    expect($service->passwordFor($payroll->fresh('employee'), 'none'))->toBeNull()
        ->and($service->passwordFor($payroll->fresh('employee'), 'ci'))->toBe($payroll->employee->ci)
        ->and($service->passwordFor($payroll->fresh('employee'), 'ci_birthdate'))->toBe($payroll->employee->ci.'07031990');

    $payroll->employee->update(['birth_date' => null]);
    expect($service->passwordFor($payroll->fresh('employee'), 'ci_birthdate'))->toBe($payroll->employee->ci);
});

it('cifra el PDF cuando lleva clave', function () {
    $payroll = genPayroll(genPeriod(genCompany(), 'processing'), 'approved');
    $generator = app(PayrollPDFGenerator::class);

    expect($generator->generateContent($payroll, 'employee', '1234567'))->toContain('/Encrypt')
        ->and($generator->generateContent($payroll, 'employee'))->not->toContain('/Encrypt');
});

it('envía el recibo por correo y deja el resultado en el recibo', function () {
    Mail::fake();
    genEnableMail();
    $period = genPeriod(genCompany(), 'processing');
    $payroll = genPayroll($period, 'approved');
    $noMail = genPayroll($period, 'approved');
    $noMail->employee->update(['email' => null]);
    $draft = genPayroll($period, 'draft');

    $result = app(PayrollReceiptDeliveryService::class)->sendBatch($period, [$payroll->id, $noMail->id, $draft->id]);

    expect($result)->toBe(['sent' => 1, 'failed' => 0, 'no_email' => 1])
        ->and($payroll->fresh()->email_status)->toBe('sent')
        ->and($payroll->fresh()->email_sent_to)->toBe($payroll->employee->email)
        ->and($payroll->fresh()->email_sent_at)->not->toBeNull()
        ->and($noMail->fresh()->email_status)->toBe('no_email')
        ->and($draft->fresh()->email_status)->toBeNull();

    Mail::assertSent(PayrollReceiptMail::class, 1);
});

it('registra el error cuando el envío falla y no lo vuelve a mandar a quienes ya recibieron', function () {
    genEnableMail();
    $period = genPeriod(genCompany(), 'processing');
    $sent = genPayroll($period, 'approved');
    $sent->update(['email_status' => 'sent']);
    $failing = genPayroll($period, 'approved');
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP caído'));
    $service = app(PayrollReceiptDeliveryService::class);

    expect($service->sendableIds($period))->toBe([$failing->id])
        ->and($service->sendableIds($period, true))->toBe([$sent->id, $failing->id]);

    expect($service->send($failing))->toBe('failed')
        ->and($failing->fresh()->email_status)->toBe('failed')
        ->and($failing->fresh()->email_error)->toContain('SMTP caído');
});

it('envía por tandas desde el generador y muestra el resultado', function () {
    Mail::fake();
    genEnableMail();
    $period = genPeriod(genCompany(), 'processing');
    $a = genPayroll($period, 'approved');
    $b = genPayroll($period, 'approved');
    genAdmin();

    $component = Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->assertSee('Entrega de recibos')
        ->call('startReceiptSending')
        ->assertSet('sendTotal', 2);

    for ($i = 0; $i < 3 && $component->get('sendQueue') !== []; $i++) {
        $component->call('sendNextReceipts');
    }

    expect($a->fresh()->email_status)->toBe('sent')->and($b->fresh()->email_status)->toBe('sent');
});

it('no envía recibos sin el correo configurado ni sin permiso', function () {
    $period = genPeriod(genCompany(), 'processing');
    genPayroll($period, 'approved');
    genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->call('startReceiptSending')
        ->assertSet('sendTotal', 0);

    genEnableMail();
    genUserWith([]);

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->call('startReceiptSending')
        ->assertForbidden();
});

it('envía solo al cerrar la planilla cuando el ajuste automático está encendido', function () {
    Mail::fake();
    genEnableMail();
    $period = genPeriod(genCompany(), 'processing');
    genPayroll($period, 'paid');
    $settings = app(PayrollSettings::class);
    $settings->receipt_email_auto = true;
    $settings->save();
    genAdmin();

    Livewire::withQueryParams(['planilla' => $period->id])->test(PayrollGenerator::class)
        ->call('closePeriod')
        ->assertSet('sendTotal', 1);
});
