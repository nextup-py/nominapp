<?php

namespace App\Filament\Resources\PerceptionResource\Pages;

use App\Filament\Resources\PerceptionResource;
use App\Models\Perception;
use Filament\Actions\CreateAction;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Excel;
use pxlrbt\FilamentExcel\Actions\Pages\ExportAction;
use pxlrbt\FilamentExcel\Columns\Column;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

/** Página de listado de percepciones con exportación a Excel. */
class ListPerceptions extends ListRecords
{
    protected static string $resource = PerceptionResource::class;

    /** @var array{all: int, active: int, inactive: int}|null Conteos por pestaña (una sola consulta por ciclo). */
    protected ?array $catalogCounts = null;

    /**
     * Cuenta los registros por pestaña en una sola query.
     *
     * @return array{all: int, active: int, inactive: int}
     */
    protected function getCatalogCounts(): array
    {
        if ($this->catalogCounts === null) {
            $table = (new Perception)->getTable();
            $row = Perception::query()
                ->selectRaw('COUNT(*) AS total')
                ->selectRaw("COALESCE(SUM({$table}.is_active = 1), 0) AS active")
                ->selectRaw("COALESCE(SUM({$table}.is_active = 0), 0) AS inactive")
                ->toBase()
                ->first();

            $this->catalogCounts = ['all' => (int) $row->total, 'active' => (int) $row->active, 'inactive' => (int) $row->inactive];
        }

        return $this->catalogCounts;
    }

    /**
     * Pestañas por estado; abre en Activas.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $counts = $this->getCatalogCounts();
        $table = (new Perception)->getTable();

        return [
            'active' => Tab::make('Activas')
                ->modifyQueryUsing(fn (Builder $query) => $query->where("{$table}.is_active", true))
                ->badge($counts['active'])
                ->badgeColor('success')
                ->icon('heroicon-o-check-circle'),

            'inactive' => Tab::make('Inactivas')
                ->modifyQueryUsing(fn (Builder $query) => $query->where("{$table}.is_active", false))
                ->badge($counts['inactive'])
                ->badgeColor('danger')
                ->icon('heroicon-o-no-symbol'),

            'all' => Tab::make('Todas')
                ->badge($counts['all'])
                ->badgeColor('gray')
                ->icon('heroicon-o-list-bullet'),
        ];
    }

    /** Pestaña inicial: las activas. */
    public function getDefaultActiveTab(): string|int|null
    {
        return 'active';
    }

    /**
     * Acciones del encabezado: exportar Excel y crear.
     *
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            ExportAction::make()
                ->label('Exportar Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('info')
                ->exports([
                    ExcelExport::make()
                        ->withFilename('percepciones-'.now()->format('Y-m-d'))
                        ->withWriterType(Excel::XLSX)
                        ->withColumns([
                            Column::make('code')->heading('Código'),
                            Column::make('name')->heading('Nombre'),
                            Column::make('type')->heading('Tipo')->formatStateUsing(
                                fn ($state) => Perception::getTypeLabels()[$state] ?? $state
                            ),
                            Column::make('description')->heading('Descripción'),
                            Column::make('calculation')->heading('Cálculo')->formatStateUsing(
                                fn ($state) => match ($state) {
                                    'fixed' => 'Monto Fijo',
                                    'percentage' => 'Porcentaje del Salario',
                                    default => '-',
                                }
                            ),
                            Column::make('amount')->heading('Monto Fijo'),
                            Column::make('percent')->heading('Porcentaje (%)'),
                            Column::make('affects_ips')->heading('Afecta IPS')->formatStateUsing(
                                fn ($state) => $state ? 'Sí' : 'No'
                            ),
                            Column::make('is_active')->heading('Estado')->formatStateUsing(
                                fn ($state) => $state ? 'Activo' : 'Inactivo'
                            ),
                            Column::make('created_at')->heading('Fecha de Creación'),
                        ]),
                ]),

            CreateAction::make()
                ->label('Nueva Percepción')
                ->icon('heroicon-o-plus')
                ->successNotificationTitle('Percepción creada exitosamente'),
        ];
    }
}
