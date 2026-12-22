<?php

namespace App\Filament\Resources\MerchandiseProductResource\Pages;

use App\Exports\MerchandiseProductsTemplateExport;
use App\Filament\Resources\MerchandiseProductResource;
use App\Services\MerchandiseProductImportService;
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

/** Importación del catálogo de productos con vista previa: altas, cambios de precio y errores antes de guardar. */
class ImportMerchandiseProducts extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = MerchandiseProductResource::class;

    protected static string $view = 'filament.resources.merchandise-product-resource.pages.import-merchandise-products';

    protected static ?string $title = 'Importar productos de mercadería';

    /** @var array<string, mixed>|null Estado del formulario de carga. */
    public ?array $data = [];

    /** @var string|null Archivo subido (disco local), ya leído para la vista previa. */
    #[Locked]
    public ?string $path = null;

    /** @var list<array<string, mixed>> Filas de la vista previa. */
    #[Locked]
    public array $rows = [];

    /** @var array{created: int, updated: int, unchanged: int, errors: int}|null Resultado de la importación. */
    #[Locked]
    public ?array $result = null;

    /** Acceso: quien puede crear productos. */
    public static function canAccess(array $parameters = []): bool
    {
        return MerchandiseProductResource::canCreate();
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
                    ->directory('imports/merchandise-products')
                    ->maxSize(5120)
                    ->required()
                    ->helperText('El producto se identifica por su código: si ya existe se actualiza, si no se crea.'),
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
                ->action(fn () => Excel::download(new MerchandiseProductsTemplateExport, 'plantilla_productos_mercaderia.xlsx')),
        ];
    }

    /** Lee el archivo subido y arma la vista previa sin guardar nada. */
    public function preview(MerchandiseProductImportService $service): void
    {
        abort_unless(MerchandiseProductResource::canCreate(), 403);

        $file = $this->form->getState()['file'] ?? null;

        if (is_array($file)) {
            $file = array_values($file)[0] ?? null;
        }

        if (! is_string($file) || $file === '') {
            return;
        }

        $this->discardFile();

        try {
            $rows = $service->preview(Storage::disk('local')->path($file));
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

    /** Aplica las altas y cambios válidos (vuelve a leer y validar el archivo en el servidor). */
    public function confirm(MerchandiseProductImportService $service): void
    {
        abort_unless(MerchandiseProductResource::canCreate(), 403);

        if (! $this->path || ! Storage::disk('local')->exists($this->path)) {
            return;
        }

        $this->result = $service->import(Storage::disk('local')->path($this->path));

        $this->discardFile();
        $this->rows = [];
        $this->form->fill();

        Notification::make()->success()->title('Catálogo actualizado')
            ->body("{$this->result['created']} nuevos y {$this->result['updated']} actualizados.")->send();
    }

    /** Descarta la vista previa y el archivo subido. */
    public function cancel(): void
    {
        $this->discardFile();
        $this->rows = [];
        $this->result = null;
        $this->form->fill();
    }

    /** Cantidad de filas por acción, para el resumen de la vista previa. */
    public function countBy(string $action): int
    {
        return count(array_filter($this->rows, fn ($row) => $row['action'] === $action));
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
