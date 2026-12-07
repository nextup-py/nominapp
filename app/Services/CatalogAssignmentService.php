<?php

namespace App\Services;

use App\Models\Deduction;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\EmployeePerception;
use App\Models\Payroll;
use App\Models\Perception;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Asigna o quita una deducción o percepción a empleados activos: a todos los de un alcance (empresa, sucursal, cargo,
 * departamento y tipo de contrato) o a una selección puntual de empleados.
 *
 * Trabaja por modelo (no escribe directo en la tabla) para que cada asignación quede en el historial de cambios, y
 * ofrece una vista previa con los conteos antes de confirmar. Nunca toca recibos ya generados: una asignación nueva
 * rige desde hoy y una remoción cierra la vigencia hoy.
 */
class CatalogAssignmentService
{
    /** Clase del modelo de asignación y columna que apunta al concepto. */
    private function target(Deduction|Perception $catalog): array
    {
        return $catalog instanceof Deduction
            ? [EmployeeDeduction::class, 'deduction_id', 'employee_deductions']
            : [EmployeePerception::class, 'perception_id', 'employee_perceptions'];
    }

    /**
     * Empleados activos del alcance elegido. El alcance admite `company_id`, `branch_id`, `position_ids`,
     * `department_ids` y `contract_types`; cargo, departamento y tipo se leen del contrato vigente.
     *
     * @param  array<string, mixed>  $scope
     */
    private function employees(array $scope): Builder
    {
        return Employee::query()
            ->where('status', 'active')
            ->tap(fn (Builder $q) => $this->applyScope($q, $scope));
    }

    /**
     * Aplica el alcance a una consulta de empleados.
     *
     * @param  array<string, mixed>  $scope
     */
    private function applyScope(Builder $query, array $scope): Builder
    {
        $branchId = $scope['branch_id'] ?? null;
        $companyId = $scope['company_id'] ?? null;
        $positions = array_filter((array) ($scope['position_ids'] ?? []));
        $departments = array_filter((array) ($scope['department_ids'] ?? []));
        $types = array_filter((array) ($scope['contract_types'] ?? []));

        return $query
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when(! $branchId && $companyId, fn (Builder $q) => $q->whereHas('branch', fn ($b) => $b->where('company_id', $companyId)))
            ->when($positions !== [] || $departments !== [] || $types !== [], fn (Builder $q) => $q->whereHas('activeContract', fn ($c) => $c
                ->when($positions !== [], fn ($x) => $x->whereIn('position_id', $positions))
                ->when($departments !== [], fn ($x) => $x->whereIn('department_id', $departments))
                ->when($types !== [], fn ($x) => $x->whereIn('type', $types))));
    }

    /**
     * Activos sin la deducción vigente o programada (para las obligatorias, que no se asignan solas a los ya existentes).
     */
    public function missingEmployeesCount(Deduction $deduction): int
    {
        return $this->missingQuery($deduction)->count();
    }

    /** Empleados activos que no tienen la deducción vigente o programada. */
    private function missingQuery(Deduction $deduction): Builder
    {
        return Employee::query()
            ->where('status', 'active')
            ->whereDoesntHave('employeeDeductions', fn ($q) => $q
                ->where('deduction_id', $deduction->id)
                ->where(fn ($d) => $d->whereNull('end_date')->orWhere('end_date', '>=', Carbon::today()->toDateString())));
    }

    /**
     * Aplica la deducción obligatoria a los activos que no la tienen.
     *
     * @return array{assigned: int, reactivated: int, already: int}
     */
    public function applyMissing(Deduction $deduction, string $source): array
    {
        return $this->assignToEmployees($deduction, $this->missingQuery($deduction)->pluck('id')->all(), $source);
    }

    /**
     * Cuántos empleados recibirían la asignación, cuántos ya la tienen (vigente o futura) y cuántos tienen un recibo
     * ya generado en el período de hoy (la asignación les rige desde la próxima nómina).
     *
     * @return array{total: int, eligible: int, already: int, with_payroll: int}
     */
    public function assignPreview(Deduction|Perception $catalog, array $scope): array
    {
        [, $foreignKey, $table] = $this->target($catalog);
        $ids = $this->employees($scope)->pluck('id');

        $already = DB::table($table)
            ->where($foreignKey, $catalog->id)
            ->whereIn('employee_id', $ids)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', Carbon::today()->toDateString()))
            ->distinct()
            ->pluck('employee_id');

        $eligible = $ids->diff($already);

        return [
            'total' => $ids->count(),
            'eligible' => $eligible->count(),
            'already' => $already->count(),
            'with_payroll' => $this->withPayrollToday($eligible->all()),
        ];
    }

    /** Cuántos de esos empleados tienen un recibo no borrador cuyo período incluye hoy. */
    private function withPayrollToday(array $employeeIds): int
    {
        if ($employeeIds === []) {
            return 0;
        }

        return Payroll::query()
            ->whereIn('employee_id', $employeeIds)
            ->where('status', '!=', 'draft')
            ->whereHas('period', fn ($q) => $q->whereDate('start_date', '<=', Carbon::today())->whereDate('end_date', '>=', Carbon::today()))
            ->distinct()
            ->count('employee_id');
    }

    /**
     * Asigna el concepto desde hoy a quienes no lo tienen. Si el empleado ya tiene una asignación que empieza hoy
     * (y fue cerrada), la reabre por la restricción de fecha de inicio única.
     *
     * @return array{assigned: int, reactivated: int, already: int}
     */
    public function assign(Deduction|Perception $catalog, array $scope, string $source): array
    {
        return $this->assignToEmployees($catalog, $this->employees($scope)->pluck('id')->all(), $source);
    }

    /**
     * Asigna el concepto a empleados puntuales (los inactivos se omiten). Si el empleado ya lo tiene vigente o
     * programado, se omite; si ya tiene una asignación cerrada que empieza en la misma fecha, la reabre por la
     * restricción de fecha de inicio única.
     *
     * @param  array<int, int|string>  $employeeIds
     * @return array{assigned: int, reactivated: int, already: int}
     */
    public function assignToEmployees(Deduction|Perception $catalog, array $employeeIds, string $source, ?string $startDate = null, ?string $endDate = null, mixed $customAmount = null): array
    {
        [$model, $foreignKey, $table] = $this->target($catalog);
        $ids = Employee::query()->where('status', 'active')->whereIn('id', $employeeIds)->pluck('id');
        $today = Carbon::today()->toDateString();
        $start = $startDate ?? $today;
        $result = ['assigned' => 0, 'reactivated' => 0, 'already' => 0];

        $liveIds = DB::table($table)
            ->where($foreignKey, $catalog->id)
            ->whereIn('employee_id', $ids)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today))
            ->pluck('employee_id')
            ->all();

        DB::transaction(function () use ($model, $foreignKey, $catalog, $ids, $start, $endDate, $customAmount, $source, $liveIds, &$result): void {
            foreach ($ids as $employeeId) {
                if (in_array($employeeId, $liveIds, true)) {
                    $result['already']++;

                    continue;
                }

                $sameDay = $model::query()
                    ->where('employee_id', $employeeId)
                    ->where($foreignKey, $catalog->id)
                    ->whereDate('start_date', $start)
                    ->first();

                if ($sameDay) {
                    $sameDay->update(['end_date' => $endDate, 'custom_amount' => $customAmount, 'notes' => $source]);
                    $result['reactivated']++;

                    continue;
                }

                $model::create([
                    'employee_id' => $employeeId,
                    $foreignKey => $catalog->id,
                    'start_date' => $start,
                    'end_date' => $endDate,
                    'custom_amount' => $customAmount,
                    'notes' => $source,
                ]);
                $result['assigned']++;
            }
        });

        return $result;
    }

    /**
     * Asignaciones que siguen rigiendo hoy (iniciadas y sin fin o con fin posterior a hoy) y cuántas empiezan más adelante
     * (no se tocan: se gestionan desde la ficha del empleado).
     *
     * @return array{current: int, scheduled: int}
     */
    public function removePreview(Deduction|Perception $catalog, array $scope): array
    {
        [$model, $foreignKey] = $this->target($catalog);
        $query = $this->removalScope($model, $foreignKey, $catalog, $scope);
        $today = Carbon::today()->toDateString();

        return [
            'current' => (clone $query)->whereDate('start_date', '<=', $today)->count(),
            'scheduled' => (clone $query)->whereDate('start_date', '>', $today)->count(),
        ];
    }

    /**
     * Cierra con fecha de fin hoy las asignaciones vigentes del alcance elegido. Devuelve cuántas cerró.
     */
    public function remove(Deduction|Perception $catalog, array $scope, string $source): int
    {
        [$model, $foreignKey] = $this->target($catalog);
        $today = Carbon::today()->toDateString();
        $removed = 0;

        $this->removalScope($model, $foreignKey, $catalog, $scope)
            ->whereDate('start_date', '<=', $today)
            ->get()
            ->each(function ($assignment) use ($today, $source, &$removed): void {
                $assignment->update(['end_date' => $today, 'notes' => $source]);
                $removed++;
            });

        return $removed;
    }

    /** Asignaciones del concepto sin fin o con fin posterior a hoy, de los empleados del alcance (activos o no). */
    private function removalScope(string $model, string $foreignKey, Deduction|Perception $catalog, array $scope): Builder
    {
        return $model::query()
            ->where($foreignKey, $catalog->id)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>', Carbon::today()->toDateString()))
            ->whereHas('employee', fn ($e) => $this->applyScope($e, $scope));
    }
}
