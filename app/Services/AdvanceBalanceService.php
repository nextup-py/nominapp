<?php

namespace App\Services;

use App\Models\Advance;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Adelantos entregados que todavía no se descontaron en nómina (estado Entregado y sin recibo asociado).
 * Es la única definición de «adelanto sin descontar»: la usan el reporte «Adelantos sin descontar» y su Excel.
 */
class AdvanceBalanceService
{
    /**
     * Una fila por empleado con adelantos sin descontar, ordenadas por mayor monto; cada una trae su detalle.
     *
     * @param  array{company_id?: int|null, branch_id?: int|null, payment_method?: string|null, min_days?: int|null, search?: string|null}  $filters
     * @return list<array{employee_id: int, employee: string, ci: string, branch: string, count: int, total: float, oldest: string|null, days: int, advances: list<array{id: int, amount: float, payment_method: string, disbursed_at: string|null, days: int}>}>
     */
    public static function rows(array $filters = []): array
    {
        return static::query($filters)->get()
            ->groupBy('employee_id')
            ->map(function (Collection $group): array {
                $employee = $group->first()->employee;
                $advances = $group->map(fn (Advance $advance): array => [
                    'id' => (int) $advance->id,
                    'amount' => (float) $advance->amount,
                    'payment_method' => Advance::getPaymentMethodLabel($advance->payment_method),
                    'disbursed_at' => $advance->disbursed_at?->format('d/m/Y'),
                    'days' => static::daysSince($advance),
                ])->sortByDesc('days')->values()->all();

                return [
                    'employee_id' => (int) $employee->id,
                    'employee' => trim($employee->first_name.' '.$employee->last_name),
                    'ci' => (string) $employee->ci,
                    'branch' => $employee->branch?->name ?? 'Sin sucursal',
                    'count' => $group->count(),
                    'total' => (float) $group->sum('amount'),
                    'oldest' => $advances[0]['disbursed_at'] ?? null,
                    'days' => $advances[0]['days'] ?? 0,
                    'advances' => $advances,
                ];
            })
            ->sortByDesc('total')
            ->values()
            ->all();
    }

    /**
     * Días desde la entrega (o desde la aprobación si falta la fecha de entrega).
     */
    public static function daysSince(Advance $advance): int
    {
        $since = $advance->disbursed_at ?? $advance->approved_at ?? $advance->created_at;

        return $since ? (int) $since->copy()->startOfDay()->diffInDays(Carbon::today()) : 0;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Advance>
     */
    private static function query(array $filters): Builder
    {
        return Advance::query()
            ->where('status', 'disbursed')
            ->whereNull('payroll_id')
            ->with('employee.branch')
            ->when($filters['payment_method'] ?? null, fn ($q, $method) => $q->where('payment_method', $method))
            ->when($filters['min_days'] ?? null, fn ($q, $days) => $q->whereRaw('COALESCE(disbursed_at, approved_at, created_at) <= ?', [Carbon::today()->subDays((int) $days)->endOfDay()]))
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
