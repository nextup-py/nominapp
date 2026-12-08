<?php

namespace App\Filament\Resources\MerchandiseWithdrawalResource\RelationManagers;

use App\Models\MerchandiseProduct;
use App\Models\MerchandiseWithdrawal;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Gestiona los productos (ítems) de un retiro de mercadería.
 *
 * Calcula el subtotal automáticamente (precio × cantidad) y actualiza
 * el total_amount del retiro al crear, editar o eliminar un ítem.
 */
class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Productos';

    public function isReadOnly(): bool
    {
        /** @var MerchandiseWithdrawal $withdrawal */
        $withdrawal = $this->getOwnerRecord();

        return ! $withdrawal->isPending();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Producto')
                    ->compact()
                    ->icon('heroicon-o-cube')
                    ->schema([
                        Select::make('merchandise_product_id')
                            ->label('Producto del catálogo')
                            ->placeholder('Buscar por código o nombre (opcional)')
                            ->options(fn (): array => MerchandiseProduct::active()->orderBy('name')->limit(200)->get()->mapWithKeys(fn (MerchandiseProduct $p) => [$p->id => $p->optionLabel()])->all())
                            ->getSearchResultsUsing(fn (string $search): array => MerchandiseProduct::active()
                                ->where(fn ($q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                                ->orderBy('name')->limit(50)->get()
                                ->mapWithKeys(fn (MerchandiseProduct $p) => [$p->id => $p->optionLabel()])->all())
                            ->getOptionLabelUsing(fn ($value): ?string => MerchandiseProduct::find($value)?->optionLabel())
                            ->searchable()
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                $product = $state ? MerchandiseProduct::active()->find($state) : null;

                                if (! $product) {
                                    return;
                                }

                                $set('code', $product->code);
                                $set('name', $product->name);
                                $set('description', $product->description);
                                $set('price', (float) $product->price);
                                $set('subtotal', (int) ($get('quantity') ?: 1) * (float) $product->price);
                            })
                            ->helperText('Completa código, nombre y precio; quedan editables y el ítem conserva su propio precio.')
                            ->columnSpanFull(),

                        TextInput::make('code')
                            ->label('Código')
                            ->placeholder('Ej: PROD-001')
                            ->maxLength(50),

                        TextInput::make('name')
                            ->label('Nombre del Producto')
                            ->required()
                            ->maxLength(255)
                            ->columnSpan(2),

                        Textarea::make('description')
                            ->label('Descripción')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])
                    ->columns(3),

                Section::make('Precio')
                    ->compact()
                    ->icon('heroicon-o-banknotes')
                    ->schema([
                        TextInput::make('price')
                            ->label('Precio Unitario')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->prefix('Gs.')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => $set('subtotal', (int) $get('quantity') * (float) $get('price'))
                            ),

                        TextInput::make('quantity')
                            ->label('Cantidad')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->default(1)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => $set('subtotal', (int) $get('quantity') * (float) $get('price'))
                            ),

                        TextInput::make('subtotal')
                            ->label('Subtotal')
                            ->numeric()
                            ->prefix('Gs.')
                            ->disabled()
                            ->dehydrated(),
                    ])
                    ->columns(3),
            ])
            ->columns(1);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('code')
                    ->label('Código')
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('name')
                    ->label('Producto')
                    ->wrap()
                    ->searchable(),

                TextColumn::make('price')
                    ->label('Precio Unit.')
                    ->money('PYG', locale: 'es_PY'),

                TextColumn::make('quantity')
                    ->label('Cant.')
                    ->alignCenter(),

                TextColumn::make('subtotal')
                    ->label('Subtotal')
                    ->money('PYG', locale: 'es_PY')
                    ->weight(\Filament\Support\Enums\FontWeight::Bold),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Agregar Producto')
                    ->modalHeading('Agregar Producto')
                    ->modalSubmitActionLabel('Agregar')
                    ->after(fn () => $this->recalculateTotal()),
            ])
            ->actions([
                EditAction::make()
                    ->label('Editar')
                    ->icon('heroicon-o-pencil-square')
                    ->color('primary')
                    ->modalHeading('Editar Producto')
                    ->after(fn () => $this->recalculateTotal()),
                DeleteAction::make()
                    ->label('Eliminar')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->modalHeading('¿Eliminar ítem?')
                    ->modalDescription('¿Está seguro? Se eliminará el producto del retiro.')
                    ->modalSubmitActionLabel('Sí, eliminar')
                    ->after(fn () => $this->recalculateTotal()),
            ])
            ->paginated(false)
            ->emptyStateHeading('Sin productos')
            ->emptyStateDescription('Agregue los productos del retiro antes de aprobarlo.')
            ->emptyStateIcon('heroicon-o-cube');
    }

    /**
     * Recalcula total_amount del retiro sumando los subtotales de todos sus ítems.
     */
    private function recalculateTotal(): void
    {
        /** @var MerchandiseWithdrawal $withdrawal */
        $withdrawal = $this->getOwnerRecord();
        $total = $withdrawal->items()->sum('subtotal');
        $withdrawal->update(['total_amount' => $total]);
    }
}
