<?php

namespace App\Notifications;

use App\Filament\Pages\AttendanceLiveMonitor;
use App\Notifications\Concerns\HonorsPreferences;
use Filament\Notifications\Actions\Action as FilamentAction;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Aviso de la mañana con las sucursales donde casi nadie marcó aunque su turno ya empezó. Enlaza al Monitor en vivo;
 * no se repite mientras el anterior siga sin leer.
 */
class SilentBranchesNotification extends Notification
{
    use HonorsPreferences;
    use Queueable;

    /** Sucursales que se detallan en el cuerpo del aviso. */
    private const LISTED_BRANCHES = 4;

    /**
     * @param  array<int, array{branch: string, started: int, marked: int, terminals: array<int, string>}>  $branches
     */
    public function __construct(public readonly array $branches) {}

    /**
     * Se arma con el builder de `Filament\Notifications\Notification` para que la campanita del panel la muestre.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $count = count($this->branches);

        $lines = array_map(function (array $branch): string {
            $terminals = $branch['terminals'] === [] ? 'sin terminales activos' : implode('; ', $branch['terminals']);

            return "{$branch['branch']}: marcaron {$branch['marked']} de {$branch['started']} ({$terminals})";
        }, array_slice($this->branches, 0, self::LISTED_BRANCHES));

        $extra = $count - self::LISTED_BRANCHES;

        return [
            ...FilamentNotification::make()
                ->title($count === 1 ? '1 sucursal casi sin marcaciones hoy' : "{$count} sucursales casi sin marcaciones hoy")
                ->body(implode('. ', $lines).($extra > 0 ? " y {$extra} más" : '').'. Revisar los terminales: pueden haber perdido el vínculo o haber dos equipos en un mismo terminal.')
                ->icon('heroicon-o-exclamation-triangle')
                ->danger()
                ->actions([
                    FilamentAction::make('view')->label('Ver Monitor en vivo')->url(AttendanceLiveMonitor::getUrl()),
                ])
                ->getDatabaseMessage(),
            'silent_branches_count' => $count,
        ];
    }

    /** Clave de este aviso en `NotificationCatalog`. */
    public function preferenceKey(): string
    {
        return 'attendance.silent_branches';
    }
}
