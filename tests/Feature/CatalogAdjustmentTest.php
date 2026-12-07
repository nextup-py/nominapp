<?php

use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\EmployeePerception;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Services\CatalogAdjustmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Servicio de ajuste de montos. */
function adjuster(): CatalogAdjustmentService
{
    return app(CatalogAdjustmentService::class);
}

/** Percepción asignada a un empleado nuevo (monto propio opcional). */
function adjustCase(?int $own = 100000, string $start = '2026-01-01'): array
{
    $perception = catalogPerception(['amount' => 80000]);
    $employee = catalogEmployee();
    $assignment = EmployeePerception::create(['employee_id' => $employee->id, 'perception_id' => $perception->id, 'start_date' => $start, 'custom_amount' => $own]);

    return compact('perception', 'employee', 'assignment');
}

it('cierra la asignación vigente el día anterior y abre una nueva con el monto resultante', function () {
    $c = adjustCase(100000);

    $result = adjuster()->apply($c['perception'], ['employee_ids' => [$c['employee']->id]], 'percent', 10, '2026-12-01', 'Ajuste de prueba');

    expect($result['applied'])->toBe(1);

    $old = $c['assignment']->fresh();
    $new = EmployeePerception::where('employee_id', $c['employee']->id)->where('id', '!=', $old->id)->first();

    expect($old->end_date->toDateString())->toBe('2026-11-30')
        ->and((int) $old->custom_amount)->toBe(100000)
        ->and($new->start_date->toDateString())->toBe('2026-12-01')
        ->and($new->end_date)->toBeNull()
        ->and((int) $new->custom_amount)->toBe(110000);
});

it('conserva el fin propio de la asignación en la nueva', function () {
    $c = adjustCase(100000);
    $c['assignment']->update(['end_date' => '2027-06-30']);

    adjuster()->apply($c['perception'], ['employee_ids' => [$c['employee']->id]], 'add', 5000, '2026-12-01', 'x');

    $new = EmployeePerception::where('employee_id', $c['employee']->id)->where('id', '!=', $c['assignment']->id)->first();
    expect($new->end_date->toDateString())->toBe('2027-06-30')->and((int) $new->custom_amount)->toBe(105000);
});

it('solo cambia el monto si la asignación empieza justo en la fecha', function () {
    $c = adjustCase(100000, '2026-12-01');

    adjuster()->apply($c['perception'], ['employee_ids' => [$c['employee']->id]], 'set', 120000, '2026-12-01', 'x');

    expect(EmployeePerception::where('employee_id', $c['employee']->id)->count())->toBe(1)
        ->and((int) $c['assignment']->fresh()->custom_amount)->toBe(120000);
});

it('toma el monto del catálogo cuando no tiene monto propio', function () {
    $c = adjustCase(null);

    adjuster()->apply($c['perception'], ['employee_ids' => [$c['employee']->id]], 'percent', 25, '2026-12-01', 'x');

    $new = EmployeePerception::where('employee_id', $c['employee']->id)->where('id', '!=', $c['assignment']->id)->first();
    expect((int) $new->custom_amount)->toBe(100000);
});

it('omite las calculadas por porcentaje sin monto propio, salvo con monto nuevo fijo', function () {
    $perception = catalogPerception(['calculation' => 'percentage', 'percent' => 5, 'amount' => null]);
    $employee = catalogEmployee();
    EmployeePerception::create(['employee_id' => $employee->id, 'perception_id' => $perception->id, 'start_date' => '2026-01-01']);

    $preview = adjuster()->preview($perception, ['employee_ids' => [$employee->id]], 'percent', 10, '2026-12-01');
    expect($preview['change'])->toBe(0)->and($preview['percent_based'])->toBe(1);

    $fixed = adjuster()->preview($perception, ['employee_ids' => [$employee->id]], 'set', 200000, '2026-12-01');
    expect($fixed['change'])->toBe(1);
});

it('omite a quien ya tiene recibo generado desde esa fecha', function () {
    $c = adjustCase(100000);
    $period = PayrollPeriod::create(['name' => 'Dic', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'frequency' => 'monthly', 'status' => 'draft', 'company_id' => $c['employee']->branch->company_id]);
    Payroll::create(['employee_id' => $c['employee']->id, 'payroll_period_id' => $period->id, 'base_salary' => 0, 'gross_salary' => 0, 'total_deductions' => 0, 'total_perceptions' => 0, 'net_salary' => 0, 'status' => 'approved']);

    $result = adjuster()->apply($c['perception'], ['employee_ids' => [$c['employee']->id]], 'percent', 10, '2026-12-01', 'x');

    expect($result['applied'])->toBe(0)->and($result['with_payroll'])->toBe(1)
        ->and(EmployeePerception::where('employee_id', $c['employee']->id)->count())->toBe(1);
});

it('omite las deducciones con saldo y las que no cambian de monto', function () {
    $deduction = catalogDeduction(['amount' => 50000]);
    $withBalance = catalogEmployee();
    $same = catalogEmployee();
    EmployeeDeduction::create(['employee_id' => $withBalance->id, 'deduction_id' => $deduction->id, 'start_date' => '2026-01-01', 'custom_amount' => 100000, 'total_amount' => 500000]);
    EmployeeDeduction::create(['employee_id' => $same->id, 'deduction_id' => $deduction->id, 'start_date' => '2026-01-01', 'custom_amount' => 100000]);

    $result = adjuster()->apply($deduction, ['employee_ids' => [$withBalance->id, $same->id]], 'set', 100000, '2026-12-01', 'x');

    expect($result['applied'])->toBe(0)->and($result['with_balance'])->toBe(1)->and($result['no_change'])->toBe(1);
});

it('baja con porcentaje negativo, redondea al guaraní y no deja montos negativos', function () {
    $c = adjustCase(100001);

    $preview = adjuster()->preview($c['perception'], ['employee_ids' => [$c['employee']->id]], 'percent', -10, '2026-12-01');
    expect($preview['rows'][0]['to'])->toBe(90001.0);

    $negative = adjuster()->preview($c['perception'], ['employee_ids' => [$c['employee']->id]], 'add', -999999, '2026-12-01');
    expect($negative['rows'][0]['to'])->toBe(0.0);
});

it('alcanza solo a los empleados activos del alcance por sucursal', function () {
    $branch = catalogBranch();
    $perception = catalogPerception();
    $inScope = catalogEmployee($branch);
    $other = catalogEmployee();
    $inactive = catalogEmployee($branch);
    $inactive->update(['status' => 'inactive']);

    foreach ([$inScope, $other, $inactive] as $employee) {
        EmployeePerception::create(['employee_id' => $employee->id, 'perception_id' => $perception->id, 'start_date' => '2026-01-01', 'custom_amount' => 100000]);
    }

    $result = adjuster()->apply($perception, ['branch_id' => $branch->id], 'add', 1000, '2026-12-01', 'x');

    expect($result['applied'])->toBe(1);
    expect(EmployeePerception::where('employee_id', $inScope->id)->count())->toBe(2)
        ->and(EmployeePerception::where('employee_id', $other->id)->count())->toBe(1)
        ->and(EmployeePerception::where('employee_id', $inactive->id)->count())->toBe(1);
});

it('un segundo ajuste el mismo día no duplica asignaciones', function () {
    $c = adjustCase(100000);
    $selection = ['employee_ids' => [$c['employee']->id]];

    adjuster()->apply($c['perception'], $selection, 'add', 10000, '2026-12-01', 'x');
    adjuster()->apply($c['perception'], $selection, 'add', 10000, '2026-12-01', 'x');

    $current = EmployeePerception::where('employee_id', $c['employee']->id)->whereNull('end_date')->get();
    expect($current)->toHaveCount(1)->and((int) $current->first()->custom_amount)->toBe(120000);
});
