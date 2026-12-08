<?php

namespace App\Services;

use App\Models\CompanyBankAccount;
use App\Models\DisbursementBatch;
use DomainException;
use Illuminate\Support\Facades\Storage;

/**
 * Genera el archivo TXT de acreditación bancaria (formato Itaú) de un lote y registra su ruta. Lo usan la
 * pantalla del lote y el generador de salarios.
 */
class DisbursementBatchFileService
{
    /**
     * Arma y guarda el TXT del lote.
     *
     * @return array{content: string, filename: string}
     *
     * @throws DomainException con el motivo cuando el lote no se puede exportar.
     */
    public function txt(DisbursementBatch $batch): array
    {
        $account = CompanyBankAccount::where('company_id', $batch->company_id)
            ->where('is_primary', true)
            ->where('status', 'active')
            ->first();

        if (! $account) {
            throw new DomainException('La empresa no tiene cuenta bancaria principal activa configurada.');
        }

        if (! $account->bank_company_id) {
            throw new DomainException('Completar el ID Empresa en la cuenta bancaria principal antes de generar el TXT.');
        }

        $withBankAccounts = ['employee.bankAccounts' => fn ($q) => $q->where('is_primary', true)->where('status', 'active')];

        [$items, $amountField] = match ($batch->type) {
            'payroll' => [$batch->payrolls()->with($withBankAccounts)->get(), 'net_salary'],
            'loan' => [$batch->loans()->where('status', 'approved')->with($withBankAccounts)->get(), 'amount'],
            'aguinaldo' => [$batch->aguinaldos()->where('status', 'pending')->with($withBankAccounts)->get(), 'aguinaldo_amount'],
            default => [$batch->advances()->where('status', 'approved')->with($withBankAccounts)->get(), 'amount'],
        };

        if ($items->isEmpty()) {
            throw new DomainException('No hay registros en este lote para generar el TXT.');
        }

        $content = app(BankPaymentExportService::class)->generateTxt([
            'id_empresa' => $account->bank_company_id,
            'cuenta_debito' => $account->account_number,
            'moneda' => 'Guaraní',
            'tipo' => 'Crédito',
            'fecha_credito' => $batch->fecha_credito->format('Y-m-d'),
        ], $items, stampDate: false, amountField: $amountField);

        if ($batch->file_path) {
            Storage::disk('public')->delete($batch->file_path);
        }

        $filename = 'TRANSFER_'.$batch->id.'_'.now()->format('Y_m_d_H_i_s').'.txt';
        $path = 'disbursement_batches/'.$filename;
        Storage::disk('public')->put($path, $content);
        $batch->update(['file_path' => $path]);

        return ['content' => $content, 'filename' => $filename];
    }
}
