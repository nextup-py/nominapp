<?php

namespace App\Filament\Resources\MerchandiseProductResource\Pages;

use App\Filament\Resources\MerchandiseProductResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

/** Listado y alta/edición en modal de los productos de mercadería. */
class ManageMerchandiseProducts extends ManageRecords
{
    protected static string $resource = MerchandiseProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label('Importar desde Excel')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->authorize(fn () => MerchandiseProductResource::canCreate())
                ->url(fn () => MerchandiseProductResource::getUrl('import')),

            CreateAction::make()->label('Nuevo producto')->icon('heroicon-o-plus'),
        ];
    }
}
