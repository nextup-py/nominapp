<?php

namespace App\Services;

use App\Models\Holiday;
use App\Support\HolidayCatalog;
use Carbon\Carbon;

/**
 * Detecta feriados móviles que todavía no están cargados: Jueves y Viernes Santo (calculados desde la Pascua) y,
 * para el año siguiente desde noviembre, la falta total de móviles y días no laborables (traslados decretados).
 */
class MovingHolidayService
{
    /** Días de anticipación con los que se avisa de Semana Santa. */
    public const NOTICE_DAYS = 60;

    /**
     * Ítems faltantes del año, cada uno con una descripción legible.
     *
     * @return list<string>
     */
    public function missing(int $year, ?Carbon $today = null): array
    {
        $today ??= today();
        $items = [];

        foreach (HolidayCatalog::holyWeek($year) as $day) {
            $date = Carbon::parse($day['date']);

            if ($date->lt($today) || $today->diffInDays($date) > self::NOTICE_DAYS) {
                continue;
            }

            if (! Holiday::whereDate('date', $day['date'])->exists()) {
                $items[] = "{$day['name']} ({$date->format('d/m/Y')})";
            }
        }

        $nextYearInNovember = $year === $today->year + 1 && $today->month >= 11;

        if ($nextYearInNovember && ! HolidayCatalog::isMissing($year) && ! Holiday::whereYear('date', $year)->whereIn('type', [Holiday::TYPE_MOVING, Holiday::TYPE_NON_WORKING])->exists()) {
            $items[] = "Traslados y días no laborables de {$year}";
        }

        return $items;
    }
}
