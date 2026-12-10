<?php

use App\Exports\LiquidacionReportExport;
use App\Filament\Pages\LiquidacionReport;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Liquidacion;
use App\Models\LiquidacionItem;
use App\Models\User;
use App\Notifications\LiquidacionesUnclosedNotification;
use App\Services\LiquidacionReportService;
use App\Services\LiquidacionUnclosedService;
use App\Settings\PayrollSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 21, 10, 0));
});

afterEach(fn () => Carbon::setTestNow());

/** Empleado activo en una sucursal nueva (o en la dada). */
function liqRepEmployee(?Branch $branch = null, string $first = 'Liqui'): Employee
{
    static $n = 9500000;
    $n++;

    if (! $branch) {
        $company = Company::create(['name' => "EmpLR {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
        $branch = Branch::create(['name' => "SucLR {$n}", 'company_id' => $company->id]);
    }

    return Employee::create([
        'first_name' => $first, 'last_name' => "Lr{$n}", 'ci' => (string) $n, 'email' => "lr{$n}@test.com",
        'branch_id' => $branch->id, 'status' => 'active',
    ]);
}

/**
 * Liquidación con los totales dados; `$calculatedDaysAgo` fija cuándo se calculó (solo las calculadas y cerradas).
 *
 * @param  array<string, mixed>  $overrides
 */
function liqRepLiquidacion(Employee $employee, string $status = 'calculated', ?int $calculatedDaysAgo = 10, array $overrides = []): Liquidacion
{
    return Liquidacion::create(array_merge([
        'employee_id' => $employee->id,
        'termination_date' => Carbon::today()->subDays(15)->toDateString(),
        'termination_type' => 'unjustified_dismissal',
        'preaviso_otorgado' => false,
        'hire_date' => Carbon::today()->subYears(3)->toDateString(),
        'base_salary' => 3_000_000,
        'daily_salary' => 100_000,
        'salary_type' => 'mensual',
        'status' => $status,
        'total_haberes' => 5_000_000,
        'total_deductions' => 500_000,
        'net_amount' => 4_500_000,
        'calculated_at' => $calculatedDaysAgo === null ? null : Carbon::today()->subDays($calculatedDaysAgo),
    ], $overrides));
}

/** Usuario con los permisos dados. */
function liqRepUser(array $permissions): User
{
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $role = Role::create(['name' => 'Rol LR '.uniqid(), 'guard_name' => 'web']);
    $role->syncPermissions($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

// ─── Liquidaciones sin cerrar ───────────────────────────────────────────────

it('toma solo las calculadas con la espera cumplida y cuenta los días', function () {
    $viejaA = liqRepLiquidacion(liqRepEmployee(), 'calculated', 20);
    $viejaB = liqRepLiquidacion(liqRepEmployee(), 'calculated', 7);
    liqRepLiquidacion(liqRepEmployee(), 'calculated', 3);
    liqRepLiquidacion(liqRepEmployee(), 'draft', null);
    liqRepLiquidacion(liqRepEmployee(), 'closed', 30, ['closed_at' => Carbon::today()->subDays(20)]);

    $found = LiquidacionUnclosedService::find(7);

    expect($found->pluck('id')->all())->toBe([$viejaA->id, $viejaB->id])
        ->and(LiquidacionUnclosedService::daysWaiting($viejaA))->toBe(20)
        ->and(LiquidacionUnclosedService::daysWaiting($viejaB))->toBe(7);
});

it('con 0 días el aviso está apagado y no encuentra nada', function () {
    liqRepLiquidacion(liqRepEmployee(), 'calculated', 40);

    expect(LiquidacionUnclosedService::find(0))->toBeEmpty();

    $settings = app(PayrollSettings::class);
    $settings->liquidacion_unclosed_alert_days = 0;
    $settings->save();

    expect(LiquidacionUnclosedService::thresholdDays())->toBe(0);

    $this->artisan('liquidaciones:notify-unclosed')->assertSuccessful();
});

it('avisa a quien puede cerrar, no repite mientras haya uno sin leer y respeta --dry-run', function () {
    $employee = liqRepEmployee(null, 'Pendiente');
    liqRepLiquidacion($employee, 'calculated', 12);

    $closer = liqRepUser(['close_liquidacion']);
    $other = User::create(['name' => 'Otro', 'email' => 'otro-liq@test.com', 'password' => bcrypt('secret')]);

    $this->artisan('liquidaciones:notify-unclosed', ['--dry-run' => true])->assertSuccessful();
    expect($closer->notifications()->count())->toBe(0);

    $this->artisan('liquidaciones:notify-unclosed')->assertSuccessful();

    $notification = $closer->notifications()->where('type', LiquidacionesUnclosedNotification::class)->first();

    expect($notification)->not->toBeNull()
        ->and($notification->data['liquidaciones_unclosed_count'])->toBe(1)
        ->and($notification->data['body'])->toContain('Pendiente')
        ->and($other->notifications()->count())->toBe(0);

    $this->artisan('liquidaciones:notify-unclosed')->assertSuccessful();
    expect($closer->notifications()->count())->toBe(1);
});

it('no avisa cuando no hay liquidaciones con la espera cumplida', function () {
    liqRepLiquidacion(liqRepEmployee(), 'calculated', 2);
    $closer = liqRepUser(['close_liquidacion']);

    $this->artisan('liquidaciones:notify-unclosed')->assertSuccessful();

    expect($closer->notifications()->count())->toBe(0);
});

// ─── Reporte de liquidaciones ───────────────────────────────────────────────

it('arma una fila por liquidación con sus totales y los días sin cerrar solo en las calculadas', function () {
    $abierta = liqRepLiquidacion(liqRepEmployee(null, 'Abierta'), 'calculated', 9);
    $cerrada = liqRepLiquidacion(liqRepEmployee(null, 'Cerrada'), 'closed', 30, ['closed_at' => Carbon::today()->subDays(5)]);

    $rows = collect(LiquidacionReportService::rows())->keyBy('id');

    expect($rows)->toHaveCount(2)
        ->and($rows[$abierta->id]['days_waiting'])->toBe(9)
        ->and($rows[$abierta->id]['net'])->toBe(4_500_000.0)
        ->and($rows[$abierta->id]['status_label'])->toBe('Calculado')
        ->and($rows[$cerrada->id]['days_waiting'])->toBeNull()
        ->and($rows[$cerrada->id]['closed_at'])->toBe(Carbon::today()->subDays(5)->format('d/m/Y'));
});

it('resume por tipo de baja y calcula los totales generales', function () {
    liqRepLiquidacion(liqRepEmployee(), 'closed', 30);
    liqRepLiquidacion(liqRepEmployee(), 'closed', 30);
    liqRepLiquidacion(liqRepEmployee(), 'closed', 30, [
        'termination_type' => 'resignation', 'total_haberes' => 1_000_000, 'total_deductions' => 100_000, 'net_amount' => 900_000,
    ]);

    $summary = collect(LiquidacionReportService::summaryByType())->keyBy('type');

    expect($summary['unjustified_dismissal']['count'])->toBe(2)
        ->and($summary['unjustified_dismissal']['net'])->toBe(9_000_000.0)
        ->and($summary['resignation']['count'])->toBe(1)
        ->and($summary['resignation']['label'])->toBe('Renuncia Voluntaria')
        ->and(LiquidacionReportService::totals())->toBe(['count' => 3, 'haberes' => 11_000_000.0, 'deductions' => 1_100_000.0, 'net' => 9_900_000.0]);
});

it('filtra por fechas de baja, estado, tipo, sucursal y búsqueda', function () {
    $branchA = Branch::create(['name' => 'Sucursal A rep', 'company_id' => Company::create(['name' => 'Emp A rep', 'ruc' => '9600001-1', 'employer_number' => 9600001])->id]);
    $branchB = Branch::create(['name' => 'Sucursal B rep', 'company_id' => $branchA->company_id]);

    $a = liqRepLiquidacion(liqRepEmployee($branchA, 'Ana'), 'closed', 30, ['termination_date' => '2026-11-10']);
    $b = liqRepLiquidacion(liqRepEmployee($branchB, 'Beto'), 'calculated', 5, ['termination_date' => '2026-12-05', 'termination_type' => 'resignation']);

    $ids = fn (array $filters): array => array_column(LiquidacionReportService::rows($filters), 'id');

    expect($ids(['from' => '2026-12-01']))->toBe([$b->id])
        ->and($ids(['to' => '2026-11-30']))->toBe([$a->id])
        ->and($ids(['status' => 'closed']))->toBe([$a->id])
        ->and($ids(['termination_type' => 'resignation']))->toBe([$b->id])
        ->and($ids(['branch_id' => $branchA->id]))->toBe([$a->id])
        ->and($ids(['company_id' => $branchA->company_id]))->toContain($a->id, $b->id)
        ->and($ids(['search' => 'Beto']))->toBe([$b->id])
        ->and($ids(['search' => $a->employee->ci]))->toBe([$a->id]);
});

it('el Excel trae las tres hojas con sus filas', function () {
    $liquidacion = liqRepLiquidacion(liqRepEmployee(null, 'Excel'), 'calculated', 8);
    LiquidacionItem::create(['liquidacion_id' => $liquidacion->id, 'type' => 'haber', 'category' => 'preaviso', 'description' => 'Preaviso', 'amount' => 5_000_000]);
    LiquidacionItem::create(['liquidacion_id' => $liquidacion->id, 'type' => 'deduction', 'category' => 'ips', 'description' => 'IPS 9%', 'amount' => 500_000]);

    $sheets = (new LiquidacionReportExport)->sheets();

    expect($sheets)->toHaveCount(3)
        ->and($sheets[0]->title())->toBe('Liquidaciones')
        ->and($sheets[0]->array())->toHaveCount(1)
        ->and($sheets[0]->array()[0][1])->toBe($liquidacion->employee->ci)
        ->and($sheets[0]->array()[0][10])->toBe(8)
        ->and($sheets[1]->title())->toBe('Por tipo de baja')
        ->and($sheets[1]->array()[0][1])->toBe(1)
        ->and($sheets[2]->title())->toBe('Conceptos')
        ->and(array_column($sheets[2]->array(), 2))->toBe(['Haber', 'Descuento']);
});

it('la página del reporte la ve quien puede ver liquidaciones y filtra por estado', function () {
    liqRepUser(['view_any_liquidacion', 'view_liquidacion']);
    $cerrada = liqRepLiquidacion(liqRepEmployee(null, 'Cerrada'), 'closed', 30);
    $abierta = liqRepLiquidacion(liqRepEmployee(null, 'Abierta'), 'calculated', 4);

    expect(LiquidacionReport::canAccess())->toBeTrue();

    Livewire::test(LiquidacionReport::class)
        ->assertSee($cerrada->employee->first_name)
        ->assertSee($abierta->employee->first_name)
        ->set('status', 'calculated')
        ->assertSee($abierta->employee->first_name)
        ->assertDontSee($cerrada->employee->first_name);
});

it('sin permiso de ver liquidaciones no se accede al reporte', function () {
    liqRepUser(['view_any_loan']);

    expect(LiquidacionReport::canAccess())->toBeFalse();
});
