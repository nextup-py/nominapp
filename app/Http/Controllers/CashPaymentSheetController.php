<?php

namespace App\Http\Controllers;

use App\Models\CashPaymentSheet;
use App\Services\CashPaymentSheetService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documentos de las planillas de entrega en efectivo: la planilla para firmar, las constancias individuales
 * (copia empleado y copia empresa) y la planilla firmada que se adjuntó al registrar la entrega. Las rutas
 * piden el permiso de ver lotes bancarios (`can:viewAny` de `DisbursementBatch`).
 */
class CashPaymentSheetController extends Controller
{
    /** Planilla de entrega para imprimir y firmar. */
    public function sheet(CashPaymentSheet $sheet): Response
    {
        return $this->pdf('pdf.cash-payment-sheet', $sheet, "planilla_efectivo_{$sheet->id}.pdf", 'portrait');
    }

    /** Constancias individuales de entrega, una por empleado con copia para el empleado y para la empresa. */
    public function receipts(CashPaymentSheet $sheet): Response
    {
        return $this->pdf('pdf.cash-payment-receipts', $sheet, "constancias_efectivo_{$sheet->id}.pdf", 'landscape');
    }

    /** Planilla firmada adjunta como constancia de la entrega. */
    public function signed(CashPaymentSheet $sheet): Response
    {
        abort_unless($sheet->signed_path && Storage::disk('local')->exists($sheet->signed_path), 404);

        return response()->file(Storage::disk('local')->path($sheet->signed_path), [
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    private function pdf(string $view, CashPaymentSheet $sheet, string $fileName, string $orientation): Response
    {
        $sheet->load(['company', 'period', 'items.employee', 'createdBy']);
        $logoPath = $sheet->company->logo ? storage_path('app/public/'.$sheet->company->logo) : null;

        $response = Pdf::loadView($view, [
            'sheet' => $sheet,
            'typeLabel' => CashPaymentSheetService::typeLabel($sheet->type),
            'companyLogo' => $logoPath && file_exists($logoPath) ? $logoPath : null,
            'orientation' => $orientation,
        ])->setPaper('a4', $orientation)->stream($fileName);

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
