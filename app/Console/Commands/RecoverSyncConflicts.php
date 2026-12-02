<?php

namespace App\Console\Commands;

use App\Services\SyncConflictRecovery;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Recupera marcaciones que quedaron como conflicto de secuencia solo por haber llegado desordenadas (cola offline grande).
 * Reconstruye cada día con sus marcaciones en orden de hora y carga las que faltan si la secuencia completa es válida.
 */
class RecoverSyncConflicts extends Command
{
    protected $signature = 'attendance:recover-sync-conflicts
                            {--terminal= : Solo conflictos de este terminal (id)}
                            {--since= : Solo fallos creados desde esta fecha (AAAA-MM-DD)}
                            {--user= : Id del usuario que figura como quien resuelve (opcional)}
                            {--dry-run : Muestra qué se recuperaría sin guardar nada}
                            {--force : No pedir confirmación}';

    protected $description = 'Recupera marcaciones en conflicto de secuencia que solo llegaron desordenadas (cola offline grande)';

    public function handle(SyncConflictRecovery $recovery): int
    {
        $terminalId = $this->option('terminal') !== null ? (int) $this->option('terminal') : null;
        $since = filled($this->option('since')) ? Carbon::parse($this->option('since'))->startOfDay() : null;
        $dryRun = (bool) $this->option('dry-run');

        $failures = $recovery->candidates($terminalId, $since);

        if ($failures->isEmpty()) {
            $this->info('No hay conflictos de secuencia pendientes para recuperar.');

            return self::SUCCESS;
        }

        $this->info("Conflictos pendientes analizados: {$failures->count()}");

        $preview = $recovery->run($failures, dryRun: true);
        $this->report($preview, 'Se recuperarían');

        if ($dryRun || $preview['recovered_events'] === 0) {
            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("¿Cargar {$preview['recovered_events']} marcaciones en {$preview['recovered_days']} jornadas?")) {
            $this->warn('Cancelado, no se guardó nada.');

            return self::SUCCESS;
        }

        $result = $recovery->run($failures, dryRun: false, resolvedById: $this->option('user') !== null ? (int) $this->option('user') : null);
        $this->info("Hecho: {$result['recovered_events']} marcaciones cargadas en {$result['recovered_days']} jornadas.");

        return self::SUCCESS;
    }

    /**
     * Muestra el resultado del análisis.
     *
     * @param  array{recovered_days: int, recovered_events: int, skipped: array<int, array<string, mixed>>}  $result
     */
    private function report(array $result, string $verb): void
    {
        $this->info("{$verb}: {$result['recovered_events']} marcaciones en {$result['recovered_days']} jornadas.");

        if ($result['skipped'] === []) {
            return;
        }

        $this->warn('Quedan para revisión manual:');
        $this->table(
            ['Empleado', 'Fecha', 'Fallos', 'Motivo', 'Secuencia (* = en conflicto)'],
            collect($result['skipped'])->map(fn ($row) => [$row['employee_id'], $row['date'], $row['count'], $row['reason'], $row['detail'] ?? ''])->all()
        );
    }
}
