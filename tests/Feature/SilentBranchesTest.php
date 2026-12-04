<?php

use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Terminal;
use App\Models\User;
use App\Notifications\SilentBranchesNotification;
use App\Services\SilentBranchService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-16 10:30:00'));
    Cache::flush();
});

afterEach(fn () => Carbon::setTestNow());

/**
 * Crea una sucursal con `$total` empleados con turno 08:00–18:00, de los cuales `$marked` ya marcaron la entrada.
 */
function silentBranch(string $name, int $total, int $marked): Branch
{
    static $ci = 5100100;
    $company = Company::first() ?? Company::create(['name' => 'Empresa Silencio', 'ruc' => '5100000-1', 'employer_number' => 5100000]);
    $branch = Branch::create(['name' => $name, 'company_id' => $company->id]);
    $today = Carbon::today()->toDateString();

    for ($i = 0; $i < $total; $i++) {
        $employee = Employee::create([
            'first_name' => "Persona{$i}", 'last_name' => $name, 'ci' => (string) $ci++, 'email' => "p{$ci}@test.com",
            'branch_id' => $branch->id, 'status' => 'active',
        ]);

        Cache::put("live-monitor:shift:{$employee->id}:{$today}", ['check_in' => '08:00:00', 'check_out' => '18:00:00', 'break_minutes' => 30], 300);

        if ($i < $marked) {
            $day = AttendanceDay::create([
                'employee_id' => $employee->id, 'date' => $today, 'status' => 'present',
                'expected_check_in' => '08:00:00', 'expected_check_out' => '18:00:00', 'expected_hours' => 10.0,
                'is_calculated' => true, 'is_weekend' => false, 'is_holiday' => false, 'on_vacation' => false, 'justified_absence' => false,
            ]);
            AttendanceEvent::create([
                'attendance_day_id' => $day->id, 'employee_id' => $employee->id, 'employee_name' => $employee->full_name,
                'event_type' => 'check_in', 'recorded_at' => Carbon::parse("{$today} 08:00"), 'source' => 'terminal',
            ]);
        }
    }

    return $branch;
}

/** Usuario con un permiso de negocio. */
function silentUser(string $permission): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));

    return $user;
}

it('detecta la sucursal donde casi nadie marcó y calla las que van normal', function () {
    silentBranch('Daniela', 7, 0);
    silentBranch('Central', 6, 6);

    $found = (new SilentBranchService)->find();

    expect($found)->toHaveCount(1)
        ->and($found[0]['branch'])->toBe('Daniela')
        ->and($found[0]['started'])->toBe(7)
        ->and($found[0]['marked'])->toBe(0);
});

it('no avisa por pocas personas, por una proporción aceptable ni en feriado', function () {
    silentBranch('Chica', 2, 0);
    silentBranch('Media', 10, 5);

    expect((new SilentBranchService)->find())->toBe([]);

    silentBranch('Daniela', 5, 0);
    Holiday::create(['name' => 'Feriado de prueba', 'date' => Carbon::today()->toDateString()]);

    expect((new SilentBranchService)->find())->toBe([]);
});

it('no cuenta a quienes todavía no empieza su turno', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-16 07:00:00'));
    silentBranch('Daniela', 6, 0);

    expect((new SilentBranchService)->find())->toBe([]);
});

it('incluye el estado de los terminales de la sucursal en el resultado', function () {
    $branch = silentBranch('Daniela', 4, 0);
    Terminal::create(['name' => 'Terminal Daniela', 'branch_id' => $branch->id]);

    $found = (new SilentBranchService)->find();

    expect($found[0]['terminals'])->toHaveCount(1)
        ->and($found[0]['terminals'][0])->toContain('Terminal Daniela');
});

it('avisa a quien ve asistencias y a quien gestiona terminales, y no repite mientras siga sin leer', function () {
    silentBranch('Daniela', 5, 0);
    $viewer = silentUser('view_any_attendance_day');
    $support = silentUser('update_terminal');
    $other = silentUser('view_any_loan');

    $this->artisan('attendance:notify-silent-branches')->expectsOutputToContain('aviso enviado a 2')->assertSuccessful();

    expect($viewer->fresh()->unreadNotifications()->where('type', SilentBranchesNotification::class)->count())->toBe(1)
        ->and($support->fresh()->unreadNotifications()->where('type', SilentBranchesNotification::class)->count())->toBe(1)
        ->and($other->fresh()->unreadNotifications()->count())->toBe(0);

    $notification = $viewer->fresh()->unreadNotifications()->first();
    expect($notification->data['body'])->toContain('Daniela')->toContain('marcaron 0 de 5');

    $this->artisan('attendance:notify-silent-branches')->expectsOutputToContain('aviso enviado a 0')->assertSuccessful();
});

it('con --dry-run lista las sucursales sin enviar nada', function () {
    silentBranch('Daniela', 5, 0);
    $viewer = silentUser('view_any_attendance_day');

    $this->artisan('attendance:notify-silent-branches --dry-run')->expectsOutputToContain('Daniela: marcaron 0 de 5')->assertSuccessful();

    expect($viewer->fresh()->unreadNotifications()->count())->toBe(0);
});

it('no hace nada cuando todas las sucursales marcan con normalidad', function () {
    silentBranch('Central', 5, 5);

    $this->artisan('attendance:notify-silent-branches')->expectsOutputToContain('tienen marcaciones')->assertSuccessful();
});
