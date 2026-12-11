<?php

namespace App\Filament\Resources\WarningResource\Pages;

use App\Exports\WarningsExport;
use App\Filament\Resources\WarningResource;
use App\Models\Warning;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;

/** Página de listado de amonestaciones con pestañas por estado. */
class ListWarnings extends ListRecords
{
    protected static string $resource = WarningResource::class;

    /** @var array<string, mixed>|null Cache de conteos para badges de tabs. */
    protected ?array $warningCounts = null;

    /**
     * Obtiene los conteos de las pestañas en una sola consulta (cacheado para evitar N+1).
     *
     * @return array<string, int>
     */
    protected function getWarningCounts(): array
    {
        if ($this->warningCounts === null) {
            $required = "'".implode("','", Warning::SIGNATURE_REQUIRED_TYPES)."'";

            $row = Warning::query()
                ->selectRaw('count(*) as total')
                ->selectRaw('coalesce(sum(cancelled_at is null), 0) as active')
                ->selectRaw('coalesce(sum(cancelled_at is null and suspension_days > 0), 0) as with_suspension')
                ->selectRaw("coalesce(sum(cancelled_at is null and type in ({$required}) and (document_path is null or document_path = '')), 0) as without_document")
                ->selectRaw('coalesce(sum(cancelled_at is not null), 0) as cancelled')
                ->first();

            $this->warningCounts = [
                'total' => (int) $row->total,
                'active' => (int) $row->active,
                'with_suspension' => (int) $row->with_suspension,
                'unsigned' => (int) $row->without_document,
                'cancelled' => (int) $row->cancelled,
            ];
        }

        return $this->warningCounts;
    }

    /**
     * Define las acciones del encabezado de la página.
     *
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Exportar Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('info')
                ->requiresConfirmation()
                ->modalHeading('Exportar Amonestaciones')
                ->modalDescription('Se exportarán todas las amonestaciones registradas a un archivo Excel.')
                ->modalSubmitActionLabel('Exportar')
                ->action(function () {
                    Notification::make()
                        ->title('Exportación iniciada')
                        ->body('El archivo se descargará en un momento.')
                        ->success()
                        ->send();

                    return Excel::download(
                        new WarningsExport,
                        'amonestaciones_'.now()->format('Y_m_d_H_i_s').'.xlsx'
                    );
                }),

            CreateAction::make()
                ->label('Nueva Amonestación')
                ->icon('heroicon-o-plus'),
        ];
    }

    /**
     * Define las pestañas por estado (el tipo se filtra desde los filtros de la tabla).
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $counts = $this->getWarningCounts();

        return [
            'active' => Tab::make('Vigentes')
                ->modifyQueryUsing(fn (Builder $query) => $query->active())
                ->badge($counts['active']),

            'with_suspension' => Tab::make('Con suspensión')
                ->modifyQueryUsing(fn (Builder $query) => $query->withSuspension())
                ->badge($counts['with_suspension'])
                ->badgeColor('warning'),

            'unsigned' => Tab::make('Sin documento firmado')
                ->modifyQueryUsing(fn (Builder $query) => $query->missingSignedDocument())
                ->badge($counts['unsigned'])
                ->badgeColor('danger'),

            'cancelled' => Tab::make('Anuladas')
                ->modifyQueryUsing(fn (Builder $query) => $query->cancelled())
                ->badge($counts['cancelled'])
                ->badgeColor('gray'),

            'all' => Tab::make('Todas')
                ->badge($counts['total']),
        ];
    }

    /**
     * Pestaña activa por defecto.
     */
    public function getDefaultActiveTab(): string|int|null
    {
        return 'active';
    }
}
