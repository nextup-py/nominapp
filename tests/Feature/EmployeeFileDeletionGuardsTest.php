<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeBankAccount;
use App\Models\EmployeeChild;
use App\Models\EmployeeLeave;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Models\Vacation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;

uses(RefreshDatabase::class);

function fileGuardEmployee(): Employee
{
    static $n = 9700000;
    $n++;
    $company = Company::create(['name' => "Empresa F{$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "Sucursal F{$n}", 'company_id' => $company->id]);

    return Employee::create([
        'first_name' => 'Ficha', 'last_name' => 'Test', 'ci' => (string) $n,
        'email' => "f{$n}@test.com", 'branch_id' => $branch->id, 'status' => 'active',
    ]);
}

function fileGuardLeave(string $status): EmployeeLeave
{
    return EmployeeLeave::create([
        'employee_id' => fileGuardEmployee()->id, 'type' => 'other', 'start_date' => '2026-03-10',
        'end_date' => '2026-03-10', 'reason' => 'Prueba', 'status' => $status,
    ]);
}

function fileGuardVacation(string $status, string $payment = 'unpaid'): Vacation
{
    return Vacation::create([
        'employee_id' => fileGuardEmployee()->id, 'start_date' => '2026-04-01', 'end_date' => '2026-04-05',
        'return_date' => '2026-04-06', 'payment_method' => 'immediate', 'status' => $status,
        'business_days' => 3, 'payment_status' => $payment,
    ]);
}

function fileGuardPayroll(Employee $employee, string $status, string $bonusLabel = 'Bonificación Familiar (1 hijo menor de edad)'): Payroll
{
    $period = PayrollPeriod::create([
        'name' => 'Marzo', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31',
        'frequency' => 'monthly', 'status' => 'draft',
    ]);
    $payroll = Payroll::create([
        'employee_id' => $employee->id, 'payroll_period_id' => $period->id, 'status' => $status,
        'base_salary' => 1, 'gross_salary' => 1, 'net_salary' => 1, 'total_deductions' => 0, 'total_perceptions' => 0,
    ]);
    PayrollItem::create(['payroll_id' => $payroll->id, 'type' => 'perception', 'description' => $bonusLabel, 'amount' => 100]);

    return $payroll;
}

it('elimina licencias pendientes o rechazadas', function (string $status) {
    $leave = fileGuardLeave($status);

    expect($leave->deletionBlocker())->toBeNull();
    $leave->delete();
    expect(EmployeeLeave::count())->toBe(0);
})->with(['pending', 'rejected']);

it('no elimina licencias aprobadas ni anuladas', function (string $status, string $hint) {
    $leave = fileGuardLeave($status);

    expect($leave->deletionBlocker())->toContain($hint);
    expect(fn () => $leave->delete())->toThrow(DomainException::class);
    expect(EmployeeLeave::count())->toBe(1);
})->with([['approved', 'Anular'], ['cancelled', 'anulada']]);

it('elimina vacaciones pendientes o rechazadas', function (string $status) {
    $vacation = fileGuardVacation($status);

    expect($vacation->deletionBlocker())->toBeNull();
    $vacation->delete();
    expect(Vacation::count())->toBe(0);
})->with(['pending', 'rejected']);

it('no elimina vacaciones aprobadas ni pagadas', function () {
    $approved = fileGuardVacation('approved');
    $paid = fileGuardVacation('approved', 'paid');

    expect($approved->deletionBlocker())->toContain('Desaprobar')
        ->and($paid->deletionBlocker())->toContain('pagadas');
    expect(fn () => $approved->delete())->toThrow(DomainException::class);
    expect(fn () => $paid->delete())->toThrow(DomainException::class);
});

it('elimina un hijo que nunca se contó en una nómina', function () {
    $employee = fileGuardEmployee();
    $child = EmployeeChild::create(['employee_id' => $employee->id, 'first_name' => 'Ana', 'last_name' => 'Test', 'birth_date' => '2020-01-01', 'ci' => '1234567']);
    fileGuardPayroll($employee, 'draft');

    expect($child->deletionBlocker())->toBeNull();
    $child->delete();
    expect(EmployeeChild::count())->toBe(0);
});

it('no elimina un hijo que se contó en la bonificación de una nómina generada', function () {
    $employee = fileGuardEmployee();
    $child = EmployeeChild::create(['employee_id' => $employee->id, 'first_name' => 'Ana', 'last_name' => 'Test', 'birth_date' => '2020-01-01', 'ci' => '1234567']);
    fileGuardPayroll($employee, 'approved');

    expect($child->deletionBlocker())->toContain('bonificación familiar');
    expect(fn () => $child->delete())->toThrow(DomainException::class);
});

it('un hijo que no era elegible en la nómina generada sí se puede eliminar', function () {
    $employee = fileGuardEmployee();
    $adult = EmployeeChild::create(['employee_id' => $employee->id, 'first_name' => 'Luis', 'last_name' => 'Test', 'birth_date' => '2000-01-01', 'ci' => '7654321']);
    fileGuardPayroll($employee, 'approved');

    expect($adult->deletionBlocker())->toBeNull();
});

it('no elimina una cuenta bancaria usada en una nómina', function () {
    $employee = fileGuardEmployee();
    $used = EmployeeBankAccount::create(['employee_id' => $employee->id, 'bank' => 'Itaú', 'account_number' => '111', 'account_type' => 'savings', 'holder_name' => 'Test', 'holder_ci' => '1', 'status' => 'active']);
    $free = EmployeeBankAccount::create(['employee_id' => $employee->id, 'bank' => 'Itaú', 'account_number' => '222', 'account_type' => 'savings', 'holder_name' => 'Test', 'holder_ci' => '1', 'status' => 'active']);
    $payroll = fileGuardPayroll($employee, 'approved');
    $payroll->forceFill(['bank_account_id' => $used->id])->save();

    expect($used->deletionBlocker())->toContain('nóminas');
    expect(fn () => $used->delete())->toThrow(DomainException::class);

    $free->delete();
    expect(EmployeeBankAccount::count())->toBe(1);
});

it('registra en la auditoría quién eliminó un documento', function () {
    config(['audit.console' => true]);
    $document = Document::create([
        'employee_id' => fileGuardEmployee()->id, 'name' => 'Cédula', 'file_path' => 'documents/cedula.pdf', 'disk' => 'local',
    ]);

    $document->delete();

    expect(Audit::query()->where('auditable_type', Document::class)->where('event', 'deleted')->exists())->toBeTrue();
});

it('registra en la auditoría quién eliminó un hijo, una cuenta y una vacación pendiente', function () {
    config(['audit.console' => true]);
    $employee = fileGuardEmployee();
    $user = User::factory()->create();
    $this->actingAs($user);

    $child = EmployeeChild::create(['employee_id' => $employee->id, 'first_name' => 'Ana', 'last_name' => 'Test', 'birth_date' => now()->subYears(5)]);
    $account = EmployeeBankAccount::create([
        'employee_id' => $employee->id, 'bank' => 'Itaú', 'account_number' => '123456', 'account_type' => 'savings',
        'holder_name' => 'Ficha Test', 'holder_ci' => '1', 'is_primary' => false, 'status' => 'active',
    ]);

    $child->delete();
    $account->delete();

    foreach ([EmployeeChild::class, EmployeeBankAccount::class] as $model) {
        $audit = Audit::query()->where('auditable_type', $model)->where('event', 'deleted')->first();
        expect($audit)->not->toBeNull()
            ->and($audit->user_id)->toBe($user->id)
            ->and($audit->old_values['employee_id'])->toBe($employee->id);
    }
});
