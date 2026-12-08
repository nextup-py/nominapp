<?php

namespace App\Services;

use App\Models\PayrollPeriod;

/**
 * Dónde va el generador de salarios guiado, deducido del estado de la planilla (sin guardar nada aparte).
 *
 * Los pasos son: período, verificar, simular, generar y revisar/cerrar. La verificación y la simulación no
 * dejan huella, así que se consideran hechas cuando la planilla ya tiene recibos.
 */
class PayrollGeneratorProgress
{
    /** @var array<string, string> Pasos en orden: clave => nombre. */
    public const STEPS = [
        'period' => 'Período',
        'verify' => 'Verificar',
        'simulate' => 'Simular',
        'generate' => 'Generar',
        'review' => 'Revisar y cerrar',
    ];

    /** Etapa en la que está la planilla: `period` (sin planilla), `verify`, `generate`, `review` o `done` (cerrada). */
    public static function stage(?PayrollPeriod $period): string
    {
        if (! $period) {
            return 'period';
        }

        return match ($period->status) {
            'closed' => 'done',
            'processing' => 'review',
            default => $period->payrolls()->exists() ? 'generate' : 'verify',
        };
    }

    /**
     * Estado de cada paso: `done` los anteriores a la etapa, `pending` el resto y `current` el paso que se está viendo.
     *
     * @param  string|null  $active  Paso que muestra la pantalla; por defecto el de la etapa.
     * @return list<array{key: string, label: string, state: string}>
     */
    public static function steps(?PayrollPeriod $period, ?string $active = null): array
    {
        $keys = array_keys(self::STEPS);
        $stage = self::stage($period);
        $stageIndex = $stage === 'done' ? count($keys) : (int) array_search($stage, $keys, true);
        $active ??= $stage === 'done' ? 'review' : $stage;

        return array_map(function (string $key, int $index) use ($stageIndex, $active): array {
            $state = $index < $stageIndex ? 'done' : 'pending';

            if ($key === $active) {
                $state = 'current';
            }

            return ['key' => $key, 'label' => self::STEPS[$key], 'state' => $state];
        }, $keys, array_keys($keys));
    }
}
