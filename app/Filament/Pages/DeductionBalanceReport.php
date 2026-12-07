<?php

namespace App\Filament\Pages;

use App\Exports\DeductionBalanceExport;
use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\PayrollPeriodResource;
use App\Services\DeductionBalanceService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Maatwebsite\Excel\Facades\Excel;

/** Reporte «Saldos de deducciones»: embargos, seguros y cooperativas con total, descontado y saldo. Solo consulta. */
class DeductionBalanceReport extends Page
{
    use UsesNavigationLayout;

    protected static ?string $slug = 'reporte-saldos-deducciones';

    protected static ?string $title = 'Saldos de deducciones';

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Saldos de deducciones';

    protected static ?string $navigationGroup = 'Reportes';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.deduction-balance-report';

    /** Estado: pending (con saldo), settled (saldadas) o vacío (todas). */
    public ?string $status = 'pending';

    /** Acceso: ver períodos de nómina (el reporte muestra descuentos de remuneración). */
    public static function canAccess(): bool
    {
        return PayrollPeriodResource::canViewAny();
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return ['status' => $this->status ?: null];
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        return DeductionBalanceService::rows($this->filters());
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Exportar a Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => Excel::download(new DeductionBalanceExport($this->filters()), 'saldos_deducciones_'.now()->format('Y_m_d_H_i_s').'.xlsx')),
        ];
    }
}
