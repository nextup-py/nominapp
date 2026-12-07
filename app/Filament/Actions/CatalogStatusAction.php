<?php

namespace App\Filament\Actions;

use App\Models\Deduction;
use App\Models\Perception;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

/**
 * Acciones compartidas por los catálogos de deducciones y percepciones: activar/desactivar y duplicar. El llamador
 * pasa la clase de acción de tabla o de página. Desactivar se bloquea con asignaciones vigentes o futuras (y, en
 * deducciones, con las de sistema y la de IPS de nómina); las acciones personalizadas no consultan la policy, por eso
 * exigen el permiso `update`/`create`.
 */
class CatalogStatusAction
{
    /**
     * Construye la acción `toggle_status`.
     *
     * @param  class-string  $class  `Filament\Tables\Actions\Action` o `Filament\Actions\Action`.
     */
    public static function make(string $class): mixed
    {
        return $class::make('toggle_status')
            ->label(fn (Deduction|Perception $record): string => $record->is_active ? 'Desactivar' : 'Activar')
            ->icon(fn (Deduction|Perception $record): string => $record->is_active ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
            ->color(fn (Deduction|Perception $record): string => $record->is_active ? 'danger' : 'success')
            ->tooltip(fn (Deduction|Perception $record): string => $record->is_active
                ? 'Las inactivas no se ofrecen al asignar; conservan el historial. No se desactivan con asignaciones vigentes'
                : 'Vuelve a ofrecerla al asignar')
            ->authorize(fn (Deduction|Perception $record): bool => (bool) auth()->user()?->can('update', $record))
            ->requiresConfirmation()
            ->modalHeading(fn (Deduction|Perception $record): string => ($record->is_active ? '¿Desactivar ' : '¿Activar ').$record->entityLabel().'?')
            ->modalDescription(fn (Deduction|Perception $record): string => $record->is_active
                ? "«{$record->name}» ya no se ofrecerá al asignar a empleados. El historial se conserva."
                : "«{$record->name}» vuelve a ofrecerse al asignar a empleados.")
            ->modalSubmitActionLabel(fn (Deduction|Perception $record): string => $record->is_active ? 'Sí, desactivar' : 'Sí, activar')
            ->action(function (Deduction|Perception $record): void {
                if ($record->is_active && $record->deactivationBlockers() !== []) {
                    Notification::make()
                        ->danger()
                        ->title('No se puede desactivar '.$record->entityLabel())
                        ->body(ucfirst($record->deactivationBlockersSummary()).'.')
                        ->persistent()
                        ->send();

                    return;
                }

                $record->update(['is_active' => ! $record->is_active]);

                Notification::make()
                    ->success()
                    ->title(ucfirst($record->entityLabel()).($record->is_active ? ' activada' : ' desactivada'))
                    ->send();
            });
    }

    /**
     * Construye la acción `duplicate`: crea una copia con otro nombre y código, activa y no obligatoria, sin
     * asignaciones.
     *
     * @param  class-string  $class  `Filament\Tables\Actions\Action` o `Filament\Actions\Action`.
     */
    public static function duplicate(string $class): mixed
    {
        return $class::make('duplicate')
            ->label('Duplicar')
            ->icon('heroicon-o-document-duplicate')
            ->color('gray')
            ->authorize(fn (Deduction|Perception $record): bool => (bool) auth()->user()?->can('create', $record::class))
            ->modalHeading(fn (Deduction|Perception $record): string => 'Duplicar '.$record->entityLabel())
            ->modalDescription('Crea una copia con el mismo cálculo y configuración, sin asignaciones a empleados.')
            ->modalSubmitActionLabel('Duplicar')
            ->fillForm(fn (Deduction|Perception $record): array => ['name' => mb_substr('Copia de '.$record->name, 0, 60)])
            ->form(fn (Deduction|Perception $record): array => [
                TextInput::make('name')->label('Nombre')->required()->maxLength(60),
                TextInput::make('code')->label('Código')->required()->maxLength(10)
                    ->unique($record->getTable(), 'code')
                    ->validationMessages(['unique' => 'Ya existe un registro con este código.']),
            ])
            ->action(function (Deduction|Perception $record, array $data): void {
                $copy = $record->replicate(['created_at', 'updated_at']);
                $copy->fill(['name' => $data['name'], 'code' => $data['code'], 'is_active' => true]);

                if ($copy instanceof Deduction) {
                    $copy->is_mandatory = false;
                }

                $copy->save();

                Notification::make()->success()->title('Copia creada')->body("«{$copy->name}» ({$copy->code})")->send();
            });
    }
}
