<?php

use App\Filament\Resources\AguinaldoResource\Pages\ListAguinaldos;
use App\Models\Aguinaldo;
use App\Models\AguinaldoPeriod;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Deduction;
use App\Models\DisbursementBatch;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\EmployeePerception;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Perception;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function guardEmployee(): Employee
{
    static $n = 9100000;
    $n++;
    $company = Company::create(['name' => "Empresa G{$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "Sucursal G{$n}", 'company_id' => $company->id]);

    return Employee::create([
        'first_name' => 'Guarda', 'last_name' => 'Test', 'ci' => (string) $n,
        'email' => "g{$n}@test.com", 'branch_id' => $branch->id, 'status' => 'active',
    ]);
}

function guardPayroll(Employee $employee, string $status, string $start = '2026-03-01', string $end = '2026-03-31'): Payroll
{
    $period = PayrollPeriod::create([
        'name' => "Período {$start}", 'start_date' => $start, 'end_date' => $end,
        'frequency' => 'monthly', 'status' => 'draft',
    ]);

    return Payroll::create([
        'employee_id' => $employee->id, 'payroll_period_id' => $period->id, 'status' => $status,
        'base_salary' => 1_000_000, 'gross_salary' => 1_000_000, 'net_salary' => 1_000_000,
        'total_deductions' => 0, 'total_perceptions' => 0,
    ]);
}

function guardDeduction(string $code = 'SEG001'): Deduction
{
    return Deduction::firstOrCreate(['code' => $code], [
        'name' => "Deducción {$code}", 'type' => 'voluntary', 'calculation' => 'fixed',
        'amount' => 10000, 'is_mandatory' => false, 'is_active' => true, 'affects_irp' => false,
    ]);
}

function guardAguinaldo(Employee $employee, string $status = 'pending', ?int $batchId = null): Aguinaldo
{
    $period = AguinaldoPeriod::create([
        'company_id' => $employee->branch->company_id, 'year' => 2020 + Aguinaldo::count(), 'status' => 'processing',
    ]);

    return Aguinaldo::create([
        'aguinaldo_period_id' => $period->id, 'employee_id' => $employee->id,
        'total_earned' => 1, 'months_worked' => 12, 'aguinaldo_amount' => 1,
        'status' => $status, 'disbursement_batch_id' => $batchId, 'payment_method' => 'cash',
    ]);
}

it('elimina un aguinaldo pendiente sin lote', function () {
    $aguinaldo = guardAguinaldo(guardEmployee());

    expect($aguinaldo->deletionBlocker())->toBeNull();
    $aguinaldo->delete();
    expect(Aguinaldo::count())->toBe(0);
});

it('no elimina un aguinaldo pagado', function () {
    $aguinaldo = guardAguinaldo(guardEmployee(), 'paid');

    expect($aguinaldo->deletionBlocker())->toContain('pagado');
    expect(fn () => $aguinaldo->delete())->toThrow(DomainException::class);
});

it('no elimina un aguinaldo dentro de un lote bancario', function () {
    $employee = guardEmployee();
    $batch = DisbursementBatch::create([
        'type' => 'aguinaldo', 'company_id' => $employee->branch->company_id,
        'fecha_credito' => today(), 'status' => 'pending', 'created_by_id' => User::factory()->create()->id,
    ]);
    $aguinaldo = guardAguinaldo($employee, 'pending', $batch->id);

    expect(fn () => $aguinaldo->delete())->toThrow(DomainException::class);
});

it('el borrado masivo de aguinaldos omite los pagados y avisa', function () {
    $this->actingAs(tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']))));
    $employee = guardEmployee();
    $pending = guardAguinaldo($employee);
    $paid = guardAguinaldo($employee, 'paid');

    Livewire::test(ListAguinaldos::class)
        ->callTableBulkAction('bulk_delete', [$pending, $paid])
        ->assertNotified();

    expect(Aguinaldo::find($pending->id))->toBeNull()
        ->and(Aguinaldo::find($paid->id))->not->toBeNull();
});

it('nunca elimina un lote bancario', function () {
    $employee = guardEmployee();
    $batch = DisbursementBatch::create([
        'type' => 'advances', 'company_id' => $employee->branch->company_id,
        'fecha_credito' => today(), 'status' => 'cancelled', 'created_by_id' => User::factory()->create()->id,
    ]);

    expect(fn () => $batch->delete())->toThrow(DomainException::class);
    expect(DisbursementBatch::count())->toBe(1);
});

it('no elimina un recibo que está en un lote bancario', function () {
    $employee = guardEmployee();
    $payroll = guardPayroll($employee, 'draft');
    $batch = DisbursementBatch::create([
        'type' => 'payroll', 'company_id' => $employee->branch->company_id,
        'fecha_credito' => today(), 'status' => 'pending', 'created_by_id' => User::factory()->create()->id,
    ]);
    $payroll->forceFill(['disbursement_batch_id' => $batch->id])->save();

    expect(fn () => $payroll->delete())->toThrow(Exception::class);
});

it('elimina una deducción asignada que nunca entró a una nómina', function () {
    $employee = guardEmployee();
    $assignment = EmployeeDeduction::create([
        'employee_id' => $employee->id, 'deduction_id' => guardDeduction()->id, 'start_date' => '2026-03-01',
    ]);

    expect($assignment->deletionBlocker())->toBeNull();
    $assignment->delete();
    expect(EmployeeDeduction::count())->toBe(0);
});

it('no elimina una deducción asignada que ya se aplicó en una nómina generada', function () {
    $employee = guardEmployee();
    guardPayroll($employee, 'approved');
    $assignment = EmployeeDeduction::create([
        'employee_id' => $employee->id, 'deduction_id' => guardDeduction()->id, 'start_date' => '2026-01-01',
    ]);

    expect($assignment->deletionBlocker())->toContain('desactiva');
    expect(fn () => $assignment->delete())->toThrow(DomainException::class);
});

it('una nómina en borrador o de otro período no bloquea el borrado', function () {
    $employee = guardEmployee();
    guardPayroll($employee, 'draft');
    guardPayroll($employee, 'approved', '2025-01-01', '2025-01-31');
    $assignment = EmployeeDeduction::create([
        'employee_id' => $employee->id, 'deduction_id' => guardDeduction()->id,
        'start_date' => '2026-03-01', 'end_date' => '2026-03-31',
    ]);

    expect($assignment->deletionBlocker())->toBeNull();
});

it('no elimina deducciones de sistema a mano', function () {
    $employee = guardEmployee();
    $assignment = EmployeeDeduction::create([
        'employee_id' => $employee->id, 'deduction_id' => guardDeduction('PRE001')->id,
        'start_date' => '2030-01-01', 'custom_amount' => 100,
    ]);

    expect($assignment->deletionBlocker())->toContain('sistema');
});

it('no elimina una percepción asignada que ya se aplicó en una nómina generada', function () {
    $employee = guardEmployee();
    guardPayroll($employee, 'paid');
    $perception = Perception::create([
        'name' => 'Bono', 'code' => 'BON001', 'type' => 'other', 'calculation' => 'fixed',
        'amount' => 1000, 'is_active' => true,
    ]);
    $assignment = EmployeePerception::create([
        'employee_id' => $employee->id, 'perception_id' => $perception->id, 'start_date' => '2026-03-01',
    ]);

    expect(fn () => $assignment->delete())->toThrow(DomainException::class);
});

it('las cancelaciones internas de deducciones de sistema siguen funcionando', function () {
    $employee = guardEmployee();
    $assignment = EmployeeDeduction::create([
        'employee_id' => $employee->id, 'deduction_id' => guardDeduction('MER001')->id,
        'start_date' => '2026-03-01', 'custom_amount' => 100,
    ]);

    EmployeeDeduction::whereIn('id', [$assignment->id])->delete();

    expect(EmployeeDeduction::count())->toBe(0);
});

it('no elimina un período de aguinaldo con aguinaldos pagados', function () {
    $aguinaldo = guardAguinaldo(guardEmployee(), 'paid');

    expect($aguinaldo->period->deletionBlocker())->toContain('pagado');
    expect(fn () => $aguinaldo->period->delete())->toThrow(DomainException::class);
    expect(Aguinaldo::count())->toBe(1);
});

it('elimina un período de aguinaldo con aguinaldos solo pendientes', function () {
    $aguinaldo = guardAguinaldo(guardEmployee());
    $period = $aguinaldo->period;

    expect($period->deletionBlocker())->toBeNull();
    $period->delete();
    expect(AguinaldoPeriod::count())->toBe(0);
});
