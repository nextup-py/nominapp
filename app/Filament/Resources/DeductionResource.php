<?php

namespace App\Filament\Resources;

use App\Filament\Actions\CatalogAssignmentActions;
use App\Filament\Actions\CatalogStatusAction;
use App\Filament\Actions\CatalogValueChangeFields;
use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\DeductionResource\Pages;
use App\Models\Deduction;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists\Components\IconEntry;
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

/** Gestiona el catálogo de deducciones salariales. */
class DeductionResource extends Resource
{
    use UsesNavigationLayout;

    protected static ?string $model = Deduction::class;

    protected static ?string $navigationGroup = 'Catálogos';

    protected static ?string $navigationLabel = 'Deducciones';

    protected static ?string $label = 'Deducción';

    protected static ?string $pluralLabel = 'Deducciones';

    protected static ?string $slug = 'deducciones';

    protected static ?string $navigationIcon = 'heroicon-o-minus-circle';

    protected static ?string $recordTitleAttribute = 'name';

    protected static int $globalSearchResultsLimit = 8;

    protected static ?int $navigationSort = 2;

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
            'Tipo' => Deduction::getTypeLabels()[$record->type] ?? null,
            'Estado' => $record->is_active ? null : 'Inactiva',
        ]);
    }

    /**
     * Define el formulario para crear y editar deducciones.
     */
    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Información General')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre')
                            ->placeholder('Ejemplo: Aporte Obrero IPS')
                            ->required()
                            ->maxLength(60)
                            ->live(onBlur: true)
                            ->hint(fn (?string $state, ?Deduction $record): ?string => Deduction::similarNameHint($state, $record?->id))
                            ->hintColor('warning')
                            ->columnSpan(1),

                        TextInput::make('code')
                            ->label('Código')
                            ->placeholder('Ejemplo: IPS001')
                            ->required()
                            ->maxLength(10)
                            ->unique(ignoreRecord: true)
                            ->validationMessages(['unique' => 'Ya existe un registro con este código.'])
                            ->disabled(fn (?Deduction $record): bool => $record?->isCodeLocked() ?? false)
                            ->dehydrated(fn (?Deduction $record): bool => ! ($record?->isCodeLocked() ?? false))
                            ->helperText(fn (?Deduction $record): ?string => $record?->isCodeLocked() ? $record->codeLockReason() : null)
                            ->columnSpan(1),

                        Select::make('type')
                            ->label('Tipo')
                            ->options(Deduction::getTypeOptions())
                            ->default('legal')
                            ->native(false)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (string $state, Set $set) {
                                $set('apply_judicial_limit', $state === 'judicial');
                            })
                            ->columnSpan(1),

                        Textarea::make('description')
                            ->label('Descripción')
                            ->placeholder('Ejemplo: Aporte del 9% del salario bruto cotizable (Art. 17 Ley 430/73)')
                            ->maxLength(255)
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(3),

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
                            ->rules([
                                fn (?Deduction $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                                    if ($record?->isConfiguredIps() && $value !== 'percentage') {
                                        $fail('La deducción de IPS de la configuración de nómina debe calcularse como porcentaje del salario.');
                                    }
                                },
                            ])
                            ->columnSpan(1),

                        TextInput::make('amount')
                            ->label('Monto Fijo')
                            ->numeric()
                            ->minValue(fn (Get $get) => $get('type') !== 'loan' ? 1 : null)
                            ->maxValue(999999999)
                            ->step(1)
                            ->prefix('₲')
                            ->visible(fn (Get $get) => $get('calculation') === 'fixed')
                            ->required(fn (Get $get) => $get('calculation') === 'fixed' && $get('type') !== 'loan')
                            ->helperText(fn (Get $get) => $get('type') === 'loan'
                                ? 'Dejar vacío: el monto se fija por cada cuota o adelanto.'
                                : 'Monto que se descontará en cada nómina. Para cambiarlo a quienes ya lo tienen, usar «Ajustar montos» del listado.')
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
                            ->hint(function (Get $get, ?Deduction $record): ?string {
                                if (! $record?->isConfiguredIps()) {
                                    return null;
                                }

                                $rate = app(\App\Settings\PayrollSettings::class)->ips_employee_rate;

                                return (float) $get('percent') !== (float) $rate ? "La configuración de nómina define el aporte IPS en {$rate} %" : null;
                            })
                            ->hintColor('warning')
                            ->columnSpan(1),
                    ])
                    ->columns(2),

                Section::make('Alcance del cambio')
                    ->schema(CatalogValueChangeFields::make())
                    ->visible(fn (?\Illuminate\Database\Eloquent\Model $record): bool => $record !== null && $record->currentAssignmentsCount() > 0),

                Section::make('Configuración Adicional')
                    ->schema([
                        Toggle::make('apply_judicial_limit')
                            ->label('Aplicar tope legal (Art. 245 CLT)')
                            ->helperText('Limita el embargo al 25% del excedente del salario mínimo. Desactivar para prestaciones alimentarias.')
                            ->default(false)
                            ->inline(false)
                            ->visible(fn (Get $get) => $get('type') === 'judicial')
                            ->columnSpanFull(),

                        Toggle::make('is_mandatory')
                            ->label('Deducción Obligatoria')
                            ->helperText(fn (?Deduction $record) => $record?->isSystem()
                                ? 'Deducción de sistema: la genera el módulo correspondiente por evento y no puede ser obligatoria.'
                                : ($record?->is_mandatory && $record->is_active
                                    ? 'Se asigna sola a los empleados nuevos. Hay '.app(\App\Services\CatalogAssignmentService::class)->missingEmployeesCount($record).' empleado(s) activo(s) sin ella: usar «Aplicar a los que faltan» en el listado.'
                                    : 'Se asigna sola a los empleados nuevos; a los existentes hay que aplicarla con «Aplicar a los que faltan».'))
                            ->default(false)
                            ->inline(false)
                            ->live()
                            ->disabled(fn (?Deduction $record) => $record?->isSystem() ?? false)
                            ->dehydrated(fn (?Deduction $record) => ! ($record?->isSystem() ?? false))
                            ->columnSpan(1),

                        Toggle::make('confirm_mandatory')
                            ->label('Confirmo que se asignará a cada empleado nuevo')
                            ->helperText(fn (Get $get): string => $get('calculation') === 'fixed' && filled($get('amount'))
                                ? 'Cada empleado nuevo tendrá este descuento de Gs. '.number_format((float) $get('amount'), 0, ',', '.').' por nómina. A los empleados actuales no se les asigna sola.'
                                : 'Cada empleado nuevo tendrá este descuento desde su alta. A los empleados actuales no se les asigna sola.')
                            ->accepted()
                            ->validationMessages(['accepted' => 'Confirmar la asignación automática o desmarcar «Deducción Obligatoria».'])
                            ->dehydrated(false)
                            ->inline(false)
                            ->visible(fn (Get $get, ?Deduction $record): bool => (bool) $get('is_mandatory') && ! ($record?->is_mandatory) && ! ($record?->isSystem() ?? false))
                            ->columnSpanFull(),

                        Toggle::make('is_active')
                            ->label('Activa')
                            ->helperText(fn (?Deduction $record): string => $record && $record->is_active && $record->deactivationBlockers() !== []
                                ? ucfirst($record->deactivationBlockersSummary()).'.'
                                : 'Las inactivas no se ofrecen al asignar a empleados.')
                            ->default(true)
                            ->inline(false)
                            ->disabled(fn (?Deduction $record): bool => $record !== null && $record->is_active && $record->deactivationBlockers() !== [])
                            ->columnSpan(1),
                    ])
                    ->columns(2),
            ]);
    }

    /**
     * Define la tabla para listar deducciones.
     */
    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (\Illuminate\Database\Eloquent\Builder $query) => $query
                ->addSelect('deductions.*')
                ->selectRaw("(SELECT COUNT(*) FROM employees WHERE employees.status = 'active' AND NOT EXISTS (SELECT 1 FROM employee_deductions WHERE employee_deductions.employee_id = employees.id AND employee_deductions.deduction_id = deductions.id AND (employee_deductions.end_date IS NULL OR employee_deductions.end_date >= CURDATE()))) AS missing_employees_count"))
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
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Deduction::getTypeLabels()[$state] ?? $state)
                    ->color(fn ($state) => Deduction::getTypeColors()[$state] ?? 'gray')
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
                    ->formatStateUsing(fn ($state) => Deduction::formatPercent($state))
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('is_mandatory')
                    ->label('Obligatoria')
                    ->formatStateUsing(fn ($state) => $state ? 'Obligatoria' : 'Opcional')
                    ->badge()
                    ->color(fn ($state) => $state ? 'warning' : 'gray')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('missing_employees_count')
                    ->label('Sin asignar')
                    ->state(fn (Deduction $record): ?int => $record->is_mandatory && $record->is_active && ! $record->isSystem()
                        ? (int) ($record->missing_employees_count ?? app(\App\Services\CatalogAssignmentService::class)->missingEmployeesCount($record))
                        : null)
                    ->placeholder('—')
                    ->badge()
                    ->color(fn (?int $state): string => $state ? 'warning' : 'success')
                    ->tooltip('Empleados activos que no tienen esta deducción obligatoria. «Aplicar a los que faltan» la asigna.')
                    ->toggleable(),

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
                    ->label('Tipo de Deducción')
                    ->options(Deduction::getTypeLabels())
                    ->native(false),

                SelectFilter::make('calculation')
                    ->label('Tipo de Cálculo')
                    ->options([
                        'fixed' => 'Monto Fijo',
                        'percentage' => 'Porcentaje',
                    ])
                    ->native(false),

                TernaryFilter::make('is_mandatory')
                    ->label('Obligatorio')
                    ->placeholder('Todos')
                    ->trueLabel('Obligatorios')
                    ->falseLabel('No Obligatorios')
                    ->native(false),

            ])
            ->actions([
                ActionGroup::make([
                    CatalogAssignmentActions::applyMissing(),
                    CatalogAssignmentActions::assign('deducciones'),
                    CatalogAssignmentActions::remove('deducciones'),
                    CatalogAssignmentActions::adjust('deducciones'),
                    CatalogStatusAction::duplicate(Action::class),
                    CatalogStatusAction::make(Action::class),
                ]),
            ])
            ->bulkActions([])
            ->emptyStateHeading('No hay deducciones registradas')
            ->emptyStateDescription('Comienza a agregar deducciones para gestionar los descuentos en los salarios de los empleados.')
            ->emptyStateIcon('heroicon-o-minus-circle');
    }

    /**
     * Define el infolist para visualizar una deducción.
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

                        TextEntry::make('type')
                            ->label('Tipo')
                            ->badge()
                            ->formatStateUsing(fn ($state) => Deduction::getTypeLabels()[$state] ?? $state)
                            ->color(fn ($state) => Deduction::getTypeColors()[$state] ?? 'gray'),

                        TextEntry::make('description')
                            ->label('Descripción')
                            ->placeholder('Sin descripción')
                            ->columnSpanFull(),
                    ])
                    ->columns(3)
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
                            ->visible(fn (Deduction $record) => $record->calculation === 'fixed'),

                        TextEntry::make('percent')
                            ->label('Porcentaje')
                            ->formatStateUsing(fn ($state) => $state ? number_format($state, 2).'%' : '-')
                            ->visible(fn (Deduction $record) => $record->calculation === 'percentage'),
                    ])
                    ->columns(2)
                    ->collapsible(),

                InfoSection::make('Configuración Adicional')
                    ->schema([
                        IconEntry::make('apply_judicial_limit')
                            ->label('Tope legal Art. 245 CLT')
                            ->boolean()
                            ->trueIcon('heroicon-o-check-circle')
                            ->falseIcon('heroicon-o-minus-circle')
                            ->trueColor('warning')
                            ->falseColor('gray')
                            ->visible(fn (Deduction $record) => $record->type === 'judicial')
                            ->columnSpanFull(),

                        TextEntry::make('is_mandatory')
                            ->label('Obligatoria')
                            ->badge()
                            ->formatStateUsing(fn ($state) => $state ? 'Obligatoria' : 'Opcional')
                            ->color(fn ($state) => $state ? 'warning' : 'gray'),

                        TextEntry::make('is_active')
                            ->label('Estado')
                            ->badge()
                            ->formatStateUsing(fn ($state) => $state ? 'Activa' : 'Inactiva')
                            ->color(fn ($state) => $state ? 'success' : 'gray'),
                    ])
                    ->columns(2)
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
            'index' => Pages\ListDeductions::route('/'),
            'create' => Pages\CreateDeduction::route('/create'),
            'view' => Pages\ViewDeduction::route('/{record}'),
            'edit' => Pages\EditDeduction::route('/{record}/edit'),
        ];
    }
}
