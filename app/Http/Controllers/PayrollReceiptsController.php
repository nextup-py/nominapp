<?php

namespace App\Http\Controllers;

use App\Models\PayrollPeriod;
use App\Services\PayrollReceiptDeliveryService;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Descarga de los recibos de una planilla: ZIP con los PDF o un único PDF para imprimir. */
class PayrollReceiptsController extends Controller
{
    /** ZIP con el PDF de cada recibo aprobado en adelante. */
    public function zip(PayrollPeriod $period, PayrollReceiptDeliveryService $delivery): Response
    {
        try {
            $path = $delivery->zip($period);
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }

        return response()->download($path, 'recibos_'.$period->id.'.zip', [
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ])->deleteFileAfterSend(true);
    }

    /** Un solo PDF con todos los recibos, abierto en la pestaña. */
    public function pdf(PayrollPeriod $period, PayrollReceiptDeliveryService $delivery): Response
    {
        try {
            $content = $delivery->mergedPdf($period);
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="recibos_'.$period->id.'.pdf"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }
}
