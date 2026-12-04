<?php

namespace App\Services;

use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\AttendanceMarkFailure;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Descarta los fallos de marcación que son ruido evidente: conflictos de secuencia que ya no piden ninguna acción
 * porque la marcación real de la persona quedó registrada. Nunca toca marcaciones: solo cierra el aviso.
 *
 * Reglas (la primera que aplique gana):
 * - `inactive`: el empleado está inactivo, no hay nada que corregir.
 * - `repeat`: ese tipo de marcación ya está registrado en el día a menos de `REPEAT_WINDOW_MINUTES` de la hora del
 *   fallo (doble toque, o marcación cargada a mano por otro medio).
 * - `shadowed`: hay otra marcación del día a menos de `SHADOW_WINDOW_MINUTES` (la persona tocó el botón equivocado y
 *   corrigió enseguida, por ejemplo «Entrada» al irse y «Salida» un minuto después).
 *
 * Un fallo de «salida sin entrada» con el día vacío no cumple ninguna regla (salvo el empleado inactivo): ese sí
 * necesita una decisión de RR.HH.
 */
class MarkFailureNoiseCleaner
{
    public const REPEAT_WINDOW_MINUTES = 20;

    public const SHADOW_WINDOW_MINUTES = 2;

    /** Horas que un fallo espera antes de descartarse solo, para que RR.HH. alcance a verlo. */
    public const DEFAULT_GRACE_HOURS = 24;

    public const REASON_INACTIVE = 'inactive';

    public const REASON_REPEAT = 'repeat';

    public const REASON_SHADOWED = 'shadowed';

    /**
     * Etiquetas de cada regla, para el informe del comando y la nota del fallo.
     *
     * @return array<string, string>
     */
    public static function reasonLabels(): array
    {
        return [
            self::REASON_INACTIVE => 'empleado inactivo',
            self::REASON_REPEAT => 'la marcación ya estaba registrada',
            self::REASON_SHADOWED => 'otra marcación del mismo momento ya quedó registrada',
        ];
    }

    /**
     * Fallos candidatos: conflictos de secuencia pendientes de un empleado, con más de `$graceHours` horas.
     *
     * @return Collection<int, AttendanceMarkFailure>
     */
    public function candidates(?Carbon $since = null, int $graceHours = self::DEFAULT_GRACE_HOURS): Collection
    {
        return AttendanceMarkFailure::query()
            ->with('employee')
            ->where('failure_type', 'sync_conflict')
            ->where('resolution_status', 'pending')
            ->whereNotNull('employee_id')
            ->whereNotNull('attempted_event_type')
            ->where('created_at', '<=', now()->subHours($graceHours))
            ->when($since, fn ($query) => $query->where('created_at', '>=', $since))
            ->orderBy('id')
            ->get();
    }

    /**
     * Hora en la que la persona intentó marcar (la original del dispositivo, si la guardó).
     */
    public function recordedAt(AttendanceMarkFailure $failure): Carbon
    {
        $original = $failure->metadata['recorded_at'] ?? null;

        return filled($original)
            ? Carbon::parse($original)->setTimezone(config('app.timezone'))
            : $failure->occurred_at->copy();
    }

    /**
     * Regla por la que el fallo es ruido, o null si necesita revisión.
     */
    public function classify(AttendanceMarkFailure $failure): ?string
    {
        if ($failure->employee && $failure->employee->status !== 'active') {
            return self::REASON_INACTIVE;
        }

        $at = $this->recordedAt($failure);
        $nearby = $this->eventsAround($failure->employee_id, $at);

        $repeat = $nearby->contains(fn (AttendanceEvent $event) => $event->event_type === $failure->attempted_event_type
            && abs($event->recorded_at->diffInMinutes($at, false)) <= self::REPEAT_WINDOW_MINUTES);

        if ($repeat) {
            return self::REASON_REPEAT;
        }

        $shadowed = $nearby->contains(fn (AttendanceEvent $event) => abs($event->recorded_at->diffInMinutes($at, false)) <= self::SHADOW_WINDOW_MINUTES);

        return $shadowed ? self::REASON_SHADOWED : null;
    }

    /**
     * Clasifica los fallos y, si no es simulación, descarta los que son ruido.
     *
     * @param  Collection<int, AttendanceMarkFailure>  $failures
     * @return array{dismissed: int, by_reason: array<string, int>, review: int, rows: array<int, array{id: int, employee: string, at: string, type: string, reason: string}>}
     */
    public function run(Collection $failures, bool $dryRun, ?int $resolvedById = null): array
    {
        $result = ['dismissed' => 0, 'by_reason' => [], 'review' => 0, 'rows' => []];
        $labels = self::reasonLabels();

        foreach ($failures as $failure) {
            $reason = $this->classify($failure);

            if ($reason === null) {
                $result['review']++;

                continue;
            }

            $result['by_reason'][$reason] = ($result['by_reason'][$reason] ?? 0) + 1;
            $result['dismissed']++;
            $result['rows'][] = [
                'id' => $failure->id,
                'employee' => (string) $failure->employee?->full_name,
                'at' => $this->recordedAt($failure)->format('d/m H:i'),
                'type' => AttendanceEvent::getEventTypeLabel($failure->attempted_event_type),
                'reason' => $labels[$reason],
            ];

            if (! $dryRun) {
                $failure->update([
                    'resolution_status' => 'dismissed',
                    'resolved_at' => now(),
                    'resolved_by_id' => $resolvedById,
                    'resolution_notes' => "Descartado automáticamente: {$labels[$reason]} (attendance:dismiss-noise-failures).",
                ]);
            }
        }

        return $result;
    }

    /**
     * Marcaciones del empleado cerca de una hora, buscadas por jornada (una salida nocturna cuelga del día anterior).
     *
     * @return Collection<int, AttendanceEvent>
     */
    private function eventsAround(int $employeeId, Carbon $at): Collection
    {
        $days = AttendanceDay::query()
            ->where('employee_id', $employeeId)
            ->whereBetween('date', [$at->copy()->subDay()->toDateString(), $at->toDateString()])
            ->select('id');

        return AttendanceEvent::query()
            ->whereIn('attendance_day_id', $days)
            ->whereBetween('recorded_at', [$at->copy()->subMinutes(self::REPEAT_WINDOW_MINUTES), $at->copy()->addMinutes(self::REPEAT_WINDOW_MINUTES)])
            ->get();
    }
}
