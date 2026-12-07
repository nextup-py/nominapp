<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Evita el doble cobro cuando un mismo concepto tiene varias asignaciones en un período.
 *
 * Una asignación entra en un período con que lo solape un solo día, así que al cambiar un monto a mitad de
 * período (la vieja cierra el día anterior y la nueva abre desde la fecha) las dos se cobraban completas.
 * Cuando las asignaciones de un mismo concepto no coinciden entre sí en el tiempo (van una después de la
 * otra), cada una aporta solo los días calendario que rigió dentro del período. Si coinciden en el tiempo
 * (dos embargos distintos con el mismo concepto) o una lleva saldo, se cobran completas como siempre.
 * Una asignación de un solo día (`start_date` = `end_date`) es un evento puntual (un día de suspensión, una
 * cuota, una ausencia): nunca se prorratea ni cuenta como una versión del mismo concepto.
 */
class SequentialAssignmentProrator
{
    /**
     * Fracción del período que cubre cada asignación (1.0 = se cobra completa).
     *
     * @param  Collection<int, Model>  $assignments  Asignaciones que solapan el período (con `start_date`, `end_date` y, si lleva saldo, `tracksBalance()`).
     * @param  string  $conceptKey  Columna del concepto (`deduction_id` o `perception_id`).
     * @return array<int, float> Fracción por id de asignación; solo las prorrateadas son menores a 1.
     */
    public function factors(Collection $assignments, string $conceptKey, CarbonInterface $periodStart, CarbonInterface $periodEnd): array
    {
        $factors = [];
        $totalDays = $periodStart->copy()->startOfDay()->diffInDays($periodEnd->copy()->startOfDay()) + 1;

        $assignments = $assignments->reject(fn (Model $a) => $this->isSingleDay($a));

        foreach ($assignments->groupBy($conceptKey) as $group) {
            if ($group->count() < 2) {
                continue;
            }

            $ranges = $group->mapWithKeys(fn (Model $a) => [$a->id => $this->clip($a, $periodStart, $periodEnd)]);

            foreach ($group as $assignment) {
                if ($assignment->tracksBalance()) {
                    continue;
                }

                [$from, $to] = $ranges[$assignment->id];

                $isAlone = $ranges->except($assignment->id)->every(fn (array $other) => $other[1] < $from || $other[0] > $to);

                if ($isAlone) {
                    $days = \Carbon\Carbon::parse($from)->diffInDays(\Carbon\Carbon::parse($to)) + 1;
                    $factors[$assignment->id] = min(1.0, $days / max(1, $totalDays));
                }
            }
        }

        return $factors;
    }

    /** Evento puntual: empieza y termina el mismo día. */
    private function isSingleDay(Model $assignment): bool
    {
        return $assignment->end_date !== null && $assignment->start_date->isSameDay($assignment->end_date);
    }

    /**
     * Rango de fechas (Y-m-d) de la asignación recortado al período.
     *
     * @return array{0: string, 1: string}
     */
    private function clip(Model $assignment, CarbonInterface $periodStart, CarbonInterface $periodEnd): array
    {
        $from = max($assignment->start_date->toDateString(), $periodStart->toDateString());
        $to = min($assignment->end_date?->toDateString() ?? $periodEnd->toDateString(), $periodEnd->toDateString());

        return [$from, $to];
    }
}
