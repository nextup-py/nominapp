<?php

namespace App\Filament\Pages;

use App\Exports\MerchandiseBalanceExport;
use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\MerchandiseWithdrawalResource;
use App\Models\Branch;
use App\Services\MerchandiseBalanceService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Maatwebsite\Excel\Facades\Excel;

/** Reporte «Saldo de mercadería por empleado»: cuánto debe cada uno, en cuántos retiros y cuándo termina de pagar. Solo consulta. */
class MerchandiseBalanceReport extends Page
{
    use UsesNavigationLayout;

    protected static ?string $slug = 'reporte-saldo-mercaderia';

    protected static ?string $title = 'Saldo de mercadería por empleado';

    protected static ?string $navigationIcon = 'heroicon-o-shopping-bag';

    protected static ?string $navigationLabel = 'Saldo de mercadería por empleado';

    protected static ?string $navigationGroup = 'Reportes';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.merchandise-balance-report';

    /** Sucursal elegida (vacío = todas). */
    public ?string $branchId = '';

    /** Acceso: ver retiros de mercadería. */
    public static function canAccess(): bool
    {
        return MerchandiseWithdrawalResource::canViewAny();
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return ['branch_id' => $this->branchId !== null && $this->branchId !== '' ? (int) $this->branchId : null];
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        return MerchandiseBalanceService::rows($this->filters());
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return Branch::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Exportar a Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => Excel::download(new MerchandiseBalanceExport($this->filters()), 'saldo_mercaderia_'.now()->format('Y_m_d_H_i_s').'.xlsx')),
        ];
    }
}
