<?php

namespace App\Filament\Resources;

use App\Filament\Actions\GuardedDeletion;
use App\Filament\Actions\WarningActions;
use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\WarningResource\Pages;
use App\Filament\Resources\WarningResource\RelationManagers\AuditsRelationManager;
use App\Filament\Traits\HasModuleAccess;
use App\Models\Employee;
use App\Models\Warning;
use App\Services\SuspensionService;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Infolists\Components\Group;
use Filament\Infolists\Components\Section as InfolistSection;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Actions\BulkActionGroup;
use Filament\Tables\Actions\DeleteBulkAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

/** Resource Filament para gestionar amonestaciones laborales. */
class WarningResource extends Resource
{
    use HasModuleAccess;
    use UsesNavigationLayout;

    protected static string $moduleFlag = 'warnings_enabled';

    protected static ?string $model = Warning::class;

    protected static ?string $navigationLabel = 'Amonestaciones';

    protected static ?string $label = 'amonestación';

    protected static ?string $pluralLabel = 'amonestaciones';

    protected static ?string $slug = 'amonestaciones';

    protected static ?string $navigationIcon = 'heroicon-o-flag';

    protected static ?string $navigationGroup = 'Empleados';

    protected static ?int $navigationSort = 3;

    /** Una amonestación anulada es historial: no se edita. */
    public static function canEdit(Model $record): bool
    {
        return ! $record->isCancelled() && parent::canEdit($record);
    }

    /**
     * Define el formulario de creación/edición de amonestaciones.
     */
    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Información de la Amonestación')
                    ->columns(2)
                    ->schema([
                        Select::make('employee_id')
                            ->label('Empleado')
                            ->relationship(
                                name: 'employee',
                                modifyQueryUsing: fn (Builder $query, ?Warning $record) => $query
                                    ->where(fn (Builder $query) => $query
                                        ->where('status', 'active')
                                        ->when($record?->employee_id, fn (Builder $query, int $id) => $query->orWhere('employees.id', $id)))
                                    ->orderBy('first_name')
                                    ->orderBy('last_name'),
                            )
                            ->getOptionLabelFromRecordUsing(fn (Model $record) => $record->full_name_with_ci)
                            ->searchable(['first_name', 'last_name', 'ci'])
                            ->native(false)
                            ->required()
                            ->columnSpanFull()
                            ->disabled(fn (string $operation) => $operation === 'edit')
                            ->live()
                            ->helperText('Solo se muestran empleados activos.'),

                        Placeholder::make('recent_history')
                            ->label('Antecedentes')
                            ->content(fn (Get $get, ?Warning $record): string => Warning::describeRecentSummary((int) $get('employee_id'), $record?->id)
                                ?? 'Sin amonestaciones vigentes en los últimos '.Warning::HISTORY_MONTHS.' meses.')
                            ->visible(fn (Get $get) => filled($get('employee_id')))
                            ->columnSpanFull(),

                        Select::make('type')
                            ->label('Tipo')
                            ->options(Warning::getTypeOptions())
                            ->native(false)
                            ->required(),

                        Select::make('reason')
                            ->label('Motivo')
                            ->options(Warning::getReasonOptions())
                            ->native(false)
                            ->required(),

                        DatePicker::make('issued_at')
                            ->label('Fecha de emisión')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->closeOnDateSelection()
                            ->required()
                            ->default(now())
                            ->maxDate(now()),

                        Select::make('issued_by_id')
                            ->label('Emitida por')
                            ->relationship('issuedBy', 'name')
                            ->native(false)
                            ->default(fn () => Auth::id())
                            ->required()
                            ->visibleOn('edit'),

                        Textarea::make('description')
                            ->label('Descripción del hecho')
                            ->required()
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),

                Section::make('Suspensión disciplinaria')
                    ->description('Opcional. Sin goce de sueldo: se descuenta cada día laborable suspendido. Antigüedad, vacaciones e IPS siguen corriendo.')
                    ->icon('heroicon-o-no-symbol')
                    ->collapsible()
                    ->collapsed(fn (?Warning $record) => ! $record?->hasSuspension())
                    ->columns(3)
                    ->schema([
                        TextInput::make('suspension_days')
                            ->label('Días laborables de suspensión')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(Warning::MAX_SUSPENSION_DAYS)
                            ->default(0)
                            ->live()
                            ->helperText('Máximo '.Warning::MAX_SUSPENSION_DAYS.' días (0 = sin suspensión).'),

                        DatePicker::make('suspension_start_date')
                            ->label('Inicio de la suspensión')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->closeOnDateSelection()
                            ->live()
                            ->required(fn (Get $get) => (int) $get('suspension_days') > 0)
                            ->visible(fn (Get $get) => (int) $get('suspension_days') > 0),

                        Toggle::make('suspension_summary_done')
                            ->label('Sumario administrativo instruido')
                            ->helperText('Obligatorio de '.Warning::SUMMARY_REQUIRED_FROM_DAYS.' a '.Warning::MAX_SUSPENSION_DAYS.' días: el empleado debe haber podido presentar su descargo.')
                            ->accepted(fn (Get $get) => (int) $get('suspension_days') >= Warning::SUMMARY_REQUIRED_FROM_DAYS)
                            ->validationMessages(['accepted' => 'Debe confirmar que se instruyó el sumario administrativo.'])
                            ->visible(fn (Get $get) => (int) $get('suspension_days') >= Warning::SUMMARY_REQUIRED_FROM_DAYS),

                        Placeholder::make('suspension_preview')
                            ->label('Días que se descontarán')
                            ->content(function (Get $get): string {
                                $employee = filled($get('employee_id')) ? Employee::find($get('employee_id')) : null;
                                $days = (int) $get('suspension_days');

                                if (! $employee || ! filled($get('suspension_start_date')) || $days < 1 || $days > Warning::MAX_SUSPENSION_DAYS) {
                                    return 'Seleccione empleado, inicio y cantidad de días.';
                                }

                                $dates = app(SuspensionService::class)->resolveDates($employee, Carbon::parse($get('suspension_start_date')), $days);

                                return $dates->map->format('d/m/Y')->implode(', ').' (según horario/rotación, sin feriados).';
                            })
                            ->visible(fn (Get $get) => (int) $get('suspension_days') > 0)
                            ->columnSpanFull(),
                    ]),

                Section::make('Documento Firmado')
                    ->icon('heroicon-o-paper-clip')
                    ->collapsed()
                    ->visibleOn('edit')
                    ->schema([
                        FileUpload::make('document_path')
                            ->label('PDF firmado')
                            ->helperText('Solo PDF, máximo 5 MB.')
                            ->disk(Warning::SIGNED_DISK)
                            ->visibility('private')
                            ->directory(Warning::SIGNED_DIRECTORY)
                            ->acceptedFileTypes(['application/pdf'])
                            ->maxSize(5120)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * Define el infolist de visualización de una amonestación.
     */
    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                InfolistSection::make('Empleado')
                    ->schema([
                        Group::make([
                            TextEntry::make('employee.full_name')
                                ->label('Nombre')
                                ->icon('heroicon-o-user'),

                            TextEntry::make('employee.ci')
                                ->label('CI')
                                ->icon('heroicon-o-identification')
                                ->badge()
                                ->color('gray')
                                ->copyable(),

                            TextEntry::make('employee.activeContract.position.name')
                                ->label('Cargo')
                                ->icon('heroicon-o-briefcase')
                                ->badge()
                                ->color('info')
                                ->placeholder('Sin cargo'),

                            TextEntry::make('employee.branch.company.name')
                                ->label('Empresa')
                                ->icon('heroicon-o-building-office-2')
                                ->badge()
                                ->color('success')
                                ->placeholder('Sin empresa'),
                        ])->columns(2),
                    ]),

                InfolistSection::make('Datos de la Amonestación')
                    ->schema([
                        Group::make([
                            TextEntry::make('type')
                                ->label('Tipo')
                                ->badge()
                                ->formatStateUsing(fn ($state) => Warning::getTypeLabel($state))
                                ->color(fn ($state) => Warning::getTypeColor($state))
                                ->icon(fn ($state) => Warning::getTypeIcon($state)),

                            TextEntry::make('reason')
                                ->label('Motivo')
                                ->badge()
                                ->color('gray')
                                ->formatStateUsing(fn ($state) => Warning::getReasonLabel($state)),

                            TextEntry::make('issued_at')
                                ->label('Fecha de emisión')
                                ->date('d/m/Y')
                                ->icon('heroicon-o-calendar'),

                            TextEntry::make('issuedBy.name')
                                ->label('Emitida por')
                                ->icon('heroicon-o-user-circle'),
                        ])->columns(2),

                        TextEntry::make('description')
                            ->label('Descripción del hecho')
                            ->columnSpanFull(),
                    ]),

                InfolistSection::make('Documento firmado')
                    ->icon('heroicon-o-paper-clip')
                    ->collapsible()
                    ->visible(fn (Warning $record) => filled($record->document_path))
                    ->schema([
                        TextEntry::make('document_path')
                            ->label('Archivo')
                            ->formatStateUsing(fn () => 'Abrir documento firmado')
                            ->url(fn (Warning $record) => route('warnings.signed', $record))
                            ->openUrlInNewTab()
                            ->color('success')
                            ->icon('heroicon-o-paper-clip'),
                    ]),

                InfolistSection::make('Anulación')
                    ->icon('heroicon-o-x-circle')
                    ->visible(fn (Warning $record) => $record->isCancelled())
                    ->schema([
                        Group::make([
                            TextEntry::make('cancelledBy.name')
                                ->label('Anulada por')
                                ->placeholder('Sin registro'),

                            TextEntry::make('cancelled_at')
                                ->label('Anulada el')
                                ->dateTime('d/m/Y H:i'),
                        ])->columns(2),

                        TextEntry::make('cancel_reason')
                            ->label('Motivo')
                            ->placeholder('Sin motivo registrado')
                            ->columnSpanFull(),
                    ]),

                InfolistSection::make('Suspensión disciplinaria')
                    ->icon('heroicon-o-no-symbol')
                    ->visible(fn (Warning $record) => $record->hasSuspension())
                    ->schema([
                        Group::make([
                            TextEntry::make('suspension_days')
                                ->label('Días de suspensión')
                                ->badge()
                                ->color('danger'),

                            TextEntry::make('suspension_start_date')
                                ->label('Inicio')
                                ->date('d/m/Y')
                                ->icon('heroicon-o-calendar'),

                            TextEntry::make('suspension_end_date')
                                ->label('Último día suspendido')
                                ->date('d/m/Y')
                                ->icon('heroicon-o-calendar')
                                ->placeholder('Sin días aplicados'),

                            TextEntry::make('suspension_summary_done')
                                ->label('Sumario instruido')
                                ->formatStateUsing(fn ($state) => $state ? 'Sí' : 'No')
                                ->badge()
                                ->color(fn ($state) => $state ? 'success' : 'gray'),
                        ])->columns(4),

                        TextEntry::make('suspension_dates')
                            ->label('Días descontados')
                            ->getStateUsing(fn (Warning $record) => $record->suspensionDays->map(fn ($d) => $d->date->format('d/m/Y'))->implode(', '))
                            ->placeholder('Sin días aplicados')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * Define la tabla de listado de amonestaciones.
     */
    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'issuedBy']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),

                ImageColumn::make('employee.photo')
                    ->label('Foto')
                    ->circular()
                    ->defaultImageUrl(fn ($record) => $record->employee?->avatar_url)
                    ->toggleable(),

                TextColumn::make('employee.full_name')
                    ->label('Empleado')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas(
                        'employee',
                        fn ($q) => $q->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                    ))
                    ->sortable()
                    ->wrap(),

                TextColumn::make('employee.ci')
                    ->label('CI')
                    ->sortable()
                    ->searchable()
                    ->toggleable()
                    ->badge()
                    ->color('gray')
                    ->copyable()
                    ->tooltip('Haz clic para copiar')
                    ->copyMessage('CI copiada al portapapeles'),

                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Warning::getTypeLabel($state))
                    ->color(fn ($state) => Warning::getTypeColor($state))
                    ->icon(fn ($state) => Warning::getTypeIcon($state))
                    ->sortable(),

                TextColumn::make('reason')
                    ->label('Motivo')
                    ->formatStateUsing(fn ($state) => Warning::getReasonLabel($state))
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('cancelled_at')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Anulada' : 'Vigente')
                    ->color(fn ($state) => $state ? 'gray' : 'success'),

                TextColumn::make('suspension_days')
                    ->label('Suspensión')
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state > 0 ? $state.' '.($state === 1 ? 'día' : 'días') : 'Sin suspensión')
                    ->color(fn ($state) => $state > 0 ? 'danger' : 'gray')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('issued_at')
                    ->label('Fecha')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('issuedBy.name')
                    ->label('Emitida por')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Creado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label('Editado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Tipo')
                    ->options(Warning::getTypeOptions())
                    ->multiple()
                    ->native(false),

                SelectFilter::make('reason')
                    ->label('Motivo')
                    ->options(Warning::getReasonOptions())
                    ->multiple()
                    ->native(false),

                SelectFilter::make('employee_id')
                    ->label('Empleado')
                    ->relationship('employee', 'first_name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->full_name} (CI: {$record->ci})")
                    ->searchable(['first_name', 'last_name', 'ci'])
                    ->multiple()
                    ->native(false),

                Filter::make('issued_at')
                    ->label('Fecha de emisión')
                    ->form([
                        DatePicker::make('from')
                            ->label('Desde')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->closeOnDateSelection(),
                        DatePicker::make('until')
                            ->label('Hasta')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->closeOnDateSelection(),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'], fn ($q, $date) => $q->whereDate('issued_at', '>=', $date))
                        ->when($data['until'], fn ($q, $date) => $q->whereDate('issued_at', '<=', $date))),
            ])
            ->actions([
                Action::make('export_pdf')
                    ->label('PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->url(fn (Warning $record) => route('warnings.pdf', $record))
                    ->openUrlInNewTab(),

                ActionGroup::make([
                    Action::make('download_signed')
                        ->label('Documento firmado')
                        ->icon('heroicon-o-paper-clip')
                        ->color('success')
                        ->visible(fn (Warning $record) => filled($record->document_path))
                        ->url(fn (Warning $record) => route('warnings.signed', $record))
                        ->openUrlInNewTab(),

                    (new WarningActions(Action::class))->cancel(),
                ])
                    ->icon('heroicon-o-ellipsis-vertical')
                    ->color('gray')
                    ->tooltip('Más acciones'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()->exports([
                        ExcelExport::make()
                            ->fromTable()
                            ->withFilename('amonestaciones_'.now()->format('Y_m_d_H_i_s').'.xlsx'),
                    ])
                        ->label('Exportar a Excel')
                        ->color('info')
                        ->icon('heroicon-o-arrow-down-tray'),

                    DeleteBulkAction::make()
                        ->modalHeading('Eliminar amonestaciones')
                        ->modalDescription('Solo se eliminan las que nunca tuvieron suspensión ni documento firmado; el resto se anula.')
                        ->action(GuardedDeletion::bulk('amonestaciones')),
                ]),
            ])
            ->emptyStateHeading('No hay amonestaciones registradas')
            ->emptyStateDescription('Las amonestaciones emitidas a empleados aparecerán aquí.')
            ->emptyStateIcon('heroicon-o-exclamation-triangle');
    }

    public static function getRelations(): array
    {
        return [
            AuditsRelationManager::class,
        ];
    }

    /**
     * Define las páginas del recurso.
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWarnings::route('/'),
            'create' => Pages\CreateWarning::route('/create'),
            'view' => Pages\ViewWarning::route('/{record}'),
            'edit' => Pages\EditWarning::route('/{record}/edit'),
        ];
    }
}
