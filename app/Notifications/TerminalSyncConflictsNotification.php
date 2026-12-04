<?php

namespace App\Notifications;

use App\Filament\Resources\AttendanceMarkFailureResource;
use App\Filament\Resources\TerminalResource;
use App\Models\Terminal;
use App\Notifications\Concerns\HonorsPreferences;
use Carbon\CarbonInterface;
use Filament\Notifications\Actions\Action as FilamentAction;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Aviso de que un terminal acumuló muchas marcaciones rechazadas por conflicto de sincronización en el día. Casi
 * siempre es un problema del equipo (cola desordenada, dos equipos en el mismo terminal), no de las personas.
 */
class TerminalSyncConflictsNotification extends Notification
{
    use HonorsPreferences;
    use Queueable;

    public function __construct(
        public readonly Terminal $terminal,
        public readonly int $conflicts,
        public readonly int $employees,
        public readonly CarbonInterface $date,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $name = "\"{$this->terminal->name}\"".($this->terminal->branch ? " ({$this->terminal->branch->name})" : '');

        return [
            ...FilamentNotification::make()
                ->title('Terminal con marcaciones en conflicto')
                ->body("El terminal {$name} acumuló {$this->conflicts} marcaciones rechazadas por conflicto el {$this->date->format('d/m/Y')}, de {$this->employees} ".($this->employees === 1 ? 'persona' : 'personas').'. Suele indicar un equipo con la cola de marcaciones desordenada o dos equipos usando el mismo terminal. Revisar el terminal antes de que se acumulen más.')
                ->icon('heroicon-o-exclamation-triangle')
                ->danger()
                ->actions([
                    FilamentAction::make('view')->label('Ver terminal')->url(TerminalResource::getUrl('view', ['record' => $this->terminal])),
                    FilamentAction::make('failures')->label('Ver fallos de marcación')->url(AttendanceMarkFailureResource::getUrl('index')),
                ])
                ->getDatabaseMessage(),
            'terminal_id' => $this->terminal->id,
            'conflicts' => $this->conflicts,
        ];
    }

    /** Clave de este aviso en `NotificationCatalog`. */
    public function preferenceKey(): string
    {
        return 'terminal.sync_conflicts';
    }
}
