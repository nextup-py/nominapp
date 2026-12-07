<?php

namespace App\Services;

use App\Models\Holiday;
use Carbon\Carbon;

/**
 * Detecta sucursales donde casi nadie marcó hoy aunque su turno ya empezó: la señal de que un terminal dejó de enviar
 * marcaciones (vínculo perdido, dos equipos en un mismo terminal, equipo apagado), que de otro modo se descubre días
 * después, cuando alguien nota las ausencias.
 *
 * Reutiliza la foto del Monitor en vivo (`LiveAttendanceMonitor::snapshot()`), así que la definición de «turno que ya
 * empezó» y de «marcó» es la misma que ve RR.HH. en pantalla.
 */
class SilentBranchService
{
    /** Cantidad mínima de personas con turno ya iniciado para que una sucursal cuente (evita avisar por 1 o 2 casos). */
    public const MIN_STARTED = 3;

    /** Proporción máxima de quienes marcaron, sobre quienes ya debían haber marcado, para considerarla en silencio. */
    public const MAX_MARKED_RATIO = 0.2;

    /** Estados del monitor de quien ya debía haber marcado (turno iniciado, sin permiso ni día libre). */
    private const STARTED_STATES = ['missing', 'absent', 'working', 'on_break', 'finished', 'no_exit'];

    /** Estados del monitor de quien sí marcó hoy. */
    private const MARKED_STATES = ['working', 'on_break', 'finished', 'no_exit'];

    /**
     * Sucursales en silencio a la hora indicada. Un feriado no genera avisos.
     *
     * @return array<int, array{branch: string, started: int, marked: int, terminals: array<int, string>}>
     */
    public function find(?Carbon $now = null): array
    {
        // Sin hora explícita, cada sucursal se evalúa con su hora local.
        $snapshot = LiveAttendanceMonitor::snapshot(['only_scheduled' => true], $now);
        $now ??= $snapshot['now'];

        $branches = [];

        // Un feriado no genera avisos, y es por sucursal (puede aplicar solo a algunas).
        $holidayBranchIds = [];

        foreach ($snapshot['rows'] as $row) {
            if (! in_array($row['state'], self::STARTED_STATES, true)) {
                continue;
            }

            $branchId = $row['branch_id'] ?? null;
            $holidayBranchIds[$branchId] ??= Holiday::isHoliday($now->toDateString(), $branchId);

            if ($holidayBranchIds[$branchId]) {
                continue;
            }

            $name = $row['branch'] ?? 'Sin sucursal';
            $branches[$name] ??= ['branch' => $name, 'started' => 0, 'marked' => 0, 'terminals' => []];
            $branches[$name]['started']++;

            if (in_array($row['state'], self::MARKED_STATES, true)) {
                $branches[$name]['marked']++;
            }
        }

        foreach ($snapshot['terminals'] as $terminal) {
            if (isset($branches[$terminal['branch']])) {
                $branches[$terminal['branch']]['terminals'][] = "{$terminal['name']}: {$terminal['label']}";
            }
        }

        $silent = array_filter($branches, fn (array $branch) => $branch['started'] >= self::MIN_STARTED
            && $branch['marked'] / $branch['started'] <= self::MAX_MARKED_RATIO);

        usort($silent, fn (array $a, array $b) => [$a['marked'] / $a['started'], -$a['started']] <=> [$b['marked'] / $b['started'], -$b['started']]);

        return array_values($silent);
    }
}
