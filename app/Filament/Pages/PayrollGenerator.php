<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\RunsPayrollBatches;
use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\AbsenceResource;
use App\Filament\Resources\AttendanceDayResource;
use App\Filament\Resources\AttendanceMarkFailureResource;
use App\Filament\Resources\ContractResource;
use App\Filament\Resources\DeductionResource;
use App\Filament\Resources\DisbursementBatchResource;
use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\PayrollPeriodResource;
use App\Filament\Resources\PayrollResource;
use App\Filament\Resources\PerceptionResource;
use App\Models\Company;
use App\Models\DisbursementBatch;
use App\Models\PayrollPeriod;
use App\Services\PayrollBankBatchService;
use App\Services\PayrollGeneratorProgress;
use App\Services\PayrollGeneratorService;
use App\Services\PayrollPeriodWorkflow;
use App\Services\PayrollPreflightService;
use App\Services\PayrollReceiptDeliveryService;
use App\Services\PayrollService;
use App\Services\PayrollSimulationService;
use App\Settings\PayrollSettings;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Generador de salarios guiado: recorre el mes de la nómina paso a paso (período, verificar, simular, generar y
 * revisar/cerrar) apoyándose en lo que ya existe, sin cambiar ningún cálculo. El avance sale del estado de la
 * planilla (`PayrollGeneratorProgress`), así que se puede retomar otro día con `?planilla=ID`.
 *
 * Los pasos de verificar y simular no guardan nada; generar, aprobar y cerrar se hacen desde la planilla.
 */
class PayrollGenerator extends Page implements HasForms
{
    use InteractsWithForms;
    use RunsPayrollBatches;
    use UsesNavigationLayout;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'Generador de salarios';

    protected static ?string $navigationGroup = 'Nóminas';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'generador-salarios';

    protected static ?string $title = 'Generador de salarios';

    protected static string $view = 'filament.pages.payroll-generator';

    /** Correos que se envían por tanda: cada uno genera un PDF, así que la tanda es corta. */
    public const SEND_BATCH_SIZE = 8;

    /** @var int|null Planilla con la que se trabaja (también viaja en la URL para retomar). */
    #[Url(as: 'planilla')]
    public ?int $periodId = null;

    /** Paso que muestra la pantalla: period, verify, simulate, generate o review. */
    public string $step = 'period';

    /** @var array<string, mixed>|null Estado del formulario del paso 1. */
    public ?array $data = [];

    /** @var array{resolve: array<int, array<string, mixed>>, info: array<int, array<string, mixed>>} Avisos de la verificación. */
    public array $warnings = ['resolve' => [], 'info' => []];

    /** Confirmación de quien sigue con avisos «resolver antes» sin resolver. */
    public bool $acknowledged = false;

    /** @var array<string, mixed>|null Resultado de la última simulación, sin el detalle de ítems. */
    public ?array $result = null;

    /** @var array{included: int, no_contract: int, other_frequency: int, no_salary: int}|array{} Quién entra en la nómina (paso de verificación). */
    public array $coverage = [];

    /** @var array<string, mixed>|null Comparación de la simulación con la última planilla cerrada anterior. */
    public ?array $comparison = null;

    /** Huella de los avisos de «resolver antes» ya dejados en el historial, para no repetir el registro. */
    public string $loggedWarnings = '';

    /** Mensaje cuando un paso no se puede completar. */
    public ?string $error = null;

    /** @var PayrollPeriod|false|null Planilla ya consultada en esta petición. */
    protected PayrollPeriod|false|null $periodCache = null;

    /** Quien puede ver planillas de nómina abre el generador; cada paso exige además su propio permiso. */
    public static function canAccess(): bool
    {
        return PayrollPeriodResource::canViewAny();
    }

    /** Valores iniciales: mes anterior, mensual y, si hay una sola empresa activa, esa empresa; retoma `?planilla=`. */
    public function mount(): void
    {
        $companies = Company::active()->pluck('id');
        $previousMonth = Carbon::today()->subMonthNoOverflow()->startOfMonth();

        $this->form->fill([
            'company_id' => $companies->count() === 1 ? $companies->first() : null,
            'frequency' => 'monthly',
            'month_number' => $previousMonth->month,
            'year' => $previousMonth->year,
            'half' => 1,
            'from' => $previousMonth->toDateString(),
            'to' => $previousMonth->copy()->addDays(6)->toDateString(),
        ]);

        $period = $this->period();

        if ($this->periodId && ! $period) {
            $this->periodId = null;
        }

        if ($period) {
            $this->fillFormFrom($period);

            $this->step = self::stepFor(PayrollGeneratorProgress::stage($period));

            if ($this->step === 'verify') {
                $this->loadVerification();
            }
        }
    }

    /** Deja en el formulario los datos de una planilla existente. */
    protected function fillFormFrom(PayrollPeriod $period): void
    {
        $this->form->fill([
            'company_id' => $period->company_id,
            'frequency' => $period->frequency,
            'month_number' => $period->start_date->month,
            'year' => $period->start_date->year,
            'half' => $period->start_date->day >= 16 ? 2 : 1,
            'from' => $period->start_date->toDateString(),
            'to' => $period->end_date->toDateString(),
        ]);
    }

    /** Formulario del paso 1: empresa, frecuencia y el período según la frecuencia. */
    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Grid::make(3)->schema([
                    Select::make('company_id')
                        ->label('Empresa')
                        ->options(fn () => Company::active()->orderBy('name')->pluck('name', 'id')->toArray())
                        ->required()
                        ->native(false),
                    Select::make('frequency')
                        ->label('Frecuencia de pago')
                        ->options(PayrollPeriod::frequencyOptions())
                        ->required()
                        ->live()
                        ->native(false),
                    Select::make('month_number')
                        ->label('Mes')
                        ->options(fn () => self::monthOptions())
                        ->native(false)
                        ->visible(fn (Get $get) => in_array($get('frequency'), ['monthly', 'biweekly'], true))
                        ->required(fn (Get $get) => in_array($get('frequency'), ['monthly', 'biweekly'], true)),
                    Select::make('year')
                        ->label('Año')
                        ->options(fn () => $this->yearOptions())
                        ->native(false)
                        ->visible(fn (Get $get) => in_array($get('frequency'), ['monthly', 'biweekly'], true))
                        ->required(fn (Get $get) => in_array($get('frequency'), ['monthly', 'biweekly'], true)),
                    Select::make('half')
                        ->label('Quincena')
                        ->options([1 => 'Primera (del 1 al 15)', 2 => 'Segunda (del 16 al fin de mes)'])
                        ->native(false)
                        ->visible(fn (Get $get) => $get('frequency') === 'biweekly')
                        ->required(fn (Get $get) => $get('frequency') === 'biweekly'),
                    DatePicker::make('from')
                        ->label('Desde')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->visible(fn (Get $get) => $get('frequency') === 'weekly')
                        ->required(fn (Get $get) => $get('frequency') === 'weekly'),
                    DatePicker::make('to')
                        ->label('Hasta')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->afterOrEqual('from')
                        ->visible(fn (Get $get) => $get('frequency') === 'weekly')
                        ->required(fn (Get $get) => $get('frequency') === 'weekly'),
                ]),
            ]);
    }

    /**
     * Meses del año en español para el desplegable (1 = Enero).
     *
     * @return array<int, string>
     */
    public static function monthOptions(): array
    {
        $months = [];

        foreach (range(1, 12) as $number) {
            $months[$number] = ucfirst(Carbon::create(2000, $number, 1)->locale('es')->isoFormat('MMMM'));
        }

        return $months;
    }

    /**
     * Años del desplegable: el actual y los dos anteriores, más el de la planilla abierta si es más antiguo.
     *
     * @return array<int, int>
     */
    public function yearOptions(): array
    {
        $current = Carbon::today()->year;
        $years = range($current, $current - 2);

        if ($openYear = $this->period()?->start_date->year) {
            $years[] = $openYear;
        }

        $years = array_values(array_unique($years));
        rsort($years);

        return array_combine($years, $years);
    }

    /** Paso que corresponde a una etapa: la planilla cerrada se muestra en «Revisar y cerrar». */
    public static function stepFor(string $stage): string
    {
        return $stage === 'done' ? 'review' : $stage;
    }

    /** Planilla con la que se trabaja (una consulta por petición). */
    public function period(): ?PayrollPeriod
    {
        if ($this->periodCache === null) {
            $this->periodCache = $this->periodId ? (PayrollPeriod::with('company')->find($this->periodId) ?? false) : false;
        }

        return $this->periodCache ?: null;
    }

    /** @return list<array{key: string, label: string, state: string}> */
    public function steps(): array
    {
        return PayrollGeneratorProgress::steps($this->period(), $this->step);
    }

    /** Paso 1: busca la planilla del período elegido o la crea en Borrador, y pasa a verificar. */
    public function startPeriod(PayrollGeneratorService $generator): void
    {
        $this->resetWork();
        $state = $this->form->getState();

        try {
            [$start, $end] = PayrollGeneratorService::range(
                $state['frequency'],
                isset($state['month_number'], $state['year']) ? sprintf('%04d-%02d-01', (int) $state['year'], (int) $state['month_number']) : null,
                isset($state['half']) ? (int) $state['half'] : null,
                $state['from'] ?? null,
                $state['to'] ?? null,
            );

            $resolved = $generator->resolve((int) $state['company_id'], $state['frequency'], $start, $end, PayrollPeriodResource::canCreate());
        } catch (\DomainException|\InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->periodId = $resolved['period']->id;
        $this->periodCache = null;

        Notification::make()
            ->success()
            ->title($resolved['created'] ? 'Planilla creada' : 'Planilla retomada')
            ->body("{$resolved['period']->name}: {$resolved['period']->start_date->format('d/m/Y')} al {$resolved['period']->end_date->format('d/m/Y')}.")
            ->send();

        $this->goTo(self::stepFor(PayrollGeneratorProgress::stage($this->period())));
    }

    /** Limpia lo que depende de la planilla elegida antes de cambiar de planilla. */
    protected function resetWork(): void
    {
        $this->error = null;
        $this->result = null;
        $this->comparison = null;
        $this->coverage = [];
        $this->acknowledged = false;
        $this->loggedWarnings = '';
        $this->periodCache = null;
    }

    /**
     * Planillas en Borrador o En Proceso para retomarlas desde el paso 1.
     *
     * @return Collection<int, PayrollPeriod>
     */
    public function openPeriods(): Collection
    {
        return app(PayrollGeneratorService::class)->openPeriods();
    }

    /** Retoma una planilla de la lista del paso 1 en el paso que le corresponde. */
    public function openPeriod(int $id): void
    {
        $this->resetWork();
        $period = PayrollPeriod::find($id);

        if (! $period) {
            $this->error = 'La planilla ya no existe.';

            return;
        }

        $this->periodId = $period->id;
        $this->fillFormFrom($period);
        $this->goTo(self::stepFor(PayrollGeneratorProgress::stage($period)));
    }

    /** Aviso cuando el período todavía no terminó: la asistencia de los días que faltan no existe. */
    public function unfinishedNotice(): ?string
    {
        $period = $this->period();

        if (! $period || $period->end_date->lt(Carbon::today())) {
            return null;
        }

        $today = Carbon::today()->format('d/m/Y');

        return "El período termina el {$period->end_date->format('d/m/Y')} y hoy es {$today}: "
            .'la asistencia de los días que faltan todavía no existe, así que los descuentos y las horas saldrían parciales.';
    }

    /** Cambia de paso respetando el orden: no hay verificación ni simulación una vez generados los recibos. */
    public function goTo(string $step): void
    {
        if (! array_key_exists($step, PayrollGeneratorProgress::STEPS)) {
            return;
        }

        $period = $this->period();

        if ($step !== 'period' && ! $period) {
            $this->error = 'Primero elegir el período de la planilla.';

            return;
        }

        $beforeGeneration = PayrollGeneratorProgress::stage($period) === 'verify';

        if (in_array($step, ['verify', 'simulate'], true) && ! $beforeGeneration) {
            $this->error = 'La planilla ya tiene recibos generados: la verificación y la simulación solo se hacen antes de generar.';

            return;
        }

        if ($step === 'simulate' && $this->mustAcknowledge()) {
            $this->error = 'Hay avisos para resolver antes de generar. Resolverlos y actualizar la verificación, o confirmar que se sigue igual.';

            return;
        }

        $this->error = null;

        if ($step === 'simulate') {
            $this->recordAcknowledgement($period);
        }

        $this->step = $step;

        if ($step === 'verify') {
            $this->loadVerification();
        }
    }

    /** Deja en el historial de la planilla que se siguió con avisos de «resolver antes» (una vez por conjunto de avisos). */
    protected function recordAcknowledgement(PayrollPeriod $period): void
    {
        if ($this->warnings['resolve'] === []) {
            return;
        }

        $summary = array_map(fn (array $warning): string => "{$warning['count']} {$warning['label']}", $this->warnings['resolve']);
        $signature = md5(implode('|', $summary));

        if ($signature === $this->loggedWarnings) {
            return;
        }

        $period->recordWarningsAcknowledged($summary);
        $this->loggedWarnings = $signature;
    }

    /** Vuelve a calcular los avisos del período (por ejemplo, después de resolver asistencia). */
    public function loadVerification(): void
    {
        $period = $this->period();

        $this->warnings = $period
            ? app(PayrollPreflightService::class)->grouped($period)
            : ['resolve' => [], 'info' => []];

        $this->coverage = $period ? app(PayrollGeneratorService::class)->coverage($period) : [];

        if ($this->warnings['resolve'] === []) {
            $this->acknowledged = false;
        }
    }

    /** Hay avisos «resolver antes» que el usuario todavía no confirmó. */
    public function mustAcknowledge(): bool
    {
        return $this->warnings['resolve'] !== [] && ! $this->acknowledged;
    }

    /** Paso 3: simula la planilla (sin guardar nada) y deja el resultado sin el detalle de ítems. */
    public function runSimulation(PayrollSimulationService $service): void
    {
        $this->result = null;
        $this->comparison = null;
        $this->error = null;
        $period = $this->period();

        if (! $period || PayrollGeneratorProgress::stage($period) !== 'verify') {
            $this->error = 'La simulación solo se hace sobre una planilla sin recibos.';

            return;
        }

        try {
            $simulation = $service->simulate($period->company_id, $period->frequency, $period->start_date, $period->end_date);
        } catch (\DomainException|\InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $simulation['rows'] = array_map(function (array $row) {
            unset($row['items']);

            return $row;
        }, $simulation['rows']);

        $this->result = $simulation;
        $this->comparison = $this->compareWithPrevious($period, $simulation['totals']);
    }

    /**
     * Compara los totales simulados con la última planilla cerrada anterior; null si no hay una.
     *
     * @param  array{employees: int, net: float}  $totals
     * @return array{name: string, prev_employees: int, prev_net: float, employees: int, net: float, percent: float|null}|null
     */
    protected function compareWithPrevious(PayrollPeriod $period, array $totals): ?array
    {
        $previous = app(PayrollGeneratorService::class)->previousSummary($period);

        if (! $previous) {
            return null;
        }

        return [
            'name' => $previous['name'],
            'prev_employees' => $previous['employees'],
            'prev_net' => $previous['net'],
            'employees' => (int) $totals['employees'],
            'net' => (float) $totals['net'],
            'percent' => $previous['net'] > 0 ? round(((float) $totals['net'] - $previous['net']) / $previous['net'] * 100, 1) : null,
        ];
    }

    /** URL del Excel con los avisos de la verificación de la planilla. */
    public function verificationExportUrl(): ?string
    {
        $period = $this->period();

        return $period ? route('payroll-generator.verification', $period) : null;
    }

    /** URL de la descarga en Excel con los parámetros de la planilla (misma ruta que la simulación suelta). */
    public function excelUrl(): ?string
    {
        if (! $this->result) {
            return null;
        }

        return route('payroll-simulation.excel', [
            'company' => $this->result['period']['company_id'],
            'frequency' => $this->result['period']['frequency'],
            'from' => $this->result['period']['start'],
            'to' => $this->result['period']['end'],
        ]);
    }

    /** Dirección de la planilla (pasos de generar y cerrar). */
    public function periodUrl(): ?string
    {
        $period = $this->period();

        return $period ? PayrollPeriodResource::getUrl('view', ['record' => $period]) : null;
    }

    /**
     * Recibos de la planilla por estado, para el resumen de los últimos pasos.
     *
     * @return array<string, int>
     */
    public function payrollCounts(): array
    {
        $period = $this->period();

        return $period
            ? $period->payrolls()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all()
            : [];
    }

    /**
     * Pantalla donde se resuelve un aviso de la verificación, ya acotada a las fechas de la planilla cuando el listado
     * lo permite; null si no hay una o el usuario no puede abrirla.
     */
    public function warningUrl(string $key): ?string
    {
        $period = $this->period();

        if (! $period) {
            return null;
        }

        $from = $period->start_date->toDateString();
        $to = $period->end_date->toDateString();

        return match (true) {
            $key === 'missing_check_out' && AttendanceDayResource::canViewAny() => AttendanceDayResource::getUrl('index', ['activeTab' => 'all', 'tableFilters' => ['missing_check_out' => ['isActive' => true], 'date' => ['from' => $from, 'to' => $to]]]),
            in_array($key, ['pending_overtime', 'pending_tardiness'], true) && AttendanceDayResource::canViewAny() => AttendanceDayResource::getUrl('index', ['activeTab' => 'all', 'tableFilters' => ['date' => ['from' => $from, 'to' => $to]]]),
            $key === 'pending_mark_failures' && AttendanceMarkFailureResource::canViewAny() => AttendanceMarkFailureResource::getUrl('index', ['activeTab' => 'review', 'tableFilters' => ['occurred_at' => ['from' => $from, 'until' => $to]]]),
            in_array($key, ['pending_absences', 'absences_with_marks', 'long_absence_runs'], true) && AbsenceResource::canViewAny() => AbsenceResource::getUrl('index', ['activeTab' => 'pending', 'tableFilters' => ['absence_date' => ['absence_from' => $from, 'absence_until' => $to]]]),
            in_array($key, ['no_bank_account', 'no_contract', 'no_ips'], true) && EmployeeResource::canViewAny() => EmployeeResource::getUrl('index'),
            $key === 'below_minimum' && ContractResource::canViewAny() => ContractResource::getUrl('index'),
            $key === 'plus_without_ips' && PerceptionResource::canViewAny() => PerceptionResource::getUrl('index'),
            str_starts_with($key, 'missing_mandatory_') && DeductionResource::canViewAny() => DeductionResource::getUrl('index'),
            default => null,
        };
    }

    protected function batchPeriod(): ?PayrollPeriod
    {
        return $this->period();
    }

    /** Al terminar la generación la planilla pasa a «En proceso»: se refresca y se muestra el paso de revisión. */
    protected function afterBatchFinished(): void
    {
        $this->periodCache = null;
        $this->step = 'review';
    }

    /** Barra de avance de la generación por tandas. */
    public function batchProgress(): ?HtmlString
    {
        return $this->batchProgressHtml();
    }

    /** Qué se muestra en la revisión: resumen por estado, netos bajos y empleados sin recibo. */
    public function review(): array
    {
        $period = $this->period();

        if (! $period) {
            return ['summary' => [], 'low_net' => [], 'missing' => [], 'cash' => 0, 'drafts' => 0, 'close_blockers' => null];
        }

        $workflow = app(PayrollPeriodWorkflow::class);
        $summary = $workflow->statusSummary($period);

        return [
            'summary' => $summary,
            'low_net' => $workflow->lowNetPayrolls($period),
            'missing' => $workflow->missingEmployees($period),
            'cash' => $workflow->cashApprovedCount($period),
            'drafts' => $summary['draft']['count'] ?? 0,
            'close_blockers' => $workflow->closeBlockers($period),
        ];
    }

    /** Texto de confirmación de «Aprobar todos». */
    public function approveDescription(): string
    {
        return app(PayrollPeriodWorkflow::class)->approveDescription($this->period());
    }

    /** Texto de confirmación del cierre. */
    public function closeDescription(): string
    {
        return app(PayrollPeriodWorkflow::class)->closeDescription($this->period());
    }

    /** Aprueba los borradores sin alertas (mismo permiso que en la planilla). */
    public function approveAll(): void
    {
        abort_unless(auth()->user()->can('approve_payroll'), 403);
        $period = $this->period();
        abort_unless($period && $period->status === 'processing', 403);

        ['approved' => $count, 'left' => $left] = app(PayrollPeriodWorkflow::class)->approveDrafts($period, Auth::id());

        Notification::make()
            ->success()
            ->title($count === 1 ? '1 recibo aprobado' : "{$count} recibos aprobados")
            ->body($left > 0 ? "Quedan {$left} en borrador con neto bajo o negativo para revisar." : null)
            ->send();
    }

    /** Marca como pagados los recibos aprobados en efectivo. */
    public function markCashPaid(): void
    {
        abort_unless(auth()->user()->can('mark_paid_payroll'), 403);
        $period = $this->period();
        abort_unless($period && $period->status === 'processing', 403);

        $updated = app(PayrollPeriodWorkflow::class)->markCashPaid($period, Auth::id());

        Notification::make()
            ->success()
            ->title('Recibos marcados como pagados')
            ->body("{$updated} recibo(s) en efectivo fueron marcados como Pagados.")
            ->send();
    }

    /** Cierra la planilla si no quedan borradores ni aprobados sin pagar. */
    public function closePeriod(): void
    {
        abort_unless(auth()->user()->can('close_payroll_period'), 403);
        $period = $this->period();
        abort_unless($period && $period->status === 'processing' && $period->payrolls()->exists(), 403);

        $workflow = app(PayrollPeriodWorkflow::class);

        if ($workflow->closeBlocked($period)) {
            $this->error = 'Todavía hay recibos sin resolver: '.$workflow->closeBlockers($period).'.';

            return;
        }

        $this->error = null;
        $workflow->close($period);
        $this->periodCache = null;

        if (app(PayrollSettings::class)->receipt_email_auto && auth()->user()->can('update_payroll') && app(PayrollReceiptDeliveryService::class)->mailAvailable()) {
            $this->periodCache = null;
            $this->startReceiptSending();
        }

        Notification::make()
            ->success()
            ->title('Planilla cerrada')
            ->body("La planilla {$period->name} ha sido cerrada exitosamente.")
            ->send();
    }

    /** Recibos en borrador pendientes de regenerar en esta corrida (se regeneran por tandas). */
    #[Locked]
    public array $regenQueue = [];

    /** Total de recibos en borrador al iniciar la regeneración (para la barra de avance). */
    #[Locked]
    public int $regenTotal = 0;

    /** Recibos regenerados en esta corrida. */
    #[Locked]
    public int $regenDone = 0;

    /** @var list<string> Empleados cuyo recibo no se pudo regenerar. */
    #[Locked]
    public array $regenFailed = [];

    /** Fecha de acreditación del lote bancario que se va a crear (Y-m-d). */
    public ?string $bankDate = null;

    /** Empresa del lote bancario cuando la planilla tiene recibos de varias. */
    public ?int $bankCompanyId = null;

    /** Cuántos recibos en borrador se pueden regenerar. */
    public function regenerableCount(): int
    {
        $period = $this->period();

        return $period ? count(app(PayrollPeriodWorkflow::class)->regenerableIds($period)) : 0;
    }

    /** Arranca la regeneración por tandas de los recibos en borrador. */
    public function startRegeneration(): void
    {
        abort_unless(auth()->user()->can('regenerate_payroll'), 403);
        $period = $this->period();
        abort_unless($period && $period->status === 'processing' && ! $this->batchRunning, 403);

        $this->regenQueue = app(PayrollPeriodWorkflow::class)->regenerableIds($period);
        $this->regenTotal = count($this->regenQueue);
        $this->regenDone = 0;
        $this->regenFailed = [];

        if ($this->regenTotal === 0) {
            Notification::make()->warning()->title('Sin recibos para regenerar')->body('Solo se regeneran los recibos en borrador.')->send();

            return;
        }

        $this->js('$wire.regenerateNext()');
    }

    /** Regenera la siguiente tanda y pide la siguiente al navegador hasta terminar. */
    public function regenerateNext(PayrollService $payrollService): void
    {
        abort_unless(auth()->user()->can('regenerate_payroll'), 403);
        $period = $this->period();

        if (! $period || $period->status !== 'processing' || $this->regenQueue === []) {
            return;
        }

        $ids = array_splice($this->regenQueue, 0, self::BATCH_SIZE);

        foreach ($period->payrolls()->whereIn('id', $ids)->where('status', 'draft')->with('employee')->get() as $payroll) {
            try {
                $payrollService->regenerateForEmployee($payroll);
                $this->regenDone++;
            } catch (\Throwable $e) {
                report($e);
                $this->regenFailed[] = $payroll->employee?->full_name ?? "Recibo {$payroll->id}";
            }
        }

        if ($this->regenQueue !== []) {
            $this->js('setTimeout(() => $wire.regenerateNext(), 50)');

            return;
        }

        $done = $this->regenDone;
        $failed = $this->regenFailed;
        $this->regenTotal = 0;
        $this->regenDone = 0;
        $this->regenFailed = [];

        Notification::make()
            ->{$failed === [] ? 'success' : 'warning'}()
            ->title($failed === [] ? 'Recibos regenerados' : 'Regeneración parcial')
            ->body("Se regeneraron {$done} recibo(s)".($failed === [] ? '.' : '. Fallaron: '.implode(', ', $failed).'. Revisar el log.'))
            ->persistent($failed !== [])
            ->send();
    }

    /** Barra de avance de la regeneración, o null si no hay una en curso. */
    public function regenProgress(): ?HtmlString
    {
        if ($this->regenTotal === 0) {
            return null;
        }

        $done = $this->regenDone + count($this->regenFailed);
        $percent = min(100, (int) round($done / $this->regenTotal * 100));
        $label = e("Regenerando recibos: {$done} de {$this->regenTotal}. No cierre esta pantalla hasta que termine.");

        return new HtmlString(
            '<div style="max-width:32rem;"><div style="font-size:.875rem;margin-bottom:.25rem;">'.$label.'</div>'
            .'<div style="height:.5rem;border-radius:9999px;background:rgba(var(--gray-500),.2);overflow:hidden;">'
            .'<div style="height:100%;width:'.$percent.'%;background:rgb(var(--primary-500));transition:width .3s;"></div></div></div>'
        );
    }

    /**
     * Estado del pago por banco: recibos que entran en un lote, empleados sin cuenta, empresas y lotes ya creados.
     *
     * @return array<string, mixed>
     */
    public function bank(): array
    {
        $period = $this->period();

        if (! $period || $period->status === 'draft') {
            return ['summary' => ['eligible' => 0, 'missing_accounts' => 0, 'total' => 0.0], 'missing' => [], 'companies' => [], 'batches' => collect()];
        }

        $service = app(PayrollBankBatchService::class);
        $companies = $service->companyOptions($period);
        $companyId = count($companies) === 1 ? (int) array_key_first($companies) : $this->bankCompanyId;

        return [
            'summary' => $service->summary($period),
            'missing' => $service->missingAccounts($period, $companyId)->map(fn ($p) => ['name' => $p->employee?->full_name, 'ci' => $p->employee?->ci])->all(),
            'companies' => $companies,
            'batches' => DisbursementBatch::query()
                ->where('type', 'payroll')
                ->whereHas('payrolls', fn ($q) => $q->where('payroll_period_id', $period->id))
                ->withCount('payrolls')
                ->with('company')
                ->orderBy('id')
                ->get(),
        ];
    }

    /** Crea el lote bancario con los recibos aprobados por transferencia (mismo permiso que en la planilla). */
    public function createBankBatch(PayrollBankBatchService $service): void
    {
        abort_unless(auth()->user()->can('create_disbursement_batch'), 403);
        $period = $this->period();
        abort_unless($period && $period->status === 'processing', 403);

        $companies = $service->companyOptions($period);
        $companyId = count($companies) === 1 ? (int) array_key_first($companies) : $this->bankCompanyId;

        if (! $companyId || ! isset($companies[$companyId])) {
            Notification::make()->danger()->title('Seleccionar la empresa del lote')->send();

            return;
        }

        $date = $this->bankDate ?: today()->toDateString();

        if (Carbon::parse($date)->lt(today())) {
            Notification::make()->danger()->title('La fecha de acreditación no puede ser pasada')->send();

            return;
        }

        try {
            $batch = $service->create($period, $companyId, $date, null, Auth::id());
        } catch (\DomainException $e) {
            Notification::make()->danger()->title('No se pudo crear el lote')->body($e->getMessage())->send();

            return;
        }

        $count = $batch->payrolls()->count();
        Notification::make()->success()->title('Lote creado')->body("{$count} recibo(s) en el lote. Descargar el TXT y subirlo al banco.")->send();
    }

    /** @var list<int> Recibos pendientes de enviar por correo en esta corrida (se envían por tandas). */
    #[Locked]
    public array $sendQueue = [];

    /** Total de recibos a enviar al iniciar la corrida (para la barra de avance). */
    #[Locked]
    public int $sendTotal = 0;

    /** @var array{sent: int, failed: int, no_email: int} Resultado acumulado de la corrida de envío. */
    #[Locked]
    public array $sendResult = ['sent' => 0, 'failed' => 0, 'no_email' => 0];

    /** Estado de la entrega de recibos: resumen, si hay correo configurado y los empleados con problema. */
    public function delivery(): array
    {
        $period = $this->period();

        if (! $period || $period->status === 'draft') {
            return ['summary' => ['deliverable' => 0, 'sent' => 0, 'failed' => 0, 'no_email' => 0, 'pending' => 0], 'mail' => false, 'problems' => collect()];
        }

        $service = app(PayrollReceiptDeliveryService::class);

        return [
            'summary' => $service->summary($period),
            'mail' => $service->mailAvailable(),
            'problems' => $service->deliverable($period)
                ->whereIn('email_status', [PayrollReceiptDeliveryService::STATUS_FAILED, PayrollReceiptDeliveryService::STATUS_NO_EMAIL])
                ->with('employee')
                ->limit(50)
                ->get(),
        ];
    }

    /** Arranca el envío por correo por tandas; con `$resend` también reenvía a quienes ya lo recibieron. */
    public function startReceiptSending(bool $resend = false): void
    {
        abort_unless(auth()->user()->can('update_payroll'), 403);
        $period = $this->period();
        abort_unless($period && in_array($period->status, ['processing', 'closed'], true) && $this->sendTotal === 0, 403);

        $service = app(PayrollReceiptDeliveryService::class);

        if (! $service->mailAvailable()) {
            Notification::make()->warning()->title('El correo no está configurado')->body('Configurarlo en Configuración general → Correo.')->send();

            return;
        }

        $this->sendQueue = $service->sendableIds($period, $resend);
        $this->sendTotal = count($this->sendQueue);
        $this->sendResult = ['sent' => 0, 'failed' => 0, 'no_email' => 0];

        if ($this->sendTotal === 0) {
            Notification::make()->warning()->title('Sin recibos para enviar')->body('Todos los recibos entregables ya se enviaron.')->send();

            return;
        }

        $this->js('$wire.sendNextReceipts()');
    }

    /** Envía la siguiente tanda de correos y pide la siguiente hasta terminar. */
    public function sendNextReceipts(PayrollReceiptDeliveryService $service): void
    {
        abort_unless(auth()->user()->can('update_payroll'), 403);
        $period = $this->period();

        if (! $period || $this->sendQueue === []) {
            return;
        }

        $ids = array_splice($this->sendQueue, 0, self::SEND_BATCH_SIZE);

        foreach ($service->sendBatch($period, $ids) as $key => $count) {
            $this->sendResult[$key] += $count;
        }

        if ($this->sendQueue !== []) {
            $this->js('setTimeout(() => $wire.sendNextReceipts(), 50)');

            return;
        }

        $result = $this->sendResult;
        $this->sendTotal = 0;
        $this->sendResult = ['sent' => 0, 'failed' => 0, 'no_email' => 0];

        $problems = $result['failed'] + $result['no_email'];
        Notification::make()
            ->{$problems === 0 ? 'success' : 'warning'}()
            ->title("{$result['sent']} recibo(s) enviados por correo")
            ->body($problems === 0 ? null : "{$result['no_email']} sin correo válido y {$result['failed']} con error de envío: quedan listados para revisar.")
            ->persistent($problems > 0)
            ->send();
    }

    /** Barra de avance del envío por correo, o null si no hay una corrida en curso. */
    public function sendProgress(): ?HtmlString
    {
        if ($this->sendTotal === 0) {
            return null;
        }

        $done = $this->sendTotal - count($this->sendQueue);
        $percent = min(100, (int) round($done / $this->sendTotal * 100));
        $label = e("Enviando recibos: {$done} de {$this->sendTotal}. No cierre esta pantalla hasta que termine.");

        return new HtmlString(
            '<div style="max-width:32rem;"><div style="font-size:.875rem;margin-bottom:.25rem;">'.$label.'</div>'
            .'<div style="height:.5rem;border-radius:9999px;background:rgba(var(--gray-500),.2);overflow:hidden;">'
            .'<div style="height:100%;width:'.$percent.'%;background:rgb(var(--primary-500));transition:width .3s;"></div></div></div>'
        );
    }

    /** Enlace al lote bancario. */
    public function batchUrl(int $id): string
    {
        return DisbursementBatchResource::getUrl('view', ['record' => $id]);
    }

    /** Enlace al recibo para revisarlo. */
    public function payrollUrl(int $id): string
    {
        return PayrollResource::getUrl('view', ['record' => $id]);
    }

    /** Permisos de las acciones del paso de revisión (los mismos que en la planilla). */
    public function can(string $permission): bool
    {
        return (bool) auth()->user()?->can($permission);
    }
}
