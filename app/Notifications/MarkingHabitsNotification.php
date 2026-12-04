<?php

namespace App\Notifications;

use App\Filament\Pages\EmployeeMonthSheet;
use App\Notifications\Concerns\HonorsPreferences;
use Filament\Notifications\Actions\Action as FilamentAction;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Resumen semanal a RR.HH. de las personas con un mal hábito de marcación repetido. No se repite mientras el
 * anterior siga sin leer.
 */
class MarkingHabitsNotification extends Notification
{
    use HonorsPreferences;
    use Queueable;

    /** Cantidad máxima de personas que se detallan en el texto. */
    public const PEOPLE_SHOWN = 6;

    /**
     * @param  array<int, array{employee_id: int, name: string, habits: array<int, string>}>  $people  Cada hábito ya redactado, con sus fechas.
     */
    public function __construct(public readonly array $people) {}

    /**
     * Se arma con el builder de `Filament\Notifications\Notification` para que la campanita lo muestre.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $count = count($this->people);
        $noun = $count === 1 ? 'persona con un hábito de marcación para revisar' : 'personas con un hábito de marcación para revisar';
        $shown = array_slice($this->people, 0, self::PEOPLE_SHOWN);
        $lines = array_map(fn (array $p) => $p['name'].': '.implode(' | ', $p['habits']), $shown);
        $more = $count - count($shown);
        $body = implode(' — ', $lines).($more > 0 ? " — y {$more} más" : '');

        $notification = FilamentNotification::make()
            ->title("{$count} {$noun}")
            ->body($body)
            ->icon('heroicon-o-clipboard-document-check')
            ->warning();

        if ($shown !== []) {
            $first = $shown[0];
            $notification->actions([
                FilamentAction::make('view')
                    ->label('Ver ficha mensual de '.$first['name'])
                    ->url(EmployeeMonthSheet::getUrl(['employee' => $first['employee_id']])),
            ]);
        }

        return [
            ...$notification->getDatabaseMessage(),
            'marking_habits_count' => $count,
        ];
    }

    /** Clave de este aviso en `NotificationCatalog`. */
    public function preferenceKey(): string
    {
        return 'attendance.marking_habits';
    }
}
