<?php

use App\Filament\Resources\AbsenceResource;
use App\Filament\Resources\AbsenceResource\Pages\ListAbsences;
use App\Models\Absence;
use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Deduction;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\Position;
use App\Models\User;
use App\Services\UnjustifiedAbsenceGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/** Empleado mensual con sueldo de 3.000.000 (descuento diario de 100.000) y una ausencia pendiente. */
function guardAbsence(?Employee $employee = null, string $date = '2026-11-10', string $status = 'pending', bool $withMarks = false): Absence
{
    static $n = 9400000;

    if (! $employee) {
        $n++;
        $company = Company::create(['name' => "EmpGd {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
        $branch = Branch::create(['name' => "SucGd {$n}", 'company_id' => $company->id]);
        $employee = Employee::create(['first_name' => 'Gd', 'last_name' => "Test{$n}", 'ci' => (string) $n, 'branch_id' => $branch->id, 'status' => 'active']);
        $department = Department::create(['name' => "DepGd {$n}", 'company_id' => $company->id]);
        $position = Position::create(['name' => "PosGd {$n}", 'department_id' => $department->id]);
        Contract::create(['employee_id' => $employee->id, 'type' => 'indefinido', 'start_date' => '2025-01-01', 'salary_type' => 'mensual', 'salary' => 3_000_000, 'payroll_type' => 'monthly', 'payment_method' => 'cash', 'position_id' => $position->id, 'department_id' => $department->id, 'status' => 'active']);
        $employee = $employee->fresh();
    }

    $day = AttendanceDay::create(['employee_id' => $employee->id, 'date' => $date, 'status' => 'absent']);

    if ($withMarks) {
        AttendanceEvent::create(['attendance_day_id' => $day->id, 'employee_id' => $employee->id, 'event_type' => 'check_in', 'recorded_at' => "{$date} 07:00:00", 'source' => 'manual']);
    }

    return Absence::updateOrCreate(['attendance_day_id' => $day->id], ['employee_id' => $employee->id, 'status' => $status, 'reported_at' => now()]);
}

beforeEach(function () {
    // El listado de ausencias abre en «Por revisar» (últimos 30 días): sin reloj fijo el test dependería de la fecha de hoy.
    Carbon::setTestNow(Carbon::parse('2026-11-12 09:00:00', config('app.timezone')));
    $this->admin = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web'])));
});

it('previsualiza cantidad, personas y monto, y deja afuera lo ya injustificado y los días con marcaciones', function () {
    $absences = collect([
        guardAbsence(),
        guardAbsence(date: '2026-11-11'),
        guardAbsence(date: '2026-11-12', status: 'unjustified'),
        guardAbsence(date: '2026-11-13', withMarks: true),
    ]);

    $preview = app(UnjustifiedAbsenceGuard::class)->preview($absences);

    expect($preview['eligible'])->toHaveCount(2)
        ->and($preview['already'])->toBe(1)
        ->and($preview['with_marks'])->toBe(1)
        ->and($preview['people'])->toBe(2)
        ->and($preview['amount'])->toBe(200_000.0)
        ->and($preview['requires_confirmation'])->toBeFalse();
});

it('no suma el descuento de una ausencia que ya tiene deducción y pide confirmar desde el mínimo', function () {
    $absences = collect(range(1, UnjustifiedAbsenceGuard::CONFIRM_FROM))->map(fn (int $i) => guardAbsence(date: sprintf('2026-11-%02d', $i + 1)));
    $deduction = EmployeeDeduction::forceCreate(['employee_id' => $absences[0]->employee_id, 'deduction_id' => Deduction::create(['code' => 'T1', 'name' => 'T', 'calculation' => 'fixed', 'is_active' => true])->id, 'start_date' => '2026-11-01', 'custom_amount' => 1]);
    $absences[0]->update(['employee_deduction_id' => $deduction->id]);

    $preview = app(UnjustifiedAbsenceGuard::class)->preview(Absence::whereIn('id', $absences->pluck('id'))->get());

    expect($preview['amount'])->toBe(400_000.0)
        ->and($preview['requires_confirmation'])->toBeTrue();
});

it('el texto del modal dice cuánto se descuenta y qué se omite', function () {
    $preview = app(UnjustifiedAbsenceGuard::class)->preview(collect([guardAbsence(), guardAbsence(date: '2026-11-13', withMarks: true)]));

    expect(AbsenceResource::unjustifiedPreviewText($preview))
        ->toContain('1 ausencia')->toContain('1 persona')->toContain('100.000')->toContain('1 cuyo día tiene marcaciones');
});

it('la acción masiva marca solo lo elegible y avisa de lo omitido', function () {
    $ok = guardAbsence();
    $withMarks = guardAbsence(date: '2026-11-11', withMarks: true);

    Livewire::actingAs($this->admin)->test(ListAbsences::class)
        ->callTableBulkAction('bulk_unjustify', [$ok, $withMarks], data: ['review_notes' => 'No se presentó'])
        ->assertHasNoTableBulkActionErrors();

    expect($ok->fresh()->status)->toBe('unjustified')
        ->and($withMarks->fresh()->status)->toBe('pending');
});

it('desde el mínimo exige escribir la cantidad exacta para confirmar', function () {
    $absences = collect(range(1, UnjustifiedAbsenceGuard::CONFIRM_FROM))->map(fn (int $i) => guardAbsence(date: sprintf('2026-11-%02d', $i + 1)));

    $component = Livewire::actingAs($this->admin)->test(ListAbsences::class)
        ->callTableBulkAction('bulk_unjustify', $absences, data: ['review_notes' => 'Motivo', 'confirm_count' => 2])
        ->assertHasTableBulkActionErrors(['confirm_count']);

    expect(Absence::where('status', 'unjustified')->count())->toBe(0);

    $component->callTableBulkAction('bulk_unjustify', $absences, data: ['review_notes' => 'Motivo', 'confirm_count' => UnjustifiedAbsenceGuard::CONFIRM_FROM])
        ->assertHasNoTableBulkActionErrors();

    expect(Absence::where('status', 'unjustified')->count())->toBe(UnjustifiedAbsenceGuard::CONFIRM_FROM);
});

it('con pocas ausencias no pide la cantidad', function () {
    $one = guardAbsence();

    Livewire::actingAs($this->admin)->test(ListAbsences::class)
        ->callTableBulkAction('bulk_unjustify', [$one], data: ['review_notes' => 'Motivo'])
        ->assertHasNoTableBulkActionErrors();

    expect($one->fresh()->status)->toBe('unjustified');
});

afterEach(fn () => Carbon::setTestNow());
