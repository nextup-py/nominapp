<?php

namespace App\Console\Commands;

use App\Models\Terminal;
use App\Models\TerminalEvent;
use App\Models\User;
use App\Notifications\TerminalRecurrentOutagesNotification;
use App\Services\TerminalRecurrentOutageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Avisa de los terminales que se cortan varias veces por día durante varios días. Un aviso por terminal cada
 * `REMINDER_DAYS` días mientras el problema siga: la marca es el evento `recurrent_outages` de la bitácora.
 */
class NotifyTerminalRecurrentOutages extends Command
{
    /** Días que pasan antes de volver a avisar de un terminal que sigue igual. */
    public const REMINDER_DAYS = 7;

    protected $signature = 'terminals:notify-recurrent-outages
        {--dry-run : Solo lista los terminales, sin avisar}';

    protected $description = 'Avisa de los terminales que se cortan varias veces por día durante varios días seguidos';

    /** Evalúa los últimos días cerrados y avisa a quienes gestionan terminales. */
    public function handle(TerminalRecurrentOutageService $service): int
    {
        $rows = $service->find(now());

        if ($rows->isEmpty()) {
            $this->info('Ningún terminal tiene cortes repetidos.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $notified = 0;

        foreach ($rows as $row) {
            /** @var Terminal $terminal */
            $terminal = $row['terminal'];
            $alreadyAlerted = TerminalEvent::query()
                ->where('terminal_id', $terminal->id)
                ->where('type', 'recurrent_outages')
                ->where('created_at', '>=', now()->subDays(self::REMINDER_DAYS))
                ->exists();

            $this->line("{$terminal->name}: {$row['bad_days']} de {$row['window_days']} días con {$row['average_outages']} cortes en promedio (máx. {$row['max_outages']})".($alreadyAlerted ? ' (ya avisado)' : ''));

            if ($dryRun || $alreadyAlerted) {
                continue;
            }

            try {
                TerminalEvent::record($terminal, 'recurrent_outages', ['bad_days' => $row['bad_days'], 'window_days' => $row['window_days'], 'max_outages' => $row['max_outages']]);
                Terminal::managers()->each(fn (User $user) => $user->notify(new TerminalRecurrentOutagesNotification($terminal, $row['bad_days'], $row['window_days'], $row['max_outages'])));
                $notified++;
            } catch (\Throwable $e) {
                Log::warning("No se pudo avisar los cortes repetidos del terminal #{$terminal->id}: {$e->getMessage()}");
            }
        }

        $this->info("{$notified} terminal(es) avisado(s).");

        return self::SUCCESS;
    }
}
