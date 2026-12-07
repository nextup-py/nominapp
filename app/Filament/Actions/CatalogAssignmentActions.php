<?php

namespace App\Filament\Actions;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Deduction;
use App\Models\Perception;
use App\Services\CatalogAssignmentService;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Illuminate\Support\HtmlString;

/**
 * Acciones «Asignar a Todos» y «Remover de Todos» compartidas por los catálogos de deducciones y percepciones.
 * Muestran una vista previa de a cuántos empleados alcanzan antes de confirmar y delegan en
 * {@see CatalogAssignmentService}, que trabaja por modelo para dejar historial.
 */
class CatalogAssignmentActions
{
    /** Filtros de empresa y sucursal (la sucursal depende de la empresa elegida). */
    private static function scopeFields(): array
    {
        return [
            Select::make('company_id')
                ->label('Empresa')
                ->options(fn (): array => Company::active()->orderBy('name')->pluck('name', 'id')->all())
                ->native(false)
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('branch_id', null))
                ->placeholder('Todas las empresas')
                ->visible(fn (): bool => Company::active()->count() > 1),

            Select::make('branch_id')
                ->label('Sucursal')
                ->options(fn (Get $get): array => Branch::query()->active()
                    ->when($get('company_id'), fn ($q, $company) => $q->where('company_id', $company))
                    ->orderBy('name')->pluck('name', 'id')->all())
                ->native(false)
                ->live()
                ->placeholder('Todas las sucursales'),
        ];
    }

    /** Alcance elegido en el formulario: [empresa, sucursal] como enteros o null. */
    private static function scope(Get $get): array
    {
        return [filled($get('company_id')) ? (int) $get('company_id') : null, filled($get('branch_id')) ? (int) $get('branch_id') : null];
    }

    /** Acción «Asignar a Todos» para la fila del catálogo. */
    public static function assign(string $noun): Action
    {
        return Action::make('assignToAllEmployees')
            ->label('Asignar a Todos')
            ->icon('heroicon-o-users')
            ->color('success')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('update_employee'))
            ->visible(fn (Deduction|Perception $record): bool => $record->is_active)
            ->modalHeading("Asignar {$noun} a empleados")
            ->modalDescription(fn (Deduction|Perception $record): string => "Asigna «{$record->name}» desde hoy a los empleados activos que todavía no la tienen. Se puede acotar por empresa o sucursal.")
            ->modalSubmitActionLabel('Sí, asignar')
            ->form([
                ...self::scopeFields(),
                Placeholder::make('preview')
                    ->label('Alcance')
                    ->content(function (Get $get, Deduction|Perception $record): HtmlString {
                        [$company, $branch] = self::scope($get);
                        $p = app(CatalogAssignmentService::class)->assignPreview($record, $company, $branch);
                        $text = "Se asigna a {$p['eligible']} empleado(s); {$p['already']} ya la tienen vigente o programada.";

                        if ($p['with_payroll'] > 0) {
                            $text .= " {$p['with_payroll']} ya tienen el recibo del período generado: les rige desde la próxima nómina.";
                        }

                        return new HtmlString(e($text));
                    }),
            ])
            ->action(function (Deduction|Perception $record, array $data) use ($noun): void {
                $result = app(CatalogAssignmentService::class)->assign(
                    $record,
                    filled($data['company_id'] ?? null) ? (int) $data['company_id'] : null,
                    filled($data['branch_id'] ?? null) ? (int) $data['branch_id'] : null,
                    "Asignado masivamente desde el catálogo de {$noun}",
                );

                $changed = $result['assigned'] + $result['reactivated'];

                Notification::make()
                    ->success()
                    ->title($changed > 0 ? "Asignada a {$changed} empleado(s)" : 'Sin cambios')
                    ->body("{$result['already']} empleado(s) ya la tenían.")
                    ->send();
            });
    }

    /** Acción «Remover de Todos» para la fila del catálogo. */
    public static function remove(string $noun): Action
    {
        return Action::make('removeFromAllEmployees')
            ->label('Remover de Todos')
            ->icon('heroicon-o-user-group')
            ->color('warning')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('update_employee'))
            ->modalHeading("Remover {$noun} de empleados")
            ->modalDescription(fn (Deduction|Perception $record): string => "Cierra con fecha de fin hoy las asignaciones vigentes de «{$record->name}». Los recibos ya generados no cambian y el historial se conserva.")
            ->modalSubmitActionLabel('Sí, remover')
            ->form([
                ...self::scopeFields(),
                Placeholder::make('preview')
                    ->label('Alcance')
                    ->content(function (Get $get, Deduction|Perception $record): HtmlString {
                        [$company, $branch] = self::scope($get);
                        $p = app(CatalogAssignmentService::class)->removePreview($record, $company, $branch);
                        $text = "Se quita a {$p['current']} empleado(s).";

                        if ($p['scheduled'] > 0) {
                            $text .= " {$p['scheduled']} asignación(es) empiezan más adelante y no se tocan: se gestionan desde la ficha del empleado.";
                        }

                        return new HtmlString(e($text));
                    }),
            ])
            ->action(function (Deduction|Perception $record, array $data) use ($noun): void {
                $removed = app(CatalogAssignmentService::class)->remove(
                    $record,
                    filled($data['company_id'] ?? null) ? (int) $data['company_id'] : null,
                    filled($data['branch_id'] ?? null) ? (int) $data['branch_id'] : null,
                    "Removido masivamente desde el catálogo de {$noun}",
                );

                Notification::make()
                    ->success()
                    ->title($removed > 0 ? "Removida de {$removed} empleado(s)" : 'Sin asignaciones vigentes')
                    ->send();
            });
    }
}
