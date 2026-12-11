<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\Position;
use App\Settings\PayrollSettings;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Cinco empleados de ejemplo con un problema cada uno para que «Preparación de nómina» muestre casos: sin contrato,
 * con salario en cero, bajo el mínimo legal, sin descuento de IPS y con pago por débito sin cuenta bancaria. Los
 * nombres dicen el caso; no tienen marcaciones ni sirven para otros escenarios. Idempotente por CI.
 */
class DemoPayrollReadinessSeeder extends Seeder
{
    /**
     * Casos: CI, apellido, caso y términos del contrato (null = sin contrato).
     *
     * @return array<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>|null}>
     */
    private function cases(): array
    {
        $min = Contract::getMinSalaryFor('mensual');

        return [
            ['9500001', 'SIN CONTRATO', 'Caso', null],
            ['9500002', 'SALARIO EN CERO', 'Caso', ['salary' => 0]],
            ['9500003', 'BAJO EL MÍNIMO', 'Caso', ['salary' => max(1, (int) round($min * 0.7))]],
            ['9500004', 'SIN IPS', 'Caso', ['salary' => max($min, 3200000), 'remove_ips' => true]],
            ['9500005', 'DÉBITO SIN CUENTA', 'Caso', ['salary' => max($min, 3200000), 'payment_method' => 'debit']],
        ];
    }

    public function run(): void
    {
        $branch = Branch::query()->orderBy('id')->first();
        $position = Position::query()->orderBy('id')->first();

        if (! $branch) {
            $this->command?->warn('No hay sucursales para sembrar los casos de preparación de nómina.');

            return;
        }

        $userId = DemoScenariosSeeder::userId();

        foreach ($this->cases() as [$ci, $last, $first, $terms]) {
            if (Employee::query()->where('ci', $ci)->exists()) {
                continue;
            }

            $employee = Employee::create([
                'first_name' => $first, 'last_name' => $last, 'ci' => $ci, 'birth_date' => '1990-05-10',
                'gender' => 'femenino', 'phone' => '0981'.substr($ci, -6), 'branch_id' => $branch->id, 'status' => 'active',
            ]);

            if ($terms === null) {
                continue;
            }

            Contract::create([
                'employee_id' => $employee->id, 'status' => 'active', 'type' => 'indefinido',
                'start_date' => Carbon::today()->subYear()->startOfMonth()->toDateString(), 'created_by_id' => $userId,
                'trial_days' => 30, 'salary_type' => 'mensual', 'payroll_type' => 'monthly', 'work_modality' => 'presencial',
                'payment_method' => $terms['payment_method'] ?? 'cash', 'salary' => $terms['salary'],
                'position_id' => $position?->id, 'department_id' => $position?->department_id,
            ]);

            if ($terms['remove_ips'] ?? false) {
                $code = app(PayrollSettings::class)->ips_deduction_code;
                EmployeeDeduction::query()->where('employee_id', $employee->id)
                    ->whereHas('deduction', fn ($q) => $q->where('code', $code))->get()->each->delete();
            }
        }
    }
}
