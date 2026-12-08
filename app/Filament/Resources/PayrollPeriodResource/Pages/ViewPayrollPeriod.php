<?php

namespace App\Filament\Resources\PayrollPeriodResource\Pages;

use App\Filament\Pages\ContractReport;
use App\Filament\Pages\SalaryReport;
use App\Filament\Resources\DisbursementBatchResource;
use App\Filament\Resources\PayrollPeriodResource;
use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Contract;
use App\Models\DisbursementBatch;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Services\PayrollPreflightService;
use App\Services\PayrollService;
use App\Settings\GeneralSettings;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

class ViewPayrollPeriod extends ViewRecord
{
    protected static string $resource = PayrollPeriodResource::class;

    /** Empleados que se calculan por tanda: acota el tiempo de cada petición en hostings sin cola de trabajos. */
    public const BATCH_SIZE = 20;

    /** @var bool Hay una generación por tandas en curso en este navegador. */
    #[Locked]
    public bool $batchRunning = false;

    /** @var int Empleados con recibo por generar al iniciar la generación (para la barra de avance). */
    #[Locked]
    public int $batchTotal = 0;

    /** @var int Recibos generados hasta ahora en esta corrida. */
    #[Locked]
    public int $batchGenerated = 0;

    /** @var list<int> Empleados ya intentados (con o sin recibo): no se reintentan en la misma corrida. */
    #[Locked]
    public array $batchTried = [];

    /** @var list<array{name: string, ci: int|string, reason: string}> Empleados omitidos con su motivo. */
    #[Locked]
    public array $batchSkipped = [];

    /**
     * Carga la planilla con conteos de recibos por estado en una sola query.
     */
    protected function resolveRecord(int|string $key): Model
    {
        return PayrollPeriod::withCount([
            'payrolls as total_payrolls_count',
            'payrolls as draft_payrolls_count' => fn ($q) => $q->where('status', 'draft'),
            'payrolls as approved_payrolls_count' => fn ($q) => $q->where('status', 'approved'),
            'payrolls as paid_payrolls_count' => fn ($q) => $q->where('status', 'paid'),
        ])->findOrFail($key);
    }

    /**
     * Subtítulo de la página: barra de avance mientras se generan los recibos por tandas.
     */
    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        if (! $this->batchRunning) {
            return null;
        }

        $done = count($this->batchTried);
        $percent = $this->batchTotal > 0 ? min(100, (int) round($done / $this->batchTotal * 100)) : 0;
        $label = e("Generando recibos: {$done} de {$this->batchTotal}. No cierre esta pantalla hasta que termine.");

        return new HtmlString(
            '<div style="max-width:32rem;margin-top:.5rem;">'
            .'<div style="font-size:.875rem;margin-bottom:.25rem;">'.$label.'</div>'
            .'<div style="height:.5rem;border-radius:9999px;background:rgba(var(--gray-500),.2);overflow:hidden;">'
            .'<div style="height:100%;width:'.$percent.'%;background:rgb(var(--primary-500));transition:width .3s;"></div>'
            .'</div></div>'
        );
    }

    /**
     * Empleados que todavía no tienen recibo en la planilla y entran en la generación.
     */
    private function pendingEmployeesCount(): int
    {
        $existingIds = $this->record->payrolls()->pluck('employee_id');

        return Employee::where('status', 'active')
            ->whereHas('activeContract', fn ($q) => $q->where('payroll_type', $this->record->frequency)->whereNotNull('salary'))
            ->when($this->record->company_id, fn ($q) => $q->whereHas('branch', fn ($q) => $q->where('company_id', $this->record->company_id)))
            ->whereNotIn('id', $existingIds)
            ->count();
    }

    /**
     * Arranca la generación por tandas: deja el estado en cero y pide la primera tanda al navegador.
     */
    public function startBatchGeneration(): void
    {
        abort_unless(auth()->user()->can('generate_payrolls_period'), 403);

        $this->batchRunning = true;
        $this->batchTotal = $this->pendingEmployeesCount();
        $this->batchGenerated = 0;
        $this->batchTried = [];
        $this->batchSkipped = [];

        $this->js('$wire.generateNextBatch()');
    }

    /**
     * Genera la siguiente tanda de recibos y, si quedan empleados, pide la siguiente al navegador.
     *
     * Cada tanda es una petición corta; lo ya generado queda guardado, así que si se corta la conexión
     * basta con volver a pulsar «Generar Recibos» para continuar donde quedó.
     */
    public function generateNextBatch(PayrollService $payrollService): void
    {
        abort_unless(auth()->user()->can('generate_payrolls_period'), 403);

        if (! $this->batchRunning) {
            return;
        }

        try {
            $result = $payrollService->generateForPeriod($this->record, limit: self::BATCH_SIZE, exclude: $this->batchTried);
        } catch (\Throwable $e) {
            $this->resetBatchState();

            Notification::make()
                ->danger()
                ->title('No se pudo continuar la generación')
                ->body($e instanceof \InvalidArgumentException ? $e->getMessage() : 'Ocurrió un error. Los recibos ya generados se conservan: volver a pulsar «Generar Recibos» para continuar.')
                ->persistent()
                ->send();

            return;
        }

        $this->batchGenerated += $result['generated'];
        $this->batchTried = array_values(array_unique(array_merge($this->batchTried, $result['attempted'])));
        $this->batchSkipped = array_merge($this->batchSkipped, $result['skipped']);

        if ($result['remaining'] > 0 && $result['attempted'] !== []) {
            $this->js('setTimeout(() => $wire.generateNextBatch(), 50)');

            return;
        }

        $this->finishBatchGeneration();
    }

    /**
     * Cierra la corrida: pasa la planilla a «En proceso», avisa el resultado y recarga la pantalla.
     */
    private function finishBatchGeneration(): void
    {
        $count = $this->batchGenerated;
        $skipped = $this->batchSkipped;
        $this->resetBatchState();

        if ($count > 0) {
            $this->record->update(['status' => 'processing']);

            $reciboLabel = $count === 1 ? '1 recibo generado' : "{$count} recibos generados";
            $bodyParts = [$this->record->name];
            if ($this->record->company) {
                $bodyParts[] = $this->record->company->name;
            }

            Notification::make()
                ->success()
                ->title($reciboLabel)
                ->body(implode(' · ', $bodyParts))
                ->send();

            // Alerta si hay contratos por vencer en el período de esta planilla
            $alertDays = app(GeneralSettings::class)->contract_alert_days;
            $expiringCount = Contract::expiringSoon($alertDays)
                ->when($this->record->company_id, fn ($q) => $q->whereHas(
                    'employee.branch',
                    fn ($q) => $q->where('company_id', $this->record->company_id)
                ))
                ->count();

            if ($expiringCount > 0) {
                $label = $expiringCount === 1
                    ? '1 empleado tiene contrato por vencer'
                    : "{$expiringCount} empleados tienen contrato por vencer";

                Notification::make()
                    ->warning()
                    ->title('Contratos por vencer')
                    ->body("{$label} en los próximos {$alertDays} días.")
                    ->persistent()
                    ->actions([
                        \Filament\Notifications\Actions\Action::make('ver_reporte')
                            ->label('Ver reporte')
                            ->url(ContractReport::getUrl())
                            ->button(),
                    ])
                    ->send();
            }
        } else {
            Notification::make()
                ->warning()
                ->title('No se generaron recibos')
                ->body('Todos los empleados activos ya tienen recibo en esta planilla.')
                ->send();
        }

        if (! empty($skipped)) {
            $lines = array_map(
                fn ($s) => "{$s['name']} (CI: {$s['ci']}) — {$s['reason']}",
                $skipped
            );
            $noun = count($skipped) === 1 ? 'empleado omitido' : 'empleados omitidos';

            Notification::make()
                ->warning()
                ->title(count($skipped).' '.$noun)
                ->body(implode("\n", $lines))
                ->persistent()
                ->send();
        }

        $this->js('window.location.reload()');
    }

    /** Limpia el estado de la generación por tandas. */
    private function resetBatchState(): void
    {
        $this->batchRunning = false;
        $this->batchTotal = 0;
        $this->batchGenerated = 0;
        $this->batchTried = [];
        $this->batchSkipped = [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate_payrolls')
                ->label('Generar Recibos')
                ->icon('heroicon-o-document-plus')
                ->color('success')
                ->mountUsing(function (?Form $form, Action $action) {
                    $existingIds = $this->record->payrolls()->pluck('employee_id');

                    $pending = Employee::where('status', 'active')
                        ->whereHas(
                            'activeContract',
                            fn ($q) => $q->where('payroll_type', $this->record->frequency)->whereNotNull('salary')
                        )
                        ->when($this->record->company_id, fn ($q) => $q->whereHas('branch', fn ($q) => $q->where('company_id', $this->record->company_id)))
                        ->whereNotIn('id', $existingIds)
                        ->count();

                    if ($pending === 0) {
                        Notification::make()
                            ->warning()
                            ->title('Todos los recibos ya están generados')
                            ->body('No quedan empleados activos sin recibo en esta planilla.')
                            ->send();

                        $action->halt();

                        return;
                    }

                    $form?->fill();
                })
                ->modalHeading('Generar Recibos de Nómina')
                ->modalSubmitActionLabel('Generar')
                ->modalDescription(function () {
                    $existingIds = $this->record->payrolls()->pluck('employee_id');

                    $pending = Employee::where('status', 'active')
                        ->whereHas('activeContract', fn ($q) => $q->where('payroll_type', $this->record->frequency)->whereNotNull('salary'))
                        ->when($this->record->company_id, fn ($q) => $q->whereHas('branch', fn ($q) => $q->where('company_id', $this->record->company_id)))
                        ->whereNotIn('id', $existingIds)
                        ->count();

                    $companyName = $this->record->company?->name;
                    $companyLabel = $companyName ? "Empresa: {$companyName}" : '';
                    $employeeLabel = $pending === 1 ? '1 empleado sin recibo' : "{$pending} empleados sin recibo";

                    $summary = e(implode(' · ', array_filter([$companyLabel, $employeeLabel])));

                    // Avisos previos (no bloquean): lo que suele descubrirse a mano después de generar.
                    $warnings = app(PayrollPreflightService::class)->check($this->record);

                    if ($warnings === []) {
                        return new HtmlString($summary);
                    }

                    $items = collect($warnings)
                        ->map(fn (array $warning) => '<li>'.e($warning['count'].' '.$warning['label']).'</li>')
                        ->implode('');

                    return new HtmlString($summary.'<p style="margin-top:.75rem;font-weight:600;">Revisar antes de generar:</p><ul style="list-style:disc;padding-left:1.25rem;text-align:left;">'.$items.'</ul>');
                })
                ->action(function () {
                    $this->startBatchGeneration();
                })
                ->visible(fn () => in_array($this->record->status, ['draft', 'processing']) && auth()->user()->can('generate_payrolls_period')),

            Action::make('approve_all_payrolls')
                ->label('Aprobar Todos')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Aprobar recibos sin alertas')
                ->modalSubmitActionLabel('Sí, aprobar')
                ->modalDescription(function () {
                    $drafts = $this->record->payrolls()->where('status', 'draft');
                    $total = (clone $drafts)->count();
                    $alerts = (clone $drafts)->lowNet()->count();
                    $clean = $total - $alerts;
                    $noun = $clean === 1 ? '1 recibo en borrador' : "{$clean} recibos en borrador";
                    $text = "Se aprobarán {$noun} sin alertas de la planilla {$this->record->name}.";

                    if ($alerts > 0) {
                        $left = $alerts === 1 ? '1 recibo con neto bajo o negativo queda' : "{$alerts} recibos con neto bajo o negativo quedan";
                        $text .= " {$left} en borrador para revisarlos uno por uno (filtro «Neto bajo»).";
                    }

                    return $text;
                })
                ->action(function () {
                    $count = 0;
                    $this->record->payrolls()
                        ->where('status', 'draft')
                        ->get()
                        ->each(function (Payroll $payroll) use (&$count) {
                            if ($payroll->lowNetLevel() !== null) {
                                return;
                            }

                            $payroll->update([
                                'status' => 'approved',
                                'approved_by_id' => Auth::id(),
                                'approved_at' => now(),
                            ]);
                            $count++;
                        });

                    $left = $this->record->payrolls()->where('status', 'draft')->count();
                    $noun = $count === 1 ? '1 recibo aprobado' : "{$count} recibos aprobados";

                    Notification::make()
                        ->success()
                        ->title($noun)
                        ->body($left > 0 ? "Quedan {$left} en borrador con neto bajo o negativo para revisar." : null)
                        ->send();

                    $this->js('window.location.reload()');
                })
                ->visible(fn () => $this->record->status === 'processing'
                    && $this->record->payrolls()->where('status', 'draft')->exists()
                    && auth()->user()->can('approve_payroll')),

            Action::make('close_period')
                ->label('Cerrar Planilla')
                ->icon('heroicon-o-lock-closed')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Cerrar Planilla de Nómina')
                ->modalDescription(function () {
                    $paid = $this->record->payrolls()->where('status', 'paid')->count();
                    $disbursed = $this->record->payrolls()->where('status', 'disbursed')->count();
                    $total = $paid + $disbursed;

                    $detail = $disbursed > 0
                        ? "{$paid} pagados y {$disbursed} acreditados por el banco"
                        : "{$paid} pagados";

                    $base = "La planilla {$this->record->name} tiene {$total} recibos listos ({$detail}). ".
                        'Una vez cerrada, no se podrán generar más recibos ni realizar modificaciones.';

                    $payrollEmployeeIds = $this->record->payrolls()->pluck('employee_id');

                    $missingCount = Employee::where('status', 'active')
                        ->whereHas(
                            'activeContract',
                            fn ($q) => $q
                                ->where('payroll_type', $this->record->frequency)
                                ->whereNotNull('salary')
                        )
                        ->when($this->record->company_id, fn ($q) => $q->whereHas('branch', fn ($q) => $q->where('company_id', $this->record->company_id)))
                        ->whereNotIn('id', $payrollEmployeeIds)
                        ->count();

                    if ($missingCount > 0) {
                        $noun = $missingCount === 1 ? 'empleado activo no tiene recibo' : 'empleados activos no tienen recibo';
                        $base .= " Atención: {$missingCount} {$noun} en esta planilla.";
                    }

                    $noShiftDays = AttendanceDay::query()
                        ->noExpectedShift()
                        ->whereBetween('attendance_days.date', [$this->record->start_date->toDateString(), $this->record->end_date->toDateString()])
                        ->whereIn('attendance_days.employee_id', $payrollEmployeeIds)
                        ->count();

                    if ($noShiftDays > 0) {
                        $noun = $noShiftDays === 1 ? 'jornada del período se registró' : 'jornadas del período se registraron';
                        $base .= " Atención: {$noShiftDays} {$noun} sin horario esperado, por lo que no se calcularon tardanza ni horas extra.";
                    }

                    return $base;
                })
                ->disabled(function () {
                    return $this->record->payrolls()->whereIn('status', ['draft', 'approved'])->exists();
                })
                ->tooltip(function () {
                    $draft = $this->record->payrolls()->where('status', 'draft')->count();
                    $approvedCash = $this->record->payrolls()
                        ->where('status', 'approved')->where('payment_method', 'cash')->count();
                    $approvedTransfer = $this->record->payrolls()
                        ->where('status', 'approved')->where('payment_method', 'transfer')->count();

                    if ($draft === 0 && $approvedCash === 0 && $approvedTransfer === 0) {
                        return null;
                    }

                    $parts = [];
                    if ($draft > 0) {
                        $noun = $draft === 1 ? 'recibo en borrador' : 'recibos en borrador';
                        $parts[] = "{$draft} {$noun}";
                    }
                    if ($approvedCash > 0) {
                        $noun = $approvedCash === 1 ? 'aprobado en efectivo sin marcar como pagado' : 'aprobados en efectivo sin marcar como pagados';
                        $parts[] = "{$approvedCash} {$noun}";
                    }
                    if ($approvedTransfer > 0) {
                        $noun = $approvedTransfer === 1 ? 'aprobado por transferencia pendiente de enviar al banco' : 'aprobados por transferencia pendientes de enviar al banco';
                        $parts[] = "{$approvedTransfer} {$noun}";
                    }

                    return implode(' · ', $parts);
                })
                ->action(function () {
                    $this->record->update([
                        'status' => 'closed',
                        'closed_at' => now(),
                    ]);

                    Notification::make()
                        ->success()
                        ->title('Planilla cerrada')
                        ->body("La planilla {$this->record->name} ha sido cerrada exitosamente.")
                        ->send();

                    $this->refreshFormData(['status', 'closed_at', 'updated_at']);
                })
                ->visible(fn () => $this->record->status === 'processing'
                    && $this->record->payrolls()->exists()
                    && auth()->user()->can('close_payroll_period')),

            Action::make('reopen_period')
                ->label('Reabrir Planilla')
                ->icon('heroicon-o-lock-open')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Reabrir Planilla de Nómina')
                ->modalDescription(
                    fn () => "¿Está seguro de reabrir la planilla {$this->record->name}? ".
                        'Esto permitirá realizar modificaciones nuevamente.'
                )
                ->action(function () {
                    $this->record->update([
                        'status' => 'processing',
                        'closed_at' => null,
                    ]);

                    Notification::make()
                        ->success()
                        ->title('Planilla reabierta')
                        ->body("La planilla {$this->record->name} ha sido reabierta exitosamente.")
                        ->send();

                    $this->refreshFormData(['status', 'closed_at', 'updated_at']);
                })
                ->visible(fn () => $this->record->status === 'closed' && auth()->user()->can('reopen_payroll_period')),

            ActionGroup::make([
                Action::make('create_payroll_batch')
                    ->label('Enviar al Banco')
                    ->icon('heroicon-o-building-library')
                    ->color('info')
                    ->mountUsing(function (Form $form, Action $action) {
                        $hasPayrolls = Payroll::query()
                            ->where('payroll_period_id', $this->record->id)
                            ->where('status', 'approved')
                            ->where('payment_method', 'transfer')
                            ->whereNull('disbursement_batch_id')
                            ->exists();

                        if (! $hasPayrolls) {
                            Notification::make()
                                ->warning()
                                ->title('Sin recibos disponibles')
                                ->body('No hay recibos aprobados por transferencia sin lote asignado en esta planilla.')
                                ->send();

                            $action->halt();

                            return;
                        }

                        $form->fill(['fecha_credito' => today()->format('Y-m-d')]);
                    })
                    ->modalHeading('Crear lote de pago bancario')
                    ->modalSubmitActionLabel('Crear lote')
                    ->form(function () {
                        $companyOptions = Company::query()
                            ->whereHas(
                                'branches.employees.payrolls',
                                fn ($q) => $q
                                    ->where('payroll_period_id', $this->record->id)
                                    ->where('status', 'approved')
                                    ->where('payment_method', 'transfer')
                                    ->whereNull('disbursement_batch_id')
                            )
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->toArray();

                        $periodId = $this->record->id;
                        $isSingleCompany = count($companyOptions) <= 1;
                        $defaultCompanyId = $isSingleCompany && count($companyOptions) === 1
                            ? array_key_first($companyOptions)
                            : null;

                        return [
                            Select::make('company_id')
                                ->label('Empresa')
                                ->options($companyOptions)
                                ->required()
                                ->native(false)
                                ->live()
                                ->visible(fn () => ! $isSingleCompany)
                                ->default($defaultCompanyId)
                                ->helperText('Solo se muestran empresas con recibos aprobados por transferencia sin lote.'),

                            Placeholder::make('missing_accounts_warning')
                                ->label('')
                                ->content(function (Get $get) use ($periodId, $isSingleCompany, $defaultCompanyId) {
                                    $companyId = $isSingleCompany ? $defaultCompanyId : $get('company_id');

                                    if (! $companyId) {
                                        return '';
                                    }

                                    $missing = Payroll::query()
                                        ->where('payroll_period_id', $periodId)
                                        ->where('status', 'approved')
                                        ->where('payment_method', 'transfer')
                                        ->whereNull('disbursement_batch_id')
                                        ->whereHas('employee.branch', fn ($q) => $q->where('company_id', $companyId))
                                        ->whereDoesntHave(
                                            'employee.bankAccounts',
                                            fn ($q) => $q->where('is_primary', true)->where('status', 'active')
                                        )
                                        ->with('employee')
                                        ->get();

                                    if ($missing->isEmpty()) {
                                        return new HtmlString(
                                            '<div class="rounded-lg bg-success-50 border border-success-200 p-3 text-sm text-success-700">'
                                            .'✓ Todos los empleados tienen cuenta bancaria activa registrada.'
                                            .'</div>'
                                        );
                                    }

                                    $count = $missing->count();
                                    $label = $count === 1 ? 'empleado' : 'empleados';
                                    $names = $missing->map(fn ($p) => $p->employee->full_name)->join(', ');

                                    return new HtmlString(
                                        '<div class="rounded-lg bg-danger-50 border border-danger-200 p-4 text-sm">'
                                        .'<p class="font-semibold text-danger-700 mb-1">⚠ '.$count.' '.$label.' sin cuenta bancaria activa</p>'
                                        .'<p class="text-danger-600 mb-2">No se puede crear el lote hasta que todos los empleados tengan cuenta bancaria registrada.</p>'
                                        .'<p class="text-danger-700">'.$names.'</p>'
                                        .'</div>'
                                    );
                                })
                                ->visible(fn (Get $get) => $isSingleCompany ? (bool) $defaultCompanyId : (bool) $get('company_id')),

                            DatePicker::make('fecha_credito')
                                ->label('Fecha de acreditación')
                                ->required()
                                ->native(false)
                                ->displayFormat('d/m/Y')
                                ->closeOnDateSelection()
                                ->helperText('Fecha en que el banco acreditará los fondos en las cuentas de los empleados.'),

                            Textarea::make('notes')
                                ->label('Notas')
                                ->placeholder('Observaciones opcionales...')
                                ->rows(2),
                        ];
                    })
                    ->action(function (array $data) {
                        $companyOptions = Company::query()
                            ->whereHas(
                                'branches.employees.payrolls',
                                fn ($q) => $q
                                    ->where('payroll_period_id', $this->record->id)
                                    ->where('status', 'approved')
                                    ->where('payment_method', 'transfer')
                                    ->whereNull('disbursement_batch_id')
                            )
                            ->pluck('id')
                            ->toArray();

                        $companyId = $data['company_id'] ?? (count($companyOptions) === 1 ? $companyOptions[0] : null);

                        if (! $companyId) {
                            Notification::make()->danger()->title('Seleccione una empresa')->send();

                            return;
                        }

                        $missingAccounts = Payroll::query()
                            ->where('payroll_period_id', $this->record->id)
                            ->where('status', 'approved')
                            ->where('payment_method', 'transfer')
                            ->whereNull('disbursement_batch_id')
                            ->whereHas('employee.branch', fn ($q) => $q->where('company_id', $companyId))
                            ->whereDoesntHave(
                                'employee.bankAccounts',
                                fn ($q) => $q->where('is_primary', true)->where('status', 'active')
                            )
                            ->with('employee')
                            ->get();

                        if ($missingAccounts->isNotEmpty()) {
                            Notification::make()
                                ->danger()
                                ->title('Hay empleados sin cuenta bancaria')
                                ->body('Registre las cuentas bancarias faltantes antes de crear el lote.')
                                ->send();

                            return;
                        }

                        $batch = DisbursementBatch::create([
                            'type' => 'payroll',
                            'company_id' => $companyId,
                            'fecha_credito' => $data['fecha_credito'],
                            'status' => 'pending',
                            'notes' => $data['notes'] ?? null,
                            'created_by_id' => Auth::id(),
                        ]);

                        $updated = Payroll::query()
                            ->where('payroll_period_id', $this->record->id)
                            ->where('status', 'approved')
                            ->where('payment_method', 'transfer')
                            ->whereNull('disbursement_batch_id')
                            ->whereHas('employee.branch', fn ($q) => $q->where('company_id', $companyId))
                            ->update(['disbursement_batch_id' => $batch->id]);

                        Notification::make()
                            ->success()
                            ->title('Lote creado')
                            ->body("Se creó el lote con {$updated} ".($updated === 1 ? 'recibo' : 'recibos').'. Redirigiendo...')
                            ->send();

                        $this->redirect(DisbursementBatchResource::getUrl('view', ['record' => $batch]));
                    })
                    ->visible(fn () => $this->record->status === 'processing' && auth()->user()->can('create_disbursement_batch')),

                Action::make('mark_cash_paid')
                    ->label('Marcar Efectivo como Pagado')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Marcar recibos en efectivo como pagados')
                    ->modalDescription(function () {
                        $count = $this->record->payrolls()
                            ->where('payment_method', 'cash')
                            ->where('status', 'approved')
                            ->count();

                        return "Se marcarán como Pagados {$count} recibo(s) aprobados con método de pago Efectivo.";
                    })
                    ->modalSubmitActionLabel('Sí, marcar como pagados')
                    ->before(function (Action $action) {
                        $count = $this->record->payrolls()
                            ->where('payment_method', 'cash')
                            ->where('status', 'approved')
                            ->count();

                        if ($count === 0) {
                            Notification::make()
                                ->warning()
                                ->title('Sin recibos para marcar')
                                ->body('No hay recibos aprobados con método de pago Efectivo en esta planilla.')
                                ->send();

                            $action->cancel();
                        }
                    })
                    ->action(function () {
                        $updated = 0;
                        $this->record->payrolls()
                            ->where('payment_method', 'cash')
                            ->where('status', 'approved')
                            ->get()
                            ->each(function (Payroll $payroll) use (&$updated) {
                                if ($payroll->markAsPaid(Auth::id())['success']) {
                                    $updated++;
                                }
                            });

                        Notification::make()
                            ->success()
                            ->title('Recibos marcados como pagados')
                            ->body("{$updated} recibo(s) en efectivo fueron marcados como Pagados.")
                            ->send();

                        $this->js('window.location.reload()');
                    })
                    ->visible(fn () => $this->record->status === 'processing'
                        && $this->record->payrolls()->where('payment_method', 'cash')->where('status', 'approved')->exists()
                        && auth()->user()->can('mark_paid_payroll')),

                Action::make('salary_report')
                    ->label('Reporte de Salarios')
                    ->icon('heroicon-o-document-chart-bar')
                    ->color('gray')
                    ->url(fn () => SalaryReport::getUrl().'?tableFilters[period_id][value]='.$this->record->id)
                    ->openUrlInNewTab()
                    ->visible(fn () => $this->record->payrolls()->exists()),

                Action::make('regenerate_payrolls')
                    ->label('Regenerar Recibos')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Regenerar Todos los Recibos')
                    ->modalDescription(function () {
                        $approved = $this->record->payrolls()->where('status', 'approved')->count();
                        $base = "¿Está seguro de regenerar TODOS los recibos de la planilla {$this->record->name}? ".
                            'Se recalcularán percepciones, deducciones, horas extras, ausencias, cuotas de préstamos, adelantos y cuotas de retiro de mercaderías.';
                        if ($approved > 0) {
                            $noun = $approved === 1 ? 'recibo aprobado será revertido' : 'recibos aprobados serán revertidos';
                            $base .= " Atención: {$approved} {$noun} a borrador y requerirán nueva aprobación.";
                        }

                        return $base;
                    })
                    ->modalSubmitActionLabel('Sí, regenerar')
                    ->action(function (PayrollService $payrollService) {
                        $payrolls = $this->record->payrolls()->whereIn('status', ['draft', 'approved'])->with('employee')->get();

                        if ($payrolls->isEmpty()) {
                            Notification::make()
                                ->warning()
                                ->title('Sin recibos para regenerar')
                                ->body('No hay recibos en estado borrador o aprobado para regenerar.')
                                ->send();

                            return;
                        }

                        $count = 0;
                        $failedEmployees = [];

                        foreach ($payrolls as $payroll) {
                            try {
                                if ($payroll->status === 'approved') {
                                    $payroll->update(['status' => 'draft']);
                                }
                                $payrollService->regenerateForEmployee($payroll);
                                $count++;
                            } catch (\Throwable) {
                                $failedEmployees[] = $payroll->employee->full_name;
                            }
                        }

                        if (! empty($failedEmployees)) {
                            $names = implode(', ', $failedEmployees);
                            Notification::make()
                                ->warning()
                                ->title('Regeneración parcial')
                                ->body("Se regeneraron {$count} recibos. Fallaron: {$names}. Revise el log para más detalles.")
                                ->duration(10000)
                                ->send();
                        } else {
                            Notification::make()
                                ->success()
                                ->title('Recibos regenerados')
                                ->body("Se regeneraron exitosamente {$count} recibos de nómina.")
                                ->send();
                        }
                    })
                    ->visible(fn () => $this->record->status === 'processing' && $this->record->payrolls()->whereIn('status', ['draft', 'approved'])->exists()),

                Action::make('revert_to_draft')
                    ->label('Revertir a Borrador')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading('Revertir planilla a Borrador')
                    ->modalDescription(function () {
                        $draftCount = $this->record->payrolls()->where('status', 'draft')->count();

                        return "Esta acción revertirá la planilla \"{$this->record->name}\" a estado Borrador ".
                            "y eliminará los {$draftCount} recibo(s) en borrador. ".
                            'Los recibos aprobados o pagados impiden esta acción.';
                    })
                    ->before(function (Action $action) {
                        $blockedCount = $this->record->payrolls()->whereIn('status', ['approved', 'paid'])->count();
                        if ($blockedCount > 0) {
                            Notification::make()
                                ->danger()
                                ->title('No se puede revertir la planilla')
                                ->body("Hay {$blockedCount} recibo(s) aprobado(s) o pagado(s). Solo se puede revertir si todos los recibos están en borrador.")
                                ->duration(10000)
                                ->send();
                            $action->cancel();
                        }
                    })
                    ->action(function () {
                        $deleted = $this->record->payrolls()->where('status', 'draft')->delete();
                        $this->record->update(['status' => 'draft']);

                        Notification::make()
                            ->success()
                            ->title('Planilla revertida a Borrador')
                            ->body("Se eliminaron {$deleted} recibo(s) en borrador y la planilla volvió a estado Borrador.")
                            ->send();

                        $this->redirect($this->getResource()::getUrl('view', ['record' => $this->record]));
                    })
                    ->visible(fn () => $this->record->status === 'processing'),

                EditAction::make()
                    ->label('Editar')
                    ->icon('heroicon-o-pencil-square')
                    ->color('primary')
                    ->visible(fn () => $this->record->status !== 'closed'),
            ])
                ->label('Más acciones')
                ->icon('heroicon-m-chevron-down')
                ->color('gray')
                ->button(),
        ];
    }
}
