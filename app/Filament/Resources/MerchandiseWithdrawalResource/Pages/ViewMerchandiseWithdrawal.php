<?php

namespace App\Filament\Resources\MerchandiseWithdrawalResource\Pages;

use App\Filament\Resources\MerchandiseWithdrawalResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use App\Models\MerchandiseWithdrawal;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

/** Página de detalle de un retiro de mercadería. */
class ViewMerchandiseWithdrawal extends ViewRecord
{
    protected static string $resource = MerchandiseWithdrawalResource::class;

    /**
     * Acciones del encabezado según el estado del retiro.
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')
                ->label('Aprobar')
                ->icon('heroicon-o-play')
                ->color('success')
                ->visible(fn () => $this->record->isPending() && auth()->user()->can('approve_merchandise_withdrawal'))
                ->requiresConfirmation()
                ->modalHeading('Aprobar Retiro')
                ->modalDescription(function () {
                    $record = $this->record;
                    $first = $record->first_due_date
                        ? $record->first_due_date->copy()->max(now()->startOfDay())
                        : now()->addDays($record->first_installment_days);
                    $interval = strtolower(MerchandiseWithdrawal::getIntervalOptions()[$record->installment_interval] ?? '');

                    return "Se generarán {$record->installments_count} cuota(s). La primera vencerá el {$first->format('d/m/Y')} y las siguientes: {$interval}.";
                })
                ->modalSubmitActionLabel('Sí, aprobar')
                ->action(function () {
                    $result = $this->record->approve(Auth::id());

                    if ($result['success']) {
                        Notification::make()
                            ->success()
                            ->title('Retiro Aprobado')
                            ->body($result['message'])
                            ->send();

                        $this->redirect($this->getUrl(['record' => $this->record]));
                    } else {
                        Notification::make()
                            ->danger()
                            ->title('Error')
                            ->body($result['message'])
                            ->send();
                    }
                }),

            Action::make('reject')
                ->label('Rechazar')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn () => $this->record->isPending() && auth()->user()->can('reject_merchandise_withdrawal'))
                ->requiresConfirmation()
                ->modalHeading('Rechazar Retiro')
                ->modalDescription('¿Está seguro de que desea rechazar esta solicitud? El retiro quedará en estado Rechazado.')
                ->modalSubmitActionLabel('Sí, rechazar')
                ->form([
                    Textarea::make('reason')
                        ->label('Motivo del rechazo')
                        ->placeholder('Ingrese el motivo...')
                        ->rows(3),
                ])
                ->action(function (array $data) {
                    $result = $this->record->reject(Auth::id(), $data['reason'] ?? null);

                    if ($result['success']) {
                        Notification::make()
                            ->success()
                            ->title('Retiro Rechazado')
                            ->body($result['message'])
                            ->send();

                        $this->redirect($this->getUrl(['record' => $this->record]));
                    } else {
                        Notification::make()
                            ->danger()
                            ->title('Error')
                            ->body($result['message'])
                            ->send();
                    }
                }),

            Action::make('cancel')
                ->label('Cancelar')
                ->icon('heroicon-o-minus-circle')
                ->color('warning')
                ->visible(fn () => $this->record->isApproved() && $this->record->paid_installments_count === 0 && auth()->user()->can('cancel_merchandise_withdrawal'))
                ->requiresConfirmation()
                ->modalHeading('Cancelar Retiro')
                ->modalDescription(function () {
                    $pending = $this->record->pending_installments_count;
                    $paid = $this->record->paid_installments_count;
                    $base = "Se cancelarán {$pending} cuota(s) pendiente(s).";
                    $warning = $paid > 0
                        ? " ⚠ No se puede cancelar: {$paid} cuota(s) ya fueron descontadas en nómina."
                        : '';

                    return $base.$warning;
                })
                ->modalSubmitActionLabel('Sí, cancelar')
                ->form([
                    Textarea::make('reason')
                        ->label('Motivo de cancelación')
                        ->placeholder('Ingrese el motivo...')
                        ->required()
                        ->maxLength(1000)
                        ->rows(3),
                ])
                ->action(function (array $data) {
                    $result = $this->record->cancel($data['reason'], auth()->id());

                    if ($result['success']) {
                        Notification::make()
                            ->success()
                            ->title('Retiro Cancelado')
                            ->body($result['message'])
                            ->send();

                        $this->redirect($this->getUrl(['record' => $this->record]));
                    } else {
                        Notification::make()
                            ->danger()
                            ->title('Error')
                            ->body($result['message'])
                            ->send();
                    }
                }),

            Action::make('export_pdf')
                ->label(fn () => $this->record->isPending() ? 'Imprimir vale' : 'Descargar PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn () => $this->record->isPending() || $this->record->isApproved() || $this->record->isPaid())
                ->url(fn () => route('merchandise-withdrawals.pdf', $this->record))
                ->openUrlInNewTab(),

            Action::make('download_signed')
                ->label('Ver comprobante firmado')
                ->icon('heroicon-o-document-check')
                ->color('gray')
                ->visible(fn () => $this->record->hasSignedVoucher())
                ->url(fn () => route('merchandise-withdrawals.signed', $this->record))
                ->openUrlInNewTab(),

            Action::make('upload_signed')
                ->label(fn () => $this->record->hasSignedVoucher() ? 'Reemplazar comprobante' : 'Subir comprobante firmado')
                ->icon('heroicon-o-arrow-up-tray')
                ->color(fn () => $this->record->hasSignedVoucher() ? 'gray' : 'primary')
                ->visible(fn () => in_array($this->record->status, ['pending', 'approved', 'paid'], true))
                ->authorize(fn () => auth()->user()->can('update_merchandise_withdrawal'))
                ->modalHeading(fn () => $this->record->hasSignedVoucher() ? 'Reemplazar comprobante firmado' : 'Subir comprobante firmado')
                ->modalDescription(fn () => $this->record->hasSignedVoucher()
                    ? 'El archivo actual se reemplaza; el cambio queda en el historial.'
                    : 'Adjuntar el vale firmado por el empleado (PDF o foto).')
                ->modalSubmitActionLabel('Guardar comprobante')
                ->form([
                    FileUpload::make('signed')
                        ->label('Comprobante firmado')
                        ->disk(MerchandiseWithdrawal::SIGNED_DISK)
                        ->directory(MerchandiseWithdrawal::SIGNED_DIRECTORY)
                        ->visibility('private')
                        ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                        ->maxSize(5120)
                        ->helperText('PDF, JPG o PNG de hasta 5 MB.')
                        ->required()
                        ->getUploadedFileNameForStorageUsing(function ($file): string {
                            return 'comprobante_retiro_'.$this->record->id.'_'.now()->format('Y-m-d_H-i-s').'.'.$file->getClientOriginalExtension();
                        }),
                ])
                ->action(function (array $data) {
                    abort_unless(auth()->user()->can('update_merchandise_withdrawal'), 403);

                    $this->record->attachSignedVoucher($data['signed'], Auth::id());

                    Notification::make()->success()->title('Comprobante guardado')->send();

                    $this->redirect($this->getUrl(['record' => $this->record]));
                }),

            EditAction::make()
                ->label('Editar')
                ->icon('heroicon-o-pencil-square')
                ->color('primary')
                ->visible(fn () => $this->record->isPending()),
        ];
    }
}
