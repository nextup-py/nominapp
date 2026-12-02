<?php

namespace App\Console\Commands;

use App\Models\Terminal;
use App\Models\TerminalEvent;
use App\Models\User;
use App\Notifications\TerminalSyncConflictsNotification;
use App\Services\TerminalSyncConflictService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Avisa de los terminales que acumulan conflictos de sincronización en el día (por defecto hoy). Un solo aviso por
 * terminal y por día: queda registrado en la bitácora del terminal (`sync_conflicts`) y esa marca evita repetirlo.
 */
class NotifyTerminalSyncConflicts extends Command
{
    protected $signature = 'terminals:notify-sync-conflicts
        {--date= : Fecha a evaluar (AAAA-MM-DD, por defecto hoy)}
        {--min= : Conflictos mínimos para avisar (por defecto '.TerminalSyncConflictService::MIN_PER_DAY.')}
        {--dry-run : Solo lista los terminales, sin avisar}';

    protected $description = 'Avisa de los terminales con muchas marcaciones rechazadas por conflicto de sincronización en el día';

    /** Evalúa el día y avisa a quienes gestionan terminales. */
    public function handle(TerminalSyncConflictService $service): int
    {
        $date = filled($this->option('date')) ? Carbon::parse($this->option('date')) : now();
        $min = filled($this->option('min')) ? max(1, (int) $this->option('min')) : TerminalSyncConflictService::MIN_PER_DAY;
        $dryRun = (bool) $this->option('dry-run');

        $rows = $service->exceeding($date, $min);

        if ($rows->isEmpty()) {
            $this->info("Ningún terminal tiene {$min} o más conflictos el {$date->format('d/m/Y')}.");

            return self::SUCCESS;
        }

        $notified = 0;

        foreach ($rows as $row) {
            /** @var Terminal $terminal */
            $terminal = $row['terminal'];
            $alreadyAlerted = TerminalEvent::query()
                ->where('terminal_id', $terminal->id)
                ->where('type', 'sync_conflicts')
                ->where('payload->date', $date->toDateString())
                ->exists();

            $this->line("{$terminal->name}: {$row['conflicts']} conflictos de {$row['employees']} persona(s)".($alreadyAlerted ? ' (ya avisado)' : ''));

            if ($dryRun || $alreadyAlerted) {
                continue;
            }

            try {
                TerminalEvent::record($terminal, 'sync_conflicts', ['date' => $date->toDateString(), 'conflicts' => $row['conflicts']]);
                Terminal::managers()->each(fn (User $user) => $user->notify(new TerminalSyncConflictsNotification($terminal, $row['conflicts'], $row['employees'], $date)));
                $notified++;
            } catch (\Throwable $e) {
                Log::warning("No se pudo avisar los conflictos de sincronización del terminal #{$terminal->id}: {$e->getMessage()}");
            }
        }

        $this->info("{$notified} terminal(es) avisado(s).");

        return self::SUCCESS;
    }
}
