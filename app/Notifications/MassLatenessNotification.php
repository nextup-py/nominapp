<?php

namespace App\Notifications;

use App\Filament\Resources\SpecialDayResource;
use App\Notifications\Concerns\HonorsPreferences;
use Filament\Notifications\Actions\Action as FilamentAction;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Aviso a RR.HH. de llegadas tarde masivas en una o más sucursales, por si fue un temporal que hay que cargar como día especial. */
class MassLatenessNotification extends Notification
{
    use HonorsPreferences;
    use Queueable;

    /**
     * @param  array<int, string>  $lines  Una línea por sucursal, p. ej. «Daniela: 8 de 12 llegaron tarde».
     */
    public function __construct(public readonly string $date, public readonly array $lines) {}

    /**
     * Se arma con el builder de `Filament\Notifications\Notification` para que la campanita lo muestre.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            ...FilamentNotification::make()
                ->title('Muchas llegadas tarde hoy')
                ->body(implode('; ', $this->lines).'. Si fue un temporal o lluvia, cargarlo como día especial para que no cuente como atraso.')
                ->icon('heroicon-o-cloud')
                ->warning()
                ->actions([
                    FilamentAction::make('view')->label('Cargar día especial')->url(SpecialDayResource::getUrl('index')),
                ])
                ->getDatabaseMessage(),
            'date' => $this->date,
        ];
    }

    /** Clave de este aviso en `NotificationCatalog`. */
    public function preferenceKey(): string
    {
        return 'attendance.mass_lateness';
    }
}
