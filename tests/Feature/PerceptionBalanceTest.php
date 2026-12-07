<?php

use App\Models\EmployeePerception;
use App\Models\EmployeePerceptionApplication;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Services\PerceptionCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Empleado con una percepción fija de 100.000 y un monto total a pagar. */
function perceptionBalanceCase(?int $total = 250000, ?int $own = null): array
{
    $perception = catalogPerception(['amount' => 100000]);
    $employee = catalogEmployee();
    $assignment = EmployeePerception::create(['employee_id' => $employee->id, 'perception_id' => $perception->id, 'start_date' => '2026-01-01', 'custom_amount' => $own, 'total_amount' => $total]);
    $period = PayrollPeriod::create(['name' => 'Nov', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'frequency' => 'monthly', 'status' => 'draft', 'company_id' => $employee->branch->company_id]);

    return compact('perception', 'employee', 'assignment', 'period');
}

/** Recibo de octubre con lo pagado ya registrado contra la asignación. */
function perceptionPaid(array $case, int $amount): Payroll
{
    $period = PayrollPeriod::create(['name' => 'Pago '.$amount.uniqid(), 'start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'frequency' => 'monthly', 'status' => 'draft', 'company_id' => $case['period']->company_id]);
    $payroll = Payroll::create(['employee_id' => $case['employee']->id, 'payroll_period_id' => $period->id, 'base_salary' => 0, 'gross_salary' => 0, 'total_deductions' => 0, 'total_perceptions' => 0, 'net_salary' => 0, 'status' => 'draft']);
    EmployeePerceptionApplication::create(['employee_perception_id' => $case['assignment']->id, 'payroll_id' => $payroll->id, 'amount' => $amount]);

    return $payroll;
}

it('calcula el saldo de una percepción a partir de lo pagado en recibos', function () {
    $case = perceptionBalanceCase(250000);
    expect($case['assignment']->balance())->toBe(250000.0);

    perceptionPaid($case, 100000);

    $fresh = $case['assignment']->fresh();
    expect($fresh->balance())->toBe(150000.0)->and($fresh->isSettled())->toBeFalse();
});

it('una percepción sin monto total no lleva saldo', function () {
    $case = perceptionBalanceCase(null);

    expect($case['assignment']->tracksBalance())->toBeFalse()->and($case['assignment']->balance())->toBeNull();
});

it('el calculador paga la cuota y registra lo aplicado', function () {
    $case = perceptionBalanceCase(250000);

    $result = app(PerceptionCalculator::class)->calculate($case['employee'], $case['period']);

    expect($result['total'])->toBe(100000)
        ->and($result['applications'])->toBe([['employee_perception_id' => $case['assignment']->id, 'amount' => 100000]]);
});

it('la última cuota se recorta al saldo que falta', function () {
    $case = perceptionBalanceCase(250000);
    perceptionPaid($case, 200000);

    $result = app(PerceptionCalculator::class)->calculate($case['employee'], $case['period']);

    expect($result['total'])->toBe(50000)->and($result['applications'][0]['amount'])->toBe(50000);
});

it('un tope acumulado corta un monto variable al llegar al total', function () {
    $case = perceptionBalanceCase(150000, own: 120000);
    perceptionPaid($case, 120000);

    $result = app(PerceptionCalculator::class)->calculate($case['employee'], $case['period']);

    expect($result['total'])->toBe(30000);
});

it('una percepción completada ya no se paga ni deja renglón', function () {
    $case = perceptionBalanceCase(100000);
    perceptionPaid($case, 100000);

    $result = app(PerceptionCalculator::class)->calculate($case['employee'], $case['period']);

    expect($result['total'])->toBe(0)->and($result['items'])->toBe([])->and($result['applications'])->toBe([]);
});

it('una percepción sin saldo funciona como siempre', function () {
    $case = perceptionBalanceCase(null);

    $result = app(PerceptionCalculator::class)->calculate($case['employee'], $case['period']);

    expect($result['total'])->toBe(100000)->and($result['applications'])->toBe([]);
});

it('la cuota no pagada queda en el saldo para el próximo recibo', function () {
    $case = perceptionBalanceCase(300000);
    perceptionPaid($case, 100000);

    $first = app(PerceptionCalculator::class)->calculate($case['employee'], $case['period']);

    expect($first['total'])->toBe(100000)->and($case['assignment']->fresh()->balance())->toBe(200000.0);
});

it('cierra la asignación al completar el total y borrar el recibo la reabre', function () {
    $case = perceptionBalanceCase(100000);
    $payroll = perceptionPaid($case, 100000);

    $case['assignment']->fresh()->closeIfSettled(now()->setDate(2026, 10, 31));
    $closed = $case['assignment']->fresh();

    expect($closed->settled_at->toDateString())->toBe('2026-10-31')->and($closed->end_date->toDateString())->toBe('2026-10-31');

    EmployeePerceptionApplication::releaseForPayroll($payroll->id);

    $reopened = $case['assignment']->fresh();
    expect($reopened->settled_at)->toBeNull()->and($reopened->end_date)->toBeNull()->and($reopened->balance())->toBe(100000.0);
});

it('el recibo informa el saldo de la percepción que pagó', function () {
    $case = perceptionBalanceCase(250000);
    $payroll = perceptionPaid($case, 100000);

    $lines = $payroll->balanceLines();

    expect($lines)->toHaveCount(1)
        ->and($lines[0]['kind'])->toBe('perception')
        ->and($lines[0]['total'])->toBe(250000.0)
        ->and($lines[0]['balance'])->toBe(150000.0);
});

it('el ajuste masivo de montos omite las percepciones con saldo', function () {
    $case = perceptionBalanceCase(250000, own: 100000);

    $result = app(App\Services\CatalogAdjustmentService::class)->apply($case['perception'], ['employee_ids' => [$case['employee']->id]], 'percent', 10, '2026-12-01', 'x');

    expect($result['applied'])->toBe(0)->and($result['with_balance'])->toBe(1);
});
