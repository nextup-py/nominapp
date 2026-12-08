<?php

namespace App\Services;

use App\Imports\MerchandiseRowsReader;
use App\Models\AguinaldoManualEarning;
use App\Models\AguinaldoPeriod;
use App\Models\Employee;
use App\Models\Payroll;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Carga de lo devengado mes a mes para el aguinaldo (una fila por empleado: CI, nombre y doce columnas de meses).
 *
 * `preview()` valida sin guardar; `import()` vuelve a leer el archivo y guarda solo lo válido. Los meses que ya tienen
 * nómina en el sistema se omiten (el sistema manda) y una celda vacía no borra lo cargado antes.
 */
class AguinaldoEarningsImportService
{
    /**
     * Clasifica cada fila del archivo para el período.
     *
     * @return list<array{row: int, ci: string, name: string, employee_id: int|null, months: array<int, float>, skipped: list<int>, total: float, errors: list<string>}>
     */
    public function preview(string $path, AguinaldoPeriod $period): array
    {
        $sheet = Excel::toCollection(new MerchandiseRowsReader, $path)->first() ?? collect();
        $numbers = app(MerchandiseImportService::class);

        $employees = Employee::query()
            ->whereHas('branch', fn ($q) => $q->where('company_id', $period->company_id))
            ->get()
            ->keyBy(fn (Employee $e) => trim((string) $e->ci));

        $withPayroll = Payroll::query()
            ->join('payroll_periods', 'payrolls.payroll_period_id', '=', 'payroll_periods.id')
            ->whereYear('payroll_periods.start_date', $period->year)
            ->selectRaw('payrolls.employee_id, MONTH(payroll_periods.start_date) as month')
            ->distinct()
            ->get()
            ->groupBy('employee_id')
            ->map(fn ($rows) => $rows->pluck('month')->map(fn ($m) => (int) $m)->all());

        $rows = [];
        $seen = [];

        foreach ($sheet as $index => $cells) {
            $ci = trim((string) ($cells[0] ?? ''));
            $ci = preg_replace('/\.0$/', '', $ci) ?? $ci;
            $name = trim((string) ($cells[1] ?? ''));

            $amounts = [];
            for ($m = 1; $m <= 12; $m++) {
                $raw = $cells[1 + $m] ?? null;
                $amounts[$m] = ($raw === null || $raw === '') ? null : $numbers->number($raw);
            }

            if ($ci === '' && $name === '' && count(array_filter($amounts, fn ($a) => $a !== null)) === 0) {
                continue;
            }

            $errors = [];
            $employee = $employees->get($ci);

            if ($ci === '') {
                $errors[] = 'Falta la CI.';
            } elseif (! $employee) {
                $errors[] = 'No hay un empleado de la empresa con esa CI.';
            } elseif (isset($seen[$ci])) {
                $errors[] = "La CI se repite en la fila {$seen[$ci]}.";
            }

            if ($ci !== '') {
                $seen[$ci] ??= $index + 2;
            }

            $months = [];
            $skipped = [];

            foreach ($amounts as $month => $amount) {
                if ($amount === null) {
                    continue;
                }

                if ($amount < 0) {
                    $errors[] = AguinaldoEarningsService::MONTH_NAMES[$month].': el monto no puede ser negativo.';

                    continue;
                }

                if ($amount == 0) {
                    continue;
                }

                if ($employee && in_array($month, $withPayroll->get($employee->id, []), true)) {
                    $skipped[] = $month;

                    continue;
                }

                $months[$month] = (float) $amount;
            }

            if ($errors === [] && $months === [] && $skipped === []) {
                $errors[] = 'La fila no tiene ningún monto.';
            }

            $rows[] = [
                'row' => $index + 2,
                'ci' => $ci,
                'name' => $employee ? trim($employee->first_name.' '.$employee->last_name) : $name,
                'employee_id' => $employee?->id,
                'months' => $months,
                'skipped' => $skipped,
                'total' => array_sum($months),
                'errors' => $errors,
            ];
        }

        return $rows;
    }

    /**
     * Guarda los montos válidos (por empleado y mes) en una transacción.
     *
     * @return array{employees: int, months: int, skipped: int, errors: int}
     */
    public function import(string $path, AguinaldoPeriod $period, ?int $userId = null): array
    {
        $rows = $this->preview($path, $period);
        $result = ['employees' => 0, 'months' => 0, 'skipped' => 0, 'errors' => 0];

        DB::transaction(function () use ($rows, $period, $userId, &$result): void {
            foreach ($rows as $row) {
                if ($row['errors'] !== [] || ! $row['employee_id']) {
                    $result['errors']++;

                    continue;
                }

                $result['skipped'] += count($row['skipped']);

                foreach ($row['months'] as $month => $amount) {
                    AguinaldoManualEarning::updateOrCreate(
                        ['employee_id' => $row['employee_id'], 'year' => $period->year, 'month' => $month],
                        ['amount' => $amount, 'created_by_id' => $userId],
                    );
                    $result['months']++;
                }

                if ($row['months'] !== []) {
                    $result['employees']++;
                }
            }
        });

        return $result;
    }
}
