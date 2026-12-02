<?php

namespace App\Services;

use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\AttendanceMarkFailure;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Recupera las marcaciones que quedaron como `sync_conflict` solo porque llegaron fuera de orden (la cola offline las
 * enviaba mezcladas y el servidor validaba cada una contra lo que ya tenía el día). Por cada persona y día junta las
 * marcaciones que ya están registradas con las del conflicto, las ordena por hora real y, **solo si la secuencia
 * completa es válida**, carga las que faltan y da por resuelto el fallo. Lo que no encaja queda para revisión manual.
 */
class SyncConflictRecovery
{
    public const SKIP_INACTIVE = 'empleado inactivo';

    public const SKIP_PAYROLL = 'fecha incluida en una nómina generada';

    public const SKIP_PROTECTED = 'la jornada tiene decisiones de RR.HH. (aprobaciones, ajuste manual o exclusión)';

    public const SKIP_INVALID_SEQUENCE = 'la secuencia completa del día no es válida';

    public const SKIP_ALREADY_LOADED = 'la marcación ya está registrada';

    public const SKIP_NO_TIME = 'el fallo no guarda la hora original';

    public const NOTE = 'Recuperada en orden cronológico (attendance:recover-sync-conflicts).';

    /**
     * Fallos candidatos: conflictos de secuencia pendientes con empleado, tipo de evento y hora original.
     *
     * @return Collection<int, AttendanceMarkFailure>
     */
    public function candidates(?int $terminalId = null, ?Carbon $since = null): Collection
    {
        return AttendanceMarkFailure::query()
            ->where('failure_type', 'sync_conflict')
            ->where('resolution_status', 'pending')
            ->whereNotNull('employee_id')
            ->whereNotNull('attempted_event_type')
            ->when($since, fn ($query) => $query->where('created_at', '>=', $since))
            ->orderBy('id')
            ->get()
            ->filter(fn (AttendanceMarkFailure $failure) => $terminalId === null || (int) ($failure->metadata['terminal_id'] ?? 0) === $terminalId)
            ->values();
    }

    /**
     * Analiza (y, si no es simulación, aplica) la recuperación.
     *
     * @return array{
     *     recovered_days: int,
     *     recovered_events: int,
     *     skipped: array<int, array{employee_id: int, date: string, count: int, reason: string, detail: string|null}>
     * }
     */
    public function run(Collection $failures, bool $dryRun, ?int $resolvedById = null): array
    {
        $result = ['recovered_days' => 0, 'recovered_events' => 0, 'skipped' => []];

        $groups = $failures
            ->groupBy(fn (AttendanceMarkFailure $failure) => $failure->employee_id.'|'.$this->dateOf($failure));

        foreach ($groups as $key => $group) {
            [$employeeId, $date] = explode('|', $key);

            $skip = $this->analyze((int) $employeeId, $date, $group);

            if (is_string($skip) || is_array($skip) && isset($skip['reason'])) {
                $reason = is_array($skip) ? $skip['reason'] : $skip;
                $result['skipped'][] = [
                    'employee_id' => (int) $employeeId,
                    'date' => $date,
                    'count' => $group->count(),
                    'reason' => $reason,
                    'detail' => is_array($skip) ? ($skip['detail'] ?? null) : null,
                ];

                continue;
            }

            if (! $dryRun) {
                $this->apply($skip['day'], $skip['pending'], $resolvedById);
            }

            $result['recovered_days']++;
            $result['recovered_events'] += $group->count();
        }

        return $result;
    }

    /** Día (zona horaria de la app) de la marcación original, o `''` si el fallo no guarda la hora. */
    private function dateOf(AttendanceMarkFailure $failure): string
    {
        $recordedAt = $this->recordedAt($failure);

        return $recordedAt ? $recordedAt->toDateString() : '';
    }

    /** Hora original de la marcación (zona horaria de la app) o null. */
    private function recordedAt(AttendanceMarkFailure $failure): ?Carbon
    {
        $value = $failure->metadata['recorded_at'] ?? null;

        return $value ? Carbon::parse($value)->timezone(config('app.timezone')) : null;
    }

    /**
     * Decide si el grupo se puede recuperar.
     *
     * @param  Collection<int, AttendanceMarkFailure>  $group
     * @return array{day: AttendanceDay|null, pending: array<int, array{failure: AttendanceMarkFailure, at: Carbon, type: string}>}|array{reason: string, detail?: string|null}
     */
    private function analyze(int $employeeId, string $date, Collection $group): array
    {
        if ($date === '') {
            return ['reason' => self::SKIP_NO_TIME];
        }

        $employee = $group->first()->employee;

        if (! $employee || $employee->status !== 'active') {
            return ['reason' => self::SKIP_INACTIVE];
        }

        $day = AttendanceDay::query()->where('employee_id', $employeeId)->where('date', $date)->first();

        if ($day && ($day->isCoveredByPayroll())) {
            return ['reason' => self::SKIP_PAYROLL];
        }

        if ($day && $day->hasProtectedDecisions()) {
            return ['reason' => self::SKIP_PROTECTED];
        }

        $clientIds = $group->map(fn ($failure) => $failure->metadata['client_event_id'] ?? null)->filter()->all();

        if ($clientIds !== [] && AttendanceEvent::query()->whereIn('client_event_id', $clientIds)->exists()) {
            return ['reason' => self::SKIP_ALREADY_LOADED];
        }

        $timeline = collect();

        foreach ($day?->events()->orderBy('recorded_at')->orderBy('id')->get() ?? [] as $event) {
            $timeline->push(['at' => $event->recorded_at->copy()->timezone(config('app.timezone')), 'type' => $event->event_type, 'existing' => 0, 'failure' => null]);
        }

        $pending = [];

        foreach ($group as $failure) {
            $at = $this->recordedAt($failure);
            $entry = ['at' => $at, 'type' => $failure->attempted_event_type, 'existing' => 1, 'failure' => $failure];
            $timeline->push($entry);
            $pending[] = ['failure' => $failure, 'at' => $at, 'type' => $failure->attempted_event_type];
        }

        $ordered = $timeline
            ->sort(fn ($a, $b) => [$a['at']->getTimestamp(), $a['existing']] <=> [$b['at']->getTimestamp(), $b['existing']])
            ->values();

        $last = null;

        foreach ($ordered as $item) {
            if (! in_array($item['type'], AttendanceEvent::allowedNextEventTypes($last), true)) {
                return [
                    'reason' => self::SKIP_INVALID_SEQUENCE,
                    'detail' => $ordered->map(fn ($i) => $i['at']->format('H:i').' '.$i['type'].($i['failure'] ? '*' : ''))->implode(' → '),
                ];
            }

            $last = $item['type'];
        }

        return ['day' => $day, 'pending' => $pending];
    }

    /**
     * Carga las marcaciones del grupo en su jornada (la crea si faltaba), recalcula una sola vez y resuelve los fallos.
     *
     * @param  array<int, array{failure: AttendanceMarkFailure, at: Carbon, type: string}>  $pending
     */
    private function apply(?AttendanceDay $day, array $pending, ?int $resolvedById): void
    {
        DB::transaction(function () use ($day, $pending, $resolvedById) {
            $first = $pending[0]['failure'];

            $day ??= AttendanceDay::firstOrCreate(
                ['employee_id' => $first->employee_id, 'date' => $pending[0]['at']->toDateString()],
                ['status' => 'present']
            );

            if ($day->status !== 'present') {
                $day->update(['status' => 'present']);
            }

            foreach ($pending as $item) {
                /** @var AttendanceMarkFailure $failure */
                $failure = $item['failure'];

                $event = $day->events()->create([
                    'client_event_id' => $failure->metadata['client_event_id'] ?? null,
                    'event_type' => $item['type'],
                    'recorded_at' => $item['at'],
                    'synced_at' => now(),
                    'source' => 'terminal',
                    'location' => $failure->metadata['location'] ?? null,
                    'terminal_id' => $failure->metadata['terminal_id'] ?? null,
                ]);

                $failure->update([
                    'resolution_status' => 'approved',
                    'resolved_at' => now(),
                    'resolved_by_id' => $resolvedById,
                    'resolution_notes' => self::NOTE,
                    'resolved_event_id' => $event->id,
                ]);
            }

            $fresh = $day->fresh();
            AttendanceCalculator::apply($fresh);
            $fresh->save();
        });
    }
}
