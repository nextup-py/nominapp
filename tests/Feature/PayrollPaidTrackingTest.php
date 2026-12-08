<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function paidTrackingPayroll(string $status, string $method, string $periodStatus = 'processing'): Payroll
{
    static $n = 9300000;
    $n++;
    $company = Company::create(['name' => "Empresa P{$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "Sucursal P{$n}", 'company_id' => $company->id]);
    $employee = Employee::create([
        'first_name' => 'Pago', 'last_name' => 'Test', 'ci' => (string) $n,
        'email' => "p{$n}@test.com", 'branch_id' => $branch->id, 'status' => 'active',
    ]);
    $period = PayrollPeriod::create([
        'name' => "Período {$n}", 'start_date' => '2026-03-01', 'end_date' => '2026-03-31',
        'frequency' => 'monthly', 'status' => $periodStatus, 'company_id' => $company->id,
    ]);

    return Payroll::create([
        'employee_id' => $employee->id, 'payroll_period_id' => $period->id, 'status' => $status,
        'base_salary' => 1_000_000, 'gross_salary' => 1_000_000, 'net_salary' => 1_000_000,
        'total_deductions' => 0, 'total_perceptions' => 0, 'payment_method' => $method,
    ]);
}

it('paga un recibo en efectivo aprobado y registra quién y cuándo', function () {
    $user = User::factory()->create();
    $payroll = paidTrackingPayroll('approved', 'cash');

    $result = $payroll->markAsPaid($user->id);

    expect($result['success'])->toBeTrue()
        ->and($payroll->fresh()->status)->toBe('paid')
        ->and($payroll->fresh()->paid_by_id)->toBe($user->id)
        ->and($payroll->fresh()->paid_at)->not->toBeNull();
});

it('paga un recibo acreditado por transferencia', function () {
    $payroll = paidTrackingPayroll('disbursed', 'transfer');

    expect($payroll->markAsPaid(null)['success'])->toBeTrue()
        ->and($payroll->fresh()->status)->toBe('paid');
});

it('no paga borradores ni transferencias sin acreditar', function (string $status, string $method) {
    $payroll = paidTrackingPayroll($status, $method);

    expect($payroll->markAsPaid(null)['success'])->toBeFalse()
        ->and($payroll->fresh()->status)->toBe($status);
})->with([
    'borrador' => ['draft', 'cash'],
    'transferencia aprobada' => ['approved', 'transfer'],
]);

it('no paga con la planilla cerrada y pide reabrirla', function () {
    $payroll = paidTrackingPayroll('approved', 'cash', 'closed');

    $result = $payroll->markAsPaid(null);

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('reabrir')
        ->and($payroll->fresh()->status)->toBe('approved');
});

it('revierte el pago según el método y borra la trazabilidad', function (string $method, string $expected) {
    $payroll = paidTrackingPayroll($method === 'cash' ? 'approved' : 'disbursed', $method);
    $payroll->markAsPaid(User::factory()->create()->id);

    $result = $payroll->fresh()->revertPaid();

    expect($result['success'])->toBeTrue()
        ->and($result['status'])->toBe($expected)
        ->and($payroll->fresh()->status)->toBe($expected)
        ->and($payroll->fresh()->paid_at)->toBeNull()
        ->and($payroll->fresh()->paid_by_id)->toBeNull();
})->with([
    'efectivo vuelve a aprobado' => ['cash', 'approved'],
    'transferencia vuelve a acreditado' => ['transfer', 'disbursed'],
]);

it('no revierte un recibo que no está pagado', function () {
    expect(paidTrackingPayroll('approved', 'cash')->revertPaid()['success'])->toBeFalse();
});

it('deja el pago en el historial de cambios', function () {
    config(['audit.console' => true]);
    $user = User::factory()->create();
    $payroll = paidTrackingPayroll('approved', 'cash');

    $payroll->markAsPaid($user->id);

    $audit = $payroll->audits()->latest('id')->first();
    expect($audit->new_values)->toHaveKeys(['status', 'paid_at', 'paid_by_id']);
});
