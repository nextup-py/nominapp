<?php

namespace App\Filament\Resources\PerceptionResource\Pages;

use App\Filament\Resources\PerceptionResource;
use App\Models\Perception;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

/** Página de edición de una percepción. */
class EditPerception extends EditRecord
{
    protected static string $resource = PerceptionResource::class;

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
                ->visible(fn (Perception $record): bool => $record->deletionBlockers() === [])
                ->modalHeading('¿Eliminar percepción?')
                ->modalDescription('Esta acción no se puede deshacer. Solo se puede eliminar una percepción que nunca se asignó; para dejar de usarla, desactivarla.')
                ->modalSubmitActionLabel('Sí, eliminar')
                ->before(function (Perception $record, DeleteAction $action): void {
                    if ($record->deletionBlockers() !== []) {
                        Notification::make()
                            ->danger()
                            ->title('No se puede eliminar la percepción')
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
            ->title('Percepción actualizada')
            ->body('Los cambios fueron guardados exitosamente.');
    }

    /**
     * @return array<int, mixed>
     */
    public function getRelationManagers(): array
    {
        return [
            PerceptionResource\RelationManagers\EmployeePerceptionsRelationManager::class,
            PerceptionResource\RelationManagers\AuditsRelationManager::class,
        ];
    }
}
