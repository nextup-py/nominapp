<?php

namespace App\Services;

use App\Models\Terminal;
use App\Models\TerminalDailyStat;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Detecta los terminales que se cortan una y otra vez: varias desconexiones por día durante varios días seguidos
 * (típico de un equipo que se suspende por falta de cargador o por correr en una pestaña). Cada corte ya avisa por
 * separado, así que el patrón se pierde; esta es la definición única que usa `terminals:notify-recurrent-outages`.
 * Lee los resúmenes diarios de `terminal_daily_stats` (`outages_count`), por lo que no depende del porcentaje en línea.
 */
class TerminalRecurrentOutageService
{
    /** Cortes en un día para que ese día cuente como «con cortes repetidos». */
    public const MIN_OUTAGES_PER_DAY = 3;

    /** Días con cortes repetidos, dentro de la ventana, para considerar que el problema es recurrente. */
    public const MIN_BAD_DAYS = 3;

    /** Días cerrados que se miran (terminan ayer). */
    public const WINDOW_DAYS = 5;

    /**
     * Terminales activos con al menos `$minBadDays` días de `$windowDays` con `$minOutages` o más cortes.
     *
     * @return Collection<int, array{terminal: Terminal, bad_days: int, window_days: int, max_outages: int, average_outages: float}> Ordenados de más a menos días afectados.
     */
    public function find(
        CarbonInterface $today,
        int $minOutages = self::MIN_OUTAGES_PER_DAY,
        int $minBadDays = self::MIN_BAD_DAYS,
        int $windowDays = self::WINDOW_DAYS,
    ): Collection {
        $to = $today->copy()->subDay()->startOfDay();
        $from = $to->copy()->subDays($windowDays - 1);

        $groups = TerminalDailyStat::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->where('outages_count', '>=', $minOutages)
            ->get(['terminal_id', 'date', 'outages_count'])
            ->groupBy('terminal_id')
            ->filter(fn (Collection $days) => $days->count() >= $minBadDays);

        if ($groups->isEmpty()) {
            return collect();
        }

        $terminals = Terminal::query()->with('branch')->whereIn('id', $groups->keys())->where('status', 'active')->get()->keyBy('id');

        return $groups
            ->filter(fn (Collection $days, int $terminalId) => $terminals->has($terminalId))
            ->map(fn (Collection $days, int $terminalId) => [
                'terminal' => $terminals[$terminalId],
                'bad_days' => $days->count(),
                'window_days' => $windowDays,
                'max_outages' => (int) $days->max('outages_count'),
                'average_outages' => round($days->avg('outages_count'), 1),
            ])
            ->sortByDesc(fn (array $row) => $row['bad_days'] * 1000 + $row['average_outages'])
            ->values();
    }
}
