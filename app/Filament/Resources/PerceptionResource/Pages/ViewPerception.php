<?php

namespace App\Filament\Resources\PerceptionResource\Pages;

use App\Filament\Actions\CatalogStatusAction;
use App\Filament\Resources\PerceptionResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewPerception extends ViewRecord
{
    protected static string $resource = PerceptionResource::class;

    /**
     * Obtiene las acciones que se mostrarán en el encabezado de la página de visualización.
     */
    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->label('Editar')
                ->icon('heroicon-o-pencil-square')
                ->color('primary'),

            ActionGroup::make([
                CatalogStatusAction::duplicate(Action::class),
                CatalogStatusAction::make(Action::class),
            ])
                ->label('Más acciones')
                ->icon('heroicon-m-ellipsis-vertical')
                ->color('gray')
                ->button(),
        ];
    }

    /**
     * Obtiene los gestores de relaciones que se mostrarán en la página de visualización.
     */
    public function getRelationManagers(): array
    {
        return [
            PerceptionResource\RelationManagers\EmployeePerceptionsRelationManager::class,
            PerceptionResource\RelationManagers\AuditsRelationManager::class,
        ];
    }
}
