<?php

namespace App\Filament\Actions;

use Closure;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Borrado seguro de registros con `deletionBlocker()`: solo elimina los que no tuvieron efecto
 * y avisa cuántos omitió. Los efectos secundarios previos al borrado (liberar saldo, borrar
 * archivos) van en `$beforeDelete`, que corre únicamente para los registros que sí se eliminan.
 */
class GuardedDeletion
{
    /** Indica si el registro puede eliminarse. */
    public static function canDelete(Model $record): bool
    {
        return $record->deletionBlocker() === null;
    }

    /**
     * Avisa el motivo y devuelve true si el registro no se puede eliminar (para `before()` + `halt()`).
     */
    public static function warnIfBlocked(Model $record, string $title = 'No se puede eliminar'): bool
    {
        $blocker = $record->deletionBlocker();

        if ($blocker === null) {
            return false;
        }

        Notification::make()->warning()->title($title)->body($blocker)->send();

        return true;
    }

    /**
     * Acción del borrado masivo: omite lo protegido e informa procesados y omitidos.
     *
     * @param  (Closure(Model): void)|null  $beforeDelete  Efecto previo por cada registro que se elimina.
     * @return Closure(Collection<int, Model>): void
     */
    public static function bulk(string $noun = 'registros', ?Closure $beforeDelete = null): Closure
    {
        return function (Collection $records) use ($noun, $beforeDelete): void {
            $deleted = 0;

            foreach ($records as $record) {
                if (! self::canDelete($record)) {
                    continue;
                }

                if ($beforeDelete) {
                    $beforeDelete($record);
                }

                $record->delete();
                $deleted++;
            }

            $skipped = $records->count() - $deleted;

            Notification::make()
                ->{$deleted > 0 ? 'success' : 'warning'}()
                ->title($deleted > 0 ? "Se eliminaron {$deleted} {$noun}" : "No se eliminó ningún registro de {$noun}")
                ->body($skipped > 0 ? "Se omitieron {$skipped} que ya tuvieron efecto (aprobados, pagados o usados en una nómina)." : null)
                ->send();
        };
    }
}
