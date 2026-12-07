<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\HolidayResource\Pages;
use App\Models\AttendanceDay;
use App\Models\Branch;
use App\Models\Holiday;
use App\Services\HolidayService;
use App\Services\HolidayWorkforce;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkActionGroup;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\DeleteBulkAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class HolidayResource extends Resource
{
    use UsesNavigationLayout;

    protected static ?string $model = Holiday::class;

    protected static ?string $navigationGroup = 'Catálogos';

    protected static ?string $navigationLabel = 'Feriados';

    protected static ?string $label = 'Feriado';

    protected static ?string $pluralLabel = 'Feriados';

    protected static ?string $slug = 'feriados';

    protected static ?string $navigationIcon = 'heroicon-o-calendar';

    protected static ?int $navigationSort = 4;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Información del Feriado')
                    ->schema([
                        DatePicker::make('date')
                            ->label('Fecha')
                            ->placeholder('Seleccione la fecha del feriado')
                            ->displayFormat('d/m/Y')
                            ->native(false)
                            ->closeOnDateSelection()
                            ->live()
                            ->rules([
                                fn (Get $get, ?Holiday $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                                    $conflict = Holiday::conflictFor($value, $get('branch_ids'), $record?->id);

                                    if ($conflict !== null) {
                                        $fail("Ya hay un feriado ese día para {$conflict->branchesLabel()}: «{$conflict->name}». Cada sucursal tiene a lo sumo un feriado por día.");
                                    }
                                },
                            ])
                            ->required()
                            ->columnSpan(1),

                        Select::make('type')
                            ->label('Tipo')
                            ->options(Holiday::getTypeOptions())
                            ->default(Holiday::TYPE_FIXED)
                            ->native(false)
                            ->required()
                            ->helperText('Los fijos se copian solos al año siguiente; los móviles y los días no laborables hay que cargarlos a mano cada año.')
                            ->columnSpan(1),

                        TextInput::make('name')
                            ->label('Nombre')
                            ->placeholder('Ejemplo: Día de la Independencia')
                            ->required()
                            ->maxLength(255)
                            ->columnSpan(1),

                        Select::make('branch_ids')
                            ->label('Sucursales')
                            ->multiple()
                            ->options(fn (): array => Branch::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                            ->placeholder('Todas las sucursales')
                            ->helperText('Vacío = aplica a todas. Elegir sucursales solo si el feriado no rige en todas (por ejemplo, un feriado de otro país). Una fecha admite varios feriados mientras no compartan sucursales.')
                            ->native(false)
                            ->live()
                            ->columnSpanFull(),

                        Placeholder::make('impact')
                            ->label('Impacto en la asistencia')
                            ->content(fn (Get $get, ?Holiday $record): string => HolidayService::describeImpact(app(HolidayService::class)->impact($get('date'), $get('branch_ids'), $record)))
                            ->visible(fn (Get $get, ?Holiday $record): bool => self::changesAttendance($get, $record))
                            ->columnSpanFull(),

                        Toggle::make('confirm_recalculation')
                            ->label(fn (Get $get, ?Holiday $record): string => 'Confirmo que se rehacen '.app(HolidayService::class)->impact($get('date'), $get('branch_ids'), $record)['recalculable'].' jornada(s) ya calculadas')
                            ->dehydrated(false)
                            ->accepted()
                            ->validationMessages(['accepted' => 'Confirmar que se rehacen las jornadas ya calculadas.'])
                            ->visible(fn (Get $get, ?Holiday $record): bool => self::changesAttendance($get, $record) && app(HolidayService::class)->impact($get('date'), $get('branch_ids'), $record)['recalculable'] > 0)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ]);
    }

    /**
     * Indica si guardar el feriado cambia cómo se calcula alguna fecha: al crearlo siempre, y al editarlo solo si
     * cambia la fecha o las sucursales (cambiar el nombre o el tipo no rehace nada).
     */
    private static function changesAttendance(Get $get, ?Holiday $record): bool
    {
        if (blank($get('date'))) {
            return false;
        }

        if ($record === null) {
            return true;
        }

        $branches = fn (?array $ids): array => collect($ids)->filter()->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();

        return Carbon::parse($get('date'))->toDateString() !== $record->date->toDateString()
            || $branches($get('branch_ids')) !== $branches($record->branch_ids);
    }

    /** Avisa cuántas jornadas se rehicieron y cuántas se omitieron por nómina o decisiones de RR.HH. */
    public static function notifyRecalculated(array $result): void
    {
        if ($result['recalculated'] === 0 && $result['skipped'] === 0) {
            return;
        }

        Notification::make()
            ->title("{$result['recalculated']} jornada(s) recalculada(s)")
            ->body($result['skipped'] > 0 ? "{$result['skipped']} se omitieron por tener decisiones de RR.HH. o nómina generada." : null)
            ->success()
            ->send();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('date')
                    ->label('Fecha')
                    ->date('d/m/Y')
                    ->sortable()
                    ->searchable()
                    ->weight('bold')
                    ->icon('heroicon-o-calendar')
                    ->iconColor('primary'),

                TextColumn::make('name')
                    ->label('Nombre del Feriado')
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Holiday::getTypeLabels()[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => Holiday::getTypeColors()[$state] ?? 'gray')
                    ->sortable(),

                TextColumn::make('branch_ids')
                    ->label('Aplica a')
                    ->state(fn (Holiday $record): string => $record->branchesLabel())
                    ->color(fn (Holiday $record): string => empty($record->branch_ids) ? 'gray' : 'warning')
                    ->wrap()
                    ->visible(fn (): bool => Branch::query()->count() > 1),

                TextColumn::make('worked')
                    ->label('Trabajaron')
                    ->state(fn (Holiday $record): ?int => $record->date->lte(today())
                        ? AttendanceDay::whereDate('date', $record->date)->whereNotNull('check_in_time')->count()
                        : null)
                    ->placeholder('—')
                    ->tooltip('Empleados con marcación ese día (solo fechas ya pasadas)'),

                TextColumn::make('day_of_week')
                    ->label('Día')
                    ->getStateUsing(fn ($record) => ucfirst(Carbon::parse($record->date)->locale('es')->dayName))
                    ->badge()
                    ->color(fn ($record) => Carbon::parse($record->date)->isWeekend() ? 'success' : 'gray'),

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
                    ->label('Tipo')
                    ->options(Holiday::getTypeOptions()),

                Filter::make('upcoming')
                    ->label('Próximos Feriados')
                    ->query(fn (Builder $query) => $query->where('date', '>=', now()->startOfDay())),
            ])
            ->actions([
                Action::make('who_works')
                    ->label('Quién trabaja')
                    ->icon('heroicon-o-users')
                    ->color('gray')
                    ->modalHeading(fn (Holiday $record): string => $record->name.' — '.$record->date->format('d/m/Y'))
                    ->modalWidth('3xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar')
                    ->modalContent(fn (Holiday $record) => view('filament.holidays.workforce', ['data' => HolidayWorkforce::forDate($record->date, $record->branch_ids), 'scope' => $record->branchesLabel()])),
                Action::make('history')
                    ->label('Historial')
                    ->icon('heroicon-o-clock')
                    ->color('gray')
                    ->modalHeading(fn (Holiday $record): string => 'Historial: '.$record->name)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar')
                    ->modalContent(fn (Holiday $record) => view('filament.holidays.history', [
                        'audits' => $record->audits()->with('user')->latest()->get(),
                    ])),
                EditAction::make()
                    ->label('Editar')
                    ->icon('heroicon-o-pencil-square')
                    ->color('primary')
                    ->before(function (Holiday $record, EditAction $action): void {
                        $action->arguments(['previous' => ['date' => $record->date->toDateString(), 'branch_ids' => $record->branch_ids]]);
                    })
                    ->after(function (Holiday $record, array $arguments): void {
                        static::notifyRecalculated(app(HolidayService::class)->recalculateHoliday($record, $arguments['previous'] ?? null));
                    }),
                DeleteAction::make()
                    ->label('Eliminar')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->modalHeading('¿Eliminar feriado?')
                    ->modalDescription(fn (Holiday $record): string => 'Ese día dejará de ser feriado. '.HolidayService::describeImpact(app(HolidayService::class)->impact($record->date, $record->branch_ids)))
                    ->modalSubmitActionLabel('Sí, eliminar')
                    ->after(function (Holiday $record): void {
                        static::notifyRecalculated(app(HolidayService::class)->recalculateHoliday($record));
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->after(function (Collection $records): void {
                            $total = ['recalculated' => 0, 'skipped' => 0];

                            foreach ($records as $record) {
                                foreach (app(HolidayService::class)->recalculateHoliday($record) as $key => $count) {
                                    $total[$key] += $count;
                                }
                            }

                            static::notifyRecalculated($total);
                        }),
                ]),
            ])
            ->defaultSort('date', 'asc')
            ->emptyStateHeading('No hay feriados registrados')
            ->emptyStateDescription('Comienza a agregar los feriados nacionales para el cálculo de asistencia y nómina.')
            ->emptyStateIcon('heroicon-o-calendar-days');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageHolidays::route('/'),
        ];
    }
}
