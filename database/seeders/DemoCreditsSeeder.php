<?php

namespace Database\Seeders;

use App\Models\Advance;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\MerchandiseProduct;
use App\Models\MerchandiseWithdrawal;
use Illuminate\Database\Seeder;

/**
 * Casos de créditos para la demo: préstamo entregado con cuotas vencidas (aviso «Cuotas vencidas» y reporte de
 * saldo), préstamo rechazado con motivo, adelantos entregados sin descontar y rechazado con motivo, y retiros de
 * mercadería armados desde el catálogo de productos. Idempotente por marca y empleado.
 */
class DemoCreditsSeeder extends Seeder
{
    public function run(): void
    {
        $employees = DemoScenariosSeeder::employees(10, 8);
        $userId = DemoScenariosSeeder::userId();

        if ($employees->count() < 6) {
            $this->command?->warn('Faltan empleados con contrato para los casos de créditos de la demo.');

            return;
        }

        $this->loanWithOverdueInstallments($employees[0]->id, $userId);
        $this->rejectedLoan($employees[1]->id, $userId);
        $this->advances($employees[2]->id, $employees[3]->id, $userId);
        $this->merchandise($employees[4]->id, $employees[5]->id, $userId);
    }

    private function loanWithOverdueInstallments(int $employeeId, ?int $userId): void
    {
        if (Loan::query()->where('employee_id', $employeeId)->where('notes', DemoScenariosSeeder::MARK)->exists()) {
            return;
        }

        $first = today()->subMonths(3)->startOfMonth()->addDays(9);
        $loan = Loan::create([
            'employee_id' => $employeeId, 'amount' => 3000000, 'interest_rate' => 0, 'installments_count' => 6,
            'installment_amount' => 500000, 'first_installment_days' => 30, 'outstanding_balance' => 2500000,
            'status' => 'disbursed', 'payment_method' => 'cash', 'reason' => 'Gastos de salud familiar',
            'granted_at' => $first->copy()->subDays(5), 'granted_by_id' => $userId,
            'disbursed_at' => $first->copy()->subDays(5), 'disbursed_by_id' => $userId,
            'notes' => DemoScenariosSeeder::MARK,
        ]);

        // Cuota 1 pagada; 2 y 3 vencidas (la nómina las cobra juntas); 4 a 6 por venir.
        foreach (range(1, 6) as $n) {
            $due = $first->copy()->addMonthsNoOverflow($n - 1);
            LoanInstallment::create([
                'loan_id' => $loan->id, 'installment_number' => $n, 'amount' => 500000, 'capital_amount' => 500000,
                'interest_amount' => 0, 'due_date' => $due, 'status' => $n === 1 ? 'paid' : 'pending',
                'paid_at' => $n === 1 ? $due : null,
            ]);
        }
    }

    private function rejectedLoan(int $employeeId, ?int $userId): void
    {
        if (Loan::query()->where('employee_id', $employeeId)->where('notes', DemoScenariosSeeder::MARK)->exists()) {
            return;
        }

        Loan::create([
            'employee_id' => $employeeId, 'amount' => 8000000, 'interest_rate' => 0, 'installments_count' => 12,
            'installment_amount' => 666667, 'first_installment_days' => 30, 'outstanding_balance' => 8000000,
            'status' => 'rejected', 'payment_method' => 'transfer', 'reason' => 'Compra de vehículo',
            'granted_at' => today()->subDays(20), 'granted_by_id' => $userId,
            'reject_reason' => 'La cuota supera el 25% del salario (Art. 245 CLT).',
            'rejected_by_id' => $userId, 'rejected_at' => today()->subDays(18),
            'notes' => DemoScenariosSeeder::MARK,
        ]);
    }

    private function advances(int $sinDescontarId, int $rechazadoId, ?int $userId): void
    {
        $mark = DemoScenariosSeeder::MARK;

        if (! Advance::query()->where('employee_id', $sinDescontarId)->where('notes', $mark)->exists()) {
            foreach ([[600000, 21, 'cash'], [400000, 5, 'transfer']] as [$amount, $daysAgo, $method]) {
                Advance::create([
                    'employee_id' => $sinDescontarId, 'amount' => $amount, 'status' => 'disbursed', 'payment_method' => $method,
                    'approved_by_id' => $userId, 'approved_at' => today()->subDays($daysAgo + 1),
                    'disbursed_at' => today()->subDays($daysAgo), 'disbursed_by_id' => $userId, 'notes' => $mark,
                ]);
            }
        }

        if (! Advance::query()->where('employee_id', $rechazadoId)->where('notes', $mark)->exists()) {
            Advance::create([
                'employee_id' => $rechazadoId, 'amount' => 1500000, 'status' => 'rejected', 'payment_method' => 'cash',
                'reject_reason' => 'Supera el tope por solicitud de la empresa.', 'rejected_by_id' => $userId,
                'rejected_at' => today()->subDays(3), 'notes' => $mark,
            ]);
        }
    }

    private function merchandise(int $pendingId, int $approvedId, ?int $userId): void
    {
        $products = collect([
            ['P-001', 'Shampoo reparador 500 ml', 28000], ['P-002', 'Crema de peinar 300 ml', 22000],
            ['P-003', 'Tintura profesional', 45000], ['P-004', 'Set de cepillos', 60000],
        ])->map(fn (array $p) => MerchandiseProduct::firstOrCreate(['code' => $p[0]], ['name' => $p[1], 'price' => $p[2], 'is_active' => true]));

        foreach ([[$pendingId, false], [$approvedId, true]] as [$employeeId, $approve]) {
            if (MerchandiseWithdrawal::query()->where('employee_id', $employeeId)->where('notes', DemoScenariosSeeder::MARK)->exists()) {
                continue;
            }

            $withdrawal = MerchandiseWithdrawal::create([
                'employee_id' => $employeeId, 'total_amount' => 0, 'installments_count' => 3, 'installment_amount' => 0,
                'first_installment_days' => 30, 'installment_interval' => 'monthly', 'outstanding_balance' => 0,
                'status' => 'pending', 'notes' => DemoScenariosSeeder::MARK,
            ]);

            foreach ($products->take(3) as $product) {
                $withdrawal->items()->create([
                    'merchandise_product_id' => $product->id, 'code' => $product->code, 'name' => $product->name,
                    'price' => $product->price, 'quantity' => 1, 'subtotal' => $product->price,
                ]);
            }

            $total = $withdrawal->items()->sum('subtotal');
            $withdrawal->update(['total_amount' => $total, 'installment_amount' => (int) round($total / 3), 'outstanding_balance' => $total]);

            if ($approve && $userId) {
                $withdrawal->refresh()->approve($userId);
            }
        }
    }
}
