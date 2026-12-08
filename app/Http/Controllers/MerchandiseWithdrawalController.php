<?php

namespace App\Http\Controllers;

use App\Models\MerchandiseWithdrawal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Genera el PDF de estado de cuenta de un retiro de mercadería. */
class MerchandiseWithdrawalController extends Controller
{
    /**
     * Muestra el PDF del retiro en el navegador.
     */
    public function show(MerchandiseWithdrawal $merchandiseWithdrawal)
    {
        $merchandiseWithdrawal->load([
            'employee.activeContract.position.department',
            'employee.branch.company',
            'approvedBy',
            'items',
            'installments',
        ]);

        $company = $merchandiseWithdrawal->employee->company;
        $logoPath = $company?->logo;
        $companyLogo = $logoPath ? storage_path('app/public/'.$logoPath) : null;

        $pdf = Pdf::loadView('pdf.merchandise-withdrawal', [
            'withdrawal' => $merchandiseWithdrawal,
            'companyLogo' => $companyLogo && file_exists($companyLogo) ? $companyLogo : null,
            'companyName' => $company?->name ?? '',
            'companyRuc' => $company?->ruc ?? '',
            'companyAddress' => $company?->address ?? '',
            'companyPhone' => $company?->phone ?? '',
            'companyEmail' => $company?->email ?? '',
            'employerNumber' => $company?->employer_number ?? '',
            'city' => $company?->city ?? '',
        ])->setPaper('a4', 'portrait');

        return $pdf->stream("retiro_mercaderia_{$merchandiseWithdrawal->id}_{$merchandiseWithdrawal->employee->ci}.pdf");
    }

    /** Sirve el comprobante firmado desde el disco privado, sin dejarlo en caché. */
    public function signed(MerchandiseWithdrawal $merchandiseWithdrawal): Response
    {
        $path = $merchandiseWithdrawal->signed_path;
        $disk = Storage::disk(MerchandiseWithdrawal::SIGNED_DISK);

        abort_unless($path && $disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }
}
