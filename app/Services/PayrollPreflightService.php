<?php

namespace App\Services;

use App\Models\Absence;
use App\Models\AttendanceDay;
use App\Models\AttendanceMarkFailure;
use App\Models\Contract;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\EmployeePerception;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\MerchandiseWithdrawalInstallment;
use App\Models\PayrollPeriod;
use App\Settings\PayrollSettings;
use Illuminate\Database\Eloquent\Builder;

/**
 * Verificación previa a generar la nómina de un período: cuenta los empleados y asignaciones que suelen
 * descubrirse a mano después (sin contrato, sin descuento de IPS, plus que no aportan al IPS, salarios bajo el
 * mínimo, pagos por débito sin cuenta y asistencia del período sin resolver). Solo informa: nunca bloquea la generación.
 */
class PayrollPreflightService
{
    /** Ausencias pendientes de una misma persona en el período desde las cuales se avisa (¿licencia sin cargar?). */
    public const LONG_ABSENCE_RUN = 5;

    /**
     * Avisos que conviene resolver antes de generar porque cambian lo que se paga o se descuenta (asistencia sin
     * resolver y pagos por débito sin cuenta). El resto solo informa. El generador guiado los separa; ninguno bloquea.
     *
     * @var list<string>
     */
    public const RESOLVE_FIRST = [
        'no_bank_account',
        'missing_check_out',
        'pending_overtime',
        'pending_tardiness',
        'pending_absences',
        'absences_with_marks',
        'long_absence_runs',
        'pending_mark_failures',
    ];

    /** Tipos de percepción cuyo aporte al IPS suele ser esperable (un plus fijo por cargo o responsabilidad). */
    private const IPS_EXPECTED_PERCEPTION_TYPES = ['salary', 'other'];

    /**
     * Avisos del período. Solo se devuelven los que tienen casos.
     *
     * @return array<int, array{key: string, label: string, count: int}>
     */
    public function check(PayrollPeriod $period): array
    {
        $checks = [
            ['key' => 'no_contract', 'label' => 'empleados activos sin contrato vigente (no entran en la nómina)', 'count' => $this->withoutContract($period)],
            ['key' => 'no_ips', 'label' => 'empleados con contrato sin descuento de IPS vigente', 'count' => $this->withoutIps($period)],
            ['key' => 'plus_without_ips', 'label' => 'percepciones salariales o de tipo Otro asignadas que no aportan al IPS', 'count' => $this->perceptionsWithoutIps($period)],
            ['key' => 'below_minimum', 'label' => 'contratos con salario por debajo del mínimo legal', 'count' => $this->belowMinimum($period)],
            ['key' => 'no_bank_account', 'label' => 'empleados con pago por débito bancario sin cuenta principal activa', 'count' => $this->withoutBankAccount($period)],
            ['key' => 'missing_check_out', 'label' => 'jornadas del período sin salida registrada (no tienen horas calculadas)', 'count' => $this->daysMissingCheckOut($period)],
            ['key' => 'pending_overtime', 'label' => 'jornadas con horas extra sin aprobar (solo las aprobadas se pagan)', 'count' => $this->daysWith($period, AttendanceDay::PENDING_OVERTIME_SQL)],
            ['key' => 'pending_tardiness', 'label' => 'jornadas con tardanza sin decidir (no se descuenta hasta que RR.HH. la apruebe)', 'count' => $this->daysWith($period, AttendanceDay::PENDING_TARDINESS_SQL)],
            ['key' => 'pending_absences', 'label' => 'ausencias del período sin revisar (no se descuentan hasta resolverlas)', 'count' => $this->pendingAbsences($period)],
            ['key' => 'absences_with_marks', 'label' => 'ausencias pendientes en días que tienen marcaciones (revisarlas antes de descontar)', 'count' => $this->pendingAbsencesWithMarks($period)],
            ['key' => 'long_absence_runs', 'label' => 'empleados con '.self::LONG_ABSENCE_RUN.' o más ausencias pendientes en el período (¿licencia o vacaciones sin cargar?)', 'count' => $this->employeesWithManyPendingAbsences($period)],
            ['key' => 'overdue_loan_installments', 'label' => 'cuotas de préstamos vencidas de períodos anteriores que se cobrarán en esta nómina', 'count' => $this->overdueLoanInstallments($period)],
            ['key' => 'overdue_merchandise_installments', 'label' => 'cuotas de retiros de mercadería vencidas de períodos anteriores que se cobrarán en esta nómina', 'count' => $this->overdueMerchandiseInstallments($period)],
            ['key' => 'loan_cap_exceeded', 'label' => 'empleados cuyas cuotas de préstamos de esta nómina superan el tope legal del salario', 'count' => $this->employeesOverLoanCap($period)],
            ['key' => 'pending_mark_failures', 'label' => 'fallos de marcación del período sin resolver', 'count' => $this->pendingMarkFailures($period)],
        ];

        $checks = [...$checks, ...$this->missingMandatory($period)];

        return array_values(array_filter($checks, fn (array $check) => $check['count'] > 0));
    }

    /**
     * Los avisos del período separados en «resolver antes de generar» (`RESOLVE_FIRST`) e «informativos».
     *
     * @return array{resolve: array<int, array{key: string, label: string, count: int}>, info: array<int, array{key: string, label: string, count: int}>}
     */
    public function grouped(PayrollPeriod $period): array
    {
        $resolve = [];
        $info = [];

        foreach ($this->check($period) as $check) {
            if (in_array($check['key'], self::RESOLVE_FIRST, true)) {
                $resolve[] = $check;
            } else {
                $info[] = $check;
            }
        }

        return ['resolve' => $resolve, 'info' => $info];
    }

    /**
     * Empleados activos de la empresa del período (todas si el período no tiene empresa).
     */
    private function employees(PayrollPeriod $period): Builder
    {
        return Employee::query()
            ->where('status', 'active')
            ->when($period->company_id, fn (Builder $q) => $q->whereHas('branch', fn (Builder $q) => $q->where('company_id', $period->company_id)));
    }

    /**
     * Empleados que entrarán en la nómina: activos de la empresa con contrato vigente de la frecuencia del período.
     */
    private function payrollEmployees(PayrollPeriod $period): Builder
    {
        return $this->employees($period)
            ->whereHas('activeContract', fn (Builder $q) => $q->where('payroll_type', $period->frequency)->whereNotNull('salary'));
    }

    /**
     * Un aviso por deducción obligatoria activa (salvo la de IPS, que ya tiene el suyo) con empleados de la nómina
     * que no la tienen vigente en el período: marcarla obligatoria no la asigna a los empleados ya existentes.
     *
     * @return array<int, array{key: string, label: string, count: int}>
     */
    private function missingMandatory(PayrollPeriod $period): array
    {
        $ipsCode = app(PayrollSettings::class)->ips_deduction_code;

        return Deduction::mandatoryAssignable()
            ->where('code', '!=', $ipsCode)
            ->orderBy('name')
            ->get()
            ->map(fn (Deduction $deduction): array => [
                'key' => "missing_mandatory_{$deduction->id}",
                'label' => "empleados con contrato sin la deducción obligatoria «{$deduction->name}» vigente en el período",
                'count' => $this->payrollEmployees($period)
                    ->whereDoesntHave('employeeDeductions', fn (Builder $q) => $q
                        ->forPeriod($period->start_date, $period->end_date)
                        ->where('deduction_id', $deduction->id))
                    ->count(),
            ])
            ->all();
    }

    private function withoutContract(PayrollPeriod $period): int
    {
        return $this->employees($period)->whereDoesntHave('activeContract')->count();
    }

    private function withoutIps(PayrollPeriod $period): int
    {
        $code = app(PayrollSettings::class)->ips_deduction_code;

        return $this->payrollEmployees($period)
            ->whereDoesntHave('employeeDeductions', fn (Builder $q) => $q
                ->forPeriod($period->start_date, $period->end_date)
                ->whereHas('deduction', fn (Builder $d) => $d->where('code', $code)))
            ->count();
    }

    private function perceptionsWithoutIps(PayrollPeriod $period): int
    {
        return EmployeePerception::query()
            ->forPeriod($period->start_date, $period->end_date)
            ->whereIn('employee_id', $this->payrollEmployees($period)->select('employees.id'))
            ->whereHas('perception', fn (Builder $q) => $q
                ->whereIn('type', self::IPS_EXPECTED_PERCEPTION_TYPES)
                ->where('affects_ips', false))
            ->count();
    }

    private function belowMinimum(PayrollPeriod $period): int
    {
        return Contract::query()
            ->whereIn('status', ['active', 'suspended'])
            ->whereIn('employee_id', $this->payrollEmployees($period)->select('employees.id'))
            ->where(function (Builder $q) {
                $q->where(fn (Builder $m) => $m->where('salary_type', 'jornal')->where('salary', '<', Contract::getMinSalaryFor('jornal')))
                    ->orWhere(fn (Builder $m) => $m->where('salary_type', '!=', 'jornal')->where('salary', '<', Contract::getMinSalaryFor('mensual')));
            })
            ->count();
    }

    private function withoutBankAccount(PayrollPeriod $period): int
    {
        return $this->payrollEmployees($period)
            ->whereHas('activeContract', fn (Builder $q) => $q->where('payment_method', 'debit'))
            ->whereDoesntHave('bankAccounts', fn (Builder $q) => $q->where('is_primary', true)->where('status', 'active'))
            ->count();
    }

    /**
     * Jornadas del período de los empleados que entrarán en la nómina.
     */
    private function periodDays(PayrollPeriod $period): Builder
    {
        return AttendanceDay::query()
            ->whereBetween('attendance_days.date', [$period->start_date->toDateString(), $period->end_date->toDateString()])
            ->whereIn('attendance_days.employee_id', $this->payrollEmployees($period)->select('employees.id'));
    }

    private function daysMissingCheckOut(PayrollPeriod $period): int
    {
        return $this->periodDays($period)
            ->whereRaw(AttendanceDay::missingCheckOutSql(), AttendanceDay::missingCheckOutBindings())
            ->count();
    }

    private function daysWith(PayrollPeriod $period, string $sql): int
    {
        return $this->periodDays($period)->whereRaw($sql)->count();
    }

    private function pendingAbsences(PayrollPeriod $period): int
    {
        return Absence::query()
            ->where('absences.status', 'pending')
            ->whereIn('absences.attendance_day_id', $this->periodDays($period)->select('attendance_days.id'))
            ->count();
    }

    /** Ausencias pendientes del período cuyo día tiene alguna marcación: una inconsistencia, no una falta. */
    private function pendingAbsencesWithMarks(PayrollPeriod $period): int
    {
        return Absence::query()
            ->where('absences.status', 'pending')
            ->whereIn('absences.attendance_day_id', $this->periodDays($period)->select('attendance_days.id'))
            ->whereExists(fn ($events) => $events->selectRaw('1')->from('attendance_events')->whereColumn('attendance_events.attendance_day_id', 'absences.attendance_day_id'))
            ->count();
    }

    /** Empleados con muchas ausencias pendientes en el período: suele ser una licencia o vacaciones sin cargar. */
    private function employeesWithManyPendingAbsences(PayrollPeriod $period): int
    {
        return Absence::query()
            ->where('absences.status', 'pending')
            ->whereIn('absences.attendance_day_id', $this->periodDays($period)->select('attendance_days.id'))
            ->groupBy('absences.employee_id')
            ->havingRaw('COUNT(*) >= ?', [self::LONG_ABSENCE_RUN])
            ->select('absences.employee_id')
            ->get()
            ->count();
    }

    private function pendingMarkFailures(PayrollPeriod $period): int
    {
        return AttendanceMarkFailure::query()
            ->pendingToReview()
            ->whereBetween('created_at', [$period->start_date->copy()->startOfDay(), $period->end_date->copy()->endOfDay()])
            ->whereIn('employee_id', $this->payrollEmployees($period)->select('employees.id'))
            ->count();
    }

    /**
     * Cuotas pendientes de préstamos entregados, de empleados de la nómina, que vencieron antes del período:
     * el cálculo las cobra junto con las del período.
     */
    private function overdueLoanInstallments(PayrollPeriod $period): int
    {
        return LoanInstallment::query()
            ->where('status', 'pending')
            ->whereDate('due_date', '<', $period->start_date)
            ->whereHas('loan', fn (Builder $q) => $q->where('status', 'disbursed')
                ->whereIn('employee_id', $this->payrollEmployees($period)->select('employees.id')))
            ->count();
    }

    /**
     * Cuotas pendientes de retiros de mercadería aprobados, de empleados de la nómina, que vencieron antes del período:
     * el cálculo las cobra junto con las del período (misma regla que préstamos).
     */
    private function overdueMerchandiseInstallments(PayrollPeriod $period): int
    {
        return MerchandiseWithdrawalInstallment::query()
            ->where('status', 'pending')
            ->whereDate('due_date', '<', $period->start_date)
            ->whereHas('withdrawal', fn (Builder $q) => $q->where('status', 'approved')
                ->whereIn('employee_id', $this->payrollEmployees($period)->select('employees.id')))
            ->count();
    }

    /**
     * Empleados cuya suma de cuotas a cobrar en el período (vencidas incluidas) supera el tope legal del salario
     * (`loan_installment_cap_percent`). Solo informa: RR.HH. decide qué hacer.
     */
    private function employeesOverLoanCap(PayrollPeriod $period): int
    {
        $capPercent = (float) app(PayrollSettings::class)->loan_installment_cap_percent;

        if ($capPercent <= 0) {
            return 0;
        }

        $totals = LoanInstallment::query()
            ->join('loans', 'loans.id', '=', 'loan_installments.loan_id')
            ->where('loans.status', 'disbursed')
            ->where('loan_installments.status', 'pending')
            ->whereDate('loan_installments.due_date', '<=', $period->end_date)
            ->whereIn('loans.employee_id', $this->payrollEmployees($period)->select('employees.id'))
            ->groupBy('loans.employee_id')
            ->selectRaw('loans.employee_id, SUM(loan_installments.amount) as total')
            ->pluck('total', 'employee_id');

        if ($totals->isEmpty()) {
            return 0;
        }

        return Employee::query()
            ->with('activeContract')
            ->whereIn('id', $totals->keys())
            ->get()
            ->filter(function (Employee $employee) use ($totals, $capPercent): bool {
                $base = Loan::deductionBaseFor($employee);

                return $base > 0 && (float) $totals[$employee->id] > round($base * $capPercent / 100, 2);
            })
            ->count();
    }
}
