<?php

namespace App\Filament\Actions;

use App\Filament\Resources\AttendanceMarkFailureResource;
use App\Models\AttendanceMarkFailure;
use App\Services\MarkFailureNoiseCleaner;
use App\Services\SyncConflictRecovery;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/**
 * Acciones de encabezado de Fallos de marcación que hacen desde el panel lo mismo que los comandos
 * `attendance:recover-sync-conflicts` y `attendance:dismiss-noise-failures` (Macro no tiene acceso por consola).
 * Comparten la lógica con los comandos (`SyncConflictRecovery` y `MarkFailureNoiseCleaner`) y siempre muestran una
 * vista previa antes de confirmar. Nunca crean ni borran marcaciones fuera de lo que ya hace cada servicio.
 */
class MarkFailureCleanupActions
{
    /** Filas de ejemplo que muestra la vista previa antes de resumir el resto. */
    public const PREVIEW_ROWS = 10;

    /**
     * Hay conflictos de secuencia pendientes con empleado y tipo de marcación: lo único que estas acciones pueden
     * limpiar. Es una consulta barata; la clasificación completa solo se calcula al abrir el modal.
     */
    public static function hasCandidates(): bool
    {
        return AttendanceMarkFailure::query()
            ->where('failure_type', 'sync_conflict')
            ->where('resolution_status', 'pending')
            ->whereNotNull('employee_id')
            ->whereNotNull('attempted_event_type')
            ->exists();
    }

    /**
     * Carga las marcaciones que solo quedaron en conflicto por llegar desordenadas (cola offline grande).
     */
    public static function recover(): Action
    {
        return Action::make('recover_sync_conflicts')
            ->label('Recuperar conflictos')
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->visible(fn () => AttendanceMarkFailureResource::canResolve() && static::hasCandidates())
            ->modalHeading('Recuperar conflictos de sincronización')
            ->modalDescription(fn () => static::recoverPreview())
            ->modalSubmitActionLabel('Sí, cargar las marcaciones')
            ->requiresConfirmation()
            ->action(function () {
                if (! AttendanceMarkFailureResource::canResolve()) {
                    return;
                }

                $recovery = app(SyncConflictRecovery::class);
                $failures = $recovery->candidates();
                $preview = $recovery->run($failures, dryRun: true);

                if ($preview['recovered_events'] === 0) {
                    Notification::make()->warning()->title('No hay nada para recuperar')
                        ->body('Ningún conflicto cumple las condiciones: quedan para revisión manual.')->send();

                    return;
                }

                $result = $recovery->run($failures, dryRun: false, resolvedById: Auth::id());

                Notification::make()->success()
                    ->title("{$result['recovered_events']} marcación(es) cargada(s)")
                    ->body("En {$result['recovered_days']} jornada(s), en orden cronológico. Los conflictos recuperados quedaron aprobados.")
                    ->send();
            });
    }

    /**
     * Descarta los conflictos que ya no piden ninguna acción: la marcación real quedó registrada, o el empleado
     * está inactivo. Sin espera: quien aprieta el botón ya vio la lista.
     */
    public static function dismissNoise(): Action
    {
        return Action::make('dismiss_noise_failures')
            ->label('Descartar ruido')
            ->icon('heroicon-o-sparkles')
            ->color('gray')
            ->visible(fn () => AttendanceMarkFailureResource::canResolve() && static::hasCandidates())
            ->modalHeading('Descartar fallos que ya no piden acción')
            ->modalDescription(fn () => static::noisePreview())
            ->modalSubmitActionLabel('Sí, descartar')
            ->requiresConfirmation()
            ->action(function () {
                if (! AttendanceMarkFailureResource::canResolve()) {
                    return;
                }

                $cleaner = app(MarkFailureNoiseCleaner::class);
                $result = $cleaner->run($cleaner->candidates(graceHours: 0), dryRun: false, resolvedById: Auth::id());

                if ($result['dismissed'] === 0) {
                    Notification::make()->warning()->title('No hay ruido para descartar')
                        ->body('Todos los conflictos pendientes necesitan una decisión.')->send();

                    return;
                }

                Notification::make()->success()
                    ->title("{$result['dismissed']} fallo(s) descartado(s)")
                    ->body("Quedan para revisión: {$result['review']}. No se tocó ninguna marcación.")
                    ->send();
            });
    }

    /**
     * Texto de la vista previa de la recuperación: cuántas marcaciones se cargarían y por qué quedan otras sin tocar.
     */
    public static function recoverPreview(): HtmlString
    {
        $recovery = app(SyncConflictRecovery::class);
        $preview = $recovery->run($recovery->candidates(), dryRun: true);

        $lines = [$preview['recovered_events'] > 0
            ? "Se cargarán <strong>{$preview['recovered_events']}</strong> marcación(es) en <strong>{$preview['recovered_days']}</strong> jornada(s), en orden cronológico."
            : 'No hay conflictos que se puedan recuperar solos.'];

        $reasons = collect($preview['skipped'])->groupBy('reason')->map->count()->sortDesc();

        if ($reasons->isNotEmpty()) {
            $lines[] = 'Quedan para revisión manual: <strong>'.$reasons->sum().'</strong>.';
            $lines[] = static::list($reasons->map(fn (int $count, string $reason) => "{$count} × ".e($reason))->values()->all());
        }

        return new HtmlString(implode('<br>', $lines));
    }

    /**
     * Texto de la vista previa del descarte: totales por motivo y las primeras filas con empleado y hora.
     */
    public static function noisePreview(): HtmlString
    {
        $cleaner = app(MarkFailureNoiseCleaner::class);
        $preview = $cleaner->run($cleaner->candidates(graceHours: 0), dryRun: true);

        if ($preview['dismissed'] === 0) {
            return new HtmlString('No hay fallos que sean ruido: todos necesitan una decisión ('.$preview['review'].' en revisión).');
        }

        $labels = MarkFailureNoiseCleaner::reasonLabels();
        $lines = ["Se descartarán <strong>{$preview['dismissed']}</strong> fallo(s) sin crear ninguna marcación. Quedan para revisión: <strong>{$preview['review']}</strong>."];
        $lines[] = static::list(collect($preview['by_reason'])->map(fn (int $count, string $reason) => "{$count} × ".e($labels[$reason]))->values()->all());

        $rows = collect($preview['rows']);
        $lines[] = static::list($rows->take(self::PREVIEW_ROWS)->map(fn (array $row) => e("{$row['employee']} — {$row['type']} {$row['at']}: {$row['reason']}"))->all());

        if ($rows->count() > self::PREVIEW_ROWS) {
            $lines[] = 'y '.($rows->count() - self::PREVIEW_ROWS).' más.';
        }

        return new HtmlString(implode('<br>', $lines));
    }

    /**
     * Lista con viñetas de líneas ya escapadas.
     *
     * @param  array<int, string>  $items
     */
    private static function list(array $items): string
    {
        return '<ul style="list-style: disc; padding-left: 1.25rem; text-align: left;">'
            .implode('', array_map(fn (string $item) => "<li>{$item}</li>", $items))
            .'</ul>';
    }
}
