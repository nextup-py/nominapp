<?php

namespace App\Filament\Resources\MerchandiseWithdrawalResource\Pages;

use App\Exports\MerchandiseWithdrawalsTemplateExport;
use App\Filament\Resources\MerchandiseWithdrawalResource;
use App\Services\MerchandiseImportService;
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

/**
 * Importación de retiros de mercadería desde Excel con vista previa: se sube el archivo, se revisa qué retiros
 * quedan listos o con errores y recién entonces se confirma. Todo se crea en estado Pendiente.
 */
class ImportMerchandiseWithdrawals extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = MerchandiseWithdrawalResource::class;

    protected static string $view = 'filament.resources.merchandise-withdrawal-resource.pages.import-merchandise-withdrawals';

    protected static ?string $title = 'Importar retiros de mercadería';

    /** @var array<string, mixed>|null Estado del formulario de carga. */
    public ?array $data = [];

    /** @var string|null Archivo subido (disco local), ya leído para la vista previa. */
    #[Locked]
    public ?string $path = null;

    /** @var list<array<string, mixed>> Retiros de la vista previa. */
    #[Locked]
    public array $groups = [];

    /** @var list<string> Claves de retiros con posible duplicado que se importan igual. */
    public array $include = [];

    /** @var array{created: int, skipped: int, items: int}|null Resultado de la importación. */
    #[Locked]
    public ?array $result = null;

    /** Acceso: quien puede crear retiros. */
    public static function canAccess(array $parameters = []): bool
    {
        return MerchandiseWithdrawalResource::canCreate();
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
                    ->directory('imports/merchandise')
                    ->maxSize(5120)
                    ->required()
                    ->helperText('Una fila por producto. Las filas con el mismo Nº de retiro y CI forman un solo retiro.'),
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
                ->action(fn () => Excel::download(new MerchandiseWithdrawalsTemplateExport, 'plantilla_retiros_mercaderia.xlsx')),
        ];
    }

    /** Lee el archivo subido y arma la vista previa sin guardar nada. */
    public function preview(MerchandiseImportService $service): void
    {
        abort_unless(MerchandiseWithdrawalResource::canCreate(), 403);

        $file = $this->form->getState()['file'] ?? null;

        if (is_array($file)) {
            $file = array_values($file)[0] ?? null;
        }

        if (! is_string($file) || $file === '') {
            return;
        }

        $this->discardFile();

        try {
            $groups = $service->preview(Storage::disk('local')->path($file));
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($file);

            Notification::make()->danger()->title('No se pudo leer el archivo')
                ->body('Verificar que sea la plantilla en formato .xlsx.')->send();

            return;
        }

        if ($groups === []) {
            Storage::disk('local')->delete($file);

            Notification::make()->warning()->title('Sin datos')->body('El archivo no tiene filas para procesar.')->send();

            return;
        }

        $this->path = $file;
        $this->groups = $groups;
        $this->include = [];
        $this->result = null;
    }

    /** Crea los retiros válidos (vuelve a leer y validar el archivo en el servidor). */
    public function confirm(MerchandiseImportService $service): void
    {
        abort_unless(MerchandiseWithdrawalResource::canCreate(), 403);

        if (! $this->path || ! Storage::disk('local')->exists($this->path)) {
            return;
        }

        $valid = array_column($this->groups, 'key');
        $include = array_values(array_intersect($this->include, $valid));

        $this->result = $service->import(Storage::disk('local')->path($this->path), $include);

        $this->discardFile();
        $this->groups = [];
        $this->include = [];
        $this->form->fill();

        Notification::make()->success()
            ->title($this->result['created'] === 1 ? '1 retiro importado' : $this->result['created'].' retiros importados')
            ->body('Quedaron en estado Pendiente; se aprueban desde el listado.')
            ->send();
    }

    /** Descarta la vista previa y el archivo subido. */
    public function cancel(): void
    {
        $this->discardFile();
        $this->groups = [];
        $this->include = [];
        $this->result = null;
        $this->form->fill();
    }

    /** Borra el archivo subido, si hay uno. */
    private function discardFile(): void
    {
        if ($this->path) {
            Storage::disk('local')->delete($this->path);
            $this->path = null;
        }
    }

    /** Retiros listos para importar sin decisión (sin errores ni avisos). */
    public function readyCount(): int
    {
        return count(array_filter($this->groups, fn ($g) => $g['errors'] === [] && $g['warnings'] === []));
    }
}
