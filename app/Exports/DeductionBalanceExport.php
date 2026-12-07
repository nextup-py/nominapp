<?php

namespace App\Exports;

use App\Services\DeductionBalanceService;

/** Excel del reporte de saldos de deducciones. */
class DeductionBalanceExport extends ArraySheet
{
    /** @param  array<string, mixed>  $filters */
    public function __construct(array $filters = [])
    {
        $rows = array_map(fn (array $r): array => [
            $r['employee'], $r['ci'], $r['concept'], $r['start_date'], $r['total'], $r['paid'], $r['balance'], $r['installment'], $r['status'], $r['settled_at'],
        ], DeductionBalanceService::rows($filters));

        parent::__construct($rows, ['Empleado', 'CI', 'Concepto', 'Desde', 'Total', 'Descontado', 'Saldo', 'Cuota', 'Estado', 'Saldada el'], 'Saldos');
    }
}
