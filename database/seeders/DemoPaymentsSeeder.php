<?php

namespace Database\Seeders;

use App\Models\Advance;
use App\Models\BankRejection;
use App\Models\CashPaymentSheet;
use App\Models\DisbursementBatch;
use App\Services\CashPaymentSheetService;
use DomainException;
use Illuminate\Database\Seeder;

/**
 * Casos de cobros para la demo: un lote bancario confirmado en parte con dos renglones rechazados (pantalla «Rechazos
 * del banco», listos para reintentar o pagar en efectivo) y una planilla de pagos en efectivo pendiente de firma.
 * Se arman con registros directos, sin generar nómina. Idempotente por marca.
 */
class DemoPaymentsSeeder extends Seeder
{
    public function run(): void
    {
        $employees = DemoScenariosSeeder::employees(35, 4);
        $userId = DemoScenariosSeeder::userId();

        if ($employees->count() < 4) {
            $this->command?->warn('Faltan empleados con contrato para los casos de cobros de la demo.');

            return;
        }

        $this->bankRejections($employees[0], $employees[1], $userId);
        $this->cashSheet($employees[2], $employees[3], $userId);
    }

    private function bankRejections($first, $second, ?int $userId): void
    {
        $mark = DemoScenariosSeeder::MARK;

        if (DisbursementBatch::query()->where('type', 'advances')->where('notes', $mark)->exists()) {
            return;
        }

        $batch = DisbursementBatch::create([
            'type' => 'advances', 'company_id' => $first->branch->company_id, 'fecha_credito' => today()->subDays(2)->toDateString(),
            'status' => 'partially_confirmed', 'notes' => $mark, 'created_by_id' => $userId,
            'confirmed_by_id' => $userId, 'confirmed_at' => now()->subDay(),
        ]);

        foreach ([[$first, 'cuenta_inexistente'], [$second, 'cuenta_bloqueada']] as [$employee, $reason]) {
            $advance = Advance::create([
                'employee_id' => $employee->id, 'amount' => 700000, 'status' => 'approved', 'payment_method' => 'transfer',
                'approved_by_id' => $userId, 'approved_at' => today()->subDays(3), 'bank_rejection_reason' => $reason, 'notes' => $mark,
            ]);

            BankRejection::create([
                'disbursement_batch_id' => $batch->id, 'rejectable_type' => $advance->getMorphClass(), 'rejectable_id' => $advance->id,
                'employee_id' => $employee->id, 'amount' => 700000, 'reason' => Advance::getBankRejectionReasonOptions()[$reason],
            ]);
        }
    }

    private function cashSheet($first, $second, ?int $userId): void
    {
        $mark = DemoScenariosSeeder::MARK;

        if (CashPaymentSheet::query()->where('notes', $mark)->exists()) {
            return;
        }

        foreach ([$first, $second] as $employee) {
            Advance::create([
                'employee_id' => $employee->id, 'amount' => 500000, 'status' => 'approved', 'payment_method' => 'cash',
                'approved_by_id' => $userId, 'approved_at' => today()->subDay(), 'notes' => $mark,
            ]);
        }

        try {
            app(CashPaymentSheetService::class)->create('advances', (int) $first->branch->company_id, null, today()->toDateString(), $mark, (int) $userId);
        } catch (DomainException $e) {
            $this->command?->warn("No se pudo armar la planilla de efectivo de la demo: {$e->getMessage()}");
        }
    }
}
