<?php

namespace App\Exports;

use App\Models\AguinaldoPeriod;
use App\Models\Employee;
use App\Services\AguinaldoEarningsService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** Plantilla para cargar lo devengado mes a mes: una fila por empleado activo de la empresa del período. */
class AguinaldoEarningsTemplateExport implements FromArray, ShouldAutoSize, WithHeadings
{
    public function __construct(private AguinaldoPeriod $period) {}

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return array_merge(['CI', 'Empleado'], array_values(AguinaldoEarningsService::MONTH_NAMES));
    }

    /**
     * @return array<int, array<int, string|int>>
     */
    public function array(): array
    {
        return Employee::query()
            ->where('status', 'active')
            ->whereHas('branch', fn ($q) => $q->where('company_id', $this->period->company_id))
            ->orderBy('last_name')->orderBy('first_name')
            ->get()
            ->map(fn (Employee $e) => array_merge([$e->ci, trim($e->first_name.' '.$e->last_name)], array_fill(0, 12, '')))
            ->all();
    }
}
