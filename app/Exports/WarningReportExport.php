<?php

namespace App\Exports;

use App\Services\WarningReportService;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Excel del reporte de amonestaciones: «Por empleado» (con la marca de reincidente), «Amonestaciones» (una por fila),
 * «Por tipo» y «Por motivo».
 */
class WarningReportExport implements WithMultipleSheets
{
    use Exportable;

    /** @param  array<string, mixed>  $filters */
    public function __construct(private readonly array $filters = []) {}

    /** @return array<int, object> */
    public function sheets(): array
    {
        $employees = array_map(fn (array $r): array => [
            $r['employee'], $r['ci'], $r['company'], $r['branch'], $r['verbal'], $r['written'], $r['severe'], $r['cancelled'],
            $r['suspension_days'], $r['last_date'], $r['repeat'] ? 'Sí' : 'No',
        ], WarningReportService::byEmployee($this->filters));

        $rows = array_map(fn (array $r): array => [
            $r['employee'], $r['ci'], $r['company'], $r['branch'], $r['issued_at'], $r['type_label'], $r['reason_label'],
            $r['suspension_days'], $r['status_label'], $r['repeat'] ? 'Sí' : 'No',
        ], WarningReportService::rows($this->filters));

        $byType = array_map(fn (array $r): array => [$r['label'], $r['count'], $r['suspension_days']], WarningReportService::summaryByType($this->filters));
        $byReason = array_map(fn (array $r): array => [$r['label'], $r['count'], $r['suspension_days']], WarningReportService::summaryByReason($this->filters));

        return [
            new ArraySheet($employees, ['Empleado', 'CI', 'Empresa', 'Sucursal', 'Verbales', 'Escritas', 'Graves', 'Anuladas', 'Días de suspensión', 'Última', 'Reincidente'], 'Por empleado'),
            new ArraySheet($rows, ['Empleado', 'CI', 'Empresa', 'Sucursal', 'Emisión', 'Tipo', 'Motivo', 'Días de suspensión', 'Estado', 'Reincidente'], 'Amonestaciones'),
            new ArraySheet($byType, ['Tipo', 'Cantidad', 'Días de suspensión'], 'Por tipo'),
            new ArraySheet($byReason, ['Motivo', 'Cantidad', 'Días de suspensión'], 'Por motivo'),
        ];
    }
}
