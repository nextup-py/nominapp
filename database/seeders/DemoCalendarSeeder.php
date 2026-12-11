<?php

namespace Database\Seeders;

use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\Branch;
use App\Models\Holiday;
use App\Models\OvertimeRequest;
use App\Models\SpecialDay;
use Illuminate\Database\Seeder;

/**
 * Casos de calendario y horas extra para la demo: un día especial de temporal (llegadas tarde sin contar), un feriado
 * que aplica solo a algunas sucursales, pedidos de horas extra en tres estados y motivo en jornadas con extras.
 * Idempotente por marca o por clave natural.
 */
class DemoCalendarSeeder extends Seeder
{
    public function run(): void
    {
        $this->specialDay();
        $this->branchHoliday();
        $this->overtimeRequests();
        $this->overtimeReasons();
    }

    private function specialDay(): void
    {
        $branch = Branch::query()->orderBy('id')->first();

        if (! $branch) {
            return;
        }

        SpecialDay::query()->firstOrCreate(
            ['company_id' => $branch->company_id, 'date' => today()->subDay()->toDateString()],
            ['reason' => 'Temporal con lluvia fuerte', 'notes' => DemoScenariosSeeder::MARK, 'branch_ids' => [$branch->id], 'created_by_id' => DemoScenariosSeeder::userId()],
        );
    }

    private function branchHoliday(): void
    {
        $branchIds = Branch::query()->orderBy('id')->limit(2)->pluck('id')->all();

        if ($branchIds === []) {
            return;
        }

        $date = today()->addDays(10);
        $taken = Holiday::query()->whereDate('date', $date)->exists();

        if (! $taken) {
            Holiday::query()->firstOrCreate(
                ['name' => 'Aniversario de la sucursal (demo)'],
                ['date' => $date->toDateString(), 'type' => Holiday::TYPE_NON_WORKING, 'branch_ids' => $branchIds],
            );
        }
    }

    private function overtimeRequests(): void
    {
        $employees = DemoScenariosSeeder::employees(31, 3);
        $userId = DemoScenariosSeeder::userId();

        if ($employees->count() < 3) {
            return;
        }

        $cases = [
            [OvertimeRequest::STATUS_PENDING_BOSS, 2, 2.0, 'cash_close', null],
            [OvertimeRequest::STATUS_PENDING_HR, 3, 1.5, 'boss_request', $userId],
            [OvertimeRequest::STATUS_APPROVED, 4, 2.0, 'pending_work', $userId],
        ];

        foreach ($cases as $i => [$status, $daysAhead, $hours, $reason, $approverId]) {
            $employee = $employees[$i];

            if (OvertimeRequest::query()->where('employee_id', $employee->id)->where('notes', DemoScenariosSeeder::MARK)->exists()) {
                continue;
            }

            OvertimeRequest::create([
                'employee_id' => $employee->id, 'requested_by_id' => $userId,
                'date_from' => today()->addDays($daysAhead)->toDateString(), 'date_to' => today()->addDays($daysAhead)->toDateString(),
                'max_hours' => $hours, 'reason' => $reason, 'notes' => DemoScenariosSeeder::MARK, 'status' => $status,
                'boss_approved_by_id' => $status === OvertimeRequest::STATUS_PENDING_BOSS ? null : $approverId,
                'boss_approved_at' => $status === OvertimeRequest::STATUS_PENDING_BOSS ? null : now(),
                'hr_approved_by_id' => $status === OvertimeRequest::STATUS_APPROVED ? $approverId : null,
                'hr_approved_at' => $status === OvertimeRequest::STATUS_APPROVED ? now() : null,
            ]);
        }
    }

    private function overtimeReasons(): void
    {
        $keys = array_keys(AttendanceEvent::DEFAULT_OVERTIME_REASONS);

        AttendanceDay::query()
            ->where('extra_hours', '>', 0)
            ->whereNull('overtime_reason')
            ->orderByDesc('date')
            ->limit(6)
            ->get()
            ->each(function (AttendanceDay $day, int $index) use ($keys): void {
                $day->forceFill(['overtime_reason' => $keys[$index % count($keys)]])->saveQuietly();
            });
    }
}
