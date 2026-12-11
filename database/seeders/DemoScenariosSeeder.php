<?php

namespace Database\Seeders;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Agrega a una demo existente los casos que muestran lo construido en los últimos meses (créditos con cuotas
 * vencidas, licencias y amonestaciones en distintos estados, liquidaciones sin cerrar, devengado de aguinaldo y
 * pendientes de preparación de nómina) SIN truncar nada: es idempotente, cada caso se identifica con una marca
 * propia y volver a correrlo no duplica.
 *
 * Uso: php artisan db:seed --class=DemoScenariosSeeder (también lo llama DemoSeeder al final).
 */
class DemoScenariosSeeder extends Seeder
{
    /** Marca que identifica los registros sembrados por los escenarios de la demo. */
    public const MARK = '[demo-escenario]';

    public function run(): void
    {
        $this->call([
            DemoCreditsSeeder::class,
            DemoLeavesAndWarningsSeeder::class,
            DemoSettlementsSeeder::class,
            DemoPayrollReadinessSeeder::class,
            DemoCalendarSeeder::class,
            DemoPaymentsSeeder::class,
            DemoBalancesSeeder::class,
        ]);
    }

    /**
     * Empleados activos con contrato vigente a partir de una posición, para no pisar a quienes ya usan los
     * seeders originales (que toman los primeros).
     *
     * @return Collection<int, Employee>
     */
    public static function employees(int $offset, int $count): Collection
    {
        return Employee::query()
            ->where('status', 'active')
            ->whereHas('activeContract')
            ->orderBy('id')
            ->skip($offset)
            ->take($count)
            ->get();
    }

    /** Usuario que figura como responsable de los casos sembrados. */
    public static function userId(): ?int
    {
        return DB::table('users')->orderBy('id')->value('id');
    }
}
