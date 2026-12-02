<?php

namespace App\Services;

use App\Models\AttendanceMarkFailure;
use App\Models\Terminal;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Cuenta, por terminal, las marcaciones que el servidor rechazó como `sync_conflict` en un día. Un terminal sano
 * genera muy pocos; una racha apunta a un problema del equipo (cola enviada en desorden, dos equipos peleando el
 * mismo terminal, reloj desajustado). Es la definición única que usa `terminals:notify-sync-conflicts`.
 */
class TerminalSyncConflictService
{
    /** Cantidad mínima de conflictos en el día para considerar que un terminal tiene un problema. */
    public const MIN_PER_DAY = 5;

    /**
     * Terminales con al menos `$min` conflictos de sincronización registrados en el día.
     *
     * @return Collection<int, array{terminal: Terminal, conflicts: int, employees: int}> Ordenados de más a menos conflictos.
     */
    public function exceeding(CarbonInterface $date, int $min = self::MIN_PER_DAY): Collection
    {
        $failures = AttendanceMarkFailure::query()
            ->where('failure_type', 'sync_conflict')
            ->whereBetween('occurred_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])
            ->get(['id', 'employee_id', 'metadata'])
            ->filter(fn (AttendanceMarkFailure $failure) => filled($failure->metadata['terminal_id'] ?? null))
            ->groupBy(fn (AttendanceMarkFailure $failure) => (int) $failure->metadata['terminal_id'])
            ->filter(fn (Collection $group) => $group->count() >= $min);

        if ($failures->isEmpty()) {
            return collect();
        }

        $terminals = Terminal::query()->with('branch')->whereIn('id', $failures->keys())->where('status', 'active')->get()->keyBy('id');

        return $failures
            ->filter(fn (Collection $group, int $terminalId) => $terminals->has($terminalId))
            ->map(fn (Collection $group, int $terminalId) => [
                'terminal' => $terminals[$terminalId],
                'conflicts' => $group->count(),
                'employees' => $group->pluck('employee_id')->filter()->unique()->count(),
            ])
            ->sortByDesc('conflicts')
            ->values();
    }
}
