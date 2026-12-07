<?php

namespace App\Notifications;

use App\Filament\Pages\DeductionBalanceReport;
use App\Notifications\Concerns\HonorsPreferences;
use Filament\Notifications\Actions\Action as FilamentAction;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Aviso de deducciones con saldo: las que están por saldarse (una sola cuota) y las que se saldaron hace poco. */
class DeductionBalanceNotification extends Notification
{
    use HonorsPreferences;
    use Queueable;

    /** @param  list<array{employee: string, concept: string, balance: float, kind: string}>  $rows */
    public function __construct(public readonly array $rows) {}

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $lines = array_map(fn (array $row): string => $row['kind'] === 'settled'
            ? "{$row['employee']}: {$row['concept']} saldada"
            : "{$row['employee']}: {$row['concept']}, queda Gs. ".number_format($row['balance'], 0, ',', '.'), array_slice($this->rows, 0, 5));
        $more = count($this->rows) - count($lines);
        $count = count($this->rows);

        return [
            ...FilamentNotification::make()
                ->title($count === 1 ? '1 deducción con saldo para revisar' : "{$count} deducciones con saldo para revisar")
                ->body(implode(' · ', $lines).($more > 0 ? " · y {$more} más" : ''))
                ->icon('heroicon-o-banknotes')
                ->warning()
                ->actions([FilamentAction::make('view')->label('Ver saldos')->url(DeductionBalanceReport::getUrl())])
                ->getDatabaseMessage(),
            'deduction_balance_count' => $count,
        ];
    }

    /** Clave de este aviso en `NotificationCatalog`. */
    public function preferenceKey(): string
    {
        return 'deduction.balance';
    }
}
