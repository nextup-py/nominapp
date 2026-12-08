<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollPeriod;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

/**
 * Prepara el período del generador de salarios guiado: arma el rango de fechas según la frecuencia y busca la
 * planilla que ya lo cubre o la crea en Borrador. No calcula nada: solo evita que el usuario cree dos planillas
 * que se pisan.
 */
class PayrollGeneratorService
{
    /**
     * Rango de fechas del período elegido: el mes completo (mensual), una quincena (quincenal) o desde/hasta (semanal).
     *
     * @param  string|null  $month  Cualquier fecha del mes (mensual y quincenal).
     * @param  int|null  $half  1 = del 1 al 15, 2 = del 16 al fin de mes (quincenal).
     * @return array{0: Carbon, 1: Carbon}
     *
     * @throws \InvalidArgumentException si falta un dato del rango o las fechas no son válidas
     */
    public static function range(string $frequency, ?string $month, ?int $half, ?string $from, ?string $to): array
    {
        if (! array_key_exists($frequency, PayrollPeriod::frequencyOptions())) {
            throw new \InvalidArgumentException('Elegir una frecuencia de pago válida.');
        }

        if ($frequency === 'weekly') {
            if (blank($from) || blank($to)) {
                throw new \InvalidArgumentException('Indicar las fechas desde y hasta de la semana.');
            }

            $start = Carbon::parse($from)->startOfDay();
            $end = Carbon::parse($to)->startOfDay();

            if ($end->lt($start)) {
                throw new \InvalidArgumentException('La fecha hasta no puede ser anterior a la fecha desde.');
            }

            return [$start, $end];
        }

        if (blank($month)) {
            throw new \InvalidArgumentException('Elegir el mes de la planilla.');
        }

        $first = Carbon::parse($month)->startOfMonth();
        $last = $first->copy()->endOfMonth()->startOfDay();

        if ($frequency === 'monthly') {
            return [$first, $last];
        }

        if (! in_array($half, [1, 2], true)) {
            throw new \InvalidArgumentException('Elegir la quincena de la planilla.');
        }

        return $half === 1
            ? [$first, $first->copy()->day(15)]
            : [$first->copy()->day(16), $last];
    }

    /**
     * Devuelve la planilla de ese período exacto o la crea en Borrador.
     *
     * @param  bool  $canCreate  Si el usuario puede crear planillas; sin permiso solo se retoma una existente.
     * @return array{period: PayrollPeriod, created: bool}
     *
     * @throws \DomainException si otra planilla se superpone con el rango o no hay permiso para crearla
     */
    public function resolve(int $companyId, string $frequency, Carbon $start, Carbon $end, bool $canCreate = true): array
    {
        $existing = PayrollPeriod::query()
            ->where('company_id', $companyId)
            ->where('frequency', $frequency)
            ->whereDate('start_date', $start->toDateString())
            ->whereDate('end_date', $end->toDateString())
            ->first();

        if ($existing) {
            return ['period' => $existing, 'created' => false];
        }

        $overlap = PayrollPeriod::findOverlapping($companyId, $frequency, $start->toDateString(), $end->toDateString());

        if ($overlap) {
            throw new \DomainException(
                "Ya existe la planilla «{$overlap->name}» ({$overlap->start_date->format('d/m/Y')} al {$overlap->end_date->format('d/m/Y')}) "
                .'que se superpone con ese período. Abrirla o elegir otras fechas.'
            );
        }

        if (! $canCreate) {
            throw new \DomainException('No hay una planilla para ese período y no se tiene permiso para crearla.');
        }

        $period = PayrollPeriod::create([
            'company_id' => $companyId,
            'frequency' => $frequency,
            'name' => PayrollPeriod::generateName($frequency, $start, $end),
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'status' => 'draft',
        ]);

        return ['period' => $period, 'created' => true];
    }

    /**
     * Planillas que todavía se pueden trabajar (Borrador y En Proceso), las más recientes primero.
     *
     * @return Collection<int, PayrollPeriod>
     */
    public function openPeriods(int $limit = 8): Collection
    {
        return PayrollPeriod::query()
            ->with('company')
            ->withCount('payrolls')
            ->whereIn('status', ['draft', 'processing'])
            ->orderByDesc('start_date')
            ->limit($limit)
            ->get();
    }

    /**
     * Quién entra en la nómina del período y quién queda afuera, entre los empleados activos de la empresa.
     *
     * @return array{included: int, no_contract: int, other_frequency: int, no_salary: int}
     */
    public function coverage(PayrollPeriod $period): array
    {
        $employees = fn () => Employee::query()
            ->where('status', 'active')
            ->when($period->company_id, fn ($q) => $q->whereHas('branch', fn ($b) => $b->where('company_id', $period->company_id)));

        return [
            'included' => $employees()->whereHas('activeContract', fn ($q) => $q->where('payroll_type', $period->frequency)->whereNotNull('salary'))->count(),
            'no_contract' => $employees()->whereDoesntHave('activeContract')->count(),
            'other_frequency' => $employees()->whereHas('activeContract', fn ($q) => $q->where('payroll_type', '!=', $period->frequency))->count(),
            'no_salary' => $employees()->whereHas('activeContract', fn ($q) => $q->where('payroll_type', $period->frequency)->whereNull('salary'))->count(),
        ];
    }

    /**
     * Resumen de la última planilla cerrada anterior de la misma empresa y frecuencia, para comparar la simulación.
     *
     * @return array{name: string, employees: int, net: float}|null null si no hay una planilla cerrada anterior
     */
    public function previousSummary(PayrollPeriod $period): ?array
    {
        $previous = PayrollPeriod::query()
            ->where('company_id', $period->company_id)
            ->where('frequency', $period->frequency)
            ->where('status', 'closed')
            ->where('end_date', '<', $period->start_date->toDateString())
            ->orderByDesc('end_date')
            ->first();

        if (! $previous) {
            return null;
        }

        $totals = $previous->payrolls()->selectRaw('COUNT(*) as employees, COALESCE(SUM(net_salary), 0) as net')->first();

        return [
            'name' => $previous->name,
            'employees' => (int) $totals->employees,
            'net' => (float) $totals->net,
        ];
    }
}
