<?php

namespace App\Services;

use App\Settings\PayrollSettings;
use Illuminate\Support\Collection;

/**
 * Define cuándo el neto de un recibo es «bajo»: la única definición, usada por la simulación de nómina, el
 * listado de recibos (columna y filtro) y el Excel.
 *
 * Dos niveles: `negative` (neto menor a cero) y `low` (neto menor al porcentaje configurado del bruto, que es
 * salario base más percepciones). Solo informa: nunca cambia un monto.
 */
class LowNetService
{
    public const NEGATIVE = 'negative';

    public const LOW = 'low';

    /** Cantidad de deducciones que se muestran como causa probable. */
    public const TOP_DEDUCTIONS = 3;

    /** Porcentaje del bruto bajo el cual el neto es bajo (0 = solo el neto negativo). */
    public function percent(): int
    {
        return max(0, min(100, (int) app(PayrollSettings::class)->low_net_percent));
    }

    /** Nivel de alerta del neto, o null si está bien. */
    public function level(float $gross, float $net): ?string
    {
        if ($net < 0) {
            return self::NEGATIVE;
        }

        $percent = $this->percent();

        if ($percent > 0 && $gross > 0 && $net < $gross * $percent / 100) {
            return self::LOW;
        }

        return null;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [self::NEGATIVE => 'Neto negativo', self::LOW => 'Neto bajo'];
    }

    /** @return array<string, string> */
    public static function colors(): array
    {
        return [self::NEGATIVE => 'danger', self::LOW => 'warning'];
    }

    /**
     * Condición SQL equivalente a `level() !== null` sobre `payrolls` (mantener ambas en sincronía).
     *
     * @return array{0: string, 1: list<int>} SQL y sus bindings
     */
    public function sqlCondition(): array
    {
        $percent = $this->percent();

        if ($percent === 0) {
            return ['payrolls.net_salary < 0', []];
        }

        return [
            'payrolls.net_salary < 0 OR (payrolls.base_salary + payrolls.total_perceptions > 0 AND payrolls.net_salary < (payrolls.base_salary + payrolls.total_perceptions) * ? / 100)',
            [$percent],
        ];
    }

    /**
     * Las deducciones de mayor monto de un recibo, para saber cuál revisar primero.
     *
     * @param  iterable<int, array{type: string, description: string, amount: float|int|string}>  $items
     * @return list<array{description: string, amount: float}>
     */
    public function topDeductions(iterable $items): array
    {
        return Collection::make($items)
            ->where('type', 'deduction')
            ->sortByDesc(fn (array $item) => (float) $item['amount'])
            ->take(self::TOP_DEDUCTIONS)
            ->map(fn (array $item) => ['description' => (string) $item['description'], 'amount' => (float) $item['amount']])
            ->values()
            ->all();
    }
}
