<?php

namespace App\Exports;

use App\Services\MerchandiseBalanceService;

/** Excel del reporte de saldo de mercadería por empleado. */
class MerchandiseBalanceExport extends ArraySheet
{
    /** @param  array<string, mixed>  $filters */
    public function __construct(array $filters = [])
    {
        $rows = array_map(fn (array $r): array => [
            $r['employee'], $r['ci'], $r['branch'], $r['withdrawals'], $r['total'], $r['balance'], $r['pending_installments'], $r['next_due'], $r['last_due'],
        ], MerchandiseBalanceService::rows($filters));

        parent::__construct($rows, ['Empleado', 'CI', 'Sucursal', 'Retiros activos', 'Total retirado', 'Saldo', 'Cuotas pendientes', 'Próximo vencimiento', 'Termina de pagar'], 'Saldos');
    }
}
