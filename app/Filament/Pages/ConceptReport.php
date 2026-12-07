<?php

namespace App\Filament\Pages;

use App\Exports\ConceptReportExport;
use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\PayrollPeriodResource;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Deduction;
use App\Models\Department;
use App\Models\Position;
use App\Services\ConceptReportService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Reporte «Percepciones y deducciones»: lo estimado con las asignaciones vigentes frente a lo pagado en los recibos,
 * por concepto y por empleado, con Excel (incluye una matriz empleado × concepto). Solo consulta.
 */
class ConceptReport extends Page
{
    use UsesNavigationLayout;

    protected static ?string $slug = 'reporte-percepciones-deducciones';

    protected static ?string $title = 'Percepciones y deducciones';

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationLabel = 'Percepciones y deducciones';

    protected static ?string $navigationGroup = 'Reportes';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.concept-report';

    public ?string $from = null;

    public ?string $until = null;

    public ?string $companyId = null;

    public ?string $branchId = null;

    public ?string $departmentId = null;

    public ?string $positionId = null;

    public ?string $kind = null;

    public ?string $deductionType = null;

    /** Pestaña activa: concept o employee. */
    public string $tab = 'concept';

    /** Acceso: ver períodos de nómina (el reporte muestra montos de remuneración). */
    public static function canAccess(): bool
    {
        return PayrollPeriodResource::canViewAny();
    }

    /** Valores iniciales: el mes en curso. */
    public function mount(): void
    {
        $this->from ??= now()->startOfMonth()->toDateString();
        $this->until ??= now()->endOfMonth()->toDateString();
    }

    /**
     * Filtros activos para el servicio.
     *
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return [
            'from' => $this->from ?: now()->startOfMonth()->toDateString(),
            'until' => $this->until ?: now()->endOfMonth()->toDateString(),
            'company_id' => $this->companyId ? (int) $this->companyId : null,
            'branch_id' => $this->branchId ? (int) $this->branchId : null,
            'department_id' => $this->departmentId ? (int) $this->departmentId : null,
            'position_id' => $this->positionId ? (int) $this->positionId : null,
            'kind' => $this->kind ?: null,
            'deduction_type' => $this->deductionType ?: null,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function conceptRows(): array
    {
        return ConceptReportService::byConcept($this->filters());
    }

    /** @return list<array<string, mixed>> */
    public function employeeRows(): array
    {
        return ConceptReportService::byEmployee($this->filters());
    }

    /** Opciones de los filtros. @return array<string, array<int|string, string>> */
    public function options(): array
    {
        return [
            'companies' => Company::active()->orderBy('name')->pluck('name', 'id')->all(),
            'branches' => Branch::query()->when($this->companyId, fn ($q, $c) => $q->where('company_id', $c))->orderBy('name')->pluck('name', 'id')->all(),
            'departments' => Department::query()->when($this->companyId, fn ($q, $c) => $q->where('company_id', $c))->orderBy('name')->pluck('name', 'id')->all(),
            'positions' => Position::query()->when($this->departmentId, fn ($q, $d) => $q->where('department_id', $d))->orderBy('name')->pluck('name', 'id')->all(),
            'deduction_types' => Deduction::getTypeLabels(),
        ];
    }

    /** Al cambiar un filtro padre se limpian los hijos. */
    public function updated(string $name): void
    {
        if ($name === 'companyId') {
            $this->branchId = $this->departmentId = $this->positionId = null;
        }
        if ($name === 'departmentId') {
            $this->positionId = null;
        }
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Exportar a Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => Excel::download(new ConceptReportExport($this->filters()), 'percepciones_deducciones_'.now()->format('Y_m_d_H_i_s').'.xlsx')),
        ];
    }
}
