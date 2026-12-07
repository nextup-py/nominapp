<?php

namespace App\Filament\Resources\DeductionResource\Pages;

use App\Filament\Resources\DeductionResource;
use App\Models\Deduction;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

/** Página de edición de una deducción. */
class EditDeduction extends EditRecord
{
    protected static string $resource = DeductionResource::class;

    /**
     * Acciones del encabezado: ver y eliminar (solo si nunca se usó).
     *
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()
                ->label('Ver')
                ->icon('heroicon-o-eye')
                ->color('gray'),

            DeleteAction::make()
                ->label('Eliminar')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible(fn (Deduction $record): bool => $record->deletionBlockers() === [])
                ->modalHeading('¿Eliminar deducción?')
                ->modalDescription('Esta acción no se puede deshacer. Solo se puede eliminar una deducción que nunca se asignó; para dejar de usarla, desactivarla.')
                ->modalSubmitActionLabel('Sí, eliminar')
                ->before(function (Deduction $record, DeleteAction $action): void {
                    if ($record->deletionBlockers() !== []) {
                        Notification::make()
                            ->danger()
                            ->title('No se puede eliminar la deducción')
                            ->body(ucfirst($record->deletionBlockersSummary()).'.')
                            ->persistent()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }

    /**
     * Redirige al view del record tras guardar.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Deducción actualizada')
            ->body('Los cambios fueron guardados exitosamente.');
    }

    /**
     * @return array<int, mixed>
     */
    public function getRelationManagers(): array
    {
        return [
            DeductionResource\RelationManagers\EmployeeDeductionsRelationManager::class,
            DeductionResource\RelationManagers\AuditsRelationManager::class,
        ];
    }
}
