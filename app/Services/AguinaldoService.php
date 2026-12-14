<?php

namespace App\Services;

use App\Models\Aguinaldo;
use App\Models\AguinaldoItem;
use App\Models\AguinaldoManualEarning;
use App\Models\AguinaldoPeriod;
use App\Models\Employee;
use App\Models\Payroll;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AguinaldoService
{
    protected AguinaldoPDFGenerator $pdfGenerator;

    protected AguinaldoEarningsService $earnings;

    public function __construct(AguinaldoPDFGenerator $pdfGenerator, ?AguinaldoEarningsService $earnings = null)
    {
        $this->pdfGenerator = $pdfGenerator;
        $this->earnings = $earnings ?? new AguinaldoEarningsService;
    }

    /**
     * Genera aguinaldos para todos los empleados del período que aún no los tienen.
     * Retorna el número de aguinaldos generados exitosamente.
     */
    public function generateForPeriod(AguinaldoPeriod $period): int
    {
        $count = 0;
        $year = $period->year;
        $companyId = $period->company_id;

        // Pre-fetch de employee_ids que ya tienen aguinaldo — evita N+1 en el check de duplicados
        $existingEmployeeIds = Aguinaldo::where('aguinaldo_period_id', $period->id)
            ->pluck('employee_id')
            ->flip(); // para O(1) lookup con isset()

        // Activos y también quienes dejaron la empresa en el año pero tienen lo devengado: su proporcional se les debe.
        $withEarnings = $this->earnings->employeeIdsWithEarnings($year);

        $employees = Employee::query()
            ->whereHas('branch', fn ($q) => $q->where('company_id', $companyId))
            ->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $withEarnings))
            ->get();

        foreach ($employees as $employee) {
            if (isset($existingEmployeeIds[$employee->id])) {
                continue;
            }

            ['payrolls' => $payrolls, 'manual' => $manual] = $this->earnings->forEmployee($employee, $year);

            if ($payrolls->isEmpty() && $manual->isEmpty()) {
                continue;
            }

            $aguinaldo = null;

            try {
                $aguinaldo = DB::transaction(function () use ($period, $employee, $payrolls, $manual, $year) {
                    $now = now();
                    ['total' => $totalEarned, 'items' => $itemsData, 'months' => $months] = $this->calculateItems($payrolls, $manual, $year);

                    $aguinaldo = Aguinaldo::create([
                        'aguinaldo_period_id' => $period->id,
                        'employee_id' => $employee->id,
                        'total_earned' => $totalEarned,
                        'months_worked' => $months,
                        'aguinaldo_amount' => round($totalEarned / 12, 0),
                        'status' => 'pending',
                        'generated_at' => $now,
                        'payment_method' => $employee->activeContract?->payment_method ?? 'cash',
                    ]);

                    AguinaldoItem::insert(
                        array_map(fn ($item) => array_merge($item, [
                            'aguinaldo_id' => $aguinaldo->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]), $itemsData)
                    );

                    return $aguinaldo;
                });

                // PDF generado FUERA de la transacción para evitar mezclar I/O con DB
                $pdfPath = $this->pdfGenerator->generate($aguinaldo->load('items'));
                $aguinaldo->update(['pdf_path' => $pdfPath]);

                $count++;
            } catch (\Throwable $e) {
                Log::error("Error al generar aguinaldo — CI {$employee->ci} {$employee->first_name} {$employee->last_name}: {$e->getMessage()}", [
                    'employee_id' => $employee->id,
                    'period_id' => $period->id,
                ]);
            }
        }

        return $count;
    }

    /**
     * Regenera el aguinaldo de un empleado: recalcula montos, reemplaza items y regenera el PDF.
     */
    public function regenerateForEmployee(Aguinaldo $aguinaldo): void
    {
        $period = $aguinaldo->period;
        $employee = $aguinaldo->employee;
        $year = $period->year;

        ['payrolls' => $payrolls, 'manual' => $manual] = $this->earnings->forEmployee($employee, $year);

        if ($payrolls->isEmpty() && $manual->isEmpty()) {
            throw new \RuntimeException("El empleado no tiene nóminas ni montos cargados en {$year}.");
        }

        DB::transaction(function () use ($aguinaldo, $payrolls, $manual, $year, $employee) {
            $now = now();
            ['total' => $totalEarned, 'items' => $itemsData, 'months' => $months] = $this->calculateItems($payrolls, $manual, $year);

            $aguinaldo->items()->delete();
            AguinaldoItem::insert(
                array_map(fn ($item) => array_merge($item, [
                    'aguinaldo_id' => $aguinaldo->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]), $itemsData)
            );

            $aguinaldo->update([
                'total_earned' => $totalEarned,
                'months_worked' => $months,
                'aguinaldo_amount' => round($totalEarned / 12, 0),
                'generated_at' => $now,
                'payment_method' => $employee->activeContract?->payment_method ?? 'cash',
            ]);
        });

        // Regenerar PDF fuera de la transacción
        try {
            $pdfPath = $this->pdfGenerator->generate($aguinaldo->load('items'));
            $aguinaldo->update(['pdf_path' => $pdfPath]);
        } catch (\Throwable $e) {
            Log::warning('PDF no regenerado tras recálculo de aguinaldo', [
                'aguinaldo_id' => $aguinaldo->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Devuelve una query lista para usar en tablas Filament de provisión mensual de aguinaldo.
     *
     * Cada fila es un Employee con columnas virtuales calculadas por GROUP BY:
     *   - months_worked : cantidad de nóminas en el rango
     *   - total_earned  : sum(base_salary + ips_perceptions) hasta el mes indicado
     *   - provision     : total_earned / 12 (redondeado a 2 decimales)
     *
     * @param  int  $upToMonth  Mes límite incluido (1-12)
     */
    public function provisionQuery(AguinaldoPeriod $period, int $upToMonth): Builder
    {
        return Employee::query()
            ->select([
                'employees.id',
                'employees.ci',
                'employees.first_name',
                'employees.last_name',
                'employees.branch_id',
                DB::raw('COUNT(payrolls.id) AS months_worked'),
                DB::raw('SUM(payrolls.base_salary + payrolls.ips_perceptions) AS total_earned'),
                DB::raw('ROUND(SUM(payrolls.base_salary + payrolls.ips_perceptions) / 12, 2) AS provision'),
            ])
            ->join('branches', 'branches.id', '=', 'employees.branch_id')
            ->join('payrolls', 'payrolls.employee_id', '=', 'employees.id')
            ->join('payroll_periods', 'payroll_periods.id', '=', 'payrolls.payroll_period_id')
            ->where('branches.company_id', $period->company_id)
            ->whereYear('payroll_periods.start_date', $period->year)
            ->whereMonth('payroll_periods.start_date', '<=', $upToMonth)
            ->where('payrolls.status', '!=', 'draft')
            ->groupBy(
                'employees.id',
                'employees.ci',
                'employees.first_name',
                'employees.last_name',
                'employees.branch_id',
            )
            ->orderBy('employees.last_name');
    }

    /**
     * Calcula los ítems mensuales y el total devengado: las nóminas del sistema más los montos cargados de los meses
     * sin nómina. `months` cuenta meses calendario distintos (con quincenales, dos nóminas del mismo mes son un mes).
     *
     * @param  Collection<int, Payroll>  $payrolls
     * @param  Collection<int, AguinaldoManualEarning>  $manual
     * @return array{total: float|int, items: array<int, array<string, mixed>>, months: int}
     */
    private function calculateItems(Collection $payrolls, Collection $manual, int $year): array
    {
        $totalEarned = 0;
        $items = [];
        $months = [];

        foreach ($payrolls as $payroll) {
            // Base legal del aguinaldo: salario + percepciones salariales (affects_ips) + horas extra.
            // Las percepciones no salariales (viáticos, subsidios) se excluyen via ips_perceptions.
            $monthTotal = $payroll->base_salary + $payroll->ips_perceptions;
            $totalEarned += $monthTotal;

            // Desglose para el PDF: separar horas extra del resto de percepciones salariales
            $extraHoursAmount = $payroll->items
                ->where('type', 'perception')
                ->where('perception_type', 'extra_hours')
                ->sum('amount');

            $perceptionsWithoutExtras = $payroll->ips_perceptions - $extraHoursAmount;
            $monthNumber = (int) $payroll->period->start_date->format('n');
            $months[$monthNumber] = true;

            $items[] = [
                'sort' => $monthNumber,
                'month' => ucfirst($payroll->period->start_date->translatedFormat('F')),
                'base_salary' => $payroll->base_salary,
                'perceptions' => $perceptionsWithoutExtras,
                'extra_hours' => $extraHoursAmount,
                'total' => $monthTotal,
            ];
        }

        foreach ($manual as $earning) {
            $totalEarned += $earning->amount;
            $months[(int) $earning->month] = true;

            $items[] = [
                'sort' => (int) $earning->month,
                'month' => AguinaldoEarningsService::MONTH_NAMES[(int) $earning->month] ?? (string) $earning->month,
                'base_salary' => $earning->amount,
                'perceptions' => 0,
                'extra_hours' => 0,
                'total' => $earning->amount,
            ];
        }

        usort($items, fn (array $a, array $b) => $a['sort'] <=> $b['sort']);
        $items = array_map(function (array $item) {
            unset($item['sort']);

            return $item;
        }, $items);

        return ['total' => $totalEarned, 'items' => $items, 'months' => count($months)];
    }
}
