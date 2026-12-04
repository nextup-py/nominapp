<?php

namespace App\Services;

use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\SpecialDay;
use Carbon\Carbon;

/**
 * Aplica los días especiales (temporal, lluvia) a la asistencia: el calculador consulta `forEmployee()` y deja la
 * tardanza en 0; `recalculate()` rehace las jornadas ya calculadas de esa fecha cuando RR.HH. carga, cambia o quita
 * el día.
 */
class SpecialDayService
{
    /** Día especial que rige para el empleado en la fecha, o null. */
    public static function forEmployee(Employee $employee, Carbon|string $date): ?SpecialDay
    {
        return SpecialDay::query()->coveringEmployee($employee, $date)->orderBy('id')->first();
    }

    /**
     * Recalcula las jornadas de la fecha del día especial (en las fechas anteriores y en las actuales). Omite las que
     * tienen decisiones de RR.HH. (`hasProtectedDecisions()`) o están dentro de una nómina.
     *
     * @param  Carbon|string|null  $date  Fecha a recalcular; por defecto la del propio día especial.
     * @return array{recalculated: int, skipped: int}
     */
    public function recalculate(SpecialDay $specialDay, Carbon|string|null $date = null): array
    {
        $date = Carbon::parse($date ?? $specialDay->date)->toDateString();
        $result = ['recalculated' => 0, 'skipped' => 0];

        $days = AttendanceDay::query()
            ->where('date', $date)
            ->whereHas('employee.branch', fn ($q) => $q->where('company_id', $specialDay->company_id))
            ->with('employee.branch')
            ->get();

        foreach ($days as $day) {
            if ($day->isCoveredByPayroll() || $day->hasProtectedDecisions()) {
                $result['skipped']++;

                continue;
            }

            $day->is_calculated = false;
            AttendanceCalculator::apply($day);
            $day->save();
            $result['recalculated']++;
        }

        return $result;
    }
}
