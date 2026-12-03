<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\SpecialDayResource\Pages;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SpecialDay;
use App\Services\SpecialDayService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Catálogo de días especiales (temporal, lluvia): las llegadas tarde de ese día no cuentan como atraso. */
class SpecialDayResource extends Resource
{
    use UsesNavigationLayout;

    protected static ?string $model = SpecialDay::class;

    protected static ?string $navigationGroup = 'Catálogos';

    protected static ?string $navigationLabel = 'Días especiales';

    protected static ?string $label = 'Día especial';

    protected static ?string $pluralLabel = 'Días especiales';

    protected static ?string $slug = 'dias-especiales';

    protected static ?string $navigationIcon = 'heroicon-o-cloud';

    protected static ?int $navigationSort = 6;

    public static function form(Form $form): Form
    {
        return $form->schema([
            DatePicker::make('date')
                ->label('Fecha')
                ->displayFormat('d/m/Y')
                ->native(false)
                ->closeOnDateSelection()
                ->maxDate(now()->addDays(30))
                ->required(),

            TextInput::make('reason')
                ->label('Motivo')
                ->placeholder('Ejemplo: Temporal, lluvia fuerte, ruta cortada')
                ->maxLength(255)
                ->required(),

            Select::make('company_id')
                ->label('Empresa')
                ->options(fn (): array => Company::active()->orderBy('name')->pluck('name', 'id')->all())
                ->default(fn (): ?int => Company::active()->count() === 1 ? Company::active()->value('id') : null)
                ->native(false)
                ->live()
                ->afterStateUpdated(fn ($set) => $set('branch_ids', []))
                ->visible(fn (): bool => Company::active()->count() > 1)
                ->required(),

            Select::make('branch_ids')
                ->label('Sucursales')
                ->multiple()
                ->options(fn ($get): array => Branch::query()
                    ->where('company_id', $get('company_id') ?: Company::active()->value('id'))
                    ->orderBy('name')->pluck('name', 'id')->all())
                ->placeholder('Toda la empresa')
                ->helperText('Vacío = rige para toda la empresa.')
                ->native(false),

            Textarea::make('notes')
                ->label('Observaciones')
                ->rows(2)
                ->maxLength(1000),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('date')->label('Fecha')->date('d/m/Y')->sortable()->weight('bold')
                    ->icon('heroicon-o-calendar')->iconColor('primary'),
                TextColumn::make('reason')->label('Motivo')->searchable()->wrap(),
                TextColumn::make('company.name')->label('Empresa')
                    ->visible(fn (): bool => Company::active()->count() > 1),
                TextColumn::make('scope')->label('Alcance')
                    ->state(fn (SpecialDay $record): string => $record->scopeLabel())
                    ->wrap(),
                TextColumn::make('notes')->label('Observaciones')->placeholder('Sin observaciones')->limit(60)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                EditAction::make()
                    ->label('Editar')
                    ->modalHeading('Editar día especial')
                    ->before(function (SpecialDay $record, EditAction $action): void {
                        $action->arguments(['previous_date' => $record->date->toDateString()]);
                    })
                    ->after(function (SpecialDay $record, array $arguments): void {
                        $service = app(SpecialDayService::class);
                        $result = $service->recalculate($record);

                        if (($arguments['previous_date'] ?? null) && $arguments['previous_date'] !== $record->date->toDateString()) {
                            $service->recalculate($record, $arguments['previous_date']);
                        }

                        static::notifyRecalculated($result);
                    }),
                DeleteAction::make()
                    ->label('Eliminar')
                    ->modalHeading('¿Eliminar día especial?')
                    ->modalDescription('Las llegadas tarde de ese día volverán a contar como atraso al recalcular las jornadas.')
                    ->modalSubmitActionLabel('Sí, eliminar')
                    ->after(function (SpecialDay $record): void {
                        static::notifyRecalculated(app(SpecialDayService::class)->recalculate($record));
                    }),
            ])
            ->defaultSort('date', 'desc')
            ->paginationPageOptions([10, 25, 50, 100])
            ->emptyStateHeading('No hay días especiales')
            ->emptyStateDescription('Cargar un día de temporal o lluvia para que las llegadas tarde de esa fecha no cuenten como atraso.')
            ->emptyStateIcon('heroicon-o-cloud');
    }

    /** Avisa cuántas jornadas se recalcularon y cuántas se omitieron por decisiones de RR.HH. o nómina. */
    public static function notifyRecalculated(array $result): void
    {
        Notification::make()
            ->title("{$result['recalculated']} jornada(s) recalculada(s)")
            ->body($result['skipped'] > 0 ? "{$result['skipped']} se omitieron por tener decisiones de RR.HH. o nómina generada." : null)
            ->success()
            ->send();
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSpecialDays::route('/')];
    }
}
