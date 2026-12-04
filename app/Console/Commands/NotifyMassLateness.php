<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\MassLatenessNotification;
use App\Services\MassLatenessService;
use Illuminate\Console\Command;

/**
 * Avisa a quienes ven asistencias de las sucursales con llegadas tarde masivas hoy y sin día especial cargado
 * (`MassLatenessService`). Un aviso por usuario y día.
 */
class NotifyMassLateness extends Command
{
    protected $signature = 'attendance:notify-mass-lateness {--dry-run : Lista las sucursales sin enviar el aviso}';

    protected $description = 'Avisa a RR.HH. de sucursales con muchas llegadas tarde hoy y sin día especial cargado';

    /**
     * Detecta las sucursales y envía el aviso (o lo lista con --dry-run).
     */
    public function handle(MassLatenessService $service): int
    {
        $rows = $service->find();

        if ($rows->isEmpty()) {
            $this->info('Ninguna sucursal con llegadas tarde masivas hoy.');

            return self::SUCCESS;
        }

        $lines = $rows->map(fn (array $r) => "{$r['branch']->name}: {$r['late']} de {$r['marked']} llegaron tarde")->all();

        if ($this->option('dry-run')) {
            foreach ($lines as $line) {
                $this->line($line);
            }

            $this->info('Simulación: no se envió nada.');

            return self::SUCCESS;
        }

        $date = today()->toDateString();
        $notified = 0;

        foreach (User::all() as $user) {
            if (! $user->can('view_any_attendance_day')) {
                continue;
            }

            $already = $user->notifications()->where('type', MassLatenessNotification::class)->get()
                ->contains(fn ($n) => ($n->data['date'] ?? null) === $date);

            if ($already) {
                continue;
            }

            $user->notify(new MassLatenessNotification($date, $lines));
            $notified++;
        }

        $this->info(count($lines).' sucursal(es) con llegadas tarde masivas; aviso enviado a '.$notified.' usuario(s).');

        return self::SUCCESS;
    }
}
