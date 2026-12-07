<?php

use App\Models\EmployeeDeductionApplication;
use App\Models\User;
use App\Notifications\DeductionBalanceNotification;
use App\Services\DeductionBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

it('cierra la asignación al saldarse con la fecha del último descuento', function () {
    $case = balanceCase(200000);
    balancePayroll($case, 200000);

    $assignment = $case['assignment']->fresh();
    $assignment->closeIfSettled(now()->setDate(2026, 10, 31));

    expect($assignment->fresh()->settled_at->toDateString())->toBe('2026-10-31')
        ->and($assignment->fresh()->end_date->toDateString())->toBe('2026-10-31');
});

it('no cierra una asignación con saldo pendiente', function () {
    $case = balanceCase(250000);
    balancePayroll($case, 100000);

    $case['assignment']->fresh()->closeIfSettled(now());

    expect($case['assignment']->fresh()->settled_at)->toBeNull()->and($case['assignment']->fresh()->end_date)->toBeNull();
});

it('conserva el fin propio de la asignación al saldarse', function () {
    $case = balanceCase(100000);
    $case['assignment']->update(['end_date' => '2027-06-30']);
    balancePayroll($case, 100000);

    $case['assignment']->fresh()->closeIfSettled(now()->setDate(2026, 10, 31));

    expect($case['assignment']->fresh()->end_date->toDateString())->toBe('2027-06-30')
        ->and($case['assignment']->fresh()->settled_at->toDateString())->toBe('2026-10-31');
});

it('borrar el recibo reabre la asignación cerrada por saldo', function () {
    $case = balanceCase(100000);
    $payroll = balancePayroll($case, 100000);
    $case['assignment']->fresh()->closeIfSettled(now()->setDate(2026, 10, 31));

    EmployeeDeductionApplication::releaseForPayroll($payroll->id);

    $fresh = $case['assignment']->fresh();
    expect($fresh->settled_at)->toBeNull()->and($fresh->end_date)->toBeNull()->and($fresh->balance())->toBe(100000.0);
});

it('el recibo informa total, descontado y saldo de lo que descontó', function () {
    $case = balanceCase(250000);
    $payroll = balancePayroll($case, 100000);

    $lines = $payroll->balanceLines();

    expect($lines)->toHaveCount(1)
        ->and($lines[0]['total'])->toBe(250000.0)
        ->and($lines[0]['paid'])->toBe(100000.0)
        ->and($lines[0]['balance'])->toBe(150000.0);
});

it('el reporte lista las asignaciones con saldo y filtra por estado', function () {
    $pending = balanceCase(250000);
    balancePayroll($pending, 100000);
    $settled = balanceCase(100000);
    balancePayroll($settled, 100000);
    $settled['assignment']->fresh()->closeIfSettled(now());
    balanceCase(null);

    expect(DeductionBalanceService::rows())->toHaveCount(2)
        ->and(DeductionBalanceService::rows(['status' => 'pending']))->toHaveCount(1)
        ->and(DeductionBalanceService::rows(['status' => 'pending'])[0]['balance'])->toBe(150000.0)
        ->and(DeductionBalanceService::rows(['status' => 'settled']))->toHaveCount(1);
});

it('el aviso incluye las que les queda una cuota y las recién saldadas', function () {
    $last = balanceCase(250000);
    $last['assignment']->update(['custom_amount' => 100000]);
    balancePayroll($last, 200000);
    $settled = balanceCase(100000);
    balancePayroll($settled, 100000);
    $settled['assignment']->fresh()->closeIfSettled(now());
    $far = balanceCase(1000000);
    $far['assignment']->update(['custom_amount' => 100000]);

    $kinds = collect(DeductionBalanceService::noticeRows())->pluck('kind')->sort()->values()->all();

    expect($kinds)->toBe(['last', 'settled']);
});

it('el comando avisa a quien tiene permiso sobre los períodos de nómina', function () {
    Notification::fake();
    $user = User::factory()->create();
    $user->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate('view_any_payroll_period'));
    $case = balanceCase(100000);
    balancePayroll($case, 100000);
    $case['assignment']->fresh()->closeIfSettled(now());

    $this->artisan('deductions:notify-balances')->assertSuccessful();

    Notification::assertSentTo($user, DeductionBalanceNotification::class);
});
