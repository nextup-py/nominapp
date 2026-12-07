<?php

namespace App\Filament\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Historial de cambios de un catálogo auditable (quién cambió qué y cuándo). Cada modelo define
 * `formatAuditFieldsForPresentation()` para mostrar los valores legibles; las subclases fijan el texto del estado vacío.
 */
abstract class CatalogAuditsRelationManager extends RelationManager
{
    protected static string $relationship = 'audits';

    protected static ?string $recordTitleAttribute = 'id';

    /** Texto del estado vacío; lo fija cada subclase. */
    protected static string $emptyDescription = 'Las modificaciones aparecerán aquí.';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Historial de cambios';
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    /** Traduce el nombre del evento de Eloquent a español. */
    private function translateEvent(string $event): string
    {
        return match ($event) {
            'created' => 'Creado',
            'updated' => 'Modificado',
            'deleted' => 'Eliminado',
            'restored' => 'Restaurado',
            default => ucfirst($event),
        };
    }

    /** Devuelve el color semántico para cada tipo de evento. */
    private function eventColor(string $event): string
    {
        return match ($event) {
            'created' => 'success',
            'updated' => 'info',
            'deleted' => 'danger',
            'restored' => 'warning',
            default => 'gray',
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user')->orderBy('created_at', 'desc'))
            ->emptyStateHeading('Sin historial de cambios')
            ->emptyStateDescription(static::$emptyDescription)
            ->emptyStateIcon('heroicon-o-clock')
            ->defaultSort('created_at', 'desc')
            ->paginationPageOptions([10, 25, 50, 100])
            ->columns([
                TextColumn::make('user.name')
                    ->label('Usuario')
                    ->placeholder('Sistema')
                    ->searchable(),

                TextColumn::make('event')
                    ->label('Evento')
                    ->formatStateUsing(fn (string $state) => $this->translateEvent($state))
                    ->badge()
                    ->color(fn (string $state) => $this->eventColor($state)),

                TextColumn::make('created_at')
                    ->label('Fecha y hora')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('old_values')
                    ->label('Valores anteriores')
                    ->formatStateUsing(fn (Column $column, $record) => $this->getOwnerRecord()->formatAuditFieldsForPresentation($column->getName(), $record))
                    ->html()
                    ->wrap(),

                TextColumn::make('new_values')
                    ->label('Nuevos valores')
                    ->formatStateUsing(fn (Column $column, $record) => $this->getOwnerRecord()->formatAuditFieldsForPresentation($column->getName(), $record))
                    ->html()
                    ->wrap(),
            ])
            ->filters([])
            ->headerActions([])
            ->actions([])
            ->bulkActions([]);
    }
}
