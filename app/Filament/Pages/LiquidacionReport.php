<?php

namespace App\Filament\Pages;

use App\Exports\LiquidacionReportExport;
use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\LiquidacionResource;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Liquidacion;
use App\Services\LiquidacionReportService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Maatwebsite\Excel\Facades\Excel;

/** Reporte «Liquidaciones»: bajas liquidadas por período, estado y tipo, con haberes, descuentos, neto y días sin cerrar. Solo consulta. */
class LiquidacionReport extends Page
{
    use UsesNavigationLayout;

    protected static ?string $slug = 'reporte-liquidaciones';

    protected static ?string $title = 'Liquidaciones';

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Liquidaciones';

    protected static ?string $navigationGroup = 'Reportes';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.liquidacion-report';

    /** Fecha de baja desde (vacío = sin límite). */
    public ?string $from = '';

    /** Fecha de baja hasta (vacío = sin límite). */
    public ?string $to = '';

    /** Estado elegido (vacío = todos). */
    public ?string $status = '';

    /** Tipo de baja elegido (vacío = todos). */
    public ?string $terminationType = '';

    /** Empresa elegida (vacío = todas). */
    public ?string $companyId = '';

    /** Sucursal elegida (vacío = todas). */
    public ?string $branchId = '';

    /** Texto de búsqueda por nombre, apellido o CI. */
    public ?string $search = '';

    /** Acceso: ver liquidaciones. */
    public static function canAccess(): bool
    {
        return LiquidacionResource::canViewAny();
    }

    /** Al cambiar la empresa se limpia la sucursal, que depende de ella. */
    public function updatedCompanyId(): void
    {
        $this->branchId = '';
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return [
            'from' => filled($this->from) ? $this->from : null,
            'to' => filled($this->to) ? $this->to : null,
            'status' => filled($this->status) ? $this->status : null,
            'termination_type' => filled($this->terminationType) ? $this->terminationType : null,
            'company_id' => filled($this->companyId) ? (int) $this->companyId : null,
            'branch_id' => filled($this->branchId) ? (int) $this->branchId : null,
            'search' => filled($this->search) ? trim($this->search) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        return LiquidacionReportService::rows($this->filters());
    }

    /** @return list<array<string, mixed>> */
    public function summary(): array
    {
        return LiquidacionReportService::summaryByType($this->filters());
    }

    /** @return array{count: int, haberes: float, deductions: float, net: float} */
    public function totals(): array
    {
        return LiquidacionReportService::totals($this->filters());
    }

    /** Con una sola empresa activa el filtro de empresa no aporta. */
    public function showCompanyFilter(): bool
    {
        return Company::active()->count() > 1;
    }

    /** @return array<int, string> */
    public function companyOptions(): array
    {
        return Company::active()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return Branch::query()
            ->when(filled($this->companyId), fn ($q) => $q->where('company_id', (int) $this->companyId))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /** @return array<string, string> */
    public function statusOptions(): array
    {
        return Liquidacion::getStatusOptions();
    }

    /** @return array<string, string> */
    public function typeOptions(): array
    {
        return Liquidacion::getTerminationTypeOptions();
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Exportar a Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => Excel::download(new LiquidacionReportExport($this->filters()), 'liquidaciones_'.now()->format('Y_m_d_H_i_s').'.xlsx')),
        ];
    }
}
