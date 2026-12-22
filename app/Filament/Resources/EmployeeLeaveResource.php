<?php

namespace App\Filament\Resources;

use App\Filament\Actions\GuardedDeletion;
use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\EmployeeLeaveResource\Pages;
use App\Filament\Resources\EmployeeLeaveResource\RelationManagers\AuditsRelationManager;
use App\Filament\Traits\HasModuleAccess;
use App\Models\Absence;
use App\Models\EmployeeLeave;
use App\Services\EmployeeLeaveBulkService;
use App\Services\EmployeeLeaveDeductionService;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\Section as InfolistSection;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\BulkActionGroup;
use Filament\Tables\Actions\DeleteBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

/** Recurso Filament para gestionar permisos y licencias de empleados. */
class EmployeeLeaveResource extends Resource
{
    use HasModuleAccess;
    use UsesNavigationLayout;

    protected static string $moduleFlag = 'employee_leaves_enabled';

    protected static ?string $model = EmployeeLeave::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = 'Licencias';

    protected static ?string $modelLabel = 'licencia';

    protected static ?string $pluralModelLabel = 'licencias';

    protected static ?string $navigationGroup = 'Licencias y vacaciones';

    protected static ?string $slug = 'licencias';

    protected static ?int $navigationSort = 1;

    /**
     * Define el formulario para crear y editar licencias.
     */
    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Información de la Licencia')
                    ->schema([
                        Select::make('employee_id')
                            ->label('Empleado')
                            ->relationship('employee', 'first_name', modifyQueryUsing: fn (Builder $query, ?EmployeeLeave $record) => $query
                                ->where(fn (Builder $query) => $query
                                    ->where('status', 'active')
                                    ->when($record?->employee_id, fn (Builder $query, int $id) => $query->orWhere('employees.id', $id)))
                                ->orderBy('first_name')
                                ->orderBy('last_name'))
                            ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->first_name} {$record->last_name} (CI: {$record->ci})")
                            ->searchable(['first_name', 'last_name', 'ci'])
                            ->preload()
                            ->required()
                            ->columnSpan(2),

                        Select::make('status')
                            ->label('Estado')
                            ->options(EmployeeLeave::getStatusOptions())
                            ->default('pending')
                            ->native(false)
                            ->required()
                            ->disabled()
                            ->dehydrated(fn (?EmployeeLeave $record): bool => $record === null)
                            ->visibleOn('edit')
                            ->helperText('Se cambia con Aprobar o Rechazar, no desde aquí.')
                            ->columnSpan(1),

                        Select::make('type')
                            ->label('Tipo de licencia')
                            ->options(EmployeeLeave::getTypeOptions())
                            ->native(false)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                // «Sin goce de sueldo» trae el descuento encendido; se puede apagar a mano.
                                if ($state === 'unpaid_leave') {
                                    $set('generates_deduction', true);
                                }
                            })
                            ->columnSpanFull(),
                    ])
                    ->columns(3),

                Section::make('Período de la Licencia')
                    ->schema([
                        DatePicker::make('start_date')
                            ->label('Fecha de inicio')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Get $get, $set) {
                                $startDate = $get('start_date');
                                $endDate = $get('end_date');

                                if ($startDate && $endDate && $endDate < $startDate) {
                                    $set('end_date', null);
                                }
                            })
                            ->columnSpan(1),

                        DatePicker::make('end_date')
                            ->label('Fecha de fin')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->minDate(fn (Get $get) => $get('start_date'))
                            ->columnSpan(1),

                        Placeholder::make('duration')
                            ->label('Duración')
                            ->content(function (Get $get) {
                                $start = $get('start_date');
                                $end = $get('end_date');
                                $startTime = $get('start_time');
                                $endTime = $get('end_time');

                                if (! $start || ! $end) {
                                    return 'Completar las fechas';
                                }

                                // Permiso parcial: mostrar horas
                                if (filled($startTime) && filled($endTime)) {
                                    $from = Carbon::parse($start.' '.$startTime);
                                    $to = Carbon::parse($start.' '.$endTime);
                                    if ($to->gt($from)) {
                                        $diffMinutes = (int) $from->diffInMinutes($to);
                                        $hours = intdiv($diffMinutes, 60);
                                        $minutes = $diffMinutes % 60;

                                        return $minutes > 0
                                            ? "{$hours}h {$minutes}min"
                                            : "{$hours}h";
                                    }
                                }

                                $days = (int) Carbon::parse($start)->diffInDays(Carbon::parse($end)) + 1;

                                return $days.' '.($days === 1 ? 'día' : 'días');
                            })
                            ->columnSpan(1),
                    ])
                    ->columns(3),

                Section::make('Permiso por horas (opcional)')
                    ->description('Solo si el permiso no abarca el día completo.')
                    ->schema([
                        TimePicker::make('start_time')
                            ->label('Hora de inicio')
                            ->seconds(false)
                            ->native(false)
                            ->live()
                            ->columnSpan(1),

                        TimePicker::make('end_time')
                            ->label('Hora de fin')
                            ->seconds(false)
                            ->native(false)
                            ->live()
                            ->after('start_time')
                            ->required(fn (Get $get) => filled($get('start_time')))
                            ->columnSpan(1),

                    ])
                    ->columns(2)
                    ->collapsible()
                    ->collapsed(fn (?EmployeeLeave $record) => ! $record?->isPartialDay()),

                Section::make('Descuento de sueldo')
                    ->schema([
                        Toggle::make('generates_deduction')
                            ->label('Genera descuento en la próxima nómina')
                            ->helperText('Se genera al aprobar y se deshace si la licencia se anula. Descuenta las horas tomadas o, en licencias de días completos, cada día laborable (sin feriados).')
                            ->default(false)
                            ->columnSpanFull(),
                    ])
                    ->collapsible(),

                Section::make('Detalles')
                    ->schema([
                        FileUpload::make('document_path')
                            ->label('Documento de soporte')
                            ->helperText(fn (Get $get) => $get('type') === 'medical_leave'
                                ? 'Comprobante médico obligatorio. PDF o imagen, máximo 5 MB.'
                                : 'Opcional. PDF o imagen, máximo 5 MB.')
                            ->disk(EmployeeLeave::DOCUMENT_DISK)
                            ->visibility('private')
                            ->directory(EmployeeLeave::DOCUMENT_DIRECTORY)
                            ->acceptedFileTypes(['application/pdf', 'image/*'])
                            ->maxSize(5120)
                            ->downloadable()
                            ->openable()
                            ->required(fn (Get $get) => $get('type') === 'medical_leave')
                            ->columnSpanFull(),
                    ])
                    ->collapsible(),
            ]);
    }

    /**
     * Frase para el modal de aprobación de una licencia de día completo con descuento ('' si no genera descuento).
     */
    public static function fullDayDeductionPreview(EmployeeLeave $record): string
    {
        if (! $record->generates_deduction || $record->isPartialDay()) {
            return '';
        }

        $days = app(EmployeeLeaveDeductionService::class)->workingDates($record)->count();
        $amount = number_format($days * $record->employee->getAbsenceDeductionAmount(), 0, ',', '.');

        return $days === 0
            ? ' El período no tiene días laborables: no se generará ningún descuento.'
            : " Se generará un descuento de Gs. {$amount} ({$days} día(s) laborable(s)) en la próxima nómina.";
    }

    /**
     * Notifica el resultado de aprobar: éxito con el detalle, o el motivo por el que no se pudo aprobar.
     *
     * @param  array{justified_count: int, justified_dates?: list<Carbon>, deduction_count: int, deduction_amount: float, deduction_warning: ?string, blocked?: ?string}  $result
     */
    public static function notifyApproval(EmployeeLeave $record, array $result): void
    {
        if (filled($result['blocked'] ?? null)) {
            Notification::make()->danger()->title('No se pudo aprobar')->body($result['blocked'])->send();

            return;
        }

        Notification::make()->success()->title('Licencia aprobada')->body(self::approvalBody($record, $result))->send();
    }

    /**
     * Texto del modal de anulación: qué se deshace, o por qué no se puede anular.
     */
    public static function cancellationDescription(EmployeeLeave $record): string
    {
        $blocker = $record->cancellationBlocker();

        if ($blocker !== null) {
            return "No se puede anular: {$blocker}";
        }

        $absences = $record->absences()->where('status', 'justified')->count();
        $deductions = app(EmployeeLeaveDeductionService::class)->deductionCount($record);

        return "Se anulará la licencia. {$absences} ausencia(s) justificada(s) vuelven a «Por resolver» y {$deductions} descuento(s) se eliminan. No se genera ningún descuento por las ausencias: RR.HH. decide de nuevo.";
    }

    /**
     * Notifica el resultado de anular una licencia.
     *
     * @param  array{success: bool, message: string, absences: int, deductions: int}  $result
     */
    public static function notifyCancellation(array $result): void
    {
        $notification = Notification::make()->title($result['success'] ? 'Licencia anulada' : 'No se pudo anular');

        $result['success']
            ? $notification->success()->body("{$result['absences']} ausencia(s) volvieron a «Por resolver» y se eliminaron {$result['deductions']} descuento(s).")
            : $notification->danger()->body($result['message']);

        $notification->send();
    }

    /**
     * Campo del motivo que se pide al rechazar (fila, ficha y acciones masivas).
     */
    public static function rejectReasonField(): Textarea
    {
        return Textarea::make('reason')
            ->label('Motivo del rechazo')
            ->required()
            ->maxLength(500);
    }

    /**
     * Aviso de superposición para un formulario aún sin guardar, o null si no choca con nada.
     *
     * @param  array<string, mixed>  $data  Estado del formulario (empleado, fechas y horas).
     */
    public static function overlapNotice(array $data, ?int $ignoreId = null, ?int $employeeId = null): ?string
    {
        return EmployeeLeave::overlapMessage(
            (int) ($employeeId ?? $data['employee_id'] ?? 0),
            $data['start_date'] ?? null,
            $data['end_date'] ?? null,
            $data['start_time'] ?? null,
            $data['end_time'] ?? null,
            ['pending', 'approved'],
            $ignoreId,
        );
    }

    /**
     * Texto de la notificación tras aprobar: qué se justificó, qué descuento se generó y, si no se pudo generar, por qué.
     *
     * @param  array{justified_count: int, justified_dates?: list<Carbon>, deduction_count: int, deduction_amount: float, deduction_warning: ?string}  $result
     */
    public static function approvalBody(EmployeeLeave $record, array $result): string
    {
        if ($record->isPartialDay()) {
            $body = 'El permiso fue aprobado.';
        } else {
            $count = $result['justified_count'];
            $dates = collect($result['justified_dates'] ?? [])->sortBy(fn ($d) => $d->timestamp)->map(fn ($d) => $d->translatedFormat('d/m'))->join(', ');

            $body = match (true) {
                $count === 0 => 'La licencia fue aprobada. No había ausencias pendientes en el período.',
                $count <= 5 => "Se justificaron {$count} ausencia(s): {$dates}.",
                default => "Se justificaron {$count} ausencias del período automáticamente.",
            };
        }

        if ($result['deduction_count'] > 0) {
            $body .= ' Se generó un descuento de Gs. '.number_format($result['deduction_amount'], 0, ',', '.').' para la próxima nómina.';
        }

        if (filled($result['deduction_warning'] ?? null)) {
            $body .= ' '.$result['deduction_warning'];
        }

        return $body;
    }

    /**
     * Define la tabla con columnas, filtros y acciones de fila.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('employee');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('employee.first_name')
                    ->label('Empleado')
                    ->formatStateUsing(fn ($record) => $record->employee
                        ? "{$record->employee->first_name} {$record->employee->last_name}"
                        : '—'
                    )
                    ->searchable(['first_name', 'last_name'])
                    ->sortable(),

                TextColumn::make('type')
                    ->label('Tipo')
                    ->formatStateUsing(fn (string $state): string => EmployeeLeave::getTypeOptions()[$state] ?? $state)
                    ->badge()
                    ->color(fn (string $state): string => EmployeeLeave::getTypeColors()[$state] ?? 'gray')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('start_date')
                    ->label('Inicio')
                    ->date('d/m/Y')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('end_date')
                    ->label('Fin')
                    ->date('d/m/Y')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('duration')
                    ->label('Duración')
                    ->getStateUsing(function (EmployeeLeave $record): string {
                        if ($record->isPartialDay()) {
                            $diffMinutes = (int) (Carbon::parse($record->start_date->format('Y-m-d').' '.$record->start_time)
                                ->diffInMinutes(Carbon::parse($record->start_date->format('Y-m-d').' '.$record->end_time)));
                            $hours = intdiv($diffMinutes, 60);
                            $minutes = $diffMinutes % 60;

                            return $minutes > 0 ? "{$hours}h {$minutes}min" : "{$hours}h";
                        }

                        $days = (int) $record->start_date->diffInDays($record->end_date) + 1;

                        return $days.' '.($days === 1 ? 'día' : 'días');
                    })
                    ->badge()
                    ->color('primary')
                    ->alignCenter(),

                TextColumn::make('status')
                    ->label('Estado')
                    ->formatStateUsing(fn (string $state): string => EmployeeLeave::getStatusOptions()[$state] ?? $state)
                    ->badge()
                    ->color(fn (string $state): string => EmployeeLeave::getStatusColors()[$state] ?? 'gray')
                    ->icon(fn (string $state): string => EmployeeLeave::getStatusIcons()[$state] ?? 'heroicon-o-question-mark-circle')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('document_path')
                    ->label('Documento')
                    ->formatStateUsing(fn ($state) => $state ? 'Sí' : 'No')
                    ->badge()
                    ->color(fn ($state) => $state ? 'success' : 'gray')
                    ->alignCenter()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('Solicitado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label('Actualizado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('start_date', 'desc')
            ->filters([
                SelectFilter::make('type')
                    ->label('Tipo de licencia')
                    ->options(EmployeeLeave::getTypeOptions())
                    ->multiple(),

                SelectFilter::make('status')
                    ->label('Estado')
                    ->options(EmployeeLeave::getStatusOptions())
                    ->multiple(),

                SelectFilter::make('employee_id')
                    ->label('Empleado')
                    ->relationship('employee', 'first_name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->first_name} {$record->last_name}")
                    ->searchable(['first_name', 'last_name'])
                    ->preload()
                    ->multiple(),
            ])
            ->actions([
                ActionGroup::make([
                    Action::make('approve')
                        ->label('Aprobar')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Aprobar Licencia')
                        ->modalDescription(function (EmployeeLeave $record) {
                            if ($record->isPartialDay()) {
                                $hours = $record->durationInHours();
                                $base = "Se aprobará el permiso parcial ({$record->start_time} - {$record->end_time}).";
                                if ($record->generates_deduction) {
                                    $amount = number_format($record->calculatedDeductionAmount(), 0, ',', '.');
                                    $base .= " Se generará un descuento de Gs. {$amount} en la próxima nómina.";
                                }

                                return $base;
                            }

                            $count = Absence::where('employee_id', $record->employee_id)
                                ->whereHas('attendanceDay', fn ($q) => $q->whereBetween('date', [$record->start_date, $record->end_date]))
                                ->whereIn('status', ['pending', 'unjustified'])
                                ->count();

                            $base = 'Se aprobará la licencia del empleado.'.self::fullDayDeductionPreview($record);
                            if ($count > 0) {
                                $base .= " Se justificarán automáticamente {$count} ausencia(s) registrada(s) en el período.";
                            }

                            return $base;
                        })
                        ->modalSubmitActionLabel('Sí, aprobar')
                        ->visible(fn (EmployeeLeave $record) => $record->status === 'pending' && auth()->user()->can('approve_employee_leave'))
                        ->action(function (EmployeeLeave $record) {
                            self::notifyApproval($record, $record->approve(Auth::id()));
                        }),

                    Action::make('reject')
                        ->label('Rechazar')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Rechazar Licencia')
                        ->modalDescription('Se rechazará esta solicitud de licencia. El motivo queda registrado.')
                        ->form([self::rejectReasonField()])
                        ->modalSubmitActionLabel('Sí, rechazar')
                        ->visible(fn (EmployeeLeave $record) => $record->status === 'pending' && auth()->user()->can('reject_employee_leave'))
                        ->action(function (EmployeeLeave $record, array $data) {
                            $result = $record->reject(Auth::id(), $data['reason']);

                            Notification::make()
                                ->{$result['success'] ? 'warning' : 'danger'}()
                                ->title($result['success'] ? 'Licencia rechazada' : 'No se pudo rechazar')
                                ->body($result['success'] ? null : $result['message'])
                                ->send();
                        }),

                    Action::make('cancel')
                        ->label('Anular')
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->color('danger')
                        ->modalHeading('Anular licencia aprobada')
                        ->modalDescription(fn (EmployeeLeave $record) => self::cancellationDescription($record))
                        ->form([
                            Textarea::make('reason')
                                ->label('Motivo de la anulación')
                                ->required()
                                ->maxLength(500),
                        ])
                        ->modalSubmitActionLabel('Sí, anular')
                        ->visible(fn (EmployeeLeave $record) => $record->status === 'approved' && auth()->user()->can('cancel_employee_leave'))
                        ->action(fn (EmployeeLeave $record, array $data) => self::notifyCancellation($record->cancel(Auth::id(), $data['reason']))),
                ]),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('approve_selected')
                        ->label('Aprobar')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->authorize(fn () => auth()->user()?->can('approve_employee_leave') ?? false)
                        ->requiresConfirmation()
                        ->modalHeading('Aprobar licencias')
                        ->modalDescription('Se aprobarán las licencias seleccionadas que estén Pendientes: se justifican sus ausencias y se generan los descuentos que correspondan. Las demás se omiten; las que se pisen con otra licencia o con vacaciones se informan con su motivo.')
                        ->modalSubmitActionLabel('Sí, aprobar seleccionadas')
                        ->action(function (Collection $records): void {
                            $result = EmployeeLeaveBulkService::approve($records, (int) Auth::id());

                            Notification::make()
                                ->title('Aprobación completada')
                                ->body(EmployeeLeaveBulkService::summary($result, 'aprobadas'))
                                ->{$result['failed'] === [] ? 'success' : 'warning'}()
                                ->persistent()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('reject_selected')
                        ->label('Rechazar')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->authorize(fn () => auth()->user()?->can('reject_employee_leave') ?? false)
                        ->requiresConfirmation()
                        ->modalHeading('Rechazar licencias')
                        ->modalDescription('Se rechazarán las licencias seleccionadas que estén Pendientes, todas con el mismo motivo. Las demás se omiten.')
                        ->form([self::rejectReasonField()])
                        ->modalSubmitActionLabel('Sí, rechazar seleccionadas')
                        ->action(function (Collection $records, array $data): void {
                            $result = EmployeeLeaveBulkService::reject($records, (int) Auth::id(), $data['reason']);

                            Notification::make()
                                ->title('Rechazo completado')
                                ->body(EmployeeLeaveBulkService::summary($result, 'rechazadas'))
                                ->{$result['failed'] === [] ? 'success' : 'warning'}()
                                ->persistent()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    DeleteBulkAction::make()
                        ->action(GuardedDeletion::bulk('licencias')),
                    ExportBulkAction::make()
                        ->exports([
                            ExcelExport::make()
                                ->fromTable()
                                ->except([
                                    'created_at',
                                    'updated_at',
                                ])
                                ->withFilename('employee_leaves_export.xlsx'),
                        ])
                        ->label('Exportar a Excel')
                        ->color('info')
                        ->icon('heroicon-o-arrow-down-tray'),
                ]),
            ])
            ->emptyStateHeading('No hay licencias registradas')
            ->emptyStateDescription('Comienza registrando una nueva licencia.')
            ->emptyStateIcon('heroicon-o-calendar-days');
    }

    /**
     * Define el infolist para visualizar los detalles de una licencia.
     */
    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                InfolistSection::make('Información del Empleado')
                    ->schema([
                        TextEntry::make('employee.first_name')
                            ->label('Nombre completo')
                            ->formatStateUsing(fn ($record) => $record->employee
                                ? "{$record->employee->first_name} {$record->employee->last_name}"
                                : '—'
                            )
                            ->icon('heroicon-o-user')
                            ->columnSpan(1),

                        TextEntry::make('employee.email')
                            ->label('Email')
                            ->icon('heroicon-o-envelope')
                            ->copyable()
                            ->columnSpan(1),

                        TextEntry::make('employee.activeContract.position.department.name')
                            ->label('Departamento')
                            ->icon('heroicon-o-building-office')
                            ->badge()
                            ->color('info')
                            ->columnSpan(1),

                        TextEntry::make('employee.activeContract.position.name')
                            ->label('Puesto')
                            ->icon('heroicon-o-briefcase')
                            ->badge()
                            ->color('primary')
                            ->columnSpan(1),
                    ])
                    ->columns(4),

                InfolistSection::make('Detalles de la Licencia')
                    ->schema([
                        TextEntry::make('type')
                            ->label('Tipo de licencia')
                            ->formatStateUsing(fn (string $state): string => EmployeeLeave::getTypeOptions()[$state] ?? $state)
                            ->badge()
                            ->color(fn (string $state): string => EmployeeLeave::getTypeColors()[$state] ?? 'gray')
                            ->icon(fn (string $state): string => EmployeeLeave::getTypeIcons()[$state] ?? 'heroicon-o-document-text')
                            ->columnSpan(1),

                        TextEntry::make('status')
                            ->label('Estado')
                            ->formatStateUsing(fn (string $state): string => EmployeeLeave::getStatusOptions()[$state] ?? $state)
                            ->badge()
                            ->color(fn (string $state): string => EmployeeLeave::getStatusColors()[$state] ?? 'gray')
                            ->icon(fn (string $state): string => EmployeeLeave::getStatusIcons()[$state] ?? 'heroicon-o-question-mark-circle')
                            ->columnSpan(1),

                        TextEntry::make('document_path')
                            ->label('Documento adjunto')
                            ->formatStateUsing(fn ($state) => $state ? 'Ver documento' : 'Sin documento adjunto')
                            ->url(fn ($record) => $record->document_path
                                ? route('employee-leaves.document', $record)
                                : null)
                            ->openUrlInNewTab()
                            ->icon(fn ($state) => $state ? 'heroicon-o-document-text' : 'heroicon-o-x-circle')
                            ->color(fn ($state) => $state ? 'success' : 'gray'),
                    ])
                    ->columns(3),

                InfolistSection::make('Período de la Licencia')
                    ->schema([
                        TextEntry::make('start_date')
                            ->label('Fecha de inicio')
                            ->date('d/m/Y')
                            ->icon('heroicon-o-calendar')
                            ->columnSpan(1),

                        TextEntry::make('end_date')
                            ->label('Fecha de fin')
                            ->date('d/m/Y')
                            ->icon('heroicon-o-calendar')
                            ->columnSpan(1),

                        TextEntry::make('duration_display')
                            ->label('Duración total')
                            ->getStateUsing(function (EmployeeLeave $record): string {
                                if ($record->isPartialDay()) {
                                    $diffMinutes = (int) Carbon::parse($record->start_date->format('Y-m-d').' '.$record->start_time)
                                        ->diffInMinutes(Carbon::parse($record->start_date->format('Y-m-d').' '.$record->end_time));
                                    $hours = intdiv($diffMinutes, 60);
                                    $minutes = $diffMinutes % 60;

                                    return $minutes > 0 ? "{$hours}h {$minutes}min" : "{$hours}h";
                                }

                                $days = (int) $record->start_date->diffInDays($record->end_date) + 1;

                                return $days.' '.($days === 1 ? 'día' : 'días');
                            })
                            ->badge()
                            ->color('primary')
                            ->icon('heroicon-o-clock')
                            ->columnSpan(1),
                    ])
                    ->columns(3),

                InfolistSection::make('Horario del permiso parcial')
                    ->schema([
                        TextEntry::make('start_time')
                            ->label('Hora de inicio')
                            ->icon('heroicon-o-clock')
                            ->columnSpan(1),

                        TextEntry::make('end_time')
                            ->label('Hora de fin')
                            ->icon('heroicon-o-clock')
                            ->columnSpan(1),

                        IconEntry::make('generates_deduction')
                            ->label('Genera descuento en nómina')
                            ->boolean()
                            ->columnSpan(1),

                        TextEntry::make('deduction_amount_display')
                            ->label('Monto del descuento')
                            ->getStateUsing(fn (EmployeeLeave $record) => $record->employee_deduction_id
                                ? 'Gs. '.number_format($record->employeeDeduction?->custom_amount ?? 0, 0, ',', '.')
                                : ($record->generates_deduction ? 'Gs. '.number_format($record->calculatedDeductionAmount(), 0, ',', '.') : '—')
                            )
                            ->badge()
                            ->color('warning')
                            ->visible(fn (EmployeeLeave $record) => $record->generates_deduction)
                            ->columnSpan(1),
                    ])
                    ->columns(4)
                    ->visible(fn (EmployeeLeave $record) => $record->isPartialDay()),

                InfolistSection::make('Seguimiento')
                    ->collapsible()
                    ->schema([
                        TextEntry::make('approvedBy.name')->label('Aprobada por')->placeholder('Sin registro'),
                        TextEntry::make('approved_at')->label('Aprobada el')->dateTime('d/m/Y H:i')->placeholder('Sin registro'),
                        TextEntry::make('cancelledBy.name')->label('Anulada por')->placeholder('Sin registro')->visible(fn (EmployeeLeave $record) => $record->status === 'cancelled'),
                        TextEntry::make('cancelled_at')->label('Anulada el')->dateTime('d/m/Y H:i')->placeholder('Sin registro')->visible(fn (EmployeeLeave $record) => $record->status === 'cancelled'),
                        TextEntry::make('cancel_reason')->label('Motivo de la anulación')->placeholder('Sin motivo')->columnSpanFull()->visible(fn (EmployeeLeave $record) => $record->status === 'cancelled'),
                        TextEntry::make('_leave_deduction_days')
                            ->label('Días descontados')
                            ->getStateUsing(fn (EmployeeLeave $record): string => $record->deductionDays()->count().' día(s)')
                            ->visible(fn (EmployeeLeave $record) => ! $record->isPartialDay() && $record->generates_deduction),
                    ])
                    ->columns(4)
                    ->visible(fn (EmployeeLeave $record) => in_array($record->status, ['approved', 'cancelled'], true)),

                InfolistSection::make('Rechazo')
                    ->collapsible()
                    ->schema([
                        TextEntry::make('rejectedBy.name')->label('Rechazada por')->placeholder('Sin registro'),
                        TextEntry::make('rejected_at')->label('Rechazada el')->dateTime('d/m/Y H:i')->placeholder('Sin registro'),
                        TextEntry::make('reject_reason')->label('Motivo del rechazo')->placeholder('Sin registro')->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->visible(fn (EmployeeLeave $record) => $record->status === 'rejected'),
            ]);
    }

    /**
     * Registra las páginas del recurso.
     *
     * @return array<string, PageRegistration>
     */
    public static function getRelations(): array
    {
        return [
            AuditsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployeeLeaves::route('/'),
            'create' => Pages\CreateEmployeeLeaves::route('/create'),
            'view' => Pages\ViewEmployeeLeaves::route('/{record}'),
            'edit' => Pages\EditEmployeeLeaves::route('/{record}/edit'),
        ];
    }
}
