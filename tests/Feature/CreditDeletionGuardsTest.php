<?php

use App\Models\Advance;
use App\Models\Branch;
use App\Models\Company;
use App\Models\DisbursementBatch;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\MerchandiseWithdrawal;
use App\Models\MerchandiseWithdrawalInstallment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function creditEmployee(): Employee
{
    static $n = 9300000;
    $n++;
    $company = Company::create(['name' => "Empresa C{$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "Sucursal C{$n}", 'company_id' => $company->id]);

    return Employee::create([
        'first_name' => 'Credito', 'last_name' => 'Test', 'ci' => (string) $n,
        'email' => "c{$n}@test.com", 'branch_id' => $branch->id, 'status' => 'active',
    ]);
}

function creditLoan(string $status, int $paidInstallments = 0): Loan
{
    $loan = Loan::create([
        'employee_id' => creditEmployee()->id, 'amount' => 1_000_000, 'interest_rate' => 0,
        'installments_count' => 2, 'installment_amount' => 500_000, 'status' => $status, 'reason' => 'personal',
    ]);

    foreach ([1, 2] as $number) {
        LoanInstallment::create([
            'loan_id' => $loan->id, 'installment_number' => $number, 'amount' => 500_000,
            'capital_amount' => 500_000, 'interest_amount' => 0, 'due_date' => now()->addMonths($number),
            'status' => $number <= $paidInstallments ? 'paid' : 'pending',
        ]);
    }

    return $loan->fresh();
}

function creditWithdrawal(string $status, int $paidInstallments = 0): MerchandiseWithdrawal
{
    $withdrawal = MerchandiseWithdrawal::create([
        'employee_id' => creditEmployee()->id, 'total_amount' => 200_000, 'installments_count' => 2,
        'installment_amount' => 100_000, 'outstanding_balance' => 200_000, 'status' => $status,
    ]);

    foreach ([1, 2] as $number) {
        MerchandiseWithdrawalInstallment::create([
            'merchandise_withdrawal_id' => $withdrawal->id, 'installment_number' => $number, 'amount' => 100_000,
            'due_date' => now()->addMonths($number), 'status' => $number <= $paidInstallments ? 'paid' : 'pending',
        ]);
    }

    return $withdrawal->fresh();
}

it('elimina préstamos pendientes, rechazados o cancelados sin cuotas descontadas', function (string $status) {
    $loan = creditLoan($status);

    expect($loan->deletionBlocker())->toBeNull();
    $loan->delete();
    expect(Loan::count())->toBe(0);
})->with(['pending', 'rejected', 'cancelled']);

it('no elimina un préstamo aprobado', function () {
    $loan = creditLoan('approved');

    expect($loan->deletionBlocker())->toContain('cancela');
    expect(fn () => $loan->delete())->toThrow(DomainException::class);
});

it('no elimina un préstamo cancelado con cuotas ya descontadas', function () {
    $loan = creditLoan('cancelled', 1);

    expect($loan->deletionBlocker())->toContain('descontada');
    expect(fn () => $loan->delete())->toThrow(DomainException::class);
    expect(Loan::count())->toBe(1);
});

it('no elimina un préstamo dentro de un lote bancario', function () {
    $loan = creditLoan('pending');
    $batch = DisbursementBatch::create([
        'type' => 'loan', 'company_id' => $loan->employee->branch->company_id,
        'fecha_credito' => today(), 'status' => 'pending', 'created_by_id' => User::factory()->create()->id,
    ]);
    $loan->forceFill(['disbursement_batch_id' => $batch->id])->save();

    expect(fn () => $loan->delete())->toThrow(DomainException::class);
});

it('elimina adelantos pendientes, rechazados o cancelados sin vínculos', function (string $status) {
    $advance = Advance::create(['employee_id' => creditEmployee()->id, 'amount' => 500_000, 'status' => $status]);

    expect($advance->deletionBlocker())->toBeNull();
    $advance->delete();
    expect(Advance::count())->toBe(0);
})->with(['pending', 'rejected', 'cancelled']);

it('no elimina un adelanto aprobado, entregado o pagado', function (string $status) {
    $advance = Advance::create(['employee_id' => creditEmployee()->id, 'amount' => 500_000, 'status' => $status]);

    expect(fn () => $advance->delete())->toThrow(DomainException::class);
    expect(Advance::count())->toBe(1);
})->with(['approved', 'disbursed', 'paid']);

it('no elimina un adelanto cancelado que quedó con lote bancario', function () {
    $advance = Advance::create(['employee_id' => creditEmployee()->id, 'amount' => 500_000, 'status' => 'cancelled']);
    $batch = DisbursementBatch::create([
        'type' => 'advances', 'company_id' => $advance->employee->branch->company_id,
        'fecha_credito' => today(), 'status' => 'pending', 'created_by_id' => User::factory()->create()->id,
    ]);
    $advance->forceFill(['disbursement_batch_id' => $batch->id])->save();

    expect(fn () => $advance->delete())->toThrow(DomainException::class);
});

it('elimina retiros de mercadería pendientes, rechazados o cancelados sin cuotas descontadas', function (string $status) {
    $withdrawal = creditWithdrawal($status);

    expect($withdrawal->deletionBlocker())->toBeNull();
    $withdrawal->delete();
    expect(MerchandiseWithdrawal::count())->toBe(0);
})->with(['pending', 'rejected', 'cancelled']);

it('no elimina un retiro de mercadería aprobado ni pagado', function (string $status) {
    $withdrawal = creditWithdrawal($status);

    expect(fn () => $withdrawal->delete())->toThrow(DomainException::class);
})->with(['approved', 'paid']);

it('no elimina un retiro cancelado con cuotas ya descontadas', function () {
    $withdrawal = creditWithdrawal('cancelled', 1);

    expect($withdrawal->deletionBlocker())->toContain('descontada');
    expect(fn () => $withdrawal->delete())->toThrow(DomainException::class);
});
