<?php

namespace App\Services;

use App\Models\Liquidacion;
use App\Models\LiquidacionItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Datos del reporte de liquidaciones: una fila por liquidación, el resumen por tipo de baja y el detalle por concepto.
 * Es la única definición que usan la página `LiquidacionReport` y su Excel. Los días sin cerrar salen de
 * `LiquidacionUnclosedService` (solo cuentan las calculadas).
 */
class LiquidacionReportService
{
    /**
     * Una fila por liquidación, de la baja más reciente a la más antigua.
     *
     * @param  array{from?: string|null, to?: string|null, status?: string|null, company_id?: int|null, branch_id?: int|null, termination_type?: string|null, search?: string|null}  $filters
     * @return list<array<string, mixed>>
     */
    public static function rows(array $filters = []): array
    {
        $today = Carbon::today();

        return static::query($filters)->get()->map(function (Liquidacion $l) use ($today): array {
            $employee = $l->employee;

            return [
                'id' => (int) $l->id,
                'employee' => trim(($employee?->first_name ?? 'Empleado eliminado').' '.($employee?->last_name ?? '')),
                'ci' => (string) ($employee?->ci ?? ''),
                'company' => $employee?->branch?->company?->name ?? 'Sin empresa',
                'branch' => $employee?->branch?->name ?? 'Sin sucursal',
                'termination_date' => $l->termination_date?->format('d/m/Y'),
                'termination_type' => (string) $l->termination_type,
                'type_label' => Liquidacion::getTerminationTypeLabel((string) $l->termination_type),
                'status' => (string) $l->status,
                'status_label' => Liquidacion::getStatusLabel((string) $l->status),
                'haberes' => (float) $l->total_haberes,
                'deductions' => (float) $l->total_deductions,
                'net' => (float) $l->net_amount,
                'days_waiting' => $l->status === 'calculated' ? LiquidacionUnclosedService::daysWaiting($l, $today) : null,
                'closed_at' => $l->closed_at?->format('d/m/Y'),
            ];
        })->all();
    }

    /**
     * Resumen por tipo de baja: cantidad y totales, de mayor a menor neto.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{type: string, label: string, count: int, haberes: float, deductions: float, net: float}>
     */
    public static function summaryByType(array $filters = []): array
    {
        return collect(static::rows($filters))
            ->groupBy('termination_type')
            ->map(fn ($group, $type): array => [
                'type' => (string) $type,
                'label' => Liquidacion::getTerminationTypeLabel((string) $type),
                'count' => $group->count(),
                'haberes' => (float) $group->sum('haberes'),
                'deductions' => (float) $group->sum('deductions'),
                'net' => (float) $group->sum('net'),
            ])
            ->sortByDesc('net')
            ->values()
            ->all();
    }

    /**
     * Totales generales de las filas filtradas.
     *
     * @param  array<string, mixed>  $filters
     * @return array{count: int, haberes: float, deductions: float, net: float}
     */
    public static function totals(array $filters = []): array
    {
        $rows = collect(static::rows($filters));

        return [
            'count' => $rows->count(),
            'haberes' => (float) $rows->sum('haberes'),
            'deductions' => (float) $rows->sum('deductions'),
            'net' => (float) $rows->sum('net'),
        ];
    }

    /**
     * Un concepto por fila (haberes y descuentos) de las liquidaciones filtradas, para la hoja de detalle del Excel.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{liquidacion_id: int, employee: string, type: string, description: string, amount: float}>
     */
    public static function items(array $filters = []): array
    {
        $liquidaciones = static::query($filters)->with('items')->get();

        return $liquidaciones->flatMap(fn (Liquidacion $l) => $l->items->map(fn (LiquidacionItem $i): array => [
            'liquidacion_id' => (int) $l->id,
            'employee' => trim(($l->employee?->first_name ?? '').' '.($l->employee?->last_name ?? '')),
            'type' => $i->type === 'deduction' ? 'Descuento' : 'Haber',
            'description' => (string) $i->description,
            'amount' => (float) $i->amount,
        ]))->all();
    }

    /**
     * Consulta base con los filtros aplicados.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Liquidacion>
     */
    protected static function query(array $filters): Builder
    {
        return Liquidacion::query()
            ->with('employee.branch.company')
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->where('termination_date', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->where('termination_date', '<=', $to))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($filters['termination_type'] ?? null, fn (Builder $q, $type) => $q->where('termination_type', $type))
            ->when($filters['branch_id'] ?? null, fn (Builder $q, $branch) => $q->whereHas('employee', fn (Builder $e) => $e->where('branch_id', $branch)))
            ->when($filters['company_id'] ?? null, fn (Builder $q, $company) => $q->whereHas('employee.branch', fn (Builder $b) => $b->where('company_id', $company)))
            ->when($filters['search'] ?? null, function (Builder $q, $search): void {
                $q->whereHas('employee', function (Builder $e) use ($search): void {
                    $e->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('ci', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('termination_date')
            ->orderByDesc('id');
    }
}
