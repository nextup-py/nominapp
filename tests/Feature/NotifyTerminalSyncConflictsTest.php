<?php

use App\Models\AttendanceMarkFailure;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Terminal;
use App\Models\TerminalEvent;
use App\Models\User;
use App\Notifications\TerminalSyncConflictsNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

/** Terminal activo de una sucursal nueva. */
function conflictTerminal(): Terminal
{
    static $n = 8300000;
    $n++;

    $company = Company::create(['name' => "Empresa SC {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "Sucursal SC {$n}", 'company_id' => $company->id]);

    return Terminal::create(['name' => "Terminal SC {$n}", 'branch_id' => $branch->id, 'status' => 'active']);
}

/** Registra `$count` conflictos de sincronización de un terminal en el momento dado. */
function addSyncConflicts(?Terminal $terminal, int $count, ?Carbon $at = null, string $type = 'sync_conflict'): void
{
    for ($i = 0; $i < $count; $i++) {
        AttendanceMarkFailure::create([
            'failure_type' => $type,
            'failure_message' => 'Conflicto de prueba',
            'mode' => 'terminal',
            'attempted_event_type' => 'break_end',
            'occurred_at' => $at ?? now(),
            'resolution_status' => 'pending',
            'metadata' => $terminal ? ['terminal_id' => $terminal->id] : [],
        ]);
    }
}

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-03 11:00:00', config('app.timezone')));
    Notification::fake();

    $permission = Permission::firstOrCreate(['name' => 'update_terminal', 'guard_name' => 'web']);
    $this->manager = User::factory()->create();
    $this->manager->givePermissionTo($permission);
});

afterEach(fn () => Carbon::setTestNow());

it('avisa de un terminal con 5 o más conflictos en el día y lo deja en la bitácora', function () {
    $terminal = conflictTerminal();
    addSyncConflicts($terminal, 5);

    Artisan::call('terminals:notify-sync-conflicts');

    Notification::assertSentTo($this->manager, TerminalSyncConflictsNotification::class, fn ($n) => $n->terminal->is($terminal) && $n->conflicts === 5);
    expect($terminal->events()->where('type', 'sync_conflicts')->count())->toBe(1);
});

it('no avisa con menos del mínimo, de otros días, de otro tipo ni de un terminal inactivo', function () {
    $few = conflictTerminal();
    addSyncConflicts($few, 4);

    $yesterday = conflictTerminal();
    addSyncConflicts($yesterday, 8, now()->subDay());

    $otherType = conflictTerminal();
    addSyncConflicts($otherType, 8, null, 'face_no_match');

    $inactive = conflictTerminal();
    $inactive->update(['status' => 'inactive']);
    addSyncConflicts($inactive, 8);

    addSyncConflicts(null, 8); // sin terminal en la metadata

    Artisan::call('terminals:notify-sync-conflicts');

    Notification::assertNothingSent();
});

it('avisa una sola vez por terminal y por día', function () {
    $terminal = conflictTerminal();
    addSyncConflicts($terminal, 6);

    Artisan::call('terminals:notify-sync-conflicts');
    addSyncConflicts($terminal, 4);
    Artisan::call('terminals:notify-sync-conflicts');

    Notification::assertSentToTimes($this->manager, TerminalSyncConflictsNotification::class, 1);
    expect(TerminalEvent::where('terminal_id', $terminal->id)->where('type', 'sync_conflicts')->count())->toBe(1);

    // Al día siguiente, con otra racha, vuelve a avisar.
    Carbon::setTestNow(Carbon::parse('2026-12-04 11:00:00', config('app.timezone')));
    addSyncConflicts($terminal, 5);
    Artisan::call('terminals:notify-sync-conflicts');

    Notification::assertSentToTimes($this->manager, TerminalSyncConflictsNotification::class, 2);
});

it('--dry-run lista sin avisar y --min cambia el umbral', function () {
    $terminal = conflictTerminal();
    addSyncConflicts($terminal, 3);

    Artisan::call('terminals:notify-sync-conflicts', ['--dry-run' => true, '--min' => 3]);

    expect(Artisan::output())->toContain($terminal->name)->toContain('3 conflictos');
    Notification::assertNothingSent();
    expect($terminal->events()->where('type', 'sync_conflicts')->exists())->toBeFalse();

    Artisan::call('terminals:notify-sync-conflicts', ['--min' => 3]);

    Notification::assertSentTo($this->manager, TerminalSyncConflictsNotification::class);
});

it('el aviso no llega a quien no gestiona terminales', function () {
    $terminal = conflictTerminal();
    addSyncConflicts($terminal, 5);
    $other = User::factory()->create();

    Artisan::call('terminals:notify-sync-conflicts');

    Notification::assertNotSentTo($other, TerminalSyncConflictsNotification::class);
});
