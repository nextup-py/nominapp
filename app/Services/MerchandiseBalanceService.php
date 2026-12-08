<?php

namespace App\Services;

use App\Models\MerchandiseWithdrawal;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Saldo de retiros de mercadería por empleado: cuánto debe, en cuántos retiros y cuándo termina de pagar.
 * Lo usan el reporte «Saldo de mercadería por empleado» y el aviso del modal de aprobar.
 */
class MerchandiseBalanceService
{
    /**
     * Una fila por empleado con retiros aprobados (con cuotas por descontar), ordenadas por mayor saldo.
     *
     * @param  array{company_id?: int|null, branch_id?: int|null}  $filters
     * @return list<array{employee_id: int, employee: string, ci: string, branch: string, withdrawals: int, total: float, balance: float, pending_installments: int, next_due: string|null, last_due: string|null}>
     */
    public static function rows(array $filters = []): array
    {
        return static::query($filters)->get()
            ->groupBy('employee_id')
            ->map(function (Collection $group): array {
                $employee = $group->first()->employee;
                $nextDue = $group->pluck('next_due')->filter()->min();
                $lastDue = $group->pluck('last_due')->filter()->max();

                return [
                    'employee_id' => (int) $employee->id,
                    'employee' => trim($employee->first_name.' '.$employee->last_name),
                    'ci' => (string) $employee->ci,
                    'branch' => $employee->branch?->name ?? 'Sin sucursal',
                    'withdrawals' => $group->count(),
                    'total' => (float) $group->sum('total_amount'),
                    'balance' => (float) $group->sum('outstanding_balance'),
                    'pending_installments' => (int) $group->sum('pending_installments'),
                    'next_due' => $nextDue ? Carbon::parse($nextDue)->format('d/m/Y') : null,
                    'last_due' => $lastDue ? Carbon::parse($lastDue)->format('d/m/Y') : null,
                ];
            })
            ->sortByDesc('balance')
            ->values()
            ->all();
    }

    /**
     * Lo que un empleado ya debe por retiros aprobados (para mostrarlo al aprobar uno nuevo).
     *
     * @return array{withdrawals: int, balance: float}
     */
    public static function balanceFor(int $employeeId): array
    {
        $query = MerchandiseWithdrawal::query()
            ->where('employee_id', $employeeId)
            ->where('status', 'approved');

        return [
            'withdrawals' => (clone $query)->count(),
            'balance' => (float) $query->sum('outstanding_balance'),
        ];
    }

    /** @param array<string, mixed> $filters */
    private static function query(array $filters): Builder
    {
        return MerchandiseWithdrawal::query()
            ->where('status', 'approved')
            ->with('employee.branch')
            ->withCount(['installments as pending_installments' => fn ($q) => $q->where('status', 'pending')])
            ->withMin(['installments as next_due' => fn ($q) => $q->where('status', 'pending')], 'due_date')
            ->withMax(['installments as last_due' => fn ($q) => $q->where('status', 'pending')], 'due_date')
            ->when($filters['branch_id'] ?? null, fn ($q, $b) => $q->whereHas('employee', fn ($e) => $e->where('branch_id', $b)))
            ->when($filters['company_id'] ?? null, fn ($q, $c) => $q->whereHas('employee.branch', fn ($b) => $b->where('company_id', $c)));
    }
}
