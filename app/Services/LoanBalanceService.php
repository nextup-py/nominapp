<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\LoanInstallment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Préstamos entregados con cuotas todavía sin descontar. Es la única definición de «saldo de préstamos» y de cuota
 * vencida (pendiente con vencimiento anterior a hoy): la usan el reporte «Saldo de préstamos» y su Excel. La nómina
 * cobra las vencidas junto con las del período, así que este reporte anticipa cuánto se va a descontar de una vez.
 */
class LoanBalanceService
{
    /**
     * Una fila por empleado con préstamos entregados y cuotas pendientes, ordenadas por mayor saldo.
     *
     * @param  array{company_id?: int|null, branch_id?: int|null, payment_method?: string|null, only_overdue?: bool|null, search?: string|null}  $filters
     * @return list<array{employee_id: int, employee: string, ci: string, branch: string, loans_count: int, pending_count: int, balance: float, overdue_count: int, overdue_amount: float, next_due: string|null, loans: list<array<string, mixed>>, installments: list<array<string, mixed>>}>
     */
    public static function rows(array $filters = []): array
    {
        $today = Carbon::today();

        return static::query($filters)->get()
            ->groupBy('employee_id')
            ->map(function (Collection $group) use ($today): array {
                $employee = $group->first()->employee;

                $loans = $group->map(fn (Loan $loan): array => static::loanRow($loan, $today))->values();
                $installments = $group->flatMap(fn (Loan $loan) => $loan->installments->map(fn (LoanInstallment $i): array => [
                    'loan_id' => (int) $loan->id,
                    'number' => (int) $i->installment_number,
                    'due_date' => $i->due_date->format('d/m/Y'),
                    'amount' => (float) $i->amount,
                    'overdue' => $i->due_date->lt($today),
                    'days_late' => $i->due_date->lt($today) ? (int) $i->due_date->diffInDays($today) : 0,
                ]))->sortBy('number')->values();

                $overdue = $installments->where('overdue', true);
                $nextDue = $group->flatMap->installments->map->due_date->filter(fn ($d) => $d->gte($today))->sort()->first();

                return [
                    'employee_id' => (int) $employee->id,
                    'employee' => trim($employee->first_name.' '.$employee->last_name),
                    'ci' => (string) $employee->ci,
                    'branch' => $employee->branch?->name ?? 'Sin sucursal',
                    'loans_count' => $group->count(),
                    'pending_count' => $installments->count(),
                    'balance' => (float) $installments->sum('amount'),
                    'overdue_count' => $overdue->count(),
                    'overdue_amount' => (float) $overdue->sum('amount'),
                    'next_due' => $nextDue?->format('d/m/Y'),
                    'loans' => $loans->all(),
                    'installments' => $installments->all(),
                ];
            })
            ->sortByDesc('balance')
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function loanRow(Loan $loan, Carbon $today): array
    {
        $pending = $loan->installments;

        return [
            'id' => (int) $loan->id,
            'amount' => (float) $loan->amount,
            'payment_method' => Loan::getPaymentMethodLabel((string) $loan->payment_method),
            'installments_count' => (int) $loan->installments_count,
            'pending_count' => $pending->count(),
            'balance' => (float) $pending->sum('amount'),
            'overdue_count' => $pending->filter(fn (LoanInstallment $i) => $i->due_date->lt($today))->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Loan>
     */
    private static function query(array $filters): Builder
    {
        $today = Carbon::today();

        return Loan::query()
            ->where('status', 'disbursed')
            ->whereHas('installments', fn ($q) => $q->where('status', 'pending'))
            ->with(['employee.branch', 'installments' => fn ($q) => $q->where('status', 'pending')])
            ->when($filters['payment_method'] ?? null, fn ($q, $method) => $q->where('payment_method', $method))
            ->when($filters['only_overdue'] ?? false, fn ($q) => $q->whereHas('installments', fn ($i) => $i->where('status', 'pending')->whereDate('due_date', '<', $today)))
            ->when($filters['branch_id'] ?? null, fn ($q, $b) => $q->whereHas('employee', fn ($e) => $e->where('branch_id', $b)))
            ->when($filters['company_id'] ?? null, fn ($q, $c) => $q->whereHas('employee.branch', fn ($b) => $b->where('company_id', $c)))
            ->when(filled($filters['search'] ?? null), function ($q) use ($filters) {
                $term = '%'.trim((string) $filters['search']).'%';

                $q->whereHas('employee', fn ($e) => $e->where(fn ($w) => $w
                    ->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('ci', 'like', $term)
                    ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$term])));
            });
    }
}
