<?php

namespace App\Services;

use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollPeriod;

/**
 * Operaciones de una planilla que comparten la pantalla de la planilla y el generador de salarios guiado:
 * quién falta generar, aprobar los borradores sin alertas, pagar el efectivo y cerrar.
 *
 * Los permisos los verifica quien llama (cada pantalla con su propio permiso de negocio).
 */
class PayrollPeriodWorkflow
{
    /**
     * Empleados activos que entran en la planilla y todavía no tienen recibo.
     */
    public function pendingEmployeesCount(PayrollPeriod $period): int
    {
        return Employee::where('status', 'active')
            ->whereHas('activeContract', fn ($q) => $q->where('payroll_type', $period->frequency)->whereNotNull('salary'))
            ->when($period->company_id, fn ($q) => $q->whereHas('branch', fn ($q) => $q->where('company_id', $period->company_id)))
            ->whereNotIn('id', $period->payrolls()->pluck('employee_id'))
            ->count();
    }

    /**
     * Ids de los recibos en borrador, los únicos que se pueden regenerar (los aprobados o pagados no se tocan).
     *
     * @return list<int>
     */
    public function regenerableIds(PayrollPeriod $period): array
    {
        return $period->payrolls()->where('status', 'draft')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Aprueba los recibos en borrador uno por uno (queda auditoría), salvo los de neto bajo o negativo.
     *
     * @return array{approved: int, left: int} Aprobados y borradores que quedan para revisar.
     */
    public function approveDrafts(PayrollPeriod $period, ?int $userId): array
    {
        $approved = 0;

        $period->payrolls()->where('status', 'draft')->get()->each(function (Payroll $payroll) use (&$approved, $userId) {
            if ($payroll->lowNetLevel() !== null) {
                return;
            }

            $payroll->update([
                'status' => 'approved',
                'approved_by_id' => $userId,
                'approved_at' => now(),
            ]);
            $approved++;
        });

        return ['approved' => $approved, 'left' => $period->payrolls()->where('status', 'draft')->count()];
    }

    /** Texto del modal de aprobar todos: cuántos se aprueban y cuántos quedan por tener neto bajo. */
    public function approveDescription(PayrollPeriod $period): string
    {
        $drafts = $period->payrolls()->where('status', 'draft');
        $total = (clone $drafts)->count();
        $alerts = (clone $drafts)->lowNet()->count();
        $clean = $total - $alerts;
        $noun = $clean === 1 ? '1 recibo en borrador' : "{$clean} recibos en borrador";
        $text = "Se aprobarán {$noun} sin alertas de la planilla {$period->name}.";

        if ($alerts > 0) {
            $left = $alerts === 1 ? '1 recibo con neto bajo o negativo queda' : "{$alerts} recibos con neto bajo o negativo quedan";
            $text .= " {$left} en borrador para revisarlos uno por uno (filtro «Neto bajo»).";
        }

        return $text;
    }

    /** Recibos aprobados que se pagan en efectivo y todavía no se marcaron como pagados. */
    public function cashApprovedCount(PayrollPeriod $period): int
    {
        return $period->payrolls()->where('payment_method', 'cash')->where('status', 'approved')->count();
    }

    /** Marca como pagados los recibos aprobados en efectivo (con trazabilidad); devuelve cuántos se pagaron. */
    public function markCashPaid(PayrollPeriod $period, ?int $userId): int
    {
        $updated = 0;

        $period->payrolls()->where('payment_method', 'cash')->where('status', 'approved')->get()
            ->each(function (Payroll $payroll) use (&$updated, $userId) {
                if ($payroll->markAsPaid($userId)['success']) {
                    $updated++;
                }
            });

        return $updated;
    }

    /** El cierre se bloquea mientras haya recibos en borrador o aprobados sin pagar. */
    public function closeBlocked(PayrollPeriod $period): bool
    {
        return $period->payrolls()->whereIn('status', ['draft', 'approved'])->exists();
    }

    /** Qué falta para poder cerrar, o null si no falta nada. */
    public function closeBlockers(PayrollPeriod $period): ?string
    {
        $draft = $period->payrolls()->where('status', 'draft')->count();
        $approvedCash = $period->payrolls()->where('status', 'approved')->where('payment_method', 'cash')->count();
        $approvedTransfer = $period->payrolls()->where('status', 'approved')->where('payment_method', 'transfer')->count();

        $parts = [];
        if ($draft > 0) {
            $parts[] = $draft.($draft === 1 ? ' recibo en borrador' : ' recibos en borrador');
        }
        if ($approvedCash > 0) {
            $parts[] = $approvedCash.($approvedCash === 1 ? ' aprobado en efectivo sin marcar como pagado' : ' aprobados en efectivo sin marcar como pagados');
        }
        if ($approvedTransfer > 0) {
            $parts[] = $approvedTransfer.($approvedTransfer === 1 ? ' aprobado por transferencia pendiente de enviar al banco' : ' aprobados por transferencia pendientes de enviar al banco');
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /** Texto del modal de cierre, con los avisos de empleados sin recibo y jornadas sin horario. */
    public function closeDescription(PayrollPeriod $period): string
    {
        $paid = $period->payrolls()->where('status', 'paid')->count();
        $disbursed = $period->payrolls()->where('status', 'disbursed')->count();
        $total = $paid + $disbursed;

        $detail = $disbursed > 0
            ? "{$paid} pagados y {$disbursed} acreditados por el banco"
            : "{$paid} pagados";

        $base = "La planilla {$period->name} tiene {$total} recibos listos ({$detail}). ".
            'Una vez cerrada, no se podrán generar más recibos ni realizar modificaciones.';

        $missingCount = $this->pendingEmployeesCount($period);

        if ($missingCount > 0) {
            $noun = $missingCount === 1 ? 'empleado activo no tiene recibo' : 'empleados activos no tienen recibo';
            $base .= " Atención: {$missingCount} {$noun} en esta planilla.";
        }

        $noShiftDays = AttendanceDay::query()
            ->noExpectedShift()
            ->whereBetween('attendance_days.date', [$period->start_date->toDateString(), $period->end_date->toDateString()])
            ->whereIn('attendance_days.employee_id', $period->payrolls()->pluck('employee_id'))
            ->count();

        if ($noShiftDays > 0) {
            $noun = $noShiftDays === 1 ? 'jornada del período se registró' : 'jornadas del período se registraron';
            $base .= " Atención: {$noShiftDays} {$noun} sin horario esperado, por lo que no se calcularon tardanza ni horas extra.";
        }

        return $base;
    }

    /**
     * Recibos de la planilla por estado con la cantidad y el neto de cada uno.
     *
     * @return array<string, array{count: int, net: float}>
     */
    public function statusSummary(PayrollPeriod $period): array
    {
        return $period->payrolls()
            ->selectRaw('status, COUNT(*) as total, COALESCE(SUM(net_salary), 0) as net')
            ->groupBy('status')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->status => ['count' => (int) $row->total, 'net' => (float) $row->net]])
            ->all();
    }

    /**
     * Recibos en borrador con neto bajo o negativo: los únicos que «Aprobar todos» deja para revisar a mano.
     *
     * @return list<array{id: int, name: string, ci: string, net: float, level: string, top_deductions: list<array{description: string, amount: float}>}>
     */
    public function lowNetPayrolls(PayrollPeriod $period, int $limit = 50): array
    {
        $lowNet = app(LowNetService::class);

        return $period->payrolls()
            ->where('status', 'draft')
            ->lowNet()
            ->with(['employee', 'items'])
            ->limit($limit)
            ->get()
            ->map(fn (Payroll $payroll) => [
                'id' => (int) $payroll->id,
                'name' => trim($payroll->employee->last_name.', '.$payroll->employee->first_name),
                'ci' => (string) $payroll->employee->ci,
                'net' => (float) $payroll->net_salary,
                'level' => (string) $payroll->lowNetLevel(),
                'top_deductions' => $lowNet->topDeductions($payroll->items->map(fn ($i) => [
                    'type' => $i->type, 'description' => $i->description, 'amount' => $i->amount,
                ])),
            ])
            ->all();
    }

    /**
     * Empleados que deberían tener recibo y no lo tienen (por ejemplo, los que fallaron al generarse).
     *
     * @return list<array{name: string, ci: string}>
     */
    public function missingEmployees(PayrollPeriod $period, int $limit = 50): array
    {
        return Employee::where('status', 'active')
            ->whereHas('activeContract', fn ($q) => $q->where('payroll_type', $period->frequency)->whereNotNull('salary'))
            ->when($period->company_id, fn ($q) => $q->whereHas('branch', fn ($q) => $q->where('company_id', $period->company_id)))
            ->whereNotIn('id', $period->payrolls()->pluck('employee_id'))
            ->orderBy('last_name')->orderBy('first_name')
            ->limit($limit)
            ->get()
            ->map(fn (Employee $e) => ['name' => trim($e->last_name.', '.$e->first_name), 'ci' => (string) $e->ci])
            ->all();
    }

    /** Cierra la planilla. */
    public function close(PayrollPeriod $period): void
    {
        $period->update(['status' => 'closed', 'closed_at' => now()]);
    }
}
