<?php

namespace App\Notifications;

use App\Filament\Resources\HolidayResource;
use App\Notifications\Concerns\HonorsPreferences;
use Filament\Notifications\Actions\Action as FilamentAction;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Aviso a RR.HH. de feriados móviles (Semana Santa, traslados) que todavía no están cargados. */
class MovingHolidaysMissingNotification extends Notification
{
    use HonorsPreferences;
    use Queueable;

    /**
     * @param  list<string>  $items  Descripción de lo que falta cargar.
     */
    public function __construct(public readonly int $year, public readonly array $items) {}

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            ...FilamentNotification::make()
                ->title("Faltan feriados móviles de {$this->year}")
                ->body('Falta cargar: '.implode(', ', $this->items).'. Con «Cargar varios» se pueden agregar de una vez, con vista previa del impacto.')
                ->icon('heroicon-o-calendar-days')
                ->warning()
                ->actions([
                    FilamentAction::make('view')->label('Ir a Feriados')->url(HolidayResource::getUrl('index')),
                ])
                ->getDatabaseMessage(),
            'year' => $this->year,
            'items' => $this->items,
        ];
    }

    /** Clave de este aviso en `NotificationCatalog`. */
    public function preferenceKey(): string
    {
        return 'holidays.moving_missing';
    }
}
