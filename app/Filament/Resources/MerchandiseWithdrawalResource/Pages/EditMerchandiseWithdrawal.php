<?php

namespace App\Filament\Resources\MerchandiseWithdrawalResource\Pages;

use App\Filament\Resources\MerchandiseWithdrawalResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

/** Página de edición de retiro de mercadería (solo disponible en estado pendiente). */
class EditMerchandiseWithdrawal extends EditRecord
{
    protected static string $resource = MerchandiseWithdrawalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label('Ver')->icon('heroicon-o-eye')->color('gray'),
            DeleteAction::make()
                ->label('Eliminar')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->modalHeading('¿Eliminar retiro de mercadería?')
                ->modalDescription('¿Está seguro? Esta acción no se puede deshacer.')
                ->modalSubmitActionLabel('Sí, eliminar')
                ->visible(fn () => $this->record->deletionBlocker() === null)
                ->successNotificationTitle('Retiro eliminado'),
        ];
    }

    /**
     * Con «En X días» no queda fecha exacta guardada.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (($this->data['first_due_mode'] ?? 'days') !== 'date') {
            $data['first_due_date'] = null;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Retiro actualizado')
            ->body('Los datos del retiro fueron guardados.');
    }
}
