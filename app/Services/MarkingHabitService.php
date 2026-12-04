<?php

namespace App\Services;

use App\Models\AttendanceDay;
use App\Models\AttendanceMarkFailure;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Detecta malos hábitos de marcación por persona: lo que se repite semana tras semana y no es un olvido aislado.
 * Un hábito es un patrón que aparece en `MIN_WEEKS` de las últimas `WEEKS` semanas (terminadas ayer). Solo informa:
 * la conversación con la persona la hace RR.HH.
 */
class MarkingHabitService
{
    /** Semanas que se miran hacia atrás (de 7 días, contadas desde ayer). */
    public const WEEKS = 4;

    /** Semanas distintas con el patrón para considerarlo un hábito. */
    public const MIN_WEEKS = 3;

    /** Minutos de atraso desde los cuales una entrada tarde cuenta para el patrón (suele ser un horario mal asignado). */
    public const LONG_LATE_MINUTES = 60;

    public const HABIT_MISSING_ENTRY = 'missing_entry';

    public const HABIT_OPEN_SHIFT = 'open_shift';

    public const HABIT_LATE_ENTRY = 'late_entry';

    public const HABIT_WRONG_TAPS = 'wrong_taps';

    /**
     * Etiquetas de cada hábito para el aviso y el informe del comando.
     *
     * @return array<string, string>
     */
    public static function habitLabels(): array
    {
        return [
            self::HABIT_MISSING_ENTRY => 'marca solo la salida (sin entrada)',
            self::HABIT_OPEN_SHIFT => 'deja la jornada sin salida',
            self::HABIT_LATE_ENTRY => 'entra más de una hora tarde (revisar su horario)',
            self::HABIT_WRONG_TAPS => 'toca el botón equivocado',
        ];
    }

    /**
     * Personas con al menos un hábito, con las fechas de cada uno.
     *
     * @return Collection<int, array{employee: Employee, habits: array<string, array<int, string>>}>
     */
    public function find(?Carbon $today = null): Collection
    {
        $today = ($today ?? today())->copy()->startOfDay();
        $until = $today->copy()->subDay();
        $from = $until->copy()->subDays(self::WEEKS * 7 - 1);

        /** @var array<int, array<string, array<int, string>>> $dates */
        $dates = [];

        foreach ($this->openShiftDates($from, $until) as $employeeId => $list) {
            $dates[$employeeId][self::HABIT_OPEN_SHIFT] = $list;
        }

        foreach ($this->lateEntryDates($from, $until) as $employeeId => $list) {
            $dates[$employeeId][self::HABIT_LATE_ENTRY] = $list;
        }

        foreach ($this->failureDates($from, $until) as $habit => $byEmployee) {
            foreach ($byEmployee as $employeeId => $list) {
                $dates[$employeeId][$habit] = $list;
            }
        }

        $flagged = [];

        foreach ($dates as $employeeId => $byHabit) {
            foreach ($byHabit as $habit => $list) {
                if ($this->weeksWith($list, $until) >= self::MIN_WEEKS) {
                    $flagged[$employeeId][$habit] = $list;
                }
            }
        }

        if ($flagged === []) {
            return collect();
        }

        $order = array_keys(self::habitLabels());

        return Employee::query()
            ->active()
            ->whereIn('id', array_keys($flagged))
            ->with('branch')
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->map(function (Employee $employee) use ($flagged, $order) {
                $habits = $flagged[$employee->id];
                uksort($habits, fn ($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));

                return ['employee' => $employee, 'habits' => $habits];
            })
            ->values();
    }

    /**
     * Cantidad de semanas distintas (de las `WEEKS`) en las que aparece alguna de las fechas.
     *
     * @param  array<int, string>  $dates  Fechas Y-m-d.
     */
    public function weeksWith(array $dates, Carbon $until): int
    {
        return collect($dates)
            ->map(fn (string $date) => intdiv((int) Carbon::parse($date)->startOfDay()->diffInDays($until->copy()->startOfDay(), false), 7))
            ->filter(fn (int $week) => $week >= 0 && $week < self::WEEKS)
            ->unique()
            ->count();
    }

    /**
     * Jornadas que siguen sin salida, por empleado.
     *
     * @return array<int, array<int, string>>
     */
    private function openShiftDates(Carbon $from, Carbon $until): array
    {
        return AttendanceDay::query()
            ->whereBetween('date', [$from->toDateString(), $until->toDateString()])
            ->missingCheckOut()
            ->get(['employee_id', 'date'])
            ->groupBy('employee_id')
            ->map(fn ($days) => $days->map(fn ($day) => $day->date->toDateString())->sort()->values()->all())
            ->all();
    }

    /**
     * Días con un atraso largo, por empleado.
     *
     * @return array<int, array<int, string>>
     */
    private function lateEntryDates(Carbon $from, Carbon $until): array
    {
        return AttendanceDay::query()
            ->whereBetween('date', [$from->toDateString(), $until->toDateString()])
            ->where('late_minutes', '>=', self::LONG_LATE_MINUTES)
            ->whereRaw('coalesce(excluded_from_calculation, 0) = 0')
            ->get(['employee_id', 'date'])
            ->groupBy('employee_id')
            ->map(fn ($days) => $days->map(fn ($day) => $day->date->toDateString())->sort()->values()->all())
            ->all();
    }

    /**
     * Fechas de las salidas sin entrada y de los toques equivocados (fallos descartados como ruido), por empleado.
     *
     * @return array<string, array<int, array<int, string>>>
     */
    private function failureDates(Carbon $from, Carbon $until): array
    {
        $result = [self::HABIT_MISSING_ENTRY => [], self::HABIT_WRONG_TAPS => []];

        $failures = AttendanceMarkFailure::query()
            ->where('failure_type', 'sync_conflict')
            ->whereNotNull('employee_id')
            ->whereBetween('occurred_at', [$from->copy()->startOfDay(), $until->copy()->endOfDay()])
            ->get();

        foreach ($failures as $failure) {
            $date = $failure->occurred_at->toDateString();

            if ($failure->isMissingEntry()) {
                $result[self::HABIT_MISSING_ENTRY][$failure->employee_id][] = $date;
            }

            if ($failure->resolution_status === 'dismissed' && str_starts_with((string) $failure->resolution_notes, 'Descartado automáticamente')) {
                $result[self::HABIT_WRONG_TAPS][$failure->employee_id][] = $date;
            }
        }

        return array_map(fn (array $byEmployee) => array_map(fn (array $list) => collect($list)->unique()->sort()->values()->all(), $byEmployee), $result);
    }
}
