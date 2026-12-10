<?php

namespace App\Http\Controllers;

use App\Models\Liquidacion;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class LiquidacionController extends Controller
{
    /**
     * Abre el PDF del finiquito; si todavía está en el disco público lo sirve igual, pero autenticado.
     */
    public function download(Liquidacion $liquidacion): Response
    {
        $path = $liquidacion->pdf_path;

        foreach ([Liquidacion::PDF_DISK, 'public'] as $disk) {
            if ($path && Storage::disk($disk)->exists($path)) {
                return response()->file(Storage::disk($disk)->path($path), [
                    'Content-Type' => 'application/pdf',
                    'Cache-Control' => 'no-store, no-cache, must-revalidate',
                    'Pragma' => 'no-cache',
                ]);
            }
        }

        abort(404);
    }

    /** Abre el finiquito firmado por el empleado (disco privado, sin caché; 404 si falta el archivo). */
    public function signed(Liquidacion $liquidacion): Response
    {
        $path = $liquidacion->signed_path;
        $disk = Storage::disk(Liquidacion::SIGNED_DISK);

        abort_unless($path && $disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    public function view(Liquidacion $liquidacion)
    {
        $company = $liquidacion->employee?->company;

        $logoPath = $company?->logo;
        $companyLogo = $logoPath ? storage_path('app/public/'.$logoPath) : null;

        return view('pdf.liquidacion', [
            'liquidacion' => $liquidacion->load(['employee.activeContract.position.department', 'items']),
            'companyLogo' => $companyLogo && file_exists($companyLogo) ? $companyLogo : null,
            'companyName' => $company?->name ?? '',
            'companyRuc' => $company?->ruc ?? '',
            'companyAddress' => $company?->address ?? '',
            'companyPhone' => $company?->phone ?? '',
            'companyEmail' => $company?->email ?? '',
            'employerNumber' => $company?->employer_number ?? '',
            'city' => $company?->city ?? '',
        ]);
    }
}
