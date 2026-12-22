<?php

namespace App\Filament\Resources\AguinaldoPeriodResource\Pages;

use App\Exports\AguinaldoEarningsTemplateExport;
use App\Filament\Resources\AguinaldoPeriodResource;
use App\Models\AguinaldoPeriod;
use App\Services\AguinaldoEarningsImportService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Maatwebsite\Excel\Facades\Excel;

/** Carga de lo devengado por mes para los meses sin nómina en el sistema, con vista previa antes de guardar. */
class ImportAguinaldoEarnings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = AguinaldoPeriodResource::class;

    protected static string $view = 'filament.resources.aguinaldo-period-resource.pages.import-aguinaldo-earnings';

    protected static ?string $title = 'Cargar devengado del año';

    /** @var AguinaldoPeriod Período al que se cargan los montos. */
    public AguinaldoPeriod $record;

    /** @var array<string, mixed>|null Estado del formulario de carga. */
    public ?array $data = [];

    /** @var string|null Archivo subido (disco local). */
    #[Locked]
    public ?string $path = null;

    /** @var list<array<string, mixed>> Filas de la vista previa. */
    #[Locked]
    public array $rows = [];

    /** @var array{employees: int, months: int, skipped: int, errors: int}|null Resultado de la importación. */
    #[Locked]
    public ?array $result = null;

    /** Acceso: quien puede generar aguinaldos. */
    public static function canAccess(array $parameters = []): bool
    {
        return (bool) auth()->user()?->can('generate_aguinaldos_period');
    }

    public function mount(int|string $record): void
    {
        $this->record = AguinaldoPeriod::query()->with('company')->findOrFail($record);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                FileUpload::make('file')
                    ->label('Archivo Excel (.xlsx)')
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'])
                    ->disk('local')
                    ->visibility('private')
                    ->directory('imports/aguinaldo-earnings')
                    ->maxSize(5120)
                    ->required()
                    ->helperText('El empleado se identifica por su CI. Los meses que ya tienen nómina en el sistema se omiten: el sistema manda.'),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('template')
                ->label('Descargar plantilla')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn () => Excel::download(new AguinaldoEarningsTemplateExport($this->record), "plantilla_devengado_{$this->record->year}.xlsx")),
            Action::make('back')
                ->label('Volver al período')
                ->color('gray')
                ->url(fn () => AguinaldoPeriodResource::getUrl('view', ['record' => $this->record])),
        ];
    }

    /** Lee el archivo y arma la vista previa sin guardar nada. */
    public function preview(AguinaldoEarningsImportService $service): void
    {
        abort_unless(static::canAccess(), 403);

        $file = $this->form->getState()['file'] ?? null;

        if (is_array($file)) {
            $file = array_values($file)[0] ?? null;
        }

        if (! is_string($file) || $file === '') {
            return;
        }

        $this->discardFile();

        try {
            $rows = $service->preview(Storage::disk('local')->path($file), $this->record);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($file);

            Notification::make()->danger()->title('No se pudo leer el archivo')
                ->body('Verificar que sea la plantilla en formato .xlsx.')->send();

            return;
        }

        if ($rows === []) {
            Storage::disk('local')->delete($file);

            Notification::make()->warning()->title('Sin datos')->body('El archivo no tiene filas para procesar.')->send();

            return;
        }

        $this->path = $file;
        $this->rows = $rows;
        $this->result = null;
    }

    /** Guarda los montos válidos (vuelve a leer y validar el archivo en el servidor). */
    public function confirm(AguinaldoEarningsImportService $service): void
    {
        abort_unless(static::canAccess(), 403);

        if (! $this->path || ! Storage::disk('local')->exists($this->path)) {
            return;
        }

        $this->result = $service->import(Storage::disk('local')->path($this->path), $this->record, auth()->id());

        $this->discardFile();
        $this->rows = [];
        $this->form->fill();

        Notification::make()->success()->title('Devengado cargado')
            ->body("{$this->result['months']} meses de {$this->result['employees']} empleados.")->send();
    }

    /** Descarta la vista previa y el archivo subido. */
    public function cancel(): void
    {
        $this->discardFile();
        $this->rows = [];
        $this->result = null;
        $this->form->fill();
    }

    /** Cantidad de filas válidas, para el resumen. */
    public function validCount(): int
    {
        return count(array_filter($this->rows, fn ($row) => $row['errors'] === []));
    }

    /** Borra el archivo subido, si hay uno. */
    private function discardFile(): void
    {
        if ($this->path) {
            Storage::disk('local')->delete($this->path);
            $this->path = null;
        }
    }
}
