<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\MerchandiseProductResource\Pages;
use App\Models\MerchandiseProduct;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** Catálogo de productos de retiros de mercadería: alta manual o importación desde Excel. */
class MerchandiseProductResource extends Resource
{
    use UsesNavigationLayout;

    protected static ?string $model = MerchandiseProduct::class;

    protected static ?string $navigationGroup = 'Catálogos';

    protected static ?string $navigationLabel = 'Productos de mercadería';

    protected static ?string $label = 'Producto';

    protected static ?string $pluralLabel = 'Productos de mercadería';

    protected static ?string $slug = 'productos-mercaderia';

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?int $navigationSort = 7;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('code')
                ->label('Código')
                ->placeholder('Ej: A-01')
                ->required()
                ->maxLength(50)
                ->unique(ignoreRecord: true)
                ->validationMessages(['unique' => 'Ya existe un producto con ese código.']),
            TextInput::make('name')->label('Producto')->required()->maxLength(255),
            Textarea::make('description')->label('Descripción')->rows(2)->maxLength(1000),
            TextInput::make('price')
                ->label('Precio unitario')
                ->numeric()
                ->required()
                ->minValue(1)
                ->prefix('Gs.')
                ->helperText('Los retiros ya armados conservan el precio con el que se cargaron.'),
            Toggle::make('is_active')
                ->label('Activo')
                ->helperText('Los productos inactivos no se ofrecen al armar retiros; los ya retirados se conservan.')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Código')->searchable()->sortable(),
                TextColumn::make('name')->label('Producto')->searchable()->sortable()->wrap(),
                TextColumn::make('price')->label('Precio')->money('PYG', locale: 'es_PY')->sortable(),
                TextColumn::make('items_count')->label('Retiros')->counts('items')->sortable(),
                TextColumn::make('is_active')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Activo' : 'Inactivo')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Estado')->placeholder('Todos')->trueLabel('Activos')->falseLabel('Inactivos')->default(true),
            ])
            ->actions([
                EditAction::make()->label('Editar')->icon('heroicon-o-pencil-square')->color('primary'),
                DeleteAction::make()
                    ->label('Eliminar')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (MerchandiseProduct $record): bool => $record->deletionBlocker() === null)
                    ->modalHeading('¿Eliminar producto?')
                    ->modalSubmitActionLabel('Sí, eliminar')
                    ->before(function (MerchandiseProduct $record, DeleteAction $action): void {
                        if ($blocker = $record->deletionBlocker()) {
                            Notification::make()->danger()->title('No se puede eliminar')->body($blocker)->send();
                            $action->halt();
                        }
                    }),
            ])
            ->defaultSort('name')
            ->paginationPageOptions([10, 25, 50, 100])
            ->emptyStateHeading('Sin productos')
            ->emptyStateDescription('Cargar los productos a mano o importarlos desde un Excel para elegirlos al armar un retiro.')
            ->emptyStateIcon('heroicon-o-cube');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageMerchandiseProducts::route('/'),
            'import' => Pages\ImportMerchandiseProducts::route('/importar'),
        ];
    }
}
