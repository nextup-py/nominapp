<?php

use App\Models\Advance;
use App\Models\AguinaldoManualEarning;
use App\Models\Employee;
use App\Models\EmployeeLeave;
use App\Models\Loan;
use App\Models\MerchandiseProduct;
use App\Models\MerchandiseWithdrawal;
use App\Models\User;
use App\Models\Warning;
use App\Services\LoanBalanceService;
use App\Services\PayrollReadinessService;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CompanySeeder;
use Database\Seeders\DeductionSeeder;
use Database\Seeders\DemoScenariosSeeder;
use Database\Seeders\DemoStaffSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\ScheduleAssignmentSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    User::factory()->create();
    $this->seed([CompanySeeder::class, ScheduleSeeder::class, DepartmentSeeder::class, BranchSeeder::class, DeductionSeeder::class, EmployeeSeeder::class, DemoStaffSeeder::class, ScheduleAssignmentSeeder::class]);
});

it('siembra créditos con cuotas vencidas, adelantos sin descontar y retiros desde el catálogo', function () {
    $this->seed(DemoScenariosSeeder::class);

    $loan = Loan::query()->where('notes', DemoScenariosSeeder::MARK)->where('status', 'disbursed')->first();
    expect($loan)->not->toBeNull()
        ->and($loan->installments()->where('status', 'pending')->where('due_date', '<', today())->count())->toBe(2)
        ->and(Loan::query()->where('status', 'rejected')->whereNotNull('reject_reason')->exists())->toBeTrue()
        ->and(Advance::query()->where('status', 'disbursed')->whereNull('payroll_id')->where('notes', DemoScenariosSeeder::MARK)->count())->toBe(2)
        ->and(Advance::query()->where('status', 'rejected')->whereNotNull('reject_reason')->exists())->toBeTrue()
        ->and(MerchandiseProduct::query()->count())->toBeGreaterThanOrEqual(4)
        ->and(MerchandiseWithdrawal::query()->where('notes', DemoScenariosSeeder::MARK)->count())->toBe(2)
        ->and(count(LoanBalanceService::rows()))->toBeGreaterThanOrEqual(1);
});

it('siembra licencias en cuatro estados y amonestaciones con reincidente y anulada', function () {
    $this->seed(DemoScenariosSeeder::class);

    expect(EmployeeLeave::query()->where('reason', 'like', '%'.DemoScenariosSeeder::MARK)->pluck('status')->sort()->values()->all())
        ->toBe(['approved', 'cancelled', 'pending', 'rejected'])
        ->and(Warning::query()->where('notes', DemoScenariosSeeder::MARK)->whereNotNull('cancelled_at')->count())->toBe(1)
        ->and(Warning::query()->where('notes', DemoScenariosSeeder::MARK)->whereNull('cancelled_at')->count())->toBeGreaterThanOrEqual(4)
        ->and(Warning::query()->where('notes', DemoScenariosSeeder::MARK)->whereNull('cancelled_at')->select('employee_id')->get()->countBy('employee_id')->max())->toBe(2);
});

it('carga el devengado del aguinaldo para algunos empleados', function () {
    $this->seed(DemoScenariosSeeder::class);

    expect(AguinaldoManualEarning::query()->count())->toBe(18)
        ->and(AguinaldoManualEarning::query()->distinct()->count('employee_id'))->toBe(3);
});

it('deja un caso por sección en Preparación de nómina', function () {
    $this->seed(DemoScenariosSeeder::class);

    $keys = collect(app(PayrollReadinessService::class)->sections())->pluck('key');

    expect(Employee::query()->whereIn('ci', ['9500001', '9500002', '9500003', '9500004', '9500005'])->count())->toBe(5)
        ->and($keys->all())->toContain('no_contract', 'no_salary', 'below_minimum', 'no_ips', 'no_bank_account');
});

it('es idempotente: correrlo dos veces no duplica nada', function () {
    $this->seed(DemoScenariosSeeder::class);
    $counts = fn () => [
        Loan::count(), Advance::count(), MerchandiseWithdrawal::count(), EmployeeLeave::count(), Warning::count(),
        AguinaldoManualEarning::count(), Employee::count(), MerchandiseProduct::count(),
    ];
    $before = $counts();

    $this->seed(DemoScenariosSeeder::class);

    expect($counts())->toBe($before);
});
