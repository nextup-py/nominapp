<?php

use App\Models\Advance;
use App\Models\Loan;
use App\Models\MerchandiseWithdrawal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;

uses(RefreshDatabase::class);

/**
 * Crea un adelanto aprobado para probar su cancelación.
 */
function cancellableAdvance(): Advance
{
    return Advance::create([
        'employee_id' => creditEmployee()->id, 'amount' => 300_000, 'status' => 'approved', 'payment_method' => 'cash',
    ]);
}

dataset('cancellable credits', [
    'préstamo' => fn () => creditLoan('approved'),
    'adelanto' => fn () => cancellableAdvance(),
    'retiro' => fn () => creditWithdrawal('approved'),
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
    $loan = creditLoan('approved');

    $loan->cancel('Cambio de condiciones', $user->id);

    $audit = Audit::query()->where('auditable_type', Loan::class)->where('auditable_id', $loan->id)->where('event', 'updated')->latest('id')->first();
    expect($audit->new_values)->toMatchArray(['status' => 'cancelled', 'cancel_reason' => 'Cambio de condiciones', 'cancelled_by_id' => $user->id]);
});

it('mantiene la regla de no cancelar un retiro con cuotas descontadas', function () {
    $withdrawal = creditWithdrawal('approved', paidInstallments: 1);

    $result = $withdrawal->cancel('Intento', 1);

    expect($result['success'])->toBeFalse()
        ->and($withdrawal->fresh()->cancel_reason)->toBeNull();
});
