<?php

namespace App\Filament\Actions;

use App\Models\Deduction;
use App\Models\Perception;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Get;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Aviso y confirmación al cambiar el monto, el porcentaje o el tipo de cálculo de una deducción o percepción que
 * empleados tienen vigente: el cambio rige desde la próxima nómina de todos ellos y no toca recibos ya generados.
 */
class CatalogValueChangeFields
{
    /**
     * Placeholder de alcance y toggle de confirmación para el formulario de edición.
     *
     * @return array<int, mixed>
     */
    public static function make(): array
    {
        return [
            Placeholder::make('scope_notice')
                ->label('Alcance del cambio')
                ->content(fn (?Model $record): HtmlString => new HtmlString(e(self::notice($record))))
                ->visible(fn (?Model $record): bool => $record instanceof Deduction || $record instanceof Perception ? $record->currentAssignmentsCount() > 0 : false)
                ->columnSpanFull(),

            Toggle::make('confirm_value_change')
                ->label('Confirmo que el nuevo valor rige para todos los empleados que la tienen asignada')
                ->dehydrated(false)
                ->accepted()
                ->validationMessages(['accepted' => 'Confirmar que el cambio rige para los empleados asignados.'])
                ->visible(fn (Get $get, ?Model $record): bool => self::changesValue($get, $record))
                ->columnSpanFull(),
        ];
    }

    /** Texto del aviso con la cantidad de empleados alcanzados. */
    private static function notice(?Model $record): string
    {
        $count = $record instanceof Deduction || $record instanceof Perception ? $record->currentAssignmentsCount() : 0;

        return "La tienen asignada {$count} empleado(s) con vigencia actual o futura. Un cambio de monto, porcentaje o cálculo rige desde la próxima nómina de todos ellos; los recibos ya generados no cambian.";
    }

    /** Si el formulario cambió el cálculo, el monto o el porcentaje de un concepto con asignaciones vigentes. */
    private static function changesValue(Get $get, ?Model $record): bool
    {
        if (! ($record instanceof Deduction || $record instanceof Perception) || $record->currentAssignmentsCount() === 0) {
            return false;
        }

        $number = fn (mixed $value): float => round((float) $value, 2);

        return $get('calculation') !== $record->calculation
            || $number($get('amount')) !== $number($record->amount)
            || $number($get('percent')) !== $number($record->percent);
    }
}
