<?php

namespace App\Exports;

use App\Services\AdvanceBalanceService;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Excel de adelantos sin descontar: la hoja «Resumen» (una fila por empleado) y la hoja «Detalle» (un adelanto por fila).
 */
class AdvanceBalanceExport implements WithMultipleSheets
{
    use Exportable;

    /** @param  array<string, mixed>  $filters */
    public function __construct(private readonly array $filters = []) {}

    /** @return array<int, object> */
    public function sheets(): array
    {
        $rows = AdvanceBalanceService::rows($this->filters);

        $summary = array_map(fn (array $r): array => [
            $r['employee'], $r['ci'], $r['branch'], $r['count'], $r['total'], $r['oldest'], $r['days'],
        ], $rows);

        $detail = collect($rows)->flatMap(fn (array $r) => collect($r['advances'])->map(fn (array $a): array => [
            $r['employee'], $r['ci'], $r['branch'], $a['id'], $a['amount'], $a['payment_method'], $a['disbursed_at'], $a['days'],
        ]))->all();

        return [
            new ArraySheet($summary, ['Empleado', 'CI', 'Sucursal', 'Adelantos', 'Monto sin descontar', 'Entrega más antigua', 'Días sin descontar'], 'Resumen'),
            new ArraySheet($detail, ['Empleado', 'CI', 'Sucursal', 'N.º adelanto', 'Monto', 'Método de pago', 'Fecha de entrega', 'Días sin descontar'], 'Detalle'),
        ];
    }
}
