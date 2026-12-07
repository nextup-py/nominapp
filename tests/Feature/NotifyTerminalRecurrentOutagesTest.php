<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Terminal;
use App\Models\TerminalDailyStat;
use App\Models\TerminalEvent;
use App\Models\User;
use App\Notifications\TerminalRecurrentOutagesNotification;
use App\Services\TerminalRecurrentOutageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

/** Terminal activo de una sucursal nueva, con responsable. */
function outageTerminal(string $status = 'active'): Terminal
{
    static $n = 8600000;
    $n++;

    $company = Company::create(['name' => "Empresa RO {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "Sucursal RO {$n}", 'company_id' => $company->id]);

    return Terminal::create(['name' => "Terminal RO {$n}", 'branch_id' => $branch->id, 'status' => $status, 'responsible_name' => 'Encargada', 'responsible_phone' => '0981123456']);
}

/** Resumen diario del terminal con `$outages` cortes, `$daysAgo` días antes de hoy (hoy = 6/12/2026). */
function outageDay(Terminal $terminal, int $daysAgo, int $outages): void
{
    TerminalDailyStat::create([
        'terminal_id' => $terminal->id,
        'date' => now()->subDays($daysAgo)->toDateString(),
        'expected_minutes' => 600,
        'online_minutes' => 570,
        'outages_count' => $outages,
        'outage_minutes' => 30,
        'longest_outage_minutes' => 15,
    ]);
}

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-06 09:00:00', config('app.timezone')));
    Notification::fake();

    $this->manager = User::factory()->create();
    $this->manager->givePermissionTo(Permission::firstOrCreate(['name' => 'update_terminal', 'guard_name' => 'web']));
});

afterEach(fn () => Carbon::setTestNow());

it('detecta el terminal con 3 o más cortes por día en 3 de los últimos 5 días', function () {
    $terminal = outageTerminal();
    outageDay($terminal, 1, 4);
    outageDay($terminal, 2, 3);
    outageDay($terminal, 3, 5);
    outageDay($terminal, 4, 1);

    $rows = app(TerminalRecurrentOutageService::class)->find(now());

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['terminal']->is($terminal))->toBeTrue()
        ->and($rows[0]['bad_days'])->toBe(3)
        ->and($rows[0]['max_outages'])->toBe(5)
        ->and($rows[0]['average_outages'])->toBe(4.0);
});

it('no detecta un terminal con pocos días malos, pocos cortes, días fuera de la ventana o inactivo', function () {
    $twoBadDays = outageTerminal();
    outageDay($twoBadDays, 1, 5);
    outageDay($twoBadDays, 2, 5);

    $fewOutages = outageTerminal();
    foreach ([1, 2, 3, 4, 5] as $ago) {
        outageDay($fewOutages, $ago, 2);
    }

    $outsideWindow = outageTerminal();
    foreach ([6, 7, 8] as $ago) {
        outageDay($outsideWindow, $ago, 6);
    }

    $inactive = outageTerminal('inactive');
    foreach ([1, 2, 3] as $ago) {
        outageDay($inactive, $ago, 6);
    }

    expect(app(TerminalRecurrentOutageService::class)->find(now()))->toBeEmpty();
});

it('el día de hoy no cuenta: solo los días cerrados', function () {
    $terminal = outageTerminal();
    outageDay($terminal, 0, 9);
    outageDay($terminal, 1, 4);
    outageDay($terminal, 2, 4);

    expect(app(TerminalRecurrentOutageService::class)->find(now()))->toBeEmpty();
});

it('avisa a quienes gestionan terminales, con el responsable, y lo deja en la bitácora', function () {
    $terminal = outageTerminal();
    foreach ([1, 2, 3] as $ago) {
        outageDay($terminal, $ago, 4);
    }

    Artisan::call('terminals:notify-recurrent-outages');

    Notification::assertSentTo($this->manager, TerminalRecurrentOutagesNotification::class, fn ($n) => $n->terminal->is($terminal) && $n->badDays === 3 && $n->windowDays === 5 && $n->maxOutages === 4);
    expect($terminal->events()->where('type', 'recurrent_outages')->count())->toBe(1);

    $body = (new TerminalRecurrentOutagesNotification($terminal, 3, 5, 4))->toDatabase($this->manager)['body'];

    expect($body)->toContain($terminal->name)->toContain('3 de los últimos 5 días')->toContain('Encargada (0981123456)');
});

it('no repite el aviso antes de 7 días y vuelve a avisar después', function () {
    $terminal = outageTerminal();
    foreach ([1, 2, 3] as $ago) {
        outageDay($terminal, $ago, 4);
    }

    Artisan::call('terminals:notify-recurrent-outages');
    Artisan::call('terminals:notify-recurrent-outages');

    Notification::assertSentToTimes($this->manager, TerminalRecurrentOutagesNotification::class, 1);

    Carbon::setTestNow(now()->addDays(8));
    foreach ([1, 2, 3] as $ago) {
        outageDay($terminal, $ago, 4);
    }
    Artisan::call('terminals:notify-recurrent-outages');

    Notification::assertSentToTimes($this->manager, TerminalRecurrentOutagesNotification::class, 2);
});

it('con --dry-run lista los terminales sin avisar ni registrar nada', function () {
    $terminal = outageTerminal();
    foreach ([1, 2, 3] as $ago) {
        outageDay($terminal, $ago, 4);
    }

    Artisan::call('terminals:notify-recurrent-outages', ['--dry-run' => true]);

    Notification::assertNothingSent();
    expect(TerminalEvent::where('terminal_id', $terminal->id)->where('type', 'recurrent_outages')->exists())->toBeFalse()
        ->and(Artisan::output())->toContain($terminal->name);
});

it('la notificación sin recomendaciones sugiere revisar la energía del equipo', function () {
    $terminal = outageTerminal();

    $body = (new TerminalRecurrentOutagesNotification($terminal, 4, 5, 6))->toDatabase($this->manager)['body'];

    expect($body)->toContain('configuración de energía');
});
