<?php

namespace App\Services;

use App\Models\MerchandiseWithdrawal;
use Illuminate\Database\Eloquent\Collection;

/**
 * Aprobación y rechazo en bloque de retiros de mercadería.
 *
 * Cada retiro pasa por `approve()`/`reject()` del modelo (mismas validaciones y trazabilidad que la acción
 * individual); lo que no está Pendiente se omite y lo que el modelo rechaza se informa con su motivo.
 */
class MerchandiseWithdrawalBulkService
{
    /**
     * Aprueba los retiros pendientes de la colección.
     *
     * @param  Collection<int, MerchandiseWithdrawal>  $records
     * @return array{done: int, skipped: int, failed: list<string>} `failed` lleva «Empleado: motivo» por cada retiro que no pudo aprobarse.
     */
    public static function approve(Collection $records, int $userId): array
    {
        $records->loadMissing('employee.activeContract');

        $result = ['done' => 0, 'skipped' => 0, 'failed' => []];

        foreach ($records as $record) {
            if (! $record->isPending()) {
                $result['skipped']++;

                continue;
            }

            $outcome = $record->approve($userId);

            if ($outcome['success']) {
                $result['done']++;
            } else {
                $result['failed'][] = static::employeeName($record).': '.$outcome['message'];
            }
        }

        return $result;
    }

    /**
     * Rechaza los retiros pendientes de la colección, con un motivo opcional común.
     *
     * @param  Collection<int, MerchandiseWithdrawal>  $records
     * @return array{done: int, skipped: int, failed: list<string>}
     */
    public static function reject(Collection $records, int $userId, ?string $reason = null): array
    {
        $records->loadMissing('employee');

        $result = ['done' => 0, 'skipped' => 0, 'failed' => []];

        foreach ($records as $record) {
            if (! $record->isPending()) {
                $result['skipped']++;

                continue;
            }

            $outcome = $record->reject($userId, filled($reason) ? $reason : null);

            if ($outcome['success']) {
                $result['done']++;
            } else {
                $result['failed'][] = static::employeeName($record).': '.$outcome['message'];
            }
        }

        return $result;
    }

    /**
     * Texto del aviso final: cuántos se procesaron, cuántos se omitieron y los primeros motivos de fallo.
     *
     * @param  array{done: int, skipped: int, failed: list<string>}  $result
     * @param  string  $verb  Participio en plural («aprobados», «rechazados»).
     */
    public static function summary(array $result, string $verb): string
    {
        $text = "{$result['done']} retiro(s) {$verb}.";

        if ($result['skipped'] > 0) {
            $text .= " {$result['skipped']} omitido(s) por no estar Pendientes.";
        }

        if ($result['failed'] !== []) {
            $text .= ' No se pudieron procesar '.count($result['failed']).': '
                .implode('; ', array_slice($result['failed'], 0, 5))
                .(count($result['failed']) > 5 ? '; …' : '').'.';
        }

        return $text;
    }

    private static function employeeName(MerchandiseWithdrawal $record): string
    {
        return trim(($record->employee?->first_name ?? '').' '.($record->employee?->last_name ?? '')) ?: 'Empleado';
    }
}
