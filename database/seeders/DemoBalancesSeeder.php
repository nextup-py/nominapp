<?php

namespace Database\Seeders;

use App\Models\Deduction;
use App\Models\EmployeeDeduction;
use App\Models\EmployeeDeductionApplication;
use App\Models\EmployeePerception;
use App\Models\EmployeePerceptionApplication;
use App\Models\Payroll;
use App\Models\Perception;
use Illuminate\Database\Seeder;

/**
 * Asignaciones con saldo para la demo: un embargo judicial de 3.000.000 en cuotas de 500.000 con dos cuotas ya
 * descontadas (reporte «Saldos de deducciones») y un bono de 1.200.000 en cuotas de 400.000 con una aplicada. Las
 * aplicaciones se enlazan a recibos que ya existen del empleado; sin recibos queda la asignación sin descontar.
 */
class DemoBalancesSeeder extends Seeder
{
    public function run(): void
    {
        $employees = DemoScenariosSeeder::employees(7, 2);

        if ($employees->count() < 2) {
            return;
        }

        $this->garnishment($employees[0]->id);
        $this->bonus($employees[1]->id);
    }

    private function garnishment(int $employeeId): void
    {
        $deduction = Deduction::query()->firstOrCreate(
            ['code' => 'EMB-DEMO'],
            ['name' => 'Embargo judicial (demo)', 'type' => 'judicial', 'calculation' => 'fixed', 'amount' => 500000, 'is_mandatory' => false, 'is_active' => true],
        );

        $assignment = EmployeeDeduction::query()->firstOrCreate(
            ['employee_id' => $employeeId, 'deduction_id' => $deduction->id, 'start_date' => today()->subMonths(3)->startOfMonth()->toDateString()],
            ['custom_amount' => 500000, 'total_amount' => 3000000, 'notes' => DemoScenariosSeeder::MARK],
        );

        Payroll::query()->where('employee_id', $employeeId)->orderBy('id')->limit(2)->pluck('id')->each(
            fn (int $payrollId) => EmployeeDeductionApplication::query()->firstOrCreate(
                ['employee_deduction_id' => $assignment->id, 'payroll_id' => $payrollId],
                ['amount' => 500000],
            ),
        );
    }

    private function bonus(int $employeeId): void
    {
        $perception = Perception::query()->firstOrCreate(
            ['code' => 'BONO-CUOTAS-DEMO'],
            ['name' => 'Bono por objetivos en cuotas (demo)', 'type' => 'salary', 'calculation' => 'fixed', 'amount' => 400000, 'is_taxable' => true, 'affects_ips' => true, 'is_active' => true],
        );

        $assignment = EmployeePerception::query()->firstOrCreate(
            ['employee_id' => $employeeId, 'perception_id' => $perception->id, 'start_date' => today()->subMonths(2)->startOfMonth()->toDateString()],
            ['custom_amount' => 400000, 'total_amount' => 1200000, 'notes' => DemoScenariosSeeder::MARK],
        );

        Payroll::query()->where('employee_id', $employeeId)->orderBy('id')->limit(1)->pluck('id')->each(
            fn (int $payrollId) => EmployeePerceptionApplication::query()->firstOrCreate(
                ['employee_perception_id' => $assignment->id, 'payroll_id' => $payrollId],
                ['amount' => 400000],
            ),
        );
    }
}
