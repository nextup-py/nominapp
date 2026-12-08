<?php

namespace App\Services;

use App\Models\AguinaldoManualEarning;
use App\Models\AguinaldoPeriod;
use App\Models\Employee;
use App\Models\Payroll;
use Illuminate\Database\Eloquent\Collection;

/**
 * Qué se cobró en el año, para el aguinaldo: las nóminas del sistema y, solo en los meses que no tienen ninguna, los
 * montos cargados (Excel o a mano). El sistema manda: un mes con nómina nunca suma además lo cargado. Única definición
 * de quién tiene datos para el aguinaldo.
 */
class AguinaldoEarningsService
{
    /** Nombres de los meses para plantilla, vista previa y desglose. */
    public const MONTH_NAMES = [1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'];

    /**
     * Nóminas del empleado en el año (por inicio del período) y montos cargados de los meses sin nómina.
     *
     * @return array{payrolls: Collection<int, Payroll>, manual: Collection<int, AguinaldoManualEarning>}
     */
    public function forEmployee(Employee $employee, int $year): array
    {
        $payrolls = Payroll::with(['period', 'items'])
            ->join('payroll_periods', 'payrolls.payroll_period_id', '=', 'payroll_periods.id')
            ->where('payrolls.employee_id', $employee->id)
            ->whereYear('payroll_periods.start_date', $year)
            ->orderBy('payroll_periods.start_date')
            ->select('payrolls.*')
            ->get();

        $monthsWithPayroll = $payrolls->map(fn (Payroll $p) => (int) $p->period->start_date->format('n'))->unique()->all();

        $manual = AguinaldoManualEarning::query()
            ->where('employee_id', $employee->id)
            ->where('year', $year)
            ->where('amount', '>', 0)
            ->whereNotIn('month', $monthsWithPayroll)
            ->orderBy('month')
            ->get();

        return ['payrolls' => $payrolls, 'manual' => $manual];
    }

    /**
     * Ids de los empleados con alguna nómina o monto cargado en el año.
     *
     * @return list<int>
     */
    public function employeeIdsWithEarnings(int $year): array
    {
        $withPayroll = Payroll::query()
            ->join('payroll_periods', 'payrolls.payroll_period_id', '=', 'payroll_periods.id')
            ->whereYear('payroll_periods.start_date', $year)
            ->distinct()
            ->pluck('payrolls.employee_id');

        $withManual = AguinaldoManualEarning::query()->where('year', $year)->where('amount', '>', 0)->distinct()->pluck('employee_id');

        return $withPayroll->merge($withManual)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Empleados activos de la empresa sin ninguna nómina ni monto cargado en el año: no tendrán aguinaldo hasta completarlos.
     *
     * @return Collection<int, Employee>
     */
    public function withoutEarnings(AguinaldoPeriod $period): Collection
    {
        return Employee::query()
            ->where('status', 'active')
            ->whereHas('branch', fn ($q) => $q->where('company_id', $period->company_id))
            ->whereNotIn('id', $this->employeeIdsWithEarnings($period->year))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }
}
