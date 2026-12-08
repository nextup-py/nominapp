<?php

namespace App\Console\Commands;

use App\Models\Perception;
use Illuminate\Console\Command;

/**
 * Corrige las percepciones del catálogo cuyo «Afecta IPS» no coincide con lo que fija su tipo (salario = sí, viáticos y
 * subsidio = no). Son restos de cargas anteriores a la regla automática: una percepción de salario sin aporte a IPS
 * deja la base IPS corta en cada nómina. Las de tipo «otro» son de configuración libre y no se tocan.
 */
class SyncPerceptionIpsFlag extends Command
{
    protected $signature = 'perceptions:sync-ips-flag {--dry-run : Muestra qué cambiaría sin guardar nada}';

    protected $description = 'Alinea «Afecta IPS» de las percepciones con la regla de su tipo';

    /** Revisa el catálogo, lista lo que difiere y, sin --dry-run, lo guarda por modelo (queda en el historial). */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $rows = [];

        foreach (Perception::query()->orderBy('name')->get() as $perception) {
            $expected = Perception::getAffectsIpsForType((string) $perception->type);

            if ($expected === null || (bool) $perception->affects_ips === $expected) {
                continue;
            }

            $rows[] = [$perception->code, $perception->name, $perception->type, $perception->affects_ips ? 'Sí' : 'No', $expected ? 'Sí' : 'No'];

            if (! $dryRun) {
                $perception->affects_ips = $expected;
                $perception->save();
            }
        }

        if ($rows === []) {
            $this->info('Todas las percepciones ya coinciden con la regla de su tipo.');

            return self::SUCCESS;
        }

        $this->table(['Código', 'Nombre', 'Tipo', 'Tenía', 'Corresponde'], $rows);
        $this->info(count($rows).($dryRun ? ' percepción(es) cambiarían (modo prueba, no se guardó nada).' : ' percepción(es) corregida(s). Los recibos ya generados no cambian.'));

        return self::SUCCESS;
    }
}
