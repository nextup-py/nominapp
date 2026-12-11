<?php

namespace App\Filament\Resources\WarningResource\Pages;

use App\Filament\Actions\WarningActions;
use App\Filament\Resources\WarningResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/** Página de visualización de una amonestación. */
class ViewWarning extends ViewRecord
{
    protected static string $resource = WarningResource::class;

    /**
     * Define las acciones del encabezado de la página de detalle.
     *
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->label('Editar')
                ->icon('heroicon-o-pencil-square')
                ->color('primary'),

            ActionGroup::make([
                Action::make('export_pdf')
                    ->label('Descargar PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->url(fn () => route('warnings.pdf', $this->record))
                    ->openUrlInNewTab(),

                Action::make('download_signed')
                    ->label('Documento firmado')
                    ->icon('heroicon-o-paper-clip')
                    ->color('success')
                    ->visible(fn () => filled($this->record->document_path))
                    ->url(fn () => route('warnings.signed', $this->record))
                    ->openUrlInNewTab(),

                (new WarningActions(Action::class))->cancel(),
            ])
                ->label('Más acciones')
                ->icon('heroicon-m-ellipsis-vertical')
                ->color('gray')
                ->button(),
        ];
    }
}
