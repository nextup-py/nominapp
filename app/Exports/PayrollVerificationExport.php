<?php

namespace App\Exports;

use App\Models\PayrollPeriod;
use App\Services\PayrollPreflightService;

/** Excel de la verificación previa de una planilla: cada aviso con su cantidad, separados en «resolver antes» e informativos. */
class PayrollVerificationExport extends ArraySheet
{
    public function __construct(PayrollPeriod $period)
    {
        $grouped = app(PayrollPreflightService::class)->grouped($period);
        $rows = [];

        foreach (['resolve' => 'Resolver antes de generar', 'info' => 'Informativo'] as $key => $group) {
            foreach ($grouped[$key] as $warning) {
                $rows[] = [$group, $warning['label'], $warning['count']];
            }
        }

        parent::__construct($rows, ['Grupo', 'Aviso', 'Cantidad'], 'Verificación');
    }
}
