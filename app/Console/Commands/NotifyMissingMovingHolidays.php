<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\MovingHolidaysMissingNotification;
use App\Services\MovingHolidayService;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Avisa a quienes pueden cargar feriados de los móviles que faltan (Jueves y Viernes Santo con hasta 60 días de
 * anticipación; desde noviembre, traslados del año siguiente). No repite mientras haya un aviso sin leer del año.
 */
class NotifyMissingMovingHolidays extends Command
{
    protected $signature = 'holidays:notify-moving {--dry-run : Muestra qué faltaría sin enviar nada}';

    protected $description = 'Avisa a RR.HH. cuando faltan feriados móviles por cargar';

    /** Evalúa el año en curso y el siguiente. */
    public function handle(MovingHolidayService $service): int
    {
        $sent = 0;

        foreach ([now()->year, now()->year + 1] as $year) {
            $items = $service->missing($year);

            if ($items === [] || $this->alreadyNotified($year)) {
                continue;
            }

            $users = User::all()->filter(fn (User $user): bool => $user->can('create_holiday'));
            $this->line("Faltan móviles de {$year} (".implode(', ', $items).'): se avisa a '.$users->count().' usuario(s).');

            if (! $this->option('dry-run')) {
                $users->each(fn (User $user) => $user->notify(new MovingHolidaysMissingNotification($year, $items)));
            }

            $sent++;
        }

        $this->info($sent === 0 ? 'Los feriados móviles están al día.' : "{$sent} año(s) con móviles pendientes.");

        return self::SUCCESS;
    }

    /** Si ya hay un aviso sin leer de ese año. */
    private function alreadyNotified(int $year): bool
    {
        return DatabaseNotification::query()
            ->where('type', MovingHolidaysMissingNotification::class)
            ->whereNull('read_at')
            ->get()
            ->contains(fn (DatabaseNotification $n): bool => ($n->data['year'] ?? null) === $year);
    }
}
