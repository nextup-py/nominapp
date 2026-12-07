<?php

namespace App\Services;

use App\Models\AttendanceDay;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Holiday;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Aplica los cambios de feriados a la asistencia ya calculada: al crear, editar o eliminar un feriado se rehacen las
 * jornadas de esas fechas y sucursales (`recalculate()`), y `impact()` arma la vista previa de lo que se rehará.
 * Solo se tocan fechas pasadas (y hoy, únicamente con marcaciones) y se omiten las jornadas con nómina generada o con
 * decisiones de RR.HH. (`hasProtectedDecisions()`), igual que con los días especiales.
 */
class HolidayService
{
    /** Segundos que se guarda el conteo de empleados con turno (resolver turnos es lo más caro de la vista previa). */
    private const SHIFT_COUNT_CACHE_SECONDS = 60;

    /**
     * Jornadas ya calculadas que un cambio de feriado rehace, y las que omite, para una fecha y unas sucursales.
     *
     * @param  array<int, int|string>|null  $branchIds  Sucursales afectadas (null o vacío = todas).
     * @return array{recalculable: Collection<int, AttendanceDay>, skipped: Collection<int, AttendanceDay>}
     */
    public function plan(Carbon|string $date, ?array $branchIds): array
    {
        $date = Carbon::parse($date)->startOfDay();
        $empty = ['recalculable' => collect(), 'skipped' => collect()];

        if ($date->gt(today())) {
            return $empty;
        }

        $ids = $this->normalize($branchIds);

        $days = AttendanceDay::query()
            ->where('date', $date->toDateString())
            ->whereHas('employee', fn ($q) => $ids === [] ? $q : $q->whereIn('branch_id', $ids))
            // Hoy solo se rehace lo que ya tiene marcaciones: una jornada vacía de hoy puede estar todavía en curso.
            ->when($date->isToday(), fn ($q) => $q->whereHas('events'))
            ->with('employee')
            ->get();

        [$skipped, $recalculable] = $days->partition(fn (AttendanceDay $day): bool => $day->isCoveredByPayroll() || $day->hasProtectedDecisions());

        return ['recalculable' => $recalculable->values(), 'skipped' => $skipped->values()];
    }

    /**
     * Rehace las jornadas de la fecha y sucursales indicadas con el calendario de feriados vigente.
     *
     * @param  array<int, int|string>|null  $branchIds
     * @return array{recalculated: int, skipped: int}
     */
    public function recalculate(Carbon|string $date, ?array $branchIds): array
    {
        $plan = $this->plan($date, $branchIds);

        foreach ($plan['recalculable'] as $day) {
            $day->is_calculated = false;
            AttendanceCalculator::apply($day);
            $day->save();
        }

        return ['recalculated' => $plan['recalculable']->count(), 'skipped' => $plan['skipped']->count()];
    }

    /**
     * Rehace las jornadas afectadas por un feriado y, si cambió de fecha o de sucursales, también las del estado anterior.
     *
     * @param  array{date: string, branch_ids: array<int, int>|null}|null  $previous  Fecha y sucursales antes del cambio.
     * @return array{recalculated: int, skipped: int}
     */
    public function recalculateHoliday(Holiday $holiday, ?array $previous = null): array
    {
        $total = $this->recalculate($holiday->date, $holiday->branch_ids);

        if ($previous !== null && ($previous['date'] !== $holiday->date->toDateString() || $this->normalize($previous['branch_ids']) !== $this->normalize($holiday->branch_ids))) {
            $extra = $this->recalculate($previous['date'], $previous['branch_ids']);
            $total['recalculated'] += $extra['recalculated'];
            $total['skipped'] += $extra['skipped'];
        }

        return $total;
    }

    /**
     * Vista previa del impacto de cargar, cambiar o quitar un feriado.
     *
     * @param  array<int, int|string>|null  $branchIds
     * @param  Holiday|null  $existing  Feriado que se edita o elimina (suma su fecha y sucursales anteriores).
     * @return array{branches: string, employees_with_shift: int, recalculable: int, skipped: int, absences_removed: int, absences_created: int, future: bool}
     */
    public function impact(Carbon|string|null $date, ?array $branchIds, ?Holiday $existing = null): array
    {
        $targets = [];

        if (filled($date)) {
            $targets[] = [Carbon::parse($date)->toDateString(), $this->normalize($branchIds)];
        }

        if ($existing !== null) {
            $targets[] = [$existing->date->toDateString(), $this->normalize($existing->branch_ids)];
        }

        $result = ['branches' => 'Todas las sucursales', 'employees_with_shift' => 0, 'recalculable' => 0, 'skipped' => 0, 'absences_removed' => 0, 'absences_created' => 0, 'future' => false];
        $seen = [];

        foreach ($targets as [$targetDate, $ids]) {
            if (isset($seen[$targetDate.'|'.implode(',', $ids)])) {
                continue;
            }
            $seen[$targetDate.'|'.implode(',', $ids)] = true;

            $result['employees_with_shift'] = max($result['employees_with_shift'], $this->employeesWithShift($targetDate, $ids));
            $result['future'] = $result['future'] || Carbon::parse($targetDate)->gt(today());

            $plan = $this->plan($targetDate, $ids);
            $result['recalculable'] += $plan['recalculable']->count();
            $result['skipped'] += $plan['skipped']->count();
            // Al volverse feriado desaparece la ausencia pendiente; al dejar de serlo, quien no marcó queda ausente.
            $result['absences_removed'] += $plan['recalculable']->where('status', 'absent')->count();
            $result['absences_created'] += $plan['recalculable']->where('status', 'holiday')->filter(fn (AttendanceDay $d): bool => ! $d->events()->exists())->count();
        }

        $first = $targets[0] ?? null;
        $result['branches'] = $first === null || $first[1] === []
            ? 'Todas las sucursales'
            : Branch::query()->whereIn('id', $first[1])->orderBy('name')->pluck('name')->implode(', ');

        return $result;
    }

    /**
     * Texto de la vista previa de impacto (formulario, confirmación de eliminar y «Quién trabaja»).
     *
     * @param  array<string, mixed>  $impact  Resultado de {@see self::impact()}.
     */
    public static function describeImpact(array $impact): string
    {
        $lines = ["Rige en: {$impact['branches']}."];
        $lines[] = "Empleados con turno ese día: {$impact['employees_with_shift']}.";

        if ($impact['future']) {
            $lines[] = 'Es una fecha futura: no hay jornadas calculadas que rehacer.';

            return implode(' ', $lines);
        }

        $lines[] = $impact['recalculable'] > 0
            ? "Se rehacerán {$impact['recalculable']} jornada(s) ya calculadas de esa fecha."
            : 'No hay jornadas calculadas de esa fecha para rehacer.';

        if ($impact['absences_removed'] > 0) {
            $lines[] = "{$impact['absences_removed']} ausencia(s) pendiente(s) dejarán de serlo.";
        }

        if ($impact['absences_created'] > 0) {
            $lines[] = "{$impact['absences_created']} empleado(s) sin marcación quedarán con una ausencia pendiente.";
        }

        if ($impact['skipped'] > 0) {
            $lines[] = "{$impact['skipped']} jornada(s) se omiten por tener nómina generada o decisiones de RR.HH.";
        }

        return implode(' ', $lines);
    }

    /**
     * Empleados activos de las sucursales con turno esperado en la fecha (según horario, rotación o turno puntual).
     *
     * @param  array<int, int>  $branchIds  Vacío = todas.
     */
    private function employeesWithShift(string $date, array $branchIds): int
    {
        return Cache::remember(
            'holiday-impact:shift:'.$date.':'.implode(',', $branchIds),
            self::SHIFT_COUNT_CACHE_SECONDS,
            function () use ($date, $branchIds): int {
                $day = Carbon::parse($date)->startOfDay();

                return Employee::query()
                    ->where('status', 'active')
                    ->when($branchIds !== [], fn ($q) => $q->whereIn('branch_id', $branchIds))
                    ->get()
                    ->filter(fn (Employee $employee): bool => AttendanceCalculator::resolveShiftDataFor($employee, $day)['check_in'] !== null)
                    ->count();
            },
        );
    }

    /**
     * Ids de sucursal únicos y ordenados (vacío = todas).
     *
     * @param  array<int, int|string>|null  $branchIds
     * @return array<int, int>
     */
    private function normalize(?array $branchIds): array
    {
        return collect($branchIds)->filter(fn ($id) => filled($id))->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
    }
}
