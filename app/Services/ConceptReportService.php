<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\EmployeePerception;
use App\Models\PayrollItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reporte de percepciones y deducciones: lo que se estima con las asignaciones vigentes del rango contra lo que
 * realmente quedó en los recibos de los períodos de nómina que lo tocan. Solo consulta: no cambia ningún dato.
 *
 * Una asignación entra si su vigencia solapa el rango. El monto estimado es mensual (salario de contrato; un jornal con
 * porcentaje no se estima) y los puntuales (inicio = fin) se cuentan una vez. El pagado agrupa por nombre de concepto.
 */
class ConceptReportService
{
    public const KIND_PERCEPTION = 'perception';

    public const KIND_DEDUCTION = 'deduction';

    /**
     * Filas del reporte «por concepto».
     *
     * @param  array{from: string, until: string, company_id?: ?int, branch_id?: ?int, department_id?: ?int, position_id?: ?int, kind?: ?string, deduction_type?: ?string}  $filters
     * @return list<array{kind: string, name: string, estimated_employees: int, estimated: float, paid_employees: int, paid: float, difference: float}>
     */
    public static function byConcept(array $filters): array
    {
        $acc = [];

        foreach (self::estimatedRows($filters) as $row) {
            $key = $row['kind'].'|'.$row['name'];
            $acc[$key] ??= self::blank($row['kind'], $row['name']);
            $acc[$key]['estimated_employees']++;
            $acc[$key]['estimated'] += $row['amount'];
        }

        foreach (self::paidRows($filters) as $row) {
            $key = $row['kind'].'|'.$row['name'];
            $acc[$key] ??= self::blank($row['kind'], $row['name']);
            $acc[$key]['paid_employees']++;
            $acc[$key]['paid'] += $row['amount'];
        }

        $rows = array_map(function (array $r) {
            $r['difference'] = round($r['paid'] - $r['estimated'], 2);

            return $r;
        }, array_values($acc));

        usort($rows, fn ($a, $b) => [$a['kind'], $a['name']] <=> [$b['kind'], $b['name']]);

        return $rows;
    }

    /**
     * Filas del reporte «por empleado»: totales y conceptos de cada uno.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{employee_id: int, ci: string, name: string, branch: string, perceptions_estimated: float, perceptions_paid: float, deductions_estimated: float, deductions_paid: float, concepts: list<string>}>
     */
    public static function byEmployee(array $filters): array
    {
        $acc = [];

        $touch = function (array $row) use (&$acc) {
            $acc[$row['employee_id']] ??= [
                'employee_id' => $row['employee_id'], 'ci' => $row['ci'], 'name' => $row['employee'], 'branch' => $row['branch'],
                'perceptions_estimated' => 0.0, 'perceptions_paid' => 0.0, 'deductions_estimated' => 0.0, 'deductions_paid' => 0.0, 'concepts' => [],
            ];
        };

        foreach (self::estimatedRows($filters) as $row) {
            $touch($row);
            $acc[$row['employee_id']][$row['kind'].'s_estimated'] += $row['amount'];
            $acc[$row['employee_id']]['concepts'][$row['name']] = true;
        }

        foreach (self::paidRows($filters) as $row) {
            $touch($row);
            $acc[$row['employee_id']][$row['kind'].'s_paid'] += $row['amount'];
            $acc[$row['employee_id']]['concepts'][$row['name']] = true;
        }

        $rows = array_map(function (array $r) {
            $r['concepts'] = array_keys($r['concepts']);
            sort($r['concepts']);

            return $r;
        }, array_values($acc));

        usort($rows, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * Matriz empleado × concepto con lo pagado (si no hay recibos, la estimación).
     *
     * @param  array<string, mixed>  $filters
     * @return array{concepts: list<string>, rows: list<array{ci: string, name: string, cells: array<string, float>}>}
     */
    public static function matrix(array $filters): array
    {
        $cells = [];
        $people = [];
        $concepts = [];

        foreach (self::estimatedRows($filters) as $row) {
            $label = ($row['kind'] === self::KIND_DEDUCTION ? '(-) ' : '(+) ').$row['name'];
            $people[$row['employee_id']] = [$row['ci'], $row['employee']];
            $concepts[$label] = true;
            $cells[$row['employee_id']][$label]['estimated'] = ($cells[$row['employee_id']][$label]['estimated'] ?? 0) + $row['amount'];
        }

        foreach (self::paidRows($filters) as $row) {
            $label = ($row['kind'] === self::KIND_DEDUCTION ? '(-) ' : '(+) ').$row['name'];
            $people[$row['employee_id']] = [$row['ci'], $row['employee']];
            $concepts[$label] = true;
            $cells[$row['employee_id']][$label]['paid'] = ($cells[$row['employee_id']][$label]['paid'] ?? 0) + $row['amount'];
        }

        $labels = array_keys($concepts);
        sort($labels);

        $rows = [];
        foreach ($people as $id => [$ci, $name]) {
            $values = [];
            foreach ($cells[$id] ?? [] as $label => $v) {
                $values[$label] = (float) ($v['paid'] ?? $v['estimated']);
            }
            $rows[] = ['ci' => $ci, 'name' => $name, 'cells' => $values];
        }

        usort($rows, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return ['concepts' => $labels, 'rows' => $rows];
    }

    /**
     * Estimación con las asignaciones cuya vigencia solapa el rango.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{employee_id: int, ci: string, employee: string, branch: string, kind: string, name: string, amount: float}>
     */
    private static function estimatedRows(array $filters): array
    {
        $from = Carbon::parse($filters['from'])->toDateString();
        $until = Carbon::parse($filters['until'])->toDateString();
        $kind = $filters['kind'] ?? null;
        $rows = [];

        $employees = self::employees($filters)->with(['branch', 'activeContract'])->get()->keyBy('id');
        $ids = $employees->keys()->all();

        $push = function ($assignment, string $kindName, $catalog) use (&$rows, $employees) {
            $employee = $employees[$assignment->employee_id] ?? null;
            if (! $employee || ! $catalog) {
                return;
            }
            $contract = $employee->activeContract;
            $custom = $assignment->custom_amount;
            $salary = $contract && $contract->salary_type === 'mensual' ? (float) $contract->salary : null;

            if ($custom === null && $catalog->isPercentage() && $salary === null) {
                $amount = 0.0;
            } else {
                $amount = (float) $catalog->calculateAmount($salary ?? 0, $custom);
            }

            $rows[] = [
                'employee_id' => $employee->id, 'ci' => (string) $employee->ci, 'employee' => $employee->full_name,
                'branch' => (string) $employee->branch?->name, 'kind' => $kindName, 'name' => $catalog->name, 'amount' => $amount,
            ];
        };

        if ($kind !== self::KIND_DEDUCTION) {
            if (! ($filters['deduction_type'] ?? null)) {
                EmployeePerception::query()->with('perception')->whereIn('employee_id', $ids)
                    ->where('start_date', '<=', $until)
                    ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $from))
                    ->get()->each(fn ($a) => $push($a, self::KIND_PERCEPTION, $a->perception));
            }
        }

        if ($kind !== self::KIND_PERCEPTION) {
            EmployeeDeduction::query()->with('deduction')->whereIn('employee_id', $ids)
                ->where('start_date', '<=', $until)
                ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $from))
                ->when($filters['deduction_type'] ?? null, fn ($q, $t) => $q->whereHas('deduction', fn ($d) => $d->where('type', $t)))
                ->get()->each(fn ($a) => $push($a, self::KIND_DEDUCTION, $a->deduction));
        }

        return $rows;
    }

    /**
     * Lo realmente cargado en los recibos de los períodos que solapan el rango.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{employee_id: int, ci: string, employee: string, branch: string, kind: string, name: string, amount: float}>
     */
    private static function paidRows(array $filters): array
    {
        $from = Carbon::parse($filters['from'])->toDateString();
        $until = Carbon::parse($filters['until'])->toDateString();
        $kind = $filters['kind'] ?? null;
        $employees = self::employees($filters)->with('branch')->get()->keyBy('id');

        return PayrollItem::query()
            ->join('payrolls', 'payrolls.id', '=', 'payroll_items.payroll_id')
            ->join('payroll_periods', 'payroll_periods.id', '=', 'payrolls.payroll_period_id')
            ->whereIn('payrolls.employee_id', $employees->keys()->all())
            ->where('payroll_periods.start_date', '<=', $until)
            ->where('payroll_periods.end_date', '>=', $from)
            ->when($kind, fn ($q, $k) => $q->where('payroll_items.type', $k))
            ->when($filters['deduction_type'] ?? null, fn ($q, $t) => $q->where('payroll_items.type', self::KIND_DEDUCTION)->where('payroll_items.deduction_type', $t))
            ->get(['payrolls.employee_id', 'payroll_items.type', 'payroll_items.description', 'payroll_items.amount'])
            ->map(function ($item) use ($employees) {
                $employee = $employees[$item->employee_id];

                return [
                    'employee_id' => $employee->id, 'ci' => (string) $employee->ci, 'employee' => $employee->full_name,
                    'branch' => (string) $employee->branch?->name, 'kind' => $item->type, 'name' => (string) $item->description, 'amount' => (float) $item->amount,
                ];
            })->all();
    }

    /**
     * Empleados del alcance (empresa, sucursal, cargo y departamento del contrato vigente).
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Employee>
     */
    private static function employees(array $filters): Builder
    {
        return Employee::query()
            ->when($filters['company_id'] ?? null, fn ($q, $v) => $q->whereHas('branch', fn ($b) => $b->where('company_id', $v)))
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('branch_id', $v))
            ->when($filters['department_id'] ?? null, fn ($q, $v) => $q->whereHas('activeContract', fn ($c) => $c->where('department_id', $v)))
            ->when($filters['position_id'] ?? null, fn ($q, $v) => $q->whereHas('activeContract', fn ($c) => $c->where('position_id', $v)));
    }

    /** @return array<string, mixed> */
    private static function blank(string $kind, string $name): array
    {
        return ['kind' => $kind, 'name' => $name, 'estimated_employees' => 0, 'estimated' => 0.0, 'paid_employees' => 0, 'paid' => 0.0, 'difference' => 0.0];
    }

    /** Opciones del filtro de tipo. */
    public static function kindOptions(): array
    {
        return [self::KIND_PERCEPTION => 'Percepciones', self::KIND_DEDUCTION => 'Deducciones'];
    }

    /** Etiqueta del tipo. */
    public static function kindLabel(string $kind): string
    {
        return $kind === self::KIND_DEDUCTION ? 'Deducción' : 'Percepción';
    }

}
