<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\Employee;
use App\Settings\PayrollSettings;
use Illuminate\Database\Eloquent\Builder;

/**
 * Preparación de la primera nómina: lista, por empleado, los datos que suelen descubrirse a mano después de generar
 * (sin contrato, salario en cero, salario bajo el mínimo, sin descuento de IPS vigente hoy, pago por débito sin cuenta).
 * A diferencia de `PayrollPreflightService` no depende de un período y trae el detalle de cada caso para corregirlo.
 * Solo informa: no cambia ningún dato.
 */
class PayrollReadinessService
{
    /** Máximo de filas que trae cada sección (el total siempre se cuenta completo). */
    public const ROW_LIMIT = 100;

    /**
     * Secciones con casos, en el orden en que conviene resolverlas.
     *
     * @return list<array{key: string, title: string, hint: string, count: int, rows: list<array{employee_id: int, contract_id: int|null, name: string, ci: string, detail: string}>}>
     */
    public function sections(?int $companyId = null): array
    {
        $sections = [
            $this->section('no_contract', 'Sin contrato vigente', 'No entran en la nómina: crear el contrato o reingresar al empleado.', $this->withoutContract($companyId), fn () => 'Sin contrato activo'),
            $this->section('no_salary', 'Contrato con salario en cero', 'No entran en la nómina hasta que el contrato tenga salario o jornal.', $this->withoutSalary($companyId), fn (Employee $e) => 'Contrato '.$e->activeContract?->type),
            $this->section('below_minimum', 'Salario bajo el mínimo legal', 'Puede ser un error de carga o un caso legítimo (medio tiempo); se decide uno por uno en el contrato.', $this->belowMinimum($companyId), fn (Employee $e) => $this->minimumDetail($e->activeContract)),
            $this->section('no_ips', 'Sin descuento de IPS vigente hoy', 'Su recibo saldría sin descuento de IPS: asignar la deducción desde la ficha.', $this->withoutIps($companyId), fn () => 'Sin deducción de IPS'),
            $this->section('no_bank_account', 'Pago por débito sin cuenta principal activa', 'No se puede incluir en el lote bancario: cargar su cuenta o cambiar la forma de pago.', $this->withoutBankAccount($companyId), fn () => 'Sin cuenta principal activa'),
        ];

        return array_values(array_filter($sections, fn (array $section) => $section['count'] > 0));
    }

    /**
     * Arma una sección: total completo y las primeras `ROW_LIMIT` filas.
     *
     * @param  callable(Employee): string  $detail
     * @return array{key: string, title: string, hint: string, count: int, rows: list<array{employee_id: int, contract_id: int|null, name: string, ci: string, detail: string}>}
     */
    private function section(string $key, string $title, string $hint, Builder $query, callable $detail): array
    {
        $count = (clone $query)->count();

        $rows = $count === 0 ? [] : $query
            ->with('activeContract')
            ->orderBy('last_name')->orderBy('first_name')
            ->limit(self::ROW_LIMIT)
            ->get()
            ->map(fn (Employee $e): array => [
                'employee_id' => $e->id,
                'contract_id' => $e->activeContract?->id,
                'name' => trim($e->first_name.' '.$e->last_name),
                'ci' => (string) $e->ci,
                'detail' => $detail($e),
            ])
            ->all();

        return compact('key', 'title', 'hint', 'count', 'rows');
    }

    /** Empleados activos, de la empresa si se indica. */
    private function employees(?int $companyId): Builder
    {
        return Employee::query()
            ->where('status', 'active')
            ->when($companyId, fn (Builder $q) => $q->whereHas('branch', fn (Builder $b) => $b->where('company_id', $companyId)));
    }

    /** Activos con contrato vigente y salario mayor a cero: los que entrarían en una nómina. */
    private function withSalary(?int $companyId): Builder
    {
        return $this->employees($companyId)
            ->whereHas('activeContract', fn (Builder $q) => $q->where('salary', '>', 0));
    }

    private function withoutContract(?int $companyId): Builder
    {
        return $this->employees($companyId)->whereDoesntHave('activeContract');
    }

    private function withoutSalary(?int $companyId): Builder
    {
        return $this->employees($companyId)
            ->whereHas('activeContract', fn (Builder $q) => $q->where('salary', '<=', 0));
    }

    private function belowMinimum(?int $companyId): Builder
    {
        return $this->withSalary($companyId)->whereHas('activeContract', function (Builder $q) {
            $q->where(fn (Builder $m) => $m->where('salary_type', 'jornal')->where('salary', '<', Contract::getMinSalaryFor('jornal')))
                ->orWhere(fn (Builder $m) => $m->where('salary_type', '!=', 'jornal')->where('salary', '<', Contract::getMinSalaryFor('mensual')));
        });
    }

    private function withoutIps(?int $companyId): Builder
    {
        $code = app(PayrollSettings::class)->ips_deduction_code;
        $today = today();

        return $this->withSalary($companyId)
            ->whereDoesntHave('employeeDeductions', fn (Builder $q) => $q
                ->forPeriod($today, $today)
                ->whereHas('deduction', fn (Builder $d) => $d->where('code', $code)));
    }

    private function withoutBankAccount(?int $companyId): Builder
    {
        return $this->withSalary($companyId)
            ->whereHas('activeContract', fn (Builder $q) => $q->where('payment_method', 'debit'))
            ->whereDoesntHave('bankAccounts', fn (Builder $q) => $q->where('is_primary', true)->where('status', 'active'));
    }

    /** «Gs. 2.000.000 mensual · mínimo Gs. 2.798.309 (faltan Gs. 798.309)». */
    private function minimumDetail(?Contract $contract): string
    {
        if (! $contract) {
            return '';
        }

        $unit = $contract->salary_type === 'jornal' ? 'jornal' : 'mensual';
        $minimum = Contract::getMinSalaryFor($contract->salary_type);
        $money = fn ($v) => 'Gs. '.number_format((float) $v, 0, ',', '.');

        return $money($contract->salary)." {$unit} · mínimo ".$money($minimum).' (faltan '.$money($minimum - (float) $contract->salary).')';
    }
}
