<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\SilentBranchesNotification;
use App\Services\SilentBranchService;
use App\Support\NotificationCatalog;
use Illuminate\Console\Command;

/**
 * Avisa por la campanita a quienes ven asistencias o gestionan terminales de las sucursales donde casi nadie marcó
 * aunque su turno ya empezó (`SilentBranchService`). Un aviso por usuario; si ya tiene uno sin leer, no se repite.
 */
class NotifySilentBranches extends Command
{
    protected $signature = 'attendance:notify-silent-branches
        {--dry-run : Lista las sucursales sin enviar el aviso}';

    protected $description = 'Avisa de las sucursales donde casi nadie marcó aunque su turno ya empezó';

    /**
     * Detecta las sucursales en silencio y envía el aviso (o las lista con --dry-run).
     */
    public function handle(SilentBranchService $service): int
    {
        $branches = $service->find();

        if ($branches === []) {
            $this->info('Todas las sucursales con turno iniciado tienen marcaciones.');

            return self::SUCCESS;
        }

        foreach ($branches as $branch) {
            $this->line("{$branch['branch']}: marcaron {$branch['marked']} de {$branch['started']}");
        }

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $permission = NotificationCatalog::get('attendance.silent_branches')['permission'] ?? null;
        $notified = 0;

        foreach (User::all() as $user) {
            if (! NotificationCatalog::userCan($user, $permission)) {
                continue;
            }

            if ($user->unreadNotifications()->where('type', SilentBranchesNotification::class)->exists()) {
                continue;
            }

            $user->notify(new SilentBranchesNotification($branches));
            $notified++;
        }

        $this->info(count($branches)." sucursal(es) en silencio; aviso enviado a {$notified} usuario(s).");

        return self::SUCCESS;
    }
}
