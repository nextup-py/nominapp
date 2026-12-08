<?php

namespace App\Services;

use App\Models\Payroll;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPDF;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PayrollPDFGenerator
{
    /**
     * Genera el PDF de impresión (A4 landscape, 2 copias) y lo guarda en disco.
     *
     * @return string Ruta relativa en el disco 'public'
     */
    public function generate(Payroll $payroll): string
    {
        $pdf = $this->buildPdf($payroll, 'print');

        $employeeName = Str::slug($payroll->employee->first_name.' '.$payroll->employee->last_name, '_');
        $fileName = 'payrolls/recibo_'.$payroll->id.'-'.$employeeName.'.pdf';

        Storage::disk('public')->put($fileName, $pdf->output());

        return $fileName;
    }

    /**
     * Genera el contenido binario del PDF en el modo indicado sin guardarlo en disco.
     *
     * @param  string  $mode  'print' (landscape, 2 copias) | 'employee' (portrait, 1 copia)
     * @param  string|null  $password  Clave para abrir el PDF (cifrado); null lo deja abierto.
     * @return string Contenido binario del PDF
     */
    public function generateContent(Payroll $payroll, string $mode = 'print', ?string $password = null): string
    {
        $pdf = $this->buildPdf($payroll, $mode);

        if (filled($password)) {
            $pdf->render();
            $pdf->getDomPDF()->getCanvas()->get_cpdf()->setEncryption($password, Str::random(32), ['print']);
        }

        return $pdf->output();
    }

    /**
     * Un solo PDF con los recibos indicados, uno por página (o por hoja en el modo de impresión).
     *
     * @param  iterable<int, Payroll>  $payrolls  Recibos con `employee` precargado.
     * @param  string  $mode  'print' (landscape, 2 copias) | 'employee' (portrait, 1 copia)
     * @return string Contenido binario del PDF
     */
    public function generateMergedContent(iterable $payrolls, string $mode = 'print'): string
    {
        $receipts = [];

        foreach ($payrolls as $payroll) {
            $receipts[] = $this->viewData($payroll, $mode);
        }

        return Pdf::loadView('pdf.payroll-batch', ['receipts' => $receipts, 'mode' => $mode])
            ->setPaper('A4', $mode === 'print' ? 'landscape' : 'portrait')
            ->output();
    }

    /**
     * Datos que necesita el cuerpo del recibo (recibo, empresa y modo).
     *
     * @return array<string, mixed>
     */
    private function viewData(Payroll $payroll, string $mode): array
    {
        $company = $payroll->employee->company;
        $logoPath = $company?->logo;
        $companyLogo = $logoPath ? storage_path('app/public/'.$logoPath) : null;

        return [
            'payroll' => $payroll->load(['employee.activeContract.position.department', 'items']),
            'companyLogo' => $companyLogo && file_exists($companyLogo) ? $companyLogo : null,
            'companyName' => $company?->name ?? '',
            'companyRuc' => $company?->ruc ?? '',
            'companyAddress' => $company?->address ?? '',
            'companyPhone' => $company?->phone ?? '',
            'companyEmail' => $company?->email ?? '',
            'employerNumber' => $company?->employer_number ?? '',
            'city' => $company?->city ?? '',
            'mode' => $mode,
        ];
    }

    /** Construye la instancia DomPDF para el modo indicado. */
    private function buildPdf(Payroll $payroll, string $mode): DomPDF
    {
        return Pdf::loadView('pdf.payroll', $this->viewData($payroll, $mode))
            ->setPaper('A4', $mode === 'print' ? 'landscape' : 'portrait');
    }
}
