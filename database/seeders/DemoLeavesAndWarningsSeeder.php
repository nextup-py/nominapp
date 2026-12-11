<?php

namespace Database\Seeders;

use App\Models\EmployeeLeave;
use App\Models\Warning;
use Illuminate\Database\Seeder;
use Throwable;

/**
 * Licencias en todos sus estados (pendiente, aprobada, rechazada con motivo y anulada) y amonestaciones para el
 * reporte y las pestañas del listado: vigentes, con suspensión, sin documento firmado, anulada y un reincidente.
 * Idempotente por marca y empleado.
 */
class DemoLeavesAndWarningsSeeder extends Seeder
{
    public function run(): void
    {
        $employees = DemoScenariosSeeder::employees(18, 9);
        $userId = DemoScenariosSeeder::userId();

        if ($employees->count() < 9) {
            $this->command?->warn('Faltan empleados con contrato para los casos de licencias y amonestaciones de la demo.');

            return;
        }

        $this->leaves($employees->take(4)->pluck('id')->all(), $userId);
        $this->warnings($employees->slice(4)->pluck('id')->values()->all(), $userId);
    }

    /** @param  array<int, int>  $ids */
    private function leaves(array $ids, ?int $userId): void
    {
        $mark = DemoScenariosSeeder::MARK;
        $cases = [
            ['medical_leave', 'pending', today()->addDays(2), today()->addDays(4), 'Reposo por control médico'],
            ['other', 'approved', today()->addDays(7), today()->addDays(8), 'Trámite personal'],
            ['other', 'rejected', today()->addDays(10), today()->addDays(10), 'Viaje personal'],
            ['day_off', 'cancelled', today()->addDays(12), today()->addDays(12), 'Día libre'],
        ];

        foreach ($cases as $i => [$type, $status, $from, $to, $reason]) {
            if (EmployeeLeave::query()->where('employee_id', $ids[$i])->where('reason', 'like', "%{$mark}")->exists()) {
                continue;
            }

            EmployeeLeave::create([
                'employee_id' => $ids[$i], 'type' => $type, 'start_date' => $from, 'end_date' => $to,
                'generates_deduction' => false, 'reason' => "{$reason} {$mark}", 'status' => $status,
                'approved_by_id' => $status === 'approved' ? $userId : null,
                'approved_at' => $status === 'approved' ? now() : null,
                'reject_reason' => $status === 'rejected' ? 'Coincide con el cierre del mes.' : null,
                'rejected_by_id' => $status === 'rejected' ? $userId : null,
                'rejected_at' => $status === 'rejected' ? now() : null,
                'cancel_reason' => $status === 'cancelled' ? 'El empleado desistió del pedido.' : null,
                'cancelled_by_id' => $status === 'cancelled' ? $userId : null,
                'cancelled_at' => $status === 'cancelled' ? now() : null,
            ]);
        }
    }

    /** @param  array<int, int>  $ids */
    private function warnings(array $ids, ?int $userId): void
    {
        $mark = DemoScenariosSeeder::MARK;

        // Reincidente: dos vigentes en el año para el mismo empleado (verbal y escrita sin firmar).
        $cases = [
            [$ids[0], 'verbal', 'tardanza', 70, 0],
            [$ids[0], 'written', 'tardanza', 15, 0],
            [$ids[1], 'written', 'ausencia', 25, 0],
            [$ids[2], 'severe', 'conducta', 10, 2],
            [$ids[3], 'verbal', 'conflicto', 40, 0],
        ];

        foreach ($cases as [$employeeId, $type, $reason, $daysAgo, $suspension]) {
            if (Warning::query()->where('employee_id', $employeeId)->where('type', $type)->where('notes', $mark)->exists()) {
                continue;
            }

            try {
                Warning::create([
                    'employee_id' => $employeeId, 'type' => $type, 'reason' => $reason,
                    'description' => 'Registro de demostración: '.Warning::getReasonOptions()[$reason].'.',
                    'issued_at' => today()->subDays($daysAgo), 'issued_by_id' => $userId, 'notes' => $mark,
                    'suspension_start_date' => $suspension ? today()->addDays(3) : null,
                    'suspension_days' => $suspension,
                ]);
            } catch (Throwable $e) {
                $this->command?->warn("No se pudo sembrar una amonestación de la demo: {$e->getMessage()}");
            }
        }

        // Anulada: se crea vigente y se anula con el motivo, como en la pantalla.
        $cancelled = Warning::query()->where('employee_id', $ids[4])->where('notes', $mark)->first();
        if (! $cancelled) {
            $cancelled = Warning::create([
                'employee_id' => $ids[4], 'type' => 'written', 'reason' => 'incumplimiento',
                'description' => 'Registro de demostración: emitida por error.', 'issued_at' => today()->subDays(8),
                'issued_by_id' => $userId, 'notes' => $mark,
            ]);
            $cancelled->cancel('Emitida a la persona equivocada.', $userId);
        }
    }
}
