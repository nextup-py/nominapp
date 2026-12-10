<?php

namespace App\Services;

use App\Models\Liquidacion;
use App\Settings\PayrollSettings;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Liquidaciones calculadas que llevan varios días sin cerrarse. Es la única definición de «sin cerrar»: la usan el
 * aviso semanal (`liquidaciones:notify-unclosed`) y el reporte de liquidaciones. Mientras la liquidación sigue abierta
 * el empleado conserva su contrato vigente y figura como activo.
 */
class LiquidacionUnclosedService
{
    /**
     * Días de espera configurados (0 = el aviso está apagado).
     */
    public static function thresholdDays(): int
    {
        return max(0, (int) app(PayrollSettings::class)->liquidacion_unclosed_alert_days);
    }

    /**
     * Liquidaciones calculadas cuya fecha de cálculo tiene al menos `$days` días, de la más antigua a la más nueva.
     *
     * @return Collection<int, Liquidacion>
     */
    public static function find(?int $days = null, ?Carbon $today = null): Collection
    {
        $days ??= static::thresholdDays();

        if ($days <= 0) {
            return collect();
        }

        $limit = ($today ?? Carbon::today())->copy()->subDays($days)->endOfDay();

        return Liquidacion::query()
            ->with('employee.branch')
            ->where('status', 'calculated')
            ->whereNotNull('calculated_at')
            ->where('calculated_at', '<=', $limit)
            ->orderBy('calculated_at')
            ->get();
    }

    /**
     * Días completos que lleva calculada una liquidación sin cerrarse.
     */
    public static function daysWaiting(Liquidacion $liquidacion, ?Carbon $today = null): int
    {
        if ($liquidacion->calculated_at === null) {
            return 0;
        }

        return (int) $liquidacion->calculated_at->copy()->startOfDay()->diffInDays($today ?? Carbon::today());
    }
}
