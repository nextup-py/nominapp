<?php

namespace App\Notifications;

use App\Filament\Resources\LiquidacionResource;
use App\Notifications\Concerns\HonorsPreferences;
use Filament\Notifications\Actions\Action as FilamentAction;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Aviso semanal a quienes pueden cerrar liquidaciones con las calculadas que llevan varios días sin cerrarse. No se
 * repite mientras el aviso anterior siga sin leer.
 */
class LiquidacionesUnclosedNotification extends Notification
{
    use HonorsPreferences;
    use Queueable;

    /** Cantidad máxima de nombres que se muestran en el texto. */
    public const NAMES_SHOWN = 6;

    /**
     * @param  array<int, string>  $names  Empleados con los días de espera, de la más antigua a la más nueva.
     */
    public function __construct(public readonly int $count, public readonly int $days, public readonly array $names = []) {}

    /**
     * Se arma con el builder de `Filament\Notifications\Notification` para que la campanita lo muestre.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $noun = $this->count === 1 ? 'liquidación calculada sin cerrar' : 'liquidaciones calculadas sin cerrar';
        $shown = array_slice($this->names, 0, self::NAMES_SHOWN);
        $more = $this->count - count($shown);
        $list = implode('; ', $shown).($more > 0 ? " y {$more} más" : '');

        return [
            ...FilamentNotification::make()
                ->title("{$this->count} {$noun} hace más de {$this->days} días")
                ->body("Mientras sigan abiertas, el empleado figura como activo y conserva su contrato vigente. Revisar el finiquito y cerrarlas: {$list}.")
                ->icon('heroicon-o-document-text')
                ->warning()
                ->actions([
                    FilamentAction::make('view')->label('Ver liquidaciones')->url(LiquidacionResource::getUrl('index')),
                ])
                ->getDatabaseMessage(),
            'liquidaciones_unclosed_count' => $this->count,
        ];
    }

    /** Clave de este aviso en `NotificationCatalog`. */
    public function preferenceKey(): string
    {
        return 'liquidacion.unclosed';
    }
}
