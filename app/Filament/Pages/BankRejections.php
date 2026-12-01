<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\DisbursementBatchResource;
use App\Filament\Resources\EmployeeResource;
use App\Models\Advance;
use App\Models\BankRejection;
use App\Models\DisbursementBatch;
use App\Services\BankRejectionService;
use DomainException;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Bandeja de lo que el banco rechazó y todavía no se pagó: reúne los rechazos de todos los lotes (adelantos,
 * planilla, préstamos y aguinaldos) con su motivo y el lote de origen, y permite reintentarlos juntos en un
 * lote nuevo o pasarlos a efectivo. Es una Page (no un Resource) porque solo lee `BankRejection` y se protege
 * con los permisos de los lotes.
 */
class BankRejections extends Page implements HasTable
{
    use InteractsWithTable;
    use UsesNavigationLayout;

    protected static ?string $navigationLabel = 'Rechazos del banco';

    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $navigationGroup = 'Nóminas';

    protected static ?int $navigationSort = 11;

    protected static ?string $title = 'Rechazos del banco';

    protected static ?string $slug = 'rechazos-del-banco';

    protected static string $view = 'filament.pages.bank-rejections';

    /** Quien puede ver los lotes bancarios. */
    public static function canAccess(): bool
    {
        return DisbursementBatchResource::canViewAny();
    }

    /** Cantidad de rechazos sin resolver. */
    public static function getNavigationBadge(): ?string
    {
        $pending = BankRejection::query()->pending()->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                BankRejection::query()
                    ->pending()
                    ->with(['batch', 'employee.bankAccounts', 'rejectable'])
            )
            ->columns([
                TextColumn::make('employee.full_name')
                    ->label('Empleado')
                    ->description(fn (BankRejection $record) => 'CI '.$record->employee?->ci)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas(
                        'employee',
                        fn (Builder $e) => $e->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('ci', 'like', "%{$search}%")
                    )),
                TextColumn::make('batch.type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => $state ? DisbursementBatch::getTypeLabel($state) : null)
                    ->color(fn (?string $state) => $state ? DisbursementBatch::getTypeColor($state) : 'gray'),
                TextColumn::make('amount')
                    ->label('Monto')
                    ->formatStateUsing(fn ($state) => 'Gs. '.number_format((float) $state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('reason')
                    ->label('Motivo')
                    ->formatStateUsing(fn ($state, BankRejection $record) => $record->reasonLabel())
                    ->badge()
                    ->color('danger'),
                TextColumn::make('account')
                    ->label('Cuenta bancaria')
                    ->state(fn (BankRejection $record) => $record->employee?->bankAccounts->contains(fn ($a) => $a->is_primary && $a->status === 'active')
                        ? ($record->accountChangedSinceRejection() ? 'Actualizada desde el rechazo' : 'Sin cambios desde el rechazo')
                        : 'Sin cuenta principal activa')
                    ->badge()
                    ->color(fn (string $state) => $state === 'Actualizada desde el rechazo' ? 'success' : 'warning'),
                TextColumn::make('batch.id')
                    ->label('Lote de origen')
                    ->formatStateUsing(fn ($state) => "Lote #{$state}")
                    ->url(fn (BankRejection $record) => DisbursementBatchResource::getUrl('view', ['record' => $record->disbursement_batch_id])),
                TextColumn::make('created_at')
                    ->label('Rechazado el')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Tipo')
                    ->options(DisbursementBatch::getTypeOptions())
                    ->query(fn (Builder $query, array $data) => filled($data['value'])
                        ? $query->whereHas('batch', fn (Builder $b) => $b->where('type', $data['value']))
                        : $query),
                SelectFilter::make('reason')
                    ->label('Motivo')
                    ->options(Advance::getBankRejectionReasonOptions()),
            ])
            ->actions([
                Action::make('open_employee')
                    ->label('Ver empleado')
                    ->icon('heroicon-o-user')
                    ->color('gray')
                    ->url(fn (BankRejection $record) => EmployeeResource::getUrl('view', ['record' => $record->employee_id]))
                    ->tooltip('Abrir la ficha para corregir la cuenta bancaria antes de reintentar'),
                Action::make('pay_cash')
                    ->label('Pagar en efectivo')
                    ->icon('heroicon-o-banknotes')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Pasar a efectivo')
                    ->modalDescription('El pago deja de ir por el banco: el registro pasa a método Efectivo y se paga por el circuito de efectivo de su módulo.')
                    ->modalSubmitActionLabel('Sí, pasar a efectivo')
                    ->authorize(fn () => self::canResolve())
                    ->action(fn (BankRejection $record) => $this->payInCash(new Collection([$record]))),
            ])
            ->bulkActions([
                BulkAction::make('retry')
                    ->label('Reintentar en un lote nuevo')
                    ->icon('heroicon-o-arrow-path')
                    ->color('primary')
                    ->modalHeading('Reintentar en un lote nuevo')
                    ->modalDescription('Se arma un lote solo con lo rechazado seleccionado. Revisar antes que las cuentas bancarias estén corregidas.')
                    ->modalSubmitActionLabel('Crear lote')
                    ->form([
                        DatePicker::make('fecha_credito')
                            ->label('Fecha de crédito')
                            ->default(now()->addDay())
                            ->minDate(now()->startOfDay())
                            ->required(),
                        Textarea::make('notes')
                            ->label('Notas')
                            ->rows(2)
                            ->maxLength(500),
                    ])
                    ->authorize(fn () => auth()->user()?->can('create_disbursement_batch') ?? false)
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => $this->retry($records, $data)),
                BulkAction::make('pay_cash_bulk')
                    ->label('Pagar en efectivo')
                    ->icon('heroicon-o-banknotes')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Pasar a efectivo')
                    ->modalDescription('Los registros seleccionados pasan a método Efectivo y salen del circuito bancario.')
                    ->modalSubmitActionLabel('Sí, pasar a efectivo')
                    ->authorize(fn () => self::canResolve())
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records) => $this->payInCash($records)),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginationPageOptions([10, 25, 50, 100])
            ->emptyStateHeading('Sin rechazos pendientes')
            ->emptyStateDescription('Cuando el banco rechace pagos al confirmar un lote, aparecen acá hasta resolverlos.')
            ->emptyStateIcon('heroicon-o-check-circle');
    }

    /** Pasar a efectivo exige poder confirmar lotes. */
    public static function canResolve(): bool
    {
        return auth()->user()?->can('confirm_disbursement_batch') ?? false;
    }

    /**
     * Arma el lote de reintento e informa el resultado.
     *
     * @param  Collection<int, BankRejection>  $records
     * @param  array<string, mixed>  $data
     */
    private function retry(Collection $records, array $data): void
    {
        try {
            $result = app(BankRejectionService::class)->retry($records, $data['fecha_credito'], $data['notes'] ?? null, (int) Auth::id());
        } catch (DomainException $e) {
            Notification::make()->danger()->title('No se pudo crear el lote')->body($e->getMessage())->send();

            return;
        }

        $extra = array_filter([
            $result['missing_account'] > 0 ? "{$result['missing_account']} sin cuenta bancaria principal activa (siguen pendientes)" : null,
            $result['skipped'] > 0 ? "{$result['skipped']} ya resueltos por otra vía" : null,
        ]);

        if ($result['batch'] === null) {
            Notification::make()->warning()->title('No se creó ningún lote')->body($extra ? implode('; ', $extra).'.' : 'Ningún rechazo seleccionado puede reintentarse.')->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Lote creado')
            ->body("Se reintentan {$result['retried']} pagos en el lote #{$result['batch']->id}.".($extra ? ' Omitidos: '.implode('; ', $extra).'.' : ''))
            ->actions([
                \Filament\Notifications\Actions\Action::make('view')
                    ->label('Ver lote')
                    ->url(DisbursementBatchResource::getUrl('view', ['record' => $result['batch']])),
            ])
            ->send();
    }

    /**
     * Pasa los rechazos a efectivo e informa el resultado.
     *
     * @param  Collection<int, BankRejection>  $records
     */
    private function payInCash(Collection $records): void
    {
        $result = app(BankRejectionService::class)->payInCash($records, (int) Auth::id());

        Notification::make()
            ->success()
            ->title('Pasado a efectivo')
            ->body("{$result['cash']} pasaron a efectivo".($result['skipped'] > 0 ? " y {$result['skipped']} ya estaban resueltos por otra vía." : '.'))
            ->send();
    }
}
