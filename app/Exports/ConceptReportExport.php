<?php

namespace App\Exports;

use App\Services\ConceptReportService;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Excel del reporte de percepciones y deducciones: por concepto, por empleado y matriz empleado × concepto. */
class ConceptReportExport implements WithMultipleSheets
{
    use Exportable;

    /** @param  array<string, mixed>  $filters  Mismos filtros que ConceptReportService. */
    public function __construct(private readonly array $filters) {}

    /** @return array<int, object> */
    public function sheets(): array
    {
        $byConcept = collect(ConceptReportService::byConcept($this->filters))->map(fn (array $r) => [
            ConceptReportService::kindLabel($r['kind']), $r['name'], $r['estimated_employees'], $r['estimated'], $r['paid_employees'], $r['paid'], $r['difference'],
        ])->all();

        $byEmployee = collect(ConceptReportService::byEmployee($this->filters))->map(fn (array $r) => [
            $r['ci'], $r['name'], $r['branch'], $r['perceptions_estimated'], $r['perceptions_paid'], $r['deductions_estimated'], $r['deductions_paid'], implode(', ', $r['concepts']),
        ])->all();

        $matrix = ConceptReportService::matrix($this->filters);
        $matrixRows = collect($matrix['rows'])->map(fn (array $r) => array_merge(
            [$r['ci'], $r['name']],
            array_map(fn (string $c) => $r['cells'][$c] ?? null, $matrix['concepts']),
        ))->all();

        return [
            new ArraySheet($byConcept, ['Tipo', 'Concepto', 'Empleados (estimado)', 'Monto estimado', 'Empleados (pagado)', 'Monto pagado', 'Diferencia'], 'Por concepto'),
            new ArraySheet($byEmployee, ['CI', 'Empleado', 'Sucursal', 'Percepciones estimadas', 'Percepciones pagadas', 'Deducciones estimadas', 'Deducciones pagadas', 'Conceptos'], 'Por empleado'),
            new ArraySheet($matrixRows, array_merge(['CI', 'Empleado'], $matrix['concepts']), 'Matriz'),
        ];
    }
}
