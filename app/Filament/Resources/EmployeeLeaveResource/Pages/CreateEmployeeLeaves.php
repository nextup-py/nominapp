<?php

namespace App\Filament\Resources\EmployeeLeaveResource\Pages;

use App\Filament\Resources\EmployeeLeaveResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateEmployeeLeaves extends CreateRecord
{
    protected static string $resource = EmployeeLeaveResource::class;

    /** Bloquea la creación si las fechas se pisan con otra licencia o con vacaciones aprobadas. */
    protected function beforeCreate(): void
    {
        $notice = EmployeeLeaveResource::overlapNotice($this->data);

        if ($notice !== null) {
            Notification::make()->danger()->title('Las fechas se pisan con otra licencia')->body($notice)->persistent()->send();

            $this->halt();
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Licencia registrada correctamente')
            ->body('La licencia ha sido registrada exitosamente.')
            ->duration(5000)
            ->send();
    }
}
