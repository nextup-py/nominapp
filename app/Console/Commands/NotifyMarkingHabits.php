<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\MarkingHabitsNotification;
use App\Services\MarkingHabitService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Avisa por la campanita a quienes pueden ver asistencias de las personas con un mal hábito de marcación repetido
 * (`MarkingHabitService`). Un resumen por usuario; si ya tiene uno sin leer, no se repite.
 */
class NotifyMarkingHabits extends Command
{
    protected $signature = 'attendance:notify-marking-habits
        {--dry-run : Lista los hábitos detectados sin enviar el aviso}';

    protected $description = 'Avisa a RR.HH. de las personas con un hábito de marcación repetido (salida sin entrada, jornadas abiertas, atrasos largos, toques equivocados)';

    /**
     * Detecta los hábitos y envía el resumen (o lo lista con --dry-run).
     */
    public function handle(MarkingHabitService $service): int
    {
        $found = $service->find();

        if ($found->isEmpty()) {
            $this->info('Ninguna persona repite un mal hábito de marcación en las últimas '.MarkingHabitService::WEEKS.' semanas.');

            return self::SUCCESS;
        }

        $labels = MarkingHabitService::habitLabels();

        $people = $found->map(function (array $row) use ($labels) {
            $habits = [];

            foreach ($row['habits'] as $habit => $dates) {
                $formatted = array_map(fn (string $d) => Carbon::parse($d)->format('d/m'), $dates);
                $habits[] = $labels[$habit].' ('.implode(', ', $formatted).')';
            }

            return ['employee_id' => $row['employee']->id, 'name' => $row['employee']->full_name, 'habits' => $habits];
        })->all();

        if ($this->option('dry-run')) {
            foreach ($people as $person) {
                $this->line($person['name']);

                foreach ($person['habits'] as $habit) {
                    $this->line("   - {$habit}");
                }
            }

            $this->info(count($people).' persona(s) con hábitos repetidos. Simulación: no se envió nada.');

            return self::SUCCESS;
        }

        $notified = 0;

        foreach (User::all() as $user) {
            if (! $user->can('view_any_attendance_day')) {
                continue;
            }

            if ($user->unreadNotifications()->where('type', MarkingHabitsNotification::class)->exists()) {
                continue;
            }

            $user->notify(new MarkingHabitsNotification($people));
            $notified++;
        }

        $this->info(count($people).' persona(s) con hábitos repetidos; aviso enviado a '.$notified.' usuario(s).');

        return self::SUCCESS;
    }
}
