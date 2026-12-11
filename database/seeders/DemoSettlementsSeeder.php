<?php

namespace Database\Seeders;

use App\Models\AguinaldoManualEarning;
use App\Models\Liquidacion;
use Illuminate\Database\Seeder;

/**
 * Casos de cierre para la demo: deja una liquidación calculada con más de una semana de espera (dispara el aviso
 * semanal y el conteo «días sin cerrar» del reporte) y carga devengado manual de aguinaldo para los meses sin
 * nómina de algunos empleados. Idempotente.
 */
class DemoSettlementsSeeder extends Seeder
{
    public function run(): void
    {
        $stale = Liquidacion::query()->where('status', 'calculated')->orderBy('id')->first();

        if ($stale && $stale->calculated_at && $stale->calculated_at->gt(now()->subDays(8))) {
            $stale->forceFill(['calculated_at' => now()->subDays(12)])->saveQuietly();
        }

        $year = (int) now()->year;
        $userId = DemoScenariosSeeder::userId();

        foreach (DemoScenariosSeeder::employees(28, 3) as $index => $employee) {
            $monthly = (int) $employee->activeContract?->salary ?: 3000000;

            foreach (range(1, 6) as $month) {
                AguinaldoManualEarning::updateOrCreate(
                    ['employee_id' => $employee->id, 'year' => $year, 'month' => $month],
                    ['amount' => $monthly + ($index * 50000), 'created_by_id' => $userId],
                );
            }
        }
    }
}
