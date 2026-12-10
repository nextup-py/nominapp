<?php

namespace App\Filament\Pages;

use App\Exports\LoanBalanceExport;
use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\LoanResource;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Loan;
use App\Services\LoanBalanceService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Maatwebsite\Excel\Facades\Excel;

/** Reporte «Saldo de préstamos»: lo que cada empleado debe de préstamos entregados y qué cuotas ya vencieron sin descontarse. Solo consulta. */
class LoanBalanceReport extends Page
{
    use UsesNavigationLayout;

    protected static ?string $slug = 'reporte-saldo-prestamos';

    protected static ?string $title = 'Saldo de préstamos';

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Saldo de préstamos';

    protected static ?string $navigationGroup = 'Reportes';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.loan-balance-report';

    /** Empresa elegida (vacío = todas). */
    public ?string $companyId = '';

    /** Sucursal elegida (vacío = todas). */
    public ?string $branchId = '';

    /** Método de pago elegido (vacío = todos). */
    public ?string $paymentMethod = '';

    /** Mostrar solo a quienes tienen cuotas vencidas sin descontar. */
    public bool $onlyOverdue = false;

    /** Texto de búsqueda por nombre, apellido o CI. */
    public ?string $search = '';

    /** Acceso: ver préstamos. */
    public static function canAccess(): bool
    {
        return LoanResource::canViewAny();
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
            'only_overdue' => $this->onlyOverdue,
            'search' => filled($this->search) ? trim($this->search) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        return LoanBalanceService::rows($this->filters());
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
        return Loan::getPaymentMethodOptions();
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Exportar a Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => Excel::download(new LoanBalanceExport($this->filters()), 'saldo_prestamos_'.now()->format('Y_m_d_H_i_s').'.xlsx')),
        ];
    }
}
