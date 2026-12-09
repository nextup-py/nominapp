<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\UsesNavigationLayout;
use App\Filament\Resources\ContractResource;
use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\PayrollPeriodResource;
use App\Models\Company;
use App\Services\PayrollReadinessService;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/**
 * Tablero de preparación de la primera nómina: junta en una pantalla, por empleado, lo que conviene corregir antes de
 * generar (sin contrato, sin salario, bajo el mínimo, sin IPS, débito sin cuenta) con enlaces a donde se corrige.
 * Solo consulta (ver `PayrollReadinessService`).
 */
class PayrollReadiness extends Page
{
    use UsesNavigationLayout;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'Preparación de nómina';

    protected static ?string $navigationGroup = 'Nóminas';

    protected static ?int $navigationSort = 13;

    protected static ?string $slug = 'preparacion-nomina';

    protected static ?string $title = 'Preparación de nómina';

    protected static string $view = 'filament.pages.payroll-readiness';

    /** @var int|string|null Empresa a revisar (vacío = todas). */
    #[Url(as: 'empresa')]
    public int|string|null $companyId = null;

    /** Quien puede ver planillas puede ver el tablero: solo informa. */
    public static function canAccess(): bool
    {
        return PayrollPeriodResource::canViewAny();
    }

    /** Con una sola empresa activa se revisa esa sin preguntar. */
    public function mount(): void
    {
        $companies = Company::active()->pluck('id');

        if ($this->companyId === null && $companies->count() === 1) {
            $this->companyId = $companies->first();
        }
    }

    /**
     * Empresas para el selector (solo con más de una activa).
     *
     * @return array<int, string>
     */
    public function companyOptions(): array
    {
        $companies = Company::active()->orderBy('name')->pluck('name', 'id');

        return $companies->count() > 1 ? $companies->toArray() : [];
    }

    /**
     * Secciones con casos para la empresa elegida.
     *
     * @return list<array<string, mixed>>
     */
    public function sections(): array
    {
        return app(PayrollReadinessService::class)->sections($this->companyId ? (int) $this->companyId : null);
    }

    /**
     * Enlace de una fila: el contrato si el caso es de contrato y el usuario puede verlo; si no, la ficha del empleado.
     *
     * @param  array<string, mixed>  $row
     */
    public function rowUrl(string $sectionKey, array $row): ?string
    {
        if (in_array($sectionKey, ['below_minimum', 'no_salary'], true) && $row['contract_id'] && ContractResource::canViewAny()) {
            return ContractResource::getUrl('view', ['record' => $row['contract_id']]);
        }

        return EmployeeResource::canViewAny()
            ? EmployeeResource::getUrl('view', ['record' => $row['employee_id']])
            : null;
    }
}
