<?php

namespace App\Filament\Pages;

use App\Exports\AdvanceBalanceExport;
use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\AdvanceResource;
use App\Models\Advance;
use App\Models\Branch;
use App\Models\Company;
use App\Services\AdvanceBalanceService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Maatwebsite\Excel\Facades\Excel;

/** Reporte «Adelantos sin descontar»: plata ya entregada que falta descontar en nómina, por empleado y con su detalle. Solo consulta. */
class AdvanceBalanceReport extends Page
{
    use UsesNavigationLayout;

    protected static ?string $slug = 'reporte-adelantos-sin-descontar';

    protected static ?string $title = 'Adelantos sin descontar';

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Adelantos sin descontar';

    protected static ?string $navigationGroup = 'Reportes';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.advance-balance-report';

    /** Empresa elegida (vacío = todas). */
    public ?string $companyId = '';

    /** Sucursal elegida (vacío = todas). */
    public ?string $branchId = '';

    /** Método de pago elegido (vacío = todos). */
    public ?string $paymentMethod = '';

    /** Días mínimos sin descontar (vacío = sin mínimo). */
    public ?string $minDays = '';

    /** Texto de búsqueda por nombre, apellido o CI. */
    public ?string $search = '';

    /** Acceso: ver adelantos. */
    public static function canAccess(): bool
    {
        return AdvanceResource::canViewAny();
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
            'company_id' => filled($this->companyId) ? (int) $this->companyId : null,
            'branch_id' => filled($this->branchId) ? (int) $this->branchId : null,
            'payment_method' => filled($this->paymentMethod) ? $this->paymentMethod : null,
            'min_days' => filled($this->minDays) ? max(0, (int) $this->minDays) : null,
            'search' => filled($this->search) ? trim($this->search) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        return AdvanceBalanceService::rows($this->filters());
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
    public function paymentMethodOptions(): array
    {
        return Advance::getPaymentMethodOptions();
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Exportar a Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => Excel::download(new AdvanceBalanceExport($this->filters()), 'adelantos_sin_descontar_'.now()->format('Y_m_d_H_i_s').'.xlsx')),
        ];
    }
}
