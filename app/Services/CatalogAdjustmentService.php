<?php

namespace App\Services;

use App\Models\Deduction;
use App\Models\EmployeeDeduction;
use App\Models\EmployeePerception;
use App\Models\Payroll;
use App\Models\Perception;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Ajuste masivo del monto de las asignaciones de una percepción o deducción, con vigencia desde una fecha.
 *
 * La asignación vigente se cierra el día anterior y se abre una nueva con el monto resultante (queda el historial);
 * si empieza justo en la fecha elegida solo se le cambia el monto. Se omiten, y la vista previa los cuenta aparte,
 * los empleados con recibo generado desde esa fecha, las deducciones con saldo, las asignaciones calculadas por
 * porcentaje sin monto propio (se cambian desde el catálogo) y las que no cambian de monto. Los alcances son los de
 * {@see CatalogAssignmentService}: filtros por empresa, sucursal, cargo, departamento y contrato, o una selección de
 * empleados (`employee_ids`).
 */
class CatalogAdjustmentService
{
    public const MODE_PERCENT = 'percent';

    public const MODE_ADD = 'add';

    public const MODE_SET = 'set';

    public function __construct(private readonly CatalogAssignmentService $assignments) {}

    /** @return array<string, string> */
    public static function modeOptions(): array
    {
        return [
            self::MODE_PERCENT => 'Aumentar o bajar un porcentaje',
            self::MODE_ADD => 'Sumar o restar un monto',
            self::MODE_SET => 'Monto nuevo fijo',
        ];
    }

    /**
     * Vista previa: cuántas asignaciones cambian y por qué se omiten las demás.
     *
     * @param  array<string, mixed>  $selection  alcance (`company_id`, `branch_id`, ...) o `employee_ids`
     * @return array{change: int, no_change: int, with_payroll: int, with_balance: int, percent_based: int, conflict: int, rows: list<array{employee: string, from: float, to: float}>}
     */
    public function preview(Deduction|Perception $catalog, array $selection, string $mode, float $value, string $from): array
    {
        return $this->plan($catalog, $selection, $mode, $value, $from)['summary'];
    }

    /**
     * Aplica el ajuste. Devuelve los mismos conteos de la vista previa con `applied` = asignaciones cambiadas.
     *
     * @param  array<string, mixed>  $selection
     * @return array{applied: int, no_change: int, with_payroll: int, with_balance: int, percent_based: int, conflict: int}
     */
    public function apply(Deduction|Perception $catalog, array $selection, string $mode, float $value, string $from, string $source): array
    {
        $plan = $this->plan($catalog, $selection, $mode, $value, $from);
        $date = Carbon::parse($from);

        DB::transaction(function () use ($plan, $date, $source): void {
            foreach ($plan['changes'] as $change) {
                $assignment = $change['assignment'];
                $isDeduction = $assignment instanceof EmployeeDeduction;

                if ($assignment->start_date->isSameDay($date)) {
                    $assignment->update(['custom_amount' => $change['to'], 'notes' => $source]);

                    continue;
                }

                $assignment->update(['end_date' => $date->copy()->subDay()->toDateString()]);

                $assignment::query()->create([
                    'employee_id' => $assignment->employee_id,
                    ($isDeduction ? 'deduction_id' : 'perception_id') => $isDeduction ? $assignment->deduction_id : $assignment->perception_id,
                    'start_date' => $date->toDateString(),
                    'end_date' => $change['original_end'],
                    'custom_amount' => $change['to'],
                    'notes' => $source,
                ]);
            }
        });

        $summary = $plan['summary'];

        return [
            'applied' => $summary['change'],
            'no_change' => $summary['no_change'],
            'with_payroll' => $summary['with_payroll'],
            'with_balance' => $summary['with_balance'],
            'percent_based' => $summary['percent_based'],
            'conflict' => $summary['conflict'],
        ];
    }

    /**
     * Arma qué asignaciones cambian y cuáles se omiten, sin escribir nada.
     *
     * @param  array<string, mixed>  $selection
     * @return array{summary: array<string, mixed>, changes: list<array{assignment: EmployeeDeduction|EmployeePerception, to: int, original_end: mixed}>}
     */
    private function plan(Deduction|Perception $catalog, array $selection, string $mode, float $value, string $from): array
    {
        $isDeduction = $catalog instanceof Deduction;
        $date = Carbon::parse($from)->startOfDay();
        $assignments = $this->targets($catalog, $selection, $date)->with('employee')->get();
        $withPayroll = $this->employeesWithPayrollFrom($assignments->pluck('employee_id')->unique()->all(), $date);

        $summary = ['change' => 0, 'no_change' => 0, 'with_payroll' => 0, 'with_balance' => 0, 'percent_based' => 0, 'conflict' => 0, 'rows' => []];
        $changes = [];

        foreach ($assignments as $assignment) {
            if (in_array($assignment->employee_id, $withPayroll, true)) {
                $summary['with_payroll']++;

                continue;
            }

            if ($isDeduction && $assignment->tracksBalance()) {
                $summary['with_balance']++;

                continue;
            }

            $hasOwnAmount = $assignment->custom_amount !== null;

            if ($mode !== self::MODE_SET && ! $hasOwnAmount && $catalog->isPercentage()) {
                $summary['percent_based']++;

                continue;
            }

            $current = $hasOwnAmount ? (float) $assignment->custom_amount : (float) ($catalog->amount ?? 0);
            $new = match ($mode) {
                self::MODE_PERCENT => $current * (1 + $value / 100),
                self::MODE_ADD => $current + $value,
                default => $value,
            };
            $new = max(0, (int) round($new));

            if ((float) $new === $current && $hasOwnAmount) {
                $summary['no_change']++;

                continue;
            }

            if (! $assignment->start_date->isSameDay($date) && $this->startsOn($assignment, $date)) {
                $summary['conflict']++;

                continue;
            }

            $summary['change']++;

            if (count($summary['rows']) < 10) {
                $summary['rows'][] = [
                    'employee' => trim($assignment->employee->first_name.' '.$assignment->employee->last_name),
                    'from' => $current,
                    'to' => (float) $new,
                ];
            }

            $changes[] = ['assignment' => $assignment, 'to' => $new, 'original_end' => $assignment->end_date?->toDateString()];
        }

        return ['summary' => $summary, 'changes' => $changes];
    }

    /** Asignaciones del concepto vigentes en la fecha, de empleados activos del alcance o de la selección. */
    private function targets(Deduction|Perception $catalog, array $selection, Carbon $date): Builder
    {
        $isDeduction = $catalog instanceof Deduction;
        $model = $isDeduction ? EmployeeDeduction::class : EmployeePerception::class;
        $foreignKey = $isDeduction ? 'deduction_id' : 'perception_id';
        $ids = array_filter((array) ($selection['employee_ids'] ?? []));

        return $model::query()
            ->where($foreignKey, $catalog->id)
            ->whereDate('start_date', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $date->toDateString()))
            ->whereHas('employee', function ($employee) use ($selection, $ids): void {
                $employee->where('status', 'active');

                if ($ids !== []) {
                    $employee->whereIn('id', $ids);
                } else {
                    $this->assignments->applyScope($employee, $selection);
                }
            });
    }

    /** ¿El empleado ya tiene otra asignación del mismo concepto que empieza justo en la fecha? (restricción de fecha de inicio única) */
    private function startsOn(EmployeeDeduction|EmployeePerception $assignment, Carbon $date): bool
    {
        $isDeduction = $assignment instanceof EmployeeDeduction;
        $foreignKey = $isDeduction ? 'deduction_id' : 'perception_id';

        return $assignment::query()
            ->where('employee_id', $assignment->employee_id)
            ->where($foreignKey, $assignment->{$foreignKey})
            ->whereDate('start_date', $date->toDateString())
            ->where('id', '!=', $assignment->id)
            ->exists();
    }

    /**
     * Empleados con un recibo no borrador cuyo período termina en la fecha o después: el ajuste no los alcanza.
     *
     * @param  list<int>  $employeeIds
     * @return list<int>
     */
    private function employeesWithPayrollFrom(array $employeeIds, Carbon $date): array
    {
        if ($employeeIds === []) {
            return [];
        }

        return Payroll::query()
            ->whereIn('employee_id', $employeeIds)
            ->where('status', '!=', 'draft')
            ->whereHas('period', fn ($q) => $q->whereDate('end_date', '>=', $date->toDateString()))
            ->distinct()
            ->pluck('employee_id')
            ->all();
    }
}
