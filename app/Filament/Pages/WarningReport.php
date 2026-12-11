<?php

namespace App\Filament\Pages;

use App\Exports\WarningReportExport;
use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\WarningResource;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Warning;
use App\Services\WarningReportService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Maatwebsite\Excel\Facades\Excel;

/** Reporte «Amonestaciones»: por período, tipo y motivo, con reincidentes y suspensiones. Solo consulta. */
class WarningReport extends Page
{
    use UsesNavigationLayout;

    protected static ?string $slug = 'reporte-amonestaciones';

    protected static ?string $title = 'Amonestaciones';

    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $navigationLabel = 'Amonestaciones';

    protected static ?string $navigationGroup = 'Reportes';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.warning-report';

    /** Emisión desde (por defecto, el inicio del año en curso). */
    public ?string $from = '';

    /** Emisión hasta (vacío = sin límite). */
    public ?string $to = '';

    /** Tipo elegido (vacío = todos). */
    public ?string $type = '';

    /** Motivo elegido (vacío = todos). */
    public ?string $reason = '';

    /** Empresa elegida (vacío = todas). */
    public ?string $companyId = '';

    /** Sucursal elegida (vacío = todas). */
    public ?string $branchId = '';

    /** Texto de búsqueda por nombre, apellido o CI. */
    public ?string $search = '';

    /** Muestra solo a los empleados reincidentes. */
    public bool $onlyRepeat = false;

    /** Muestra solo las amonestaciones con suspensión. */
    public bool $onlySuspension = false;

    /** Incluye las anuladas (no cuentan para la reincidencia). */
    public bool $includeCancelled = false;

    /** Acceso: ver amonestaciones. */
    public static function canAccess(): bool
    {
        return WarningResource::canViewAny();
    }

    /** El rango abre en el año en curso. */
    public function mount(): void
    {
        $this->from = Carbon::today()->startOfYear()->toDateString();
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
            'type' => filled($this->type) ? $this->type : null,
            'reason' => filled($this->reason) ? $this->reason : null,
            'company_id' => filled($this->companyId) ? (int) $this->companyId : null,
            'branch_id' => filled($this->branchId) ? (int) $this->branchId : null,
            'search' => filled($this->search) ? trim($this->search) : null,
            'only_repeat' => $this->onlyRepeat,
            'only_suspension' => $this->onlySuspension,
            'include_cancelled' => $this->includeCancelled,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function employees(): array
    {
        return WarningReportService::byEmployee($this->filters());
    }

    /** @return list<array<string, mixed>> */
    public function byType(): array
    {
        return WarningReportService::summaryByType($this->filters());
    }

    /** @return list<array<string, mixed>> */
    public function byReason(): array
    {
        return WarningReportService::summaryByReason($this->filters());
    }

    /** @return array<string, int> */
    public function totals(): array
    {
        return WarningReportService::totals($this->filters());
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
    public function typeOptions(): array
    {
        return Warning::getTypeOptions();
    }

    /** @return array<string, string> */
    public function reasonOptions(): array
    {
        return Warning::getReasonOptions();
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Exportar a Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => Excel::download(new WarningReportExport($this->filters()), 'amonestaciones_'.now()->format('Y_m_d_H_i_s').'.xlsx')),
        ];
    }
}
