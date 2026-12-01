<?php

use App\Models\Advance;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\MerchandiseWithdrawal;
use App\Models\MerchandiseWithdrawalInstallment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;

uses(RefreshDatabase::class);

/**
 * Crea un empleado activo con su empresa y sucursal.
 */
function cancelEmployee(): Employee
{
    static $n = 9400000;
    $n++;
    $company = Company::create(['name' => "Empresa X{$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "Sucursal X{$n}", 'company_id' => $company->id]);

    return Employee::create([
        'first_name' => 'Cancela', 'last_name' => 'Test', 'ci' => (string) $n,
        'email' => "x{$n}@test.com", 'branch_id' => $branch->id, 'status' => 'active',
    ]);
}

/**
 * Crea un préstamo con dos cuotas pendientes.
 */
function cancelLoan(string $status): Loan
{
    $loan = Loan::create([
        'employee_id' => cancelEmployee()->id, 'amount' => 1_000_000, 'interest_rate' => 0,
        'installments_count' => 2, 'installment_amount' => 500_000, 'status' => $status, 'reason' => 'personal',
    ]);

    foreach ([1, 2] as $number) {
        LoanInstallment::create([
            'loan_id' => $loan->id, 'installment_number' => $number, 'amount' => 500_000,
            'capital_amount' => 500_000, 'interest_amount' => 0, 'due_date' => now()->addMonths($number), 'status' => 'pending',
        ]);
    }

    return $loan->fresh();
}

/**
 * Crea un retiro de mercadería con dos cuotas, las primeras `$paid` ya descontadas.
 */
function cancelWithdrawal(int $paid = 0): MerchandiseWithdrawal
{
    $withdrawal = MerchandiseWithdrawal::create([
        'employee_id' => cancelEmployee()->id, 'total_amount' => 200_000, 'installments_count' => 2,
        'installment_amount' => 100_000, 'outstanding_balance' => 200_000, 'status' => 'approved',
    ]);

    foreach ([1, 2] as $number) {
        MerchandiseWithdrawalInstallment::create([
            'merchandise_withdrawal_id' => $withdrawal->id, 'installment_number' => $number, 'amount' => 100_000,
            'due_date' => now()->addMonths($number), 'status' => $number <= $paid ? 'paid' : 'pending',
        ]);
    }

    return $withdrawal->fresh();
}

/**
 * Crea un adelanto aprobado para probar su cancelación.
 */
function cancellableAdvance(): Advance
{
    return Advance::create([
        'employee_id' => cancelEmployee()->id, 'amount' => 300_000, 'status' => 'approved', 'payment_method' => 'cash',
    ]);
}

dataset('cancellable credits', [
    'préstamo' => fn () => cancelLoan('approved'),
    'adelanto' => fn () => cancellableAdvance(),
    'retiro' => fn () => cancelWithdrawal(),
]);

it('exige el motivo para cancelar y no cambia nada sin él', function (Loan|Advance|MerchandiseWithdrawal $credit) {
    $result = $credit->cancel('   ', 1);

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('motivo')
        ->and($credit->fresh()->status)->toBe('approved');
})->with('cancellable credits');

it('guarda motivo, usuario y fecha de la cancelación', function (Loan|Advance|MerchandiseWithdrawal $credit) {
    $user = User::factory()->create();

    $result = $credit->cancel('Error de carga', $user->id);

    $credit->refresh();
    expect($result['success'])->toBeTrue()
        ->and($credit->status)->toBe('cancelled')
        ->and($credit->cancel_reason)->toBe('Error de carga')
        ->and($credit->cancelled_by_id)->toBe($user->id)
        ->and($credit->cancelled_at)->not->toBeNull()
        ->and($credit->cancelledBy->is($user))->toBeTrue();
})->with('cancellable credits');

it('deja la cancelación en la auditoría con motivo y usuario', function () {
    config(['audit.console' => true]);
    $user = User::factory()->create();
    $this->actingAs($user);
    $loan = cancelLoan('approved');

    $loan->cancel('Cambio de condiciones', $user->id);

    $audit = Audit::query()->where('auditable_type', Loan::class)->where('auditable_id', $loan->id)->where('event', 'updated')->latest('id')->first();
    expect($audit->new_values)->toMatchArray(['status' => 'cancelled', 'cancel_reason' => 'Cambio de condiciones', 'cancelled_by_id' => $user->id]);
});

it('mantiene la regla de no cancelar un retiro con cuotas descontadas', function () {
    $withdrawal = cancelWithdrawal(paid: 1);

    $result = $withdrawal->cancel('Intento', 1);

    expect($result['success'])->toBeFalse()
        ->and($withdrawal->fresh()->cancel_reason)->toBeNull();
});
