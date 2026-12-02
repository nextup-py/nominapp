<?php

namespace App\Services;

use App\Models\Absence;
use App\Models\AttendanceEvent;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Previsualiza el descuento de marcar ausencias como injustificadas en bloque: cada una genera una deducción de sueldo,
 * así que la acción masiva muestra cuántas son, de cuántas personas y cuánto suman antes de confirmar, y deja afuera los
 * días que tienen marcaciones (una ausencia con marcaciones es una inconsistencia, no una falta).
 */
class UnjustifiedAbsenceGuard
{
    /** Desde esta cantidad de ausencias a procesar, la acción pide escribir el número para confirmar. */
    public const CONFIRM_FROM = 5;

    /**
     * Qué pasaría al marcar el lote como injustificado.
     *
     * @param  Collection<int, Absence>  $absences
     * @return array{eligible: Collection<int, Absence>, with_marks: int, already: int, people: int, amount: float, requires_confirmation: bool}
     */
    public function preview(Collection $absences): array
    {
        $absences = EloquentCollection::make($absences)->loadMissing('employee');

        $withMarks = AttendanceEvent::query()
            ->whereIn('attendance_day_id', $absences->pluck('attendance_day_id')->filter()->unique())
            ->distinct()
            ->pluck('attendance_day_id')
            ->flip();

        $pending = $absences->reject(fn (Absence $absence) => $absence->isUnjustified());
        $eligible = $pending->reject(fn (Absence $absence) => $withMarks->has($absence->attendance_day_id))->values();

        $rates = [];
        $amount = 0.0;

        foreach ($eligible->reject(fn (Absence $absence) => $absence->hasDeduction()) as $absence) {
            $rates[$absence->employee_id] ??= (float) $absence->employee?->getAbsenceDeductionAmount();
            $amount += $rates[$absence->employee_id];
        }

        return [
            'eligible' => $eligible,
            'with_marks' => $pending->count() - $eligible->count(),
            'already' => $absences->count() - $pending->count(),
            'people' => $eligible->pluck('employee_id')->unique()->count(),
            'amount' => $amount,
            'requires_confirmation' => $eligible->count() >= self::CONFIRM_FROM,
        ];
    }

    /** Si el día de la ausencia tiene alguna marcación registrada. */
    public function dayHasMarks(Absence $absence): bool
    {
        return $absence->attendance_day_id !== null
            && AttendanceEvent::query()->where('attendance_day_id', $absence->attendance_day_id)->exists();
    }
}
