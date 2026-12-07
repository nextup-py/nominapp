<?php

namespace App\Support;

use App\Models\Holiday;
use App\Services\HolidayService;
use Carbon\Carbon;

/**
 * Feriados nacionales de fecha fija de Paraguay. Los móviles (Jueves y Viernes Santo, traslados a lunes, días no
 * laborables decretados) NO se precargan: cambian cada año y los carga RR.HH. a mano. Verificar esta lista contra el
 * calendario oficial vigente.
 */
class HolidayCatalog
{
    /**
     * Feriados fijos: mes, día y nombre.
     *
     * @return list<array{0: int, 1: int, 2: string}>
     */
    public static function fixed(): array
    {
        return [
            [1, 1, 'Año Nuevo'],
            [3, 1, 'Día de los Héroes'],
            [5, 1, 'Día del Trabajador'],
            [5, 14, 'Independencia Nacional (día 1)'],
            [5, 15, 'Independencia Nacional (día 2)'],
            [6, 12, 'Paz del Chaco'],
            [8, 15, 'Fundación de Asunción'],
            [9, 29, 'Victoria de Boquerón'],
            [12, 8, 'Virgen de Caacupé'],
            [12, 25, 'Navidad'],
        ];
    }

    /**
     * Crea los feriados fijos de un año que todavía no existan (por fecha). Devuelve cuántos creó.
     */
    public static function load(int $year): int
    {
        $created = 0;

        foreach (self::fixed() as [$month, $day, $name]) {
            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);

            if (Holiday::conflictFor($date, null) === null) {
                $holiday = Holiday::create(['date' => $date, 'name' => $name, 'type' => Holiday::TYPE_FIXED]);
                app(HolidayService::class)->recalculateHoliday($holiday);
                $created++;
            }
        }

        return $created;
    }

    /**
     * Copia los feriados FIJOS de un año al siguiente (los móviles y no laborables no se copian: cambian de fecha).
     *
     * @return array{created: int, skipped_moving: list<string>}
     */
    public static function copyFixed(int $fromYear): array
    {
        $created = 0;

        foreach (Holiday::whereYear('date', $fromYear)->where('type', Holiday::TYPE_FIXED)->get() as $holiday) {
            $newDate = $holiday->date->copy()->addYear();

            if (Holiday::conflictFor($newDate->toDateString(), $holiday->branch_ids) === null) {
                $copy = Holiday::create(['date' => $newDate->toDateString(), 'name' => $holiday->name, 'type' => Holiday::TYPE_FIXED, 'branch_ids' => $holiday->branch_ids]);
                app(HolidayService::class)->recalculateHoliday($copy);
                $created++;
            }
        }

        return [
            'created' => $created,
            'skipped_moving' => Holiday::whereYear('date', $fromYear)->where('type', '!=', Holiday::TYPE_FIXED)->orderBy('date')->pluck('name')->all(),
        ];
    }

    /**
     * Domingo de Pascua del año (algoritmo gregoriano anónimo; no depende de la extensión calendar de PHP).
     */
    public static function easter(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($year, $month, $day)->startOfDay();
    }

    /**
     * Jueves y Viernes Santo del año: feriados móviles que hay que cargar a mano.
     *
     * @return list<array{date: string, name: string}>
     */
    public static function holyWeek(int $year): array
    {
        $easter = self::easter($year);

        return [
            ['date' => $easter->copy()->subDays(3)->toDateString(), 'name' => 'Jueves Santo'],
            ['date' => $easter->copy()->subDays(2)->toDateString(), 'name' => 'Viernes Santo'],
        ];
    }

    /** Mínimo de feriados cargados para considerar que un año «tiene calendario». */
    public const MIN_LOADED = 3;

    /** Si el año no tiene feriados cargados (o muy pocos). */
    public static function isMissing(int $year): bool
    {
        return Holiday::whereYear('date', $year)->count() < self::MIN_LOADED;
    }
}
