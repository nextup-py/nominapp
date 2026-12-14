<?php

namespace App\Services;

use App\Models\AguinaldoManualEarning;
use App\Models\AguinaldoPeriod;
use App\Models\Employee;
use App\Models\Payroll;
use Illuminate\Database\Eloquent\Builder;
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
     * Nóminas que cuentan para el aguinaldo del año: por inicio del período y sin las que siguen en borrador, cuyo
     * neto todavía puede cambiar. Única definición del filtro: la usan el cálculo, la provisión y el aviso de quién
     * no tiene datos. Un mes con solo nóminas en borrador cuenta como mes sin nómina (toma el monto cargado, si hay).
     *
     * @return Builder<Payroll>
     */
    public static function countedPayrolls(int $year): Builder
    {
        return Payroll::query()
            ->join('payroll_periods', 'payrolls.payroll_period_id', '=', 'payroll_periods.id')
            ->whereYear('payroll_periods.start_date', $year)
            ->where('payrolls.status', '!=', 'draft');
    }

    /**
     * Nóminas del empleado en el año (por inicio del período, sin borradores) y montos cargados de los meses sin nómina.
     *
     * @return array{payrolls: Collection<int, Payroll>, manual: Collection<int, AguinaldoManualEarning>}
     */
    public function forEmployee(Employee $employee, int $year): array
    {
        $payrolls = static::countedPayrolls($year)
            ->with(['period', 'items'])
            ->where('payrolls.employee_id', $employee->id)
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
        $withPayroll = static::countedPayrolls($year)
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
