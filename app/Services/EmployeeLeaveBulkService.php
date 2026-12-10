<?php

namespace App\Services;

use App\Models\EmployeeLeave;
use Illuminate\Database\Eloquent\Collection;

/**
 * Aprobación y rechazo en bloque de licencias.
 *
 * Cada licencia pasa por `approve()`/`reject()` del modelo (mismas validaciones y trazabilidad que la acción
 * individual): lo que no está Pendiente se omite y lo que el modelo bloquea (p. ej. fechas que se pisan) se informa
 * con su motivo.
 */
class EmployeeLeaveBulkService
{
    /**
     * Aprueba las licencias pendientes de la colección.
     *
     * @param  Collection<int, EmployeeLeave>  $records
     * @return array{done: int, skipped: int, failed: list<string>, justified: int} `failed` lleva «Empleado: motivo» por cada licencia que no pudo aprobarse.
     */
    public static function approve(Collection $records, int $userId): array
    {
        $records->loadMissing('employee');

        $result = ['done' => 0, 'skipped' => 0, 'failed' => [], 'justified' => 0];

        foreach ($records as $record) {
            if ($record->status !== 'pending') {
                $result['skipped']++;

                continue;
            }

            $outcome = $record->approve($userId);

            if (filled($outcome['blocked'] ?? null)) {
                $result['failed'][] = static::employeeName($record).': '.$outcome['blocked'];

                continue;
            }

            $result['done']++;
            $result['justified'] += $outcome['justified_count'];
        }

        return $result;
    }

    /**
     * Rechaza las licencias pendientes de la colección con el mismo motivo.
     *
     * @param  Collection<int, EmployeeLeave>  $records
     * @return array{done: int, skipped: int, failed: list<string>, justified: int}
     */
    public static function reject(Collection $records, int $userId, string $reason): array
    {
        $records->loadMissing('employee');

        $result = ['done' => 0, 'skipped' => 0, 'failed' => [], 'justified' => 0];

        foreach ($records as $record) {
            if ($record->status !== 'pending') {
                $result['skipped']++;

                continue;
            }

            $outcome = $record->reject($userId, $reason);

            if ($outcome['success']) {
                $result['done']++;
            } else {
                $result['failed'][] = static::employeeName($record).': '.$outcome['message'];
            }
        }

        return $result;
    }

    /**
     * Texto del aviso final: cuántas se procesaron, cuántas se omitieron y los primeros motivos de fallo.
     *
     * @param  array{done: int, skipped: int, failed: list<string>, justified: int}  $result
     * @param  string  $verb  Participio en plural («aprobadas», «rechazadas»).
     */
    public static function summary(array $result, string $verb): string
    {
        $text = "{$result['done']} licencia(s) {$verb}.";

        if ($result['justified'] > 0) {
            $text .= " Se justificaron {$result['justified']} ausencia(s).";
        }

        if ($result['skipped'] > 0) {
            $text .= " {$result['skipped']} omitida(s) por no estar Pendientes.";
        }

        if ($result['failed'] !== []) {
            $text .= ' No se pudieron procesar '.count($result['failed']).': '
                .implode('; ', array_slice($result['failed'], 0, 5))
                .(count($result['failed']) > 5 ? '; …' : '').'.';
        }

        return $text;
    }

    private static function employeeName(EmployeeLeave $record): string
    {
        return trim(($record->employee?->first_name ?? '').' '.($record->employee?->last_name ?? '')) ?: 'Empleado';
    }
}
