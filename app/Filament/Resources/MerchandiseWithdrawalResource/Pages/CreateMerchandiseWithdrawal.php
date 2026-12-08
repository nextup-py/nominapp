<?php

namespace App\Filament\Resources\MerchandiseWithdrawalResource\Pages;

use App\Filament\Resources\MerchandiseWithdrawalResource;
use App\Settings\PayrollSettings;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

/** Página de creación de retiro de mercadería. */
class CreateMerchandiseWithdrawal extends CreateRecord
{
    protected static string $resource = MerchandiseWithdrawalResource::class;

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Retiro registrado')
            ->body('El retiro de mercadería fue registrado en estado Pendiente. Agregue los productos y luego apruébelo.');
    }

    /**
     * Con «En X días» no queda fecha exacta guardada.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (($this->data['first_due_mode'] ?? 'days') !== 'date') {
            $data['first_due_date'] = null;
        }

        $data['first_installment_days'] ??= app(PayrollSettings::class)->merchandise_first_installment_days;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
