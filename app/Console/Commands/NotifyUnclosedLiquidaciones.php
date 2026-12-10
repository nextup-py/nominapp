<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\LiquidacionesUnclosedNotification;
use App\Services\LiquidacionUnclosedService;
use Illuminate\Console\Command;

/**
 * Avisa por la campanita a quienes pueden cerrar liquidaciones de las calculadas que llevan varios días sin cerrarse
 * (`LiquidacionUnclosedService`). Un resumen por usuario; si ya tiene uno sin leer, no se repite.
 */
class NotifyUnclosedLiquidaciones extends Command
{
    protected $signature = 'liquidaciones:notify-unclosed
        {--days= : Días sin cerrar para avisar (por defecto, el de Configuración de nómina)}
        {--dry-run : Lista las liquidaciones sin enviar el aviso}';

    protected $description = 'Avisa de las liquidaciones calculadas que llevan varios días sin cerrarse';

    /**
     * Busca las liquidaciones sin cerrar y envía el resumen (o lo lista con --dry-run).
     */
    public function handle(): int
    {
        $days = filled($this->option('days')) ? max(1, (int) $this->option('days')) : LiquidacionUnclosedService::thresholdDays();

        if ($days <= 0) {
            $this->info('El aviso está apagado (0 días en Configuración de nómina).');

            return self::SUCCESS;
        }

        $liquidaciones = LiquidacionUnclosedService::find($days);

        if ($liquidaciones->isEmpty()) {
            $this->info("No hay liquidaciones calculadas con más de {$days} días sin cerrar.");

            return self::SUCCESS;
        }

        $names = $liquidaciones->map(fn ($l) => ($l->employee?->full_name ?? 'Empleado eliminado').' ('.LiquidacionUnclosedService::daysWaiting($l).' días)')->all();

        if ($this->option('dry-run')) {
            foreach ($names as $name) {
                $this->line($name);
            }

            $this->info("{$liquidaciones->count()} liquidación(es) sin cerrar. Simulación: no se envió nada.");

            return self::SUCCESS;
        }

        $notified = 0;

        foreach (User::all() as $user) {
            if (! $user->can('close_liquidacion')) {
                continue;
            }

            if ($user->unreadNotifications()->where('type', LiquidacionesUnclosedNotification::class)->exists()) {
                continue;
            }

            $user->notify(new LiquidacionesUnclosedNotification($liquidaciones->count(), $days, $names));
            $notified++;
        }

        $this->info("{$liquidaciones->count()} liquidación(es) sin cerrar; aviso enviado a {$notified} usuario(s).");

        return self::SUCCESS;
    }
}
