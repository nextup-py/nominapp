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
 * Asigna o quita una deducción o percepción a todos los empleados activos de una empresa o sucursal.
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

    /** Empleados activos del alcance elegido (sucursal, o empresa, o todos). */
    private function employees(?int $companyId, ?int $branchId): Builder
    {
        return Employee::query()
            ->where('status', 'active')
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when(! $branchId && $companyId, fn (Builder $q) => $q->whereHas('branch', fn ($b) => $b->where('company_id', $companyId)));
    }

    /**
     * Cuántos empleados recibirían la asignación, cuántos ya la tienen (vigente o futura) y cuántos tienen un recibo
     * ya generado en el período de hoy (la asignación les rige desde la próxima nómina).
     *
     * @return array{total: int, eligible: int, already: int, with_payroll: int}
     */
    public function assignPreview(Deduction|Perception $catalog, ?int $companyId, ?int $branchId): array
    {
        [, $foreignKey, $table] = $this->target($catalog);
        $ids = $this->employees($companyId, $branchId)->pluck('id');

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
    public function assign(Deduction|Perception $catalog, ?int $companyId, ?int $branchId, string $source): array
    {
        [$model, $foreignKey, $table] = $this->target($catalog);
        $ids = $this->employees($companyId, $branchId)->pluck('id');
        $today = Carbon::today()->toDateString();
        $result = ['assigned' => 0, 'reactivated' => 0, 'already' => 0];

        $liveIds = DB::table($table)
            ->where($foreignKey, $catalog->id)
            ->whereIn('employee_id', $ids)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today))
            ->pluck('employee_id')
            ->all();

        DB::transaction(function () use ($model, $foreignKey, $catalog, $ids, $today, $source, $liveIds, &$result): void {
            foreach ($ids as $employeeId) {
                if (in_array($employeeId, $liveIds, true)) {
                    $result['already']++;

                    continue;
                }

                $sameDay = $model::query()
                    ->where('employee_id', $employeeId)
                    ->where($foreignKey, $catalog->id)
                    ->whereDate('start_date', $today)
                    ->first();

                if ($sameDay) {
                    $sameDay->update(['end_date' => null, 'notes' => $source]);
                    $result['reactivated']++;

                    continue;
                }

                $model::create([
                    'employee_id' => $employeeId,
                    $foreignKey => $catalog->id,
                    'start_date' => $today,
                    'end_date' => null,
                    'custom_amount' => null,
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
    public function removePreview(Deduction|Perception $catalog, ?int $companyId, ?int $branchId): array
    {
        [$model, $foreignKey] = $this->target($catalog);
        $scope = $this->removalScope($model, $foreignKey, $catalog, $companyId, $branchId);
        $today = Carbon::today()->toDateString();

        return [
            'current' => (clone $scope)->whereDate('start_date', '<=', $today)->count(),
            'scheduled' => (clone $scope)->whereDate('start_date', '>', $today)->count(),
        ];
    }

    /**
     * Cierra con fecha de fin hoy las asignaciones vigentes del alcance elegido. Devuelve cuántas cerró.
     */
    public function remove(Deduction|Perception $catalog, ?int $companyId, ?int $branchId, string $source): int
    {
        [$model, $foreignKey] = $this->target($catalog);
        $today = Carbon::today()->toDateString();
        $removed = 0;

        $this->removalScope($model, $foreignKey, $catalog, $companyId, $branchId)
            ->whereDate('start_date', '<=', $today)
            ->get()
            ->each(function ($assignment) use ($today, $source, &$removed): void {
                $assignment->update(['end_date' => $today, 'notes' => $source]);
                $removed++;
            });

        return $removed;
    }

    /** Asignaciones del concepto sin fin o con fin posterior a hoy, de los empleados del alcance (activos o no). */
    private function removalScope(string $model, string $foreignKey, Deduction|Perception $catalog, ?int $companyId, ?int $branchId): Builder
    {
        return $model::query()
            ->where($foreignKey, $catalog->id)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>', Carbon::today()->toDateString()))
            ->when($branchId, fn (Builder $q) => $q->whereHas('employee', fn ($e) => $e->where('branch_id', $branchId)))
            ->when(! $branchId && $companyId, fn (Builder $q) => $q->whereHas('employee.branch', fn ($b) => $b->where('company_id', $companyId)));
    }
}
