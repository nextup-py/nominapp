<?php

namespace App\Exports;

use App\Services\LoanBalanceService;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Excel de saldo de préstamos: la hoja «Resumen» (una fila por empleado) y la hoja «Detalle» (una cuota pendiente por fila).
 */
class LoanBalanceExport implements WithMultipleSheets
{
    use Exportable;

    /** @param  array<string, mixed>  $filters */
    public function __construct(private readonly array $filters = []) {}

    /** @return array<int, object> */
    public function sheets(): array
    {
        $rows = LoanBalanceService::rows($this->filters);

        $summary = array_map(fn (array $r): array => [
            $r['employee'], $r['ci'], $r['branch'], $r['loans_count'], $r['pending_count'], $r['balance'],
            $r['overdue_count'], $r['overdue_amount'], $r['next_due'],
        ], $rows);

        $detail = collect($rows)->flatMap(fn (array $r) => collect($r['installments'])->map(fn (array $i): array => [
            $r['employee'], $r['ci'], $r['branch'], $i['loan_id'], $i['number'], $i['due_date'], $i['amount'],
            $i['overdue'] ? 'Sí' : 'No', $i['days_late'],
        ]))->all();

        return [
            new ArraySheet($summary, ['Empleado', 'CI', 'Sucursal', 'Préstamos', 'Cuotas pendientes', 'Saldo pendiente', 'Cuotas vencidas', 'Monto vencido', 'Próximo vencimiento'], 'Resumen'),
            new ArraySheet($detail, ['Empleado', 'CI', 'Sucursal', 'N.º préstamo', 'N.º cuota', 'Vencimiento', 'Monto', 'Vencida', 'Días de atraso'], 'Detalle'),
        ];
    }
}
