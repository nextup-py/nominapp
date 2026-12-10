<?php

namespace App\Filament\Actions;

use App\Models\Warning;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

/**
 * Acciones compartidas de una amonestación (ficha, listado y pestaña del empleado): hoy, anularla con motivo.
 *
 * Se construye con la clase de acción de tabla o de página (`Filament\Tables\Actions\Action` o
 * `Filament\Actions\Action`), igual que `AbsenceActions`, y usa el `$record` inyectado.
 */
class WarningActions
{
    /** @param  class-string  $actionClass  Clase de acción de tabla o de página. */
    public function __construct(private string $actionClass) {}

    /** Anula la amonestación con motivo, revirtiendo su suspensión si la tiene. */
    public function cancel(): mixed
    {
        return ($this->actionClass)::make('cancel_warning')
            ->label('Anular')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (Warning $record) => ! $record->isCancelled())
            ->authorize(fn () => auth()->user()->can('cancel_warning'))
            ->modalHeading('Anular amonestación')
            ->modalDescription(fn (Warning $record) => static::description($record))
            ->modalSubmitActionLabel('Sí, anular')
            ->form([
                Textarea::make('reason')
                    ->label('Motivo de la anulación')
                    ->required()
                    ->rows(3)
                    ->maxLength(1000),
            ])
            ->action(function (Warning $record, array $data): void {
                abort_unless(auth()->user()->can('cancel_warning'), 403);

                $result = $record->cancel($data['reason'], Auth::id());

                Notification::make()
                    ->{$result['success'] ? 'success' : 'danger'}()
                    ->title($result['success'] ? 'Amonestación anulada' : 'No se puede anular')
                    ->body($result['success'] ? null : $result['message'])
                    ->persistent(! $result['success'])
                    ->send();
            });
    }

    /** Texto del modal: qué pasa con la suspensión y que el registro se conserva. */
    public static function description(Warning $record): string
    {
        $base = 'La amonestación queda como anulada y se conserva en el historial con el motivo, quién la anuló y cuándo.';

        if ($record->suspensionDays()->exists()) {
            $base .= ' Se eliminan los descuentos de la suspensión disciplinaria ('.$record->suspensionDays()->count().' día(s)) y se recalcula la asistencia de esos días.';
        }

        return $base;
    }
}
