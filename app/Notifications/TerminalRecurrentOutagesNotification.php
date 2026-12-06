<?php

namespace App\Notifications;

use App\Filament\Resources\TerminalResource;
use App\Models\Terminal;
use App\Notifications\Concerns\HonorsPreferences;
use App\Services\TerminalRecurrentOutageService;
use Filament\Notifications\Actions\Action as FilamentAction;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Aviso de que un terminal se corta varias veces por día durante varios días: casi siempre un equipo que se suspende
 * (sin cargador, en una pestaña, sin mantener la pantalla encendida). Lleva las recomendaciones del equipo y quién
 * responde por él.
 */
class TerminalRecurrentOutagesNotification extends Notification
{
    use HonorsPreferences;
    use Queueable;

    public function __construct(
        public readonly Terminal $terminal,
        public readonly int $badDays,
        public readonly int $windowDays,
        public readonly int $maxOutages,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $name = "\"{$this->terminal->name}\"".($this->terminal->branch ? " ({$this->terminal->branch->name})" : '');
        $titles = collect($this->terminal->recommendations())->pluck('title')->all();
        $review = $titles !== []
            ? 'Revisar: '.implode('; ', $titles).'.'
            : 'Revisar la configuración de energía del equipo: lo más probable es que se esté suspendiendo.';
        $contact = $this->terminal->responsibleContact();

        return [
            ...FilamentNotification::make()
                ->title('Terminal que se corta todos los días')
                ->body("El terminal {$name} se cortó {$this->minimumLabel()} en {$this->badDays} de los últimos {$this->windowDays} días (hasta {$this->maxOutages} en un día). {$review}".($contact ? " Responsable: {$contact}." : ''))
                ->icon('heroicon-o-arrow-path')
                ->warning()
                ->actions([
                    FilamentAction::make('view')->label('Ver terminal')->url(TerminalResource::getUrl('view', ['record' => $this->terminal])),
                ])
                ->getDatabaseMessage(),
            'terminal_id' => $this->terminal->id,
            'bad_days' => $this->badDays,
            'alert' => 'recurrent_outages',
        ];
    }

    /** Texto del umbral diario («3 o más veces por día»). */
    private function minimumLabel(): string
    {
        return TerminalRecurrentOutageService::MIN_OUTAGES_PER_DAY.' o más veces por día';
    }

    /** Clave de este aviso en `NotificationCatalog`. */
    public function preferenceKey(): string
    {
        return 'terminal.recurrent_outages';
    }
}
