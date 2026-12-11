<?php

namespace App\Http\Controllers;

use App\Models\DisbursementBatch;
use App\Services\DisbursementBatchFileService;
use App\Support\PrivateStorage;
use DomainException;
use Symfony\Component\HttpFoundation\Response;

/** Descarga del TXT de acreditación bancaria de un lote (la misma que ofrece la pantalla del lote). */
class DisbursementBatchController extends Controller
{
    /** Genera el TXT de un lote pendiente; sin cuenta o ID de empresa responde 422 con el motivo. */
    public function txt(DisbursementBatch $disbursementBatch, DisbursementBatchFileService $files): Response
    {
        abort_unless($disbursementBatch->isPending(), 404);

        try {
            $file = $files->txt($disbursementBatch);
        } catch (DomainException $e) {
            abort(422, $e->getMessage());
        }

        return response($file['content'], 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    /** Archivo TXT ya generado del lote (disco privado; 404 si falta). */
    public function file(DisbursementBatch $disbursementBatch): Response
    {
        return $this->serve($disbursementBatch->file_path, 'attachment');
    }

    /** Comprobante bancario adjuntado al confirmar el lote (disco privado; 404 si falta). */
    public function confirmation(DisbursementBatch $disbursementBatch): Response
    {
        return $this->serve($disbursementBatch->bank_confirmation_path, 'inline');
    }

    /** Sirve un archivo privado del lote sin caché. */
    private function serve(?string $path, string $disposition): Response
    {
        $absolute = PrivateStorage::path($path);

        abort_unless($absolute, 404, 'El archivo no existe.');

        return response()->file($absolute, [
            'Content-Disposition' => $disposition.'; filename="'.basename($absolute).'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }
}
