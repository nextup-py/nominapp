<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\AbsenceResource;
use App\Filament\Resources\AttendanceMarkFailureResource;
use App\Filament\Resources\ContractResource;
use App\Filament\Resources\DeductionResource;
use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\PayrollPeriodResource;
use App\Filament\Resources\PerceptionResource;
use App\Models\Company;
use App\Models\PayrollPeriod;
use App\Services\PayrollGeneratorProgress;
use App\Services\PayrollGeneratorService;
use App\Services\PayrollPreflightService;
use App\Services\PayrollSimulationService;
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
    use UsesNavigationLayout;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'Generador de salarios';

    protected static ?string $navigationGroup = 'Nóminas';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'generador-salarios';

    protected static ?string $title = 'Generador de salarios';

    protected static string $view = 'filament.pages.payroll-generator';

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
            $this->form->fill([
                'company_id' => $period->company_id,
                'frequency' => $period->frequency,
                'month_number' => $period->start_date->month,
                'year' => $period->start_date->year,
                'half' => $period->start_date->day >= 16 ? 2 : 1,
                'from' => $period->start_date->toDateString(),
                'to' => $period->end_date->toDateString(),
            ]);

            $this->step = self::stepFor(PayrollGeneratorProgress::stage($period));

            if ($this->step === 'verify') {
                $this->loadVerification();
            }
        }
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
        $this->error = null;
        $this->result = null;
        $this->acknowledged = false;
        $this->periodCache = null;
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
        $this->step = $step;

        if ($step === 'verify') {
            $this->loadVerification();
        }
    }

    /** Vuelve a calcular los avisos del período (por ejemplo, después de resolver asistencia). */
    public function loadVerification(): void
    {
        $period = $this->period();

        $this->warnings = $period
            ? app(PayrollPreflightService::class)->grouped($period)
            : ['resolve' => [], 'info' => []];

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

    /** Pantalla donde se resuelve un aviso de la verificación; null si no hay una o el usuario no puede abrirla. */
    public function warningUrl(string $key): ?string
    {
        return match (true) {
            in_array($key, ['missing_check_out', 'pending_overtime', 'pending_tardiness'], true) && AttendanceInbox::canAccess() => AttendanceInbox::getUrl(),
            $key === 'pending_mark_failures' && AttendanceMarkFailureResource::canViewAny() => AttendanceMarkFailureResource::getUrl('index', ['activeTab' => 'review']),
            in_array($key, ['pending_absences', 'absences_with_marks', 'long_absence_runs'], true) && AbsenceResource::canViewAny() => AbsenceResource::getUrl('index', ['activeTab' => 'to_review']),
            in_array($key, ['no_bank_account', 'no_contract', 'no_ips'], true) && EmployeeResource::canViewAny() => EmployeeResource::getUrl('index'),
            $key === 'below_minimum' && ContractResource::canViewAny() => ContractResource::getUrl('index'),
            $key === 'plus_without_ips' && PerceptionResource::canViewAny() => PerceptionResource::getUrl('index'),
            str_starts_with($key, 'missing_mandatory_') && DeductionResource::canViewAny() => DeductionResource::getUrl('index'),
            default => null,
        };
    }
}
