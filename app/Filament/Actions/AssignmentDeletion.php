<?php

namespace App\Filament\Actions;

use Closure;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Borrado seguro de asignaciones de percepciones y deducciones (`GuardsPayrollHistory`).
 *
 * Elimina solo las que no tuvieron efecto en una nómina y avisa cuántas omitió.
 */
class AssignmentDeletion
{
    /** Indica si el registro puede eliminarse (para el `visible()` de la acción de fila). */
    public static function canDelete(Model $record): bool
    {
        return $record->deletionBlocker() === null;
    }

    /**
     * Acción del borrado masivo: omite las asignaciones protegidas e informa procesadas y omitidas.
     *
     * @return Closure(Collection<int, Model>): void
     */
    public static function bulk(): Closure
    {
        return function (Collection $records): void {
            $deleted = 0;
            $skipped = 0;

            foreach ($records as $record) {
                if (self::canDelete($record)) {
                    $record->delete();
                    $deleted++;
                } else {
                    $skipped++;
                }
            }

            $notification = Notification::make()
                ->title($deleted > 0 ? 'Asignaciones eliminadas' : 'No se eliminó ninguna asignación')
                ->body(trim(
                    ($deleted > 0 ? "Se eliminaron {$deleted}. " : '')
                    .($skipped > 0 ? "Se omitieron {$skipped} que ya se aplicaron en una nómina o las gestiona el sistema: usar Desactivar." : '')
                ));

            $deleted > 0 ? $notification->success() : $notification->warning();
            $notification->send();
        };
    }
}
