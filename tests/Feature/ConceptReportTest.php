<?php

use App\Filament\Pages\ConceptReport;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\EmployeePerception;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Models\Perception;
use App\Models\User;
use App\Services\ConceptReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/** Empleado de una sucursal nueva con una deducción y una percepción asignadas. */
function conceptCase(): array
{
    static $n = 9300000;
    $n++;
    $company = Company::create(['name' => "Empresa Concepto {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "Suc {$n}", 'company_id' => $company->id]);
    $employee = Employee::create(['first_name' => 'Con', 'last_name' => "Cepto{$n}", 'ci' => (string) $n, 'branch_id' => $branch->id, 'status' => 'active']);
    $deduction = Deduction::create(['name' => "Seguro {$n}", 'code' => "RS{$n}", 'type' => 'voluntary', 'calculation' => 'fixed', 'amount' => 50000, 'is_active' => true]);
    $perception = Perception::create(['name' => "Bono {$n}", 'code' => "RB{$n}", 'type' => 'other', 'calculation' => 'fixed', 'amount' => 100000, 'is_active' => true]);
    EmployeeDeduction::create(['employee_id' => $employee->id, 'deduction_id' => $deduction->id, 'start_date' => '2026-01-01']);
    EmployeePerception::create(['employee_id' => $employee->id, 'perception_id' => $perception->id, 'start_date' => '2026-01-01']);

    return compact('company', 'branch', 'employee', 'deduction', 'perception');
}

/** Recibo de noviembre con un ítem de deducción. */
function conceptPayroll(array $case, string $description, float $amount): void
{
    $period = PayrollPeriod::create(['name' => 'Nov', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'frequency' => 'monthly', 'status' => 'draft', 'company_id' => $case['company']->id]);
    $payroll = Payroll::create(['employee_id' => $case['employee']->id, 'payroll_period_id' => $period->id, 'base_salary' => 0, 'gross_salary' => 0, 'total_deductions' => 0, 'total_perceptions' => 0, 'net_salary' => 0, 'status' => 'draft']);
    PayrollItem::create(['payroll_id' => $payroll->id, 'type' => 'deduction', 'deduction_type' => 'voluntary', 'description' => $description, 'amount' => $amount]);
}

it('estima por concepto con las asignaciones vigentes', function () {
    $case = conceptCase();
    $rows = collect(ConceptReportService::byConcept(['from' => '2026-11-01', 'until' => '2026-11-30', 'company_id' => $case['company']->id]));

    expect($rows)->toHaveCount(2)
        ->and($rows->firstWhere('name', $case['deduction']->name)['estimated'])->toBe(50000.0)
        ->and($rows->firstWhere('name', $case['perception']->name)['estimated'])->toBe(100000.0);
});

it('compara lo pagado en recibos y muestra la diferencia', function () {
    $case = conceptCase();
    conceptPayroll($case, $case['deduction']->name, 40000);

    $row = collect(ConceptReportService::byConcept(['from' => '2026-11-01', 'until' => '2026-11-30', 'company_id' => $case['company']->id]))->firstWhere('name', $case['deduction']->name);

    expect($row['paid'])->toBe(40000.0)->and($row['paid_employees'])->toBe(1)->and($row['difference'])->toBe(-10000.0);
});

it('filtra por tipo de deducción y excluye asignaciones fuera del rango', function () {
    $case = conceptCase();
    EmployeeDeduction::query()->update(['end_date' => '2026-02-28']);

    $filters = ['from' => '2026-11-01', 'until' => '2026-11-30', 'company_id' => $case['company']->id];
    expect(collect(ConceptReportService::byConcept($filters))->pluck('kind')->all())->toBe(['perception'])
        ->and(ConceptReportService::byConcept($filters + ['deduction_type' => 'legal']))->toBe([]);
});

it('arma la vista por empleado y la matriz', function () {
    $case = conceptCase();
    $filters = ['from' => '2026-11-01', 'until' => '2026-11-30', 'company_id' => $case['company']->id];

    $byEmployee = ConceptReportService::byEmployee($filters);
    $matrix = ConceptReportService::matrix($filters);

    expect($byEmployee)->toHaveCount(1)
        ->and($byEmployee[0]['deductions_estimated'])->toBe(50000.0)
        ->and($byEmployee[0]['perceptions_estimated'])->toBe(100000.0)
        ->and($matrix['concepts'])->toHaveCount(2)
        ->and($matrix['rows'][0]['cells']['(-) '.$case['deduction']->name])->toBe(50000.0);
});

it('solo la abre quien puede ver períodos de nómina', function () {
    $this->actingAs(User::factory()->create());
    Livewire::test(ConceptReport::class)->assertForbidden();
});
