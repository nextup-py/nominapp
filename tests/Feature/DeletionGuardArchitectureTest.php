<?php

use OwenIt\Auditing\Contracts\Auditable;

/**
 * Protege la regla «no se borra lo que ya tuvo efecto»: los modelos de dinero,
 * asistencia y ficha conservan su guarda de borrado (hook `deleting`), y todo
 * modelo que declara `deletionBlocker()`/`deletionBlockers()` la aplica de verdad.
 */

/**
 * Lee el código fuente de un modelo.
 */
function modelSource(string $model): string
{
    return file_get_contents(app_path("Models/{$model}.php"));
}

/**
 * Indica si el modelo registra un hook `deleting` propio o heredado del trait de historial.
 */
function hasDeletingGuard(string $source): bool
{
    return str_contains($source, '::deleting(')
        || str_contains($source, 'GuardsPayrollHistory')
        || str_contains($source, 'GuardsCatalogUse');
}

/** Modelos que ya tuvieron efecto económico, de asistencia o de ficha: borrar sin guarda pierde historial. */
dataset('guarded models', [
    'Payroll', 'DisbursementBatch', 'CashPaymentSheet',
    'Aguinaldo', 'AguinaldoPeriod',
    'EmployeeDeduction', 'EmployeePerception',
    'Loan', 'Advance', 'MerchandiseWithdrawal', 'Liquidacion',
    'AttendanceDay', 'AttendanceEvent', 'Absence',
    'EmployeeLeave', 'Vacation', 'EmployeeChild', 'EmployeeBankAccount',
    'Company', 'Branch', 'Department', 'Position', 'CompanyBankAccount',
    'Schedule', 'ShiftTemplate', 'RotationPattern',
    'Deduction', 'Perception', 'MerchandiseProduct', 'Warning',
]);

it('mantiene el hook deleting en los modelos protegidos', function (string $model) {
    expect(hasDeletingGuard(modelSource($model)))
        ->toBeTrue("{$model} perdió su hook deleting: ya no protege el borrado.");
})->with('guarded models');

it('aplica el hook deleting en todo modelo que declara un bloqueo de borrado', function () {
    $missing = collect(glob(app_path('Models/*.php')))
        ->filter(function (string $file) {
            $source = file_get_contents($file);

            return preg_match('/function deletionBlockers?\(/', $source)
                && ! hasDeletingGuard($source);
        })
        ->map(fn (string $file) => basename($file, '.php'))
        ->values()
        ->all();

    expect($missing)->toBe([], 'Modelos con deletionBlocker() sin hook deleting: '.implode(', ', $missing));
});

it('lanza una excepción desde los hooks deleting', function (string $model) {
    $source = modelSource($model);

    if (str_contains($source, 'GuardsPayrollHistory')) {
        $source .= file_get_contents(app_path('Models/Concerns/GuardsPayrollHistory.php'));
    }

    if (str_contains($source, 'GuardsCatalogUse')) {
        $source .= file_get_contents(app_path('Models/Concerns/GuardsCatalogUse.php'));
    }

    expect($source)->toMatch('/throw new \\\\?(DomainException|Exception)\b/');
})->with('guarded models');

it('deja auditable a todo modelo protegido para que el borrado quede registrado', function (string $model) {
    expect(is_subclass_of("App\\Models\\{$model}", Auditable::class))
        ->toBeTrue("{$model} no es Auditable: su borrado no deja rastro de quién lo hizo.");
})->with('guarded models');
