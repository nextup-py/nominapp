<?php

namespace App\Filament\Actions;

use App\Models\Liquidacion;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

/**
 * Acciones del finiquito firmado de una liquidación: subir la constancia firmada y abrirla.
 *
 * Se construye con la clase de acción de tabla o de página (`Filament\Tables\Actions\Action` o
 * `Filament\Actions\Action`), igual que `AbsenceActions`, y usa el `$record` inyectado.
 */
class LiquidacionFiniquitoActions
{
    /** @param  class-string  $actionClass  Clase de acción de tabla o de página. */
    public function __construct(private string $actionClass) {}

    /** Sube o reemplaza el finiquito firmado (liquidación calculada o cerrada). */
    public function upload(): mixed
    {
        return ($this->actionClass)::make('upload_signed')
            ->label(fn (Liquidacion $record) => $record->hasSignedVoucher() ? 'Reemplazar finiquito firmado' : 'Subir finiquito firmado')
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->visible(fn (Liquidacion $record) => ! $record->isDraft())
            ->authorize(fn () => auth()->user()->can('update_liquidacion'))
            ->modalHeading(fn (Liquidacion $record) => $record->hasSignedVoucher() ? 'Reemplazar finiquito firmado' : 'Subir finiquito firmado')
            ->modalDescription(fn (Liquidacion $record) => $record->hasSignedVoucher()
                ? 'El archivo actual se reemplaza; el cambio queda en el historial.'
                : 'Adjuntar el finiquito firmado por el empleado (PDF o foto).')
            ->modalSubmitActionLabel('Guardar finiquito')
            ->form(fn (Liquidacion $record) => [
                FileUpload::make('signed')
                    ->label('Finiquito firmado')
                    ->disk(Liquidacion::SIGNED_DISK)
                    ->directory(Liquidacion::SIGNED_DIRECTORY)
                    ->visibility('private')
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                    ->maxSize(5120)
                    ->helperText('PDF, JPG o PNG de hasta 5 MB.')
                    ->required()
                    ->getUploadedFileNameForStorageUsing(fn ($file): string => 'finiquito_'.$record->id.'_'.now()->format('Y-m-d_H-i-s').'.'.$file->getClientOriginalExtension()),
            ])
            ->action(function (Liquidacion $record, array $data): void {
                abort_unless(auth()->user()->can('update_liquidacion'), 403);

                $record->attachSignedVoucher($data['signed'], Auth::id());

                Notification::make()->success()->title('Finiquito guardado')->send();
            });
    }

    /** Abre el finiquito firmado en una pestaña nueva. */
    public function download(): mixed
    {
        return ($this->actionClass)::make('download_signed')
            ->label('Ver finiquito firmado')
            ->icon('heroicon-o-document-check')
            ->color('gray')
            ->url(fn (Liquidacion $record) => route('liquidaciones.signed', $record))
            ->openUrlInNewTab()
            ->visible(fn (Liquidacion $record) => $record->hasSignedVoucher());
    }
}
