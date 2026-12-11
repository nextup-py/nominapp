<?php

namespace App\Services;

use App\Models\Warning;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Datos del reporte de amonestaciones: una fila por amonestación, el resumen por tipo y por motivo y el detalle por
 * empleado con la marca de reincidente. Es la única definición que usan la página `WarningReport` y su Excel.
 *
 * Reincidente = al menos {@see self::REPEAT_MIN} amonestaciones vigentes (no anuladas) del empleado en los
 * {@see Warning::HISTORY_MONTHS} meses que terminan en la fecha «hasta» del reporte (hoy si no hay), sin importar los demás filtros.
 */
class WarningReportService
{
    /** Cantidad mínima de amonestaciones vigentes en la ventana para considerar reincidente al empleado. */
    public const REPEAT_MIN = 2;

    /**
     * Una fila por amonestación, de la más reciente a la más antigua.
     *
     * @param  array{from?: string|null, to?: string|null, type?: string|null, reason?: string|null, company_id?: int|null, branch_id?: int|null, search?: string|null, only_repeat?: bool, only_suspension?: bool, include_cancelled?: bool}  $filters
     * @return list<array<string, mixed>>
     */
    public static function rows(array $filters = []): array
    {
        $warnings = static::query($filters)->get();
        $repeatIds = static::repeatEmployeeIds($warnings->pluck('employee_id')->unique()->all(), $filters['to'] ?? null);

        return $warnings
            ->filter(fn (Warning $w) => ! ($filters['only_repeat'] ?? false) || in_array($w->employee_id, $repeatIds, true))
            ->map(function (Warning $w) use ($repeatIds): array {
                $employee = $w->employee;

                return [
                    'id' => (int) $w->id,
                    'employee_id' => (int) $w->employee_id,
                    'employee' => trim(($employee?->first_name ?? 'Empleado eliminado').' '.($employee?->last_name ?? '')),
                    'ci' => (string) ($employee?->ci ?? ''),
                    'company' => $employee?->branch?->company?->name ?? 'Sin empresa',
                    'branch' => $employee?->branch?->name ?? 'Sin sucursal',
                    'issued_at' => $w->issued_at?->format('d/m/Y'),
                    'type' => (string) $w->type,
                    'type_label' => Warning::getTypeLabel((string) $w->type),
                    'reason' => (string) $w->reason,
                    'reason_label' => Warning::getReasonLabel((string) $w->reason),
                    'suspension_days' => (int) $w->suspension_days,
                    'cancelled' => $w->isCancelled(),
                    'status_label' => $w->isCancelled() ? 'Anulada' : 'Vigente',
                    'repeat' => in_array($w->employee_id, $repeatIds, true),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Resumen por tipo de amonestación.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{key: string, label: string, count: int, suspension_days: int}>
     */
    public static function summaryByType(array $filters = []): array
    {
        return static::summary(static::rows($filters), 'type', 'type_label');
    }

    /**
     * Resumen por motivo, de mayor a menor cantidad.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{key: string, label: string, count: int, suspension_days: int}>
     */
    public static function summaryByReason(array $filters = []): array
    {
        return static::summary(static::rows($filters), 'reason', 'reason_label');
    }

    /**
     * Una fila por empleado: cantidad por tipo, días de suspensión, última fecha, marca de reincidente y el detalle.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public static function byEmployee(array $filters = []): array
    {
        return collect(static::rows($filters))
            ->groupBy('employee_id')
            ->map(function (Collection $group): array {
                $first = $group->first();
                $active = $group->where('cancelled', false);

                return [
                    'employee_id' => $first['employee_id'],
                    'employee' => $first['employee'],
                    'ci' => $first['ci'],
                    'company' => $first['company'],
                    'branch' => $first['branch'],
                    'total' => $group->count(),
                    'verbal' => $group->where('type', 'verbal')->where('cancelled', false)->count(),
                    'written' => $group->where('type', 'written')->where('cancelled', false)->count(),
                    'severe' => $group->where('type', 'severe')->where('cancelled', false)->count(),
                    'cancelled' => $group->where('cancelled', true)->count(),
                    'suspension_days' => (int) $active->sum('suspension_days'),
                    'last_date' => $first['issued_at'],
                    'repeat' => $first['repeat'],
                    'warnings' => $group->values()->all(),
                ];
            })
            ->sortBy([['repeat', 'desc'], ['total', 'desc'], ['employee', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Totales generales de las filas filtradas (las anuladas se cuentan aparte y no suman suspensión).
     *
     * @param  array<string, mixed>  $filters
     * @return array{count: int, employees: int, repeat_employees: int, with_suspension: int, suspension_days: int, cancelled: int}
     */
    public static function totals(array $filters = []): array
    {
        $rows = collect(static::rows($filters));
        $active = $rows->where('cancelled', false);

        return [
            'count' => $active->count(),
            'employees' => $active->pluck('employee_id')->unique()->count(),
            'repeat_employees' => $active->where('repeat', true)->pluck('employee_id')->unique()->count(),
            'with_suspension' => $active->where('suspension_days', '>', 0)->count(),
            'suspension_days' => (int) $active->sum('suspension_days'),
            'cancelled' => $rows->where('cancelled', true)->count(),
        ];
    }

    /**
     * Ids de empleados reincidentes entre los dados: al menos REPEAT_MIN vigentes en los 12 meses que terminan en `$until`.
     *
     * @param  list<int>  $employeeIds
     * @return list<int>
     */
    public static function repeatEmployeeIds(array $employeeIds, ?string $until = null): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $end = $until ? Carbon::parse($until) : Carbon::today();

        return Warning::query()
            ->active()
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('issued_at', [$end->copy()->subMonths(Warning::HISTORY_MONTHS)->toDateString(), $end->toDateString()])
            ->selectRaw('employee_id, count(*) as total')
            ->groupBy('employee_id')
            ->havingRaw('count(*) >= ?', [self::REPEAT_MIN])
            ->pluck('employee_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Agrupa las filas por una clave y cuenta las vigentes y sus días de suspensión.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{key: string, label: string, count: int, suspension_days: int}>
     */
    protected static function summary(array $rows, string $key, string $label): array
    {
        return collect($rows)
            ->where('cancelled', false)
            ->groupBy($key)
            ->map(fn (Collection $group, $value): array => [
                'key' => (string) $value,
                'label' => (string) $group->first()[$label],
                'count' => $group->count(),
                'suspension_days' => (int) $group->sum('suspension_days'),
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * Consulta base con los filtros aplicados (sin anuladas salvo que se pidan).
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Warning>
     */
    protected static function query(array $filters): Builder
    {
        return Warning::query()
            ->with('employee.branch.company')
            ->when(! ($filters['include_cancelled'] ?? false), fn (Builder $q) => $q->active())
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->where('issued_at', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->where('issued_at', '<=', $to))
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('type', $type))
            ->when($filters['reason'] ?? null, fn (Builder $q, $reason) => $q->where('reason', $reason))
            ->when($filters['only_suspension'] ?? false, fn (Builder $q) => $q->where('suspension_days', '>', 0))
            ->when($filters['branch_id'] ?? null, fn (Builder $q, $branch) => $q->whereHas('employee', fn (Builder $e) => $e->where('branch_id', $branch)))
            ->when($filters['company_id'] ?? null, fn (Builder $q, $company) => $q->whereHas('employee.branch', fn (Builder $b) => $b->where('company_id', $company)))
            ->when($filters['search'] ?? null, function (Builder $q, $search): void {
                $q->whereHas('employee', function (Builder $e) use ($search): void {
                    $e->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('ci', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('issued_at')
            ->orderByDesc('id');
    }
}
