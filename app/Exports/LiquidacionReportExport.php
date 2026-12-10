<?php

namespace App\Exports;

use App\Services\LiquidacionReportService;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Excel del reporte de liquidaciones: «Liquidaciones» (una por fila), «Por tipo de baja» (resumen) y «Conceptos»
 * (un haber o descuento por fila).
 */
class LiquidacionReportExport implements WithMultipleSheets
{
    use Exportable;

    /** @param  array<string, mixed>  $filters */
    public function __construct(private readonly array $filters = []) {}

    /** @return array<int, object> */
    public function sheets(): array
    {
        $rows = array_map(fn (array $r): array => [
            $r['employee'], $r['ci'], $r['company'], $r['branch'], $r['termination_date'], $r['type_label'], $r['status_label'],
            $r['haberes'], $r['deductions'], $r['net'], $r['days_waiting'], $r['closed_at'],
        ], LiquidacionReportService::rows($this->filters));

        $summary = array_map(fn (array $r): array => [
            $r['label'], $r['count'], $r['haberes'], $r['deductions'], $r['net'],
        ], LiquidacionReportService::summaryByType($this->filters));

        $items = array_map(fn (array $i): array => [
            $i['liquidacion_id'], $i['employee'], $i['type'], $i['description'], $i['amount'],
        ], LiquidacionReportService::items($this->filters));

        return [
            new ArraySheet($rows, ['Empleado', 'CI', 'Empresa', 'Sucursal', 'Fecha de baja', 'Tipo de baja', 'Estado', 'Haberes', 'Descuentos', 'Neto', 'Días sin cerrar', 'Cerrada el'], 'Liquidaciones'),
            new ArraySheet($summary, ['Tipo de baja', 'Cantidad', 'Haberes', 'Descuentos', 'Neto'], 'Por tipo de baja'),
            new ArraySheet($items, ['N.º liquidación', 'Empleado', 'Tipo', 'Concepto', 'Monto'], 'Conceptos'),
        ];
    }
}
