<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\DeductionBalanceNotification;
use App\Services\DeductionBalanceService;
use Illuminate\Console\Command;

/**
 * Avisa de las deducciones con saldo que están por saldarse (una cuota) o se saldaron hace poco. No repite mientras
 * ningún usuario lea el aviso anterior (se mira a todos: `via()` filtra por permiso y el primero puede no recibirlo).
 */
class NotifyDeductionBalances extends Command
{
    protected $signature = 'deductions:notify-balances';

    protected $description = 'Avisa de las deducciones con saldo por saldarse o recién saldadas';

    public function handle(): int
    {
        $rows = DeductionBalanceService::noticeRows();

        if ($rows === []) {
            $this->info('No hay deducciones con saldo para avisar.');

            return self::SUCCESS;
        }

        $alreadyPending = \Illuminate\Notifications\DatabaseNotification::query()
            ->where('type', DeductionBalanceNotification::class)
            ->whereNull('read_at')
            ->exists();

        if ($alreadyPending) {
            $this->info('Ya hay un aviso sin leer; no se repite.');

            return self::SUCCESS;
        }

        foreach (User::all() as $user) {
            $user->notify(new DeductionBalanceNotification($rows));
        }

        $this->info(count($rows).' deducción(es) con saldo avisadas.');

        return self::SUCCESS;
    }
}
