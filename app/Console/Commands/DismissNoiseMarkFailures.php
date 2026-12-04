<?php

namespace App\Console\Commands;

use App\Services\MarkFailureNoiseCleaner;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Descarta los fallos de marcación que son ruido evidente (doble toque, entrada de más al irse, marcación ya cargada,
 * empleado inactivo). No toca ninguna marcación. Corre solo cada día sobre fallos de más de 24 horas; a mano admite
 * simulación y un rango.
 */
class DismissNoiseMarkFailures extends Command
{
    protected $signature = 'attendance:dismiss-noise-failures
                            {--since= : Solo fallos creados desde esta fecha (AAAA-MM-DD)}
                            {--older-than-hours='.MarkFailureNoiseCleaner::DEFAULT_GRACE_HOURS.' : Solo fallos con más de estas horas}
                            {--user= : Id del usuario que figura como quien los descarta (opcional)}
                            {--dry-run : Muestra qué se descartaría sin guardar nada}
                            {--force : No pedir confirmación}';

    protected $description = 'Descarta los fallos de marcación que ya no piden ninguna acción (doble toque, marcación ya registrada, empleado inactivo)';

    public function handle(MarkFailureNoiseCleaner $cleaner): int
    {
        $since = filled($this->option('since')) ? Carbon::parse($this->option('since'))->startOfDay() : null;
        $failures = $cleaner->candidates($since, max(0, (int) $this->option('older-than-hours')));

        if ($failures->isEmpty()) {
            $this->info('No hay fallos de marcación pendientes para analizar.');

            return self::SUCCESS;
        }

        $preview = $cleaner->run($failures, dryRun: true);

        $this->info("Fallos analizados: {$failures->count()}. Se descartarían: {$preview['dismissed']}. Quedan para revisión: {$preview['review']}.");

        foreach ($preview['by_reason'] as $reason => $count) {
            $this->line("  {$count} × ".MarkFailureNoiseCleaner::reasonLabels()[$reason]);
        }

        if ($this->option('dry-run') && $preview['rows'] !== []) {
            $this->table(['Fallo', 'Empleado', 'Hora', 'Marcación', 'Motivo'], array_map(fn (array $row) => array_values($row), array_slice($preview['rows'], 0, 100)));
        }

        if ($this->option('dry-run') || $preview['dismissed'] === 0) {
            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("¿Descartar {$preview['dismissed']} fallos?")) {
            $this->warn('Cancelado, no se guardó nada.');

            return self::SUCCESS;
        }

        $result = $cleaner->run($failures, dryRun: false, resolvedById: $this->option('user') !== null ? (int) $this->option('user') : null);
        $this->info("Hecho: {$result['dismissed']} fallos descartados.");
        Log::info("attendance:dismiss-noise-failures: {$result['dismissed']} fallos de marcación descartados.", $result['by_reason']);

        return self::SUCCESS;
    }
}
