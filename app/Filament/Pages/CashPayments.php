<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\DisbursementBatchResource;
use App\Models\CashPaymentSheet;
use App\Models\Company;
use App\Models\PayrollPeriod;
use App\Services\CashPaymentSheetService;
use DomainException;
use Filament\Actions\Action as PageAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/**
 * Planillas de entrega de pagos en efectivo (salarios, adelantos, préstamos y aguinaldos): se genera la
 * planilla para firmar y las constancias individuales, y al entregar se registra el pago adjuntando la
 * planilla firmada. Es una Page (no un Resource) y usa los permisos de los lotes bancarios, su análogo:
 * ver = `viewAny` de lotes, generar = `create_disbursement_batch`, registrar entrega = `confirm_disbursement_batch`
 * y cancelar = `cancel_disbursement_batch`.
 */
class CashPayments extends Page implements HasTable
{
    use InteractsWithTable;
    use UsesNavigationLayout;

    protected static ?string $navigationLabel = 'Pagos en efectivo';

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Nóminas';

    protected static ?int $navigationSort = 12;

    protected static ?string $title = 'Pagos en efectivo';

    protected static ?string $slug = 'pagos-en-efectivo';

    protected static string $view = 'filament.pages.cash-payments';

    public static function canAccess(): bool
    {
        return DisbursementBatchResource::canViewAny();
    }

    /** Planillas pendientes de entrega. */
    public static function getNavigationBadge(): ?string
    {
        $pending = CashPaymentSheet::query()->where('status', CashPaymentSheet::STATUS_PENDING)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /** @return array<int, PageAction> */
    protected function getHeaderActions(): array
    {
        return [
            PageAction::make('generate')
                ->label('Generar planilla de entrega')
                ->icon('heroicon-o-plus')
                ->modalHeading('Generar planilla de entrega')
                ->modalSubmitActionLabel('Generar planilla')
                ->authorize(fn () => auth()->user()?->can('create_disbursement_batch') ?? false)
                ->form([
                    Select::make('type')
                        ->label('Tipo de pago')
                        ->options(CashPaymentSheetService::typeOptions())
                        ->required()
                        ->live(),
                    Select::make('company_id')
                        ->label('Empresa')
                        ->options(fn () => Company::active()->orderBy('name')->pluck('name', 'id'))
                        ->default(fn () => Company::active()->count() === 1 ? Company::active()->value('id') : null)
                        ->required()
                        ->live()
                        ->visible(fn () => Company::active()->count() > 1),
                    Select::make('payroll_period_id')
                        ->label('Período de nómina')
                        ->options(fn (Get $get) => PayrollPeriod::query()
                            ->when($get('company_id') ?: Company::active()->value('id'), fn (Builder $q, $id) => $q->where('company_id', $id))
                            ->orderByDesc('start_date')->limit(24)->pluck('name', 'id'))
                        ->required()
                        ->live()
                        ->visible(fn (Get $get) => $get('type') === 'payroll'),
                    DatePicker::make('payment_date')
                        ->label('Fecha de pago')
                        ->default(now())
                        ->required(),
                    Textarea::make('notes')
                        ->label('Notas')
                        ->rows(2)
                        ->maxLength(500),
                    Placeholder::make('preview')
                        ->label('Entran en la planilla')
                        ->content(function (Get $get): HtmlString|string {
                            $companyId = $get('company_id') ?: (Company::active()->count() === 1 ? Company::active()->value('id') : null);

                            if (! $get('type') || ! $companyId || ($get('type') === 'payroll' && ! $get('payroll_period_id'))) {
                                return 'Elegir el tipo de pago para ver cuántos pagos en efectivo hay pendientes.';
                            }

                            $count = app(CashPaymentSheetService::class)
                                ->eligible($get('type'), (int) $companyId, $get('payroll_period_id') ? (int) $get('payroll_period_id') : null)
                                ->count();

                            return $count === 0
                                ? 'No hay pagos en efectivo pendientes de entrega.'
                                : "{$count} pagos en efectivo pendientes de entrega.";
                        }),
                ])
                ->action(function (array $data): void {
                    $companyId = $data['company_id'] ?? Company::active()->value('id');

                    try {
                        $sheet = app(CashPaymentSheetService::class)->create(
                            $data['type'],
                            (int) $companyId,
                            isset($data['payroll_period_id']) ? (int) $data['payroll_period_id'] : null,
                            $data['payment_date'],
                            $data['notes'] ?? null,
                            (int) Auth::id(),
                        );
                    } catch (DomainException $e) {
                        Notification::make()->warning()->title('No se generó la planilla')->body($e->getMessage())->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Planilla generada')
                        ->body("Planilla N.° {$sheet->id} con {$sheet->items()->count()} pagos. Imprimirla para la entrega.")
                        ->actions([
                            \Filament\Notifications\Actions\Action::make('open')
                                ->label('Abrir planilla')
                                ->url(route('cash-sheets.sheet', $sheet), shouldOpenInNewTab: true),
                        ])
                        ->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(CashPaymentSheet::query()->with(['company', 'period'])->withCount('items')->withSum('items', 'amount'))
            ->columns([
                TextColumn::make('id')->label('N.°')->sortable(),
                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => CashPaymentSheetService::typeLabel($state))
                    ->description(fn (CashPaymentSheet $record) => $record->period?->name),
                TextColumn::make('company.name')->label('Empresa')->visible(fn () => Company::active()->count() > 1),
                TextColumn::make('payment_date')->label('Fecha de pago')->date('d/m/Y')->sortable(),
                TextColumn::make('items_count')->label('Pagos')->alignEnd(),
                TextColumn::make('items_sum_amount')
                    ->label('Total')
                    ->formatStateUsing(fn ($state) => 'Gs. '.number_format((float) $state, 0, ',', '.'))
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => CashPaymentSheet::getStatusLabels()[$state] ?? $state)
                    ->color(fn (string $state) => CashPaymentSheet::getStatusColors()[$state] ?? 'gray'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(CashPaymentSheet::getStatusLabels())->default(CashPaymentSheet::STATUS_PENDING),
                SelectFilter::make('type')->label('Tipo')->options(CashPaymentSheetService::typeOptions()),
            ])
            ->actions([
                Action::make('sheet')
                    ->label('Planilla')
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->url(fn (CashPaymentSheet $record) => route('cash-sheets.sheet', $record), shouldOpenInNewTab: true),
                Action::make('receipts')
                    ->label('Constancias')
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->tooltip('Una constancia por empleado, con copia para el empleado y para la empresa')
                    ->url(fn (CashPaymentSheet $record) => route('cash-sheets.receipts', $record), shouldOpenInNewTab: true),
                Action::make('register')
                    ->label('Registrar entrega')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (CashPaymentSheet $record) => $record->isPending())
                    ->authorize(fn () => auth()->user()?->can('confirm_disbursement_batch') ?? false)
                    ->modalHeading('Registrar la entrega')
                    ->modalDescription('Adjuntar la planilla firmada. Quienes no cobraron quedan sin pagar y vuelven a estar disponibles para otra planilla.')
                    ->modalSubmitActionLabel('Registrar entrega')
                    ->form(fn (CashPaymentSheet $record) => [
                        FileUpload::make('signed')
                            ->label('Planilla firmada (PDF o foto)')
                            ->disk('local')
                            ->visibility('private')
                            ->directory('cash-sheets')
                            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                            ->maxSize(10240)
                            ->getUploadedFileNameForStorageUsing(fn ($file): string => 'planilla_efectivo_'.$record->id.'_'.now()->format('Y-m-d_H-i-s').'.'.$file->getClientOriginalExtension())
                            ->required(),
                        CheckboxList::make('not_delivered')
                            ->label('No cobraron')
                            ->options($record->items()->with('employee')->get()->mapWithKeys(fn ($item) => [$item->id => $item->employee?->full_name.' - Gs. '.number_format((float) $item->amount, 0, ',', '.')])->all())
                            ->searchable()
                            ->columns(1),
                    ])
                    ->action(function (CashPaymentSheet $record, array $data): void {
                        try {
                            $result = app(CashPaymentSheetService::class)->confirm(
                                $record,
                                (string) $data['signed'],
                                array_map('intval', $data['not_delivered'] ?? []),
                                (int) Auth::id(),
                            );
                        } catch (DomainException $e) {
                            Notification::make()->danger()->title('No se registró la entrega')->body($e->getMessage())->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Entrega registrada')
                            ->body("{$result['delivered']} pagos entregados"
                                .($result['not_delivered'] > 0 ? ", {$result['not_delivered']} sin cobrar" : '')
                                .($result['skipped'] > 0 ? ", {$result['skipped']} omitidos porque ya no correspondían" : '').'.')
                            ->send();
                    }),
                Action::make('signed')
                    ->label('Planilla firmada')
                    ->icon('heroicon-o-paper-clip')
                    ->color('gray')
                    ->visible(fn (CashPaymentSheet $record) => filled($record->signed_path))
                    ->url(fn (CashPaymentSheet $record) => route('cash-sheets.signed', $record), shouldOpenInNewTab: true),
                Action::make('cancel')
                    ->label('Cancelar')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (CashPaymentSheet $record) => $record->isPending())
                    ->authorize(fn () => auth()->user()?->can('cancel_disbursement_batch') ?? false)
                    ->requiresConfirmation()
                    ->modalHeading('Cancelar la planilla')
                    ->modalDescription('Los pagos vuelven a estar disponibles para otra planilla. La planilla queda como registro.')
                    ->modalSubmitActionLabel('Sí, cancelar')
                    ->action(function (CashPaymentSheet $record): void {
                        try {
                            app(CashPaymentSheetService::class)->cancel($record);
                        } catch (DomainException $e) {
                            Notification::make()->danger()->title('No se pudo cancelar')->body($e->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title('Planilla cancelada')->send();
                    }),
            ])
            ->defaultSort('id', 'desc')
            ->paginationPageOptions([10, 25, 50, 100])
            ->emptyStateHeading('Sin planillas')
            ->emptyStateDescription('Generar una planilla para entregar pagos en efectivo con constancia firmada.')
            ->emptyStateIcon('heroicon-o-banknotes');
    }
}
