<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Terminal;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * `config.watch_active` del latido: le dice al terminal si está dentro de su horario de vigilancia para que en
 * reposo oscurezca la pantalla y apague cámara y detección fuera de horario (terminal/rest-mode.js).
 */
function watchActiveTerminal(array $branchWatch = [], array $terminalWatch = []): Terminal
{
    static $n = 9900000;
    $n++;

    $company = Company::create(['name' => "EmpWA {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucWA {$n}", 'company_id' => $company->id] + $branchWatch);
    $terminal = Terminal::create(['name' => "Terminal WA {$n}", 'branch_id' => $branch->id] + $terminalWatch);
    $terminal->claimSanctumToken();

    return $terminal->fresh();
}

function heartbeatWatchActiveFlag(Terminal $terminal): mixed
{
    Sanctum::actingAs($terminal, [Terminal::SYNC_ABILITY]);

    return test()->postJson('/api/v1/terminal/heartbeat', [])->assertOk()->json('config.watch_active');
}

afterEach(fn () => Carbon::setTestNow());

it('sin horario de vigilancia el terminal siempre está activo', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-06 03:00', config('app.timezone')));

    expect(heartbeatWatchActiveFlag(watchActiveTerminal()))->toBeTrue();
});

it('hereda el horario de la sucursal: dentro activo, fuera de horario inactivo', function () {
    $terminal = watchActiveTerminal(['watch_days' => [1, 2, 3, 4, 5, 6], 'watch_from' => '06:30', 'watch_to' => '19:00']);

    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00', config('app.timezone')));
    expect(heartbeatWatchActiveFlag($terminal))->toBeTrue();

    Carbon::setTestNow(Carbon::parse('2026-12-04 22:00', config('app.timezone')));
    expect(heartbeatWatchActiveFlag($terminal))->toBeFalse();

    // Domingo: día que la sucursal no vigila.
    Carbon::setTestNow(Carbon::parse('2026-12-06 10:00', config('app.timezone')));
    expect(heartbeatWatchActiveFlag($terminal))->toBeFalse();
});

it('el horario propio del terminal gana sobre el de la sucursal', function () {
    $terminal = watchActiveTerminal(
        ['watch_days' => [1, 2, 3, 4, 5], 'watch_from' => '06:00', 'watch_to' => '18:00'],
        ['watch_days' => [1, 2, 3, 4, 5], 'watch_from' => '12:00', 'watch_to' => '14:00'],
    );

    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00', config('app.timezone')));
    expect(heartbeatWatchActiveFlag($terminal))->toBeFalse();
});
