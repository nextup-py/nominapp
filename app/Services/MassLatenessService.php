<?php

namespace App\Services;

use App\Models\AttendanceDay;
use App\Models\Branch;
use App\Models\SpecialDay;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Detecta sucursales donde muchas personas llegaron tarde el mismo día y no hay un día especial cargado: suele ser un
 * temporal, lluvia o un corte de ruta, y RR.HH. debería decidir si cargarlo antes de que se descuente a alguien.
 */
class MassLatenessService
{
    /** Personas tarde mínimas en la sucursal para avisar. */
    public const MIN_LATE = 4;

    /** Proporción mínima de tarde entre quienes ya marcaron entrada ese día. */
    public const MIN_RATIO = 0.4;

    /**
     * Sucursales con llegadas tarde masivas en la fecha, sin día especial que las cubra.
     *
     * @return Collection<int, array{branch: Branch, late: int, marked: int}>
     */
    public function find(?Carbon $date = null): Collection
    {
        $date = ($date ?? today())->copy()->startOfDay();

        $rows = AttendanceDay::query()
            ->where('attendance_days.date', $date->toDateString())
            ->whereNotNull('attendance_days.check_in_time')
            ->whereNull('attendance_days.special_day_id')
            ->join('employees', 'employees.id', '=', 'attendance_days.employee_id')
            ->selectRaw('employees.branch_id as branch_id, count(*) as marked, sum(case when attendance_days.late_minutes > 0 then 1 else 0 end) as late')
            ->groupBy('employees.branch_id')
            ->get();

        $branches = Branch::query()->with('company')->whereIn('id', $rows->pluck('branch_id'))->get()->keyBy('id');

        return $rows
            ->filter(fn ($row) => (int) $row->late >= self::MIN_LATE && ((int) $row->late / max(1, (int) $row->marked)) >= self::MIN_RATIO)
            ->map(fn ($row) => ['branch' => $branches[$row->branch_id], 'late' => (int) $row->late, 'marked' => (int) $row->marked])
            ->filter(fn (array $row) => ! SpecialDay::query()
                ->where('company_id', $row['branch']->company_id)
                ->where('date', $date->toDateString())
                ->where(fn ($q) => $q->whereNull('branch_ids')->orWhereJsonContains('branch_ids', (int) $row['branch']->id))
                ->exists())
            ->sortByDesc('late')
            ->values();
    }
}
