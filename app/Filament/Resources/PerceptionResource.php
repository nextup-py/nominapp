<?php

namespace App\Filament\Resources;

use App\Filament\Actions\CatalogAssignmentActions;
use App\Filament\Actions\CatalogStatusAction;
use App\Filament\Actions\CatalogValueChangeFields;
use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\PerceptionResource\Pages;
use App\Models\Perception;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists\Components\Section as InfoSection;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** Gestiona el catálogo de percepciones salariales y no salariales. */
class PerceptionResource extends Resource
{
    use UsesNavigationLayout;

    protected static ?string $model = Perception::class;

    protected static ?string $navigationGroup = 'Catálogos';

    protected static ?string $navigationLabel = 'Percepciones';

    protected static ?string $label = 'Percepción';

    protected static ?string $pluralLabel = 'Percepciones';

    protected static ?string $slug = 'percepciones';

    protected static ?string $navigationIcon = 'heroicon-o-plus-circle';

    protected static ?string $recordTitleAttribute = 'name';

    protected static int $globalSearchResultsLimit = 8;

    protected static ?int $navigationSort = 1;

    /**
     * Campos de la búsqueda global: nombre y código.
     *
     * @return array<int, string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'code'];
    }

    /**
     * Detalle de cada resultado: código, tipo y, si corresponde, que está inactiva.
     *
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(\Illuminate\Database\Eloquent\Model $record): array
    {
        return array_filter([
            'Código' => $record->code,
            'Tipo' => Perception::getTypeLabels()[$record->type] ?? null,
            'Estado' => $record->is_active ? null : 'Inactiva',
        ]);
    }

    /**
     * Define el formulario para crear y editar percepciones.
     */
    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Información General')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre')
                            ->placeholder('Ejemplo: Bonificación por Desempeño')
                            ->required()
                            ->maxLength(60)
                            ->live(onBlur: true)
                            ->hint(fn (?string $state, ?Perception $record): ?string => Perception::similarNameHint($state, $record?->id))
                            ->hintColor('warning')
                            ->columnSpan(1),

                        TextInput::make('code')
                            ->label('Código')
                            ->placeholder('Ejemplo: BON-DES')
                            ->required()
                            ->maxLength(10)
                            ->unique(ignoreRecord: true)
                            ->validationMessages(['unique' => 'Ya existe un registro con este código.'])
                            ->disabled(fn (?Perception $record): bool => $record?->isCodeLocked() ?? false)
                            ->dehydrated(fn (?Perception $record): bool => ! ($record?->isCodeLocked() ?? false))
                            ->helperText(fn (?Perception $record): ?string => $record?->isCodeLocked() ? $record->codeLockReason() : null)
                            ->columnSpan(1),

                        Textarea::make('description')
                            ->label('Descripción')
                            ->placeholder('Ejemplo: Bonificación por Desempeño otorgada trimestralmente según evaluación de desempeño')
                            ->maxLength(255)
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Section::make('Configuración de Cálculo')
                    ->schema([
                        Select::make('calculation')
                            ->label('Tipo de Cálculo')
                            ->options([
                                'fixed' => 'Monto Fijo',
                                'percentage' => 'Porcentaje del Salario',
                            ])
                            ->default('fixed')
                            ->native(false)
                            ->live()
                            ->required()
                            ->columnSpan(1),

                        TextInput::make('amount')
                            ->label('Monto Fijo')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(999999999.99)
                            ->step(1)
                            ->prefix('₲')
                            ->visible(fn (Get $get) => $get('calculation') === 'fixed')
                            ->required(fn (Get $get) => $get('calculation') === 'fixed')
                            ->helperText('Monto que se suma en cada nómina. Para cambiarlo a quienes ya lo tienen, usar «Ajustar montos» del listado.')
                            ->columnSpan(1),

                        TextInput::make('percent')
                            ->label('Porcentaje')
                            ->numeric()
                            ->minValue(0.01)
                            ->maxValue(100)
                            ->step(0.01)
                            ->suffix('%')
                            ->visible(fn (Get $get) => $get('calculation') === 'percentage')
                            ->required(fn (Get $get) => $get('calculation') === 'percentage')
                            ->helperText('Del salario base.')
                            ->columnSpan(1),
                    ])
                    ->columns(2),

                Section::make('Alcance del cambio')
                    ->schema(CatalogValueChangeFields::make())
                    ->visible(fn (?\Illuminate\Database\Eloquent\Model $record): bool => $record !== null && $record->currentAssignmentsCount() > 0),

                Section::make('Configuración Adicional')
                    ->schema([
                        Select::make('type')
                            ->label('Tipo de percepción')
                            ->options(Perception::getTypeOptions())
                            ->default('salary')
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(function (Set $set, ?string $state) {
                                $forced = Perception::getAffectsIpsForType($state ?? 'other');
                                if ($forced !== null) {
                                    $set('affects_ips', $forced);
                                }
                            })
                            ->required()
                            ->helperText('Los tipos Salarial, Viáticos y Subsidio fijan si afecta IPS; solo «Otro» lo deja elegir.')
                            ->columnSpanFull(),

                        Toggle::make('affects_ips')
                            ->label('Afecta IPS')
                            
                            ->default(true)
                            ->inline(false)
                            ->disabled(fn (Get $get) => $get('type') !== 'other')
                            ->columnSpan(1),

                        Toggle::make('is_active')
                            ->label('Activa')
                            ->helperText(fn (?Perception $record): string => $record && $record->is_active && $record->deactivationBlockers() !== []
                                ? ucfirst($record->deactivationBlockersSummary()).'.'
                                : 'Las inactivas no se ofrecen al asignar a empleados.')
                            ->default(true)
                            ->inline(false)
                            ->disabled(fn (?Perception $record): bool => $record !== null && $record->is_active && $record->deactivationBlockers() !== [])
                            ->columnSpan(1),
                    ])
                    ->columns(2),
            ]);
    }

    /**
     * Define la tabla para listar percepciones.
     */
    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Código')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->copyMessage('Código copiado')
                    ->weight('bold'),

                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                TextColumn::make('type')
                    ->label('Percepción')
                    ->formatStateUsing(fn ($state) => Perception::getTypeLabels()[$state] ?? $state)
                    ->badge()
                    ->color(fn ($state) => Perception::getTypeColors()[$state] ?? 'gray')
                    ->sortable(),

                TextColumn::make('calculation')
                    ->label('Cálculo')
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'fixed' => 'Fijo',
                        'percentage' => 'Porcentaje',
                        default => '-',
                    })
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'fixed' => 'primary',
                        'percentage' => 'info',
                        default => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('amount')
                    ->label('Monto')
                    ->money('PYG', locale: 'es_PY')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('percent')
                    ->label('Porcentaje')
                    ->formatStateUsing(fn ($state) => Perception::formatPercent($state))
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('affects_ips')
                    ->label('IPS')
                    ->formatStateUsing(fn ($state) => $state ? 'Afecta IPS' : 'No afecta')
                    ->badge()
                    ->color(fn ($state) => $state ? 'success' : 'gray')
                    ->sortable(),

                TextColumn::make('is_active')
                    ->label('Estado')
                    ->formatStateUsing(fn ($state) => $state ? 'Activa' : 'Inactiva')
                    ->badge()
                    ->color(fn ($state) => $state ? 'success' : 'gray')
                    ->sortable(),

                TextColumn::make('active_employees_count')
                    ->label('Empleados')
                    ->counts('activeEmployees')
                    ->badge()
                    ->color('info')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Creado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label('Actualizado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Tipo de percepción')
                    ->options(Perception::getTypeLabels())
                    ->native(false),

                SelectFilter::make('calculation')
                    ->label('Tipo de Cálculo')
                    ->options([
                        'fixed' => 'Monto Fijo',
                        'percentage' => 'Porcentaje',
                    ])
                    ->native(false),

                TernaryFilter::make('affects_ips')
                    ->label('Afecta IPS')
                    ->placeholder('Todos')
                    ->trueLabel('Afecta IPS')
                    ->falseLabel('No Afecta IPS')
                    ->native(false),

            ])
            ->actions([
                ActionGroup::make([
                    CatalogAssignmentActions::assign('percepciones'),
                    CatalogAssignmentActions::remove('percepciones'),
                    CatalogAssignmentActions::adjust('percepciones'),
                    CatalogStatusAction::duplicate(Action::class),
                    CatalogStatusAction::make(Action::class),
                ]),
            ])
            ->bulkActions([])
            ->emptyStateHeading('No hay percepciones registradas')
            ->emptyStateDescription('Comienza a agregar percepciones para gestionar los adicionales en los salarios de los empleados.')
            ->emptyStateIcon('heroicon-o-plus-circle');
    }

    /**
     * Define el infolist para visualizar una percepción.
     */
    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                InfoSection::make('Información General')
                    ->schema([
                        TextEntry::make('code')
                            ->label('Código')
                            ->badge()
                            ->color('gray')
                            ->copyable()
                            ->copyMessage('Código copiado'),

                        TextEntry::make('name')
                            ->label('Nombre'),

                        TextEntry::make('description')
                            ->label('Descripción')
                            ->placeholder('Sin descripción')
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->collapsible(),

                InfoSection::make('Configuración de Cálculo')
                    ->schema([
                        TextEntry::make('calculation')
                            ->label('Tipo de Cálculo')
                            ->badge()
                            ->formatStateUsing(fn ($state) => match ($state) {
                                'fixed' => 'Monto Fijo',
                                'percentage' => 'Porcentaje del Salario',
                                default => '-',
                            })
                            ->color(fn ($state) => match ($state) {
                                'fixed' => 'primary',
                                'percentage' => 'info',
                                default => 'gray',
                            }),

                        TextEntry::make('amount')
                            ->label('Monto Fijo')
                            ->money('PYG', locale: 'es_PY')
                            ->placeholder('-')
                            ->visible(fn (Perception $record) => $record->calculation === 'fixed'),

                        TextEntry::make('percent')
                            ->label('Porcentaje')
                            ->formatStateUsing(fn ($state) => $state ? number_format($state, 2).'%' : '-')
                            ->visible(fn (Perception $record) => $record->calculation === 'percentage'),
                    ])
                    ->columns(2)
                    ->collapsible(),

                InfoSection::make('Configuración Adicional')
                    ->schema([
                        TextEntry::make('type')
                            ->label('Tipo de percepción')
                            ->badge()
                            ->formatStateUsing(fn ($state) => Perception::getTypeLabels()[$state] ?? $state)
                            ->color(fn ($state) => Perception::getTypeColors()[$state] ?? 'gray'),

                        TextEntry::make('affects_ips')
                            ->label('Afecta IPS')
                            ->badge()
                            ->formatStateUsing(fn ($state) => $state ? 'Sí' : 'No')
                            ->color(fn ($state) => $state ? 'success' : 'gray'),

                        TextEntry::make('is_active')
                            ->label('Estado')
                            ->badge()
                            ->formatStateUsing(fn ($state) => $state ? 'Activa' : 'Inactiva')
                            ->color(fn ($state) => $state ? 'success' : 'gray'),
                    ])
                    ->columns(3)
                    ->collapsible(),

                InfoSection::make('Auditoría')
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('Creado')
                            ->dateTime('d/m/Y H:i'),

                        TextEntry::make('updated_at')
                            ->label('Última Actualización')
                            ->dateTime('d/m/Y H:i'),
                    ])
                    ->columns(2)
                    ->collapsible(),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPerceptions::route('/'),
            'create' => Pages\CreatePerception::route('/create'),
            'view' => Pages\ViewPerception::route('/{record}'),
            'edit' => Pages\EditPerception::route('/{record}/edit'),
        ];
    }
}
