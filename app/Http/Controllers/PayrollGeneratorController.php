<?php

namespace App\Http\Controllers;

use App\Exports\PayrollVerificationExport;
use App\Models\PayrollPeriod;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Descarga en Excel de la verificación previa de una planilla (generador de salarios). */
class PayrollGeneratorController extends Controller
{
    /** Devuelve los avisos del período con su cantidad, para pasarlos a quien deba resolverlos. */
    public function verification(PayrollPeriod $period): BinaryFileResponse
    {
        return Excel::download(new PayrollVerificationExport($period), 'verificacion_nomina_'.$period->id.'.xlsx');
    }
}
