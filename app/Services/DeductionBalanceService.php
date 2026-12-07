<?php

namespace App\Services;

use App\Models\EmployeeDeduction;
use Illuminate\Database\Eloquent\Builder;

/**
 * Consulta de las deducciones con saldo (embargos, seguros, cooperativas): total, descontado y saldo por asignación.
 * La usan el reporte de saldos pendientes y el aviso de saldo bajo o saldada.
 */
class DeductionBalanceService
{
    /** Días que una deducción recién saldada sigue figurando en el aviso. */
    public const SETTLED_NOTICE_DAYS = 7;

    /**
     * Filas del reporte, una por asignación con saldo.
     *
     * @param  array{status?: string|null, company_id?: int|null, branch_id?: int|null}  $filters  status: pending, settled o null (todas)
     * @return list<array{id: int, employee: string, ci: string, concept: string, total: float, paid: float, balance: float, installment: float|null, status: string, start_date: string, settled_at: string|null}>
     */
    public static function rows(array $filters = []): array
    {
        return static::query($filters)->get()->map(function (EmployeeDeduction $assignment): array {
            $settled = $assignment->isSettled();

            return [
                'id' => $assignment->id,
                'employee' => trim($assignment->employee->first_name.' '.$assignment->employee->last_name),
                'ci' => (string) $assignment->employee->ci,
                'concept' => $assignment->deduction?->name ?? 'Deducción',
                'total' => (float) $assignment->total_amount,
                'paid' => $assignment->appliedAmount(),
                'balance' => (float) $assignment->balance(),
                'installment' => $assignment->custom_amount !== null ? (float) $assignment->custom_amount : null,
                'status' => $settled ? 'Saldada' : 'Pendiente',
                'start_date' => $assignment->start_date->format('d/m/Y'),
                'settled_at' => $assignment->settled_at?->format('d/m/Y'),
            ];
        })->all();
    }

    /**
     * Asignaciones para el aviso: con una sola cuota por descontar o saldadas en los últimos días.
     *
     * @return list<array{employee: string, concept: string, balance: float, kind: string}>
     */
    public static function noticeRows(): array
    {
        $rows = [];

        foreach (static::query([])->get() as $assignment) {
            $name = trim($assignment->employee->first_name.' '.$assignment->employee->last_name);
            $concept = $assignment->deduction?->name ?? 'Deducción';

            if ($assignment->isSettled()) {
                if ($assignment->settled_at && $assignment->settled_at->gte(today()->subDays(self::SETTLED_NOTICE_DAYS))) {
                    $rows[] = ['employee' => $name, 'concept' => $concept, 'balance' => 0.0, 'kind' => 'settled'];
                }

                continue;
            }

            $installment = (float) $assignment->custom_amount;

            if ($installment > 0 && (float) $assignment->balance() <= $installment) {
                $rows[] = ['employee' => $name, 'concept' => $concept, 'balance' => (float) $assignment->balance(), 'kind' => 'last'];
            }
        }

        return $rows;
    }

    /** @param array<string, mixed> $filters */
    private static function query(array $filters): Builder
    {
        return EmployeeDeduction::query()
            ->whereNotNull('total_amount')
            ->with(['employee:id,first_name,last_name,ci,branch_id', 'deduction:id,name'])
            ->withSum('applications', 'amount')
            ->when($filters['branch_id'] ?? null, fn ($q, $b) => $q->whereHas('employee', fn ($e) => $e->where('branch_id', $b)))
            ->when($filters['company_id'] ?? null, fn ($q, $c) => $q->whereHas('employee.branch', fn ($b) => $b->where('company_id', $c)))
            ->when(($filters['status'] ?? null) === 'settled', fn ($q) => $q->whereNotNull('settled_at'))
            ->when(($filters['status'] ?? null) === 'pending', fn ($q) => $q->whereNull('settled_at'))
            ->orderBy('employee_id');
    }
}
