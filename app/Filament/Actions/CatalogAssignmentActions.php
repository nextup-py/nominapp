<?php

namespace App\Filament\Actions;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Deduction;
use App\Models\Department;
use App\Models\Perception;
use App\Models\Position;
use App\Services\CatalogAssignmentService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkAction;
use Illuminate\Database\Eloquent\Collection;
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

            Select::make('department_ids')
                ->label('Departamento')
                ->multiple()
                ->options(fn (Get $get): array => Department::query()
                    ->when($get('company_id'), fn ($q, $company) => $q->where('company_id', $company))
                    ->orderBy('name')->pluck('name', 'id')->all())
                ->native(false)
                ->live()
                ->placeholder('Todos los departamentos')
                ->helperText('Según el contrato vigente.'),

            Select::make('position_ids')
                ->label('Cargo')
                ->multiple()
                ->options(fn (Get $get): array => Position::query()
                    ->when(filled($get('department_ids')), fn ($q) => $q->whereIn('department_id', $get('department_ids')))
                    ->orderBy('name')->pluck('name', 'id')->all())
                ->native(false)
                ->searchable()
                ->live()
                ->placeholder('Todos los cargos'),

            Select::make('contract_types')
                ->label('Tipo de contrato')
                ->multiple()
                ->options(Contract::getTypeOptions())
                ->native(false)
                ->live()
                ->placeholder('Todos los tipos'),
        ];
    }

    /**
     * Alcance elegido en el formulario, listo para {@see CatalogAssignmentService}.
     *
     * @return array<string, mixed>
     */
    private static function scope(Get $get): array
    {
        return self::scopeFromData([
            'company_id' => $get('company_id'), 'branch_id' => $get('branch_id'), 'department_ids' => $get('department_ids'),
            'position_ids' => $get('position_ids'), 'contract_types' => $get('contract_types'),
        ]);
    }

    /**
     * Normaliza los datos del formulario a un alcance: ids como enteros y listas vacías omitidas.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function scopeFromData(array $data): array
    {
        return array_filter([
            'company_id' => filled($data['company_id'] ?? null) ? (int) $data['company_id'] : null,
            'branch_id' => filled($data['branch_id'] ?? null) ? (int) $data['branch_id'] : null,
            'department_ids' => array_map('intval', (array) ($data['department_ids'] ?? [])),
            'position_ids' => array_map('intval', (array) ($data['position_ids'] ?? [])),
            'contract_types' => array_values((array) ($data['contract_types'] ?? [])),
        ], fn ($value) => $value !== null && $value !== []);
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
            ->modalDescription(fn (Deduction|Perception $record): string => "Asigna «{$record->name}» desde hoy a los empleados activos que todavía no la tienen. Se puede acotar por empresa, sucursal, departamento, cargo o tipo de contrato.")
            ->modalSubmitActionLabel('Sí, asignar')
            ->form([
                ...self::scopeFields(),
                Placeholder::make('preview')
                    ->label('Alcance')
                    ->content(function (Get $get, Deduction|Perception $record): HtmlString {
                        $p = app(CatalogAssignmentService::class)->assignPreview($record, self::scope($get));
                        $text = "Se asigna a {$p['eligible']} empleado(s); {$p['already']} ya la tienen vigente o programada.";

                        if ($p['with_payroll'] > 0) {
                            $text .= " {$p['with_payroll']} ya tienen el recibo del período generado: les rige desde la próxima nómina.";
                        }

                        return new HtmlString(e($text));
                    }),
            ])
            ->action(function (Deduction|Perception $record, array $data) use ($noun): void {
                $result = app(CatalogAssignmentService::class)->assign($record, self::scopeFromData($data), "Asignado masivamente desde el catálogo de {$noun}");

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
                        $p = app(CatalogAssignmentService::class)->removePreview($record, self::scope($get));
                        $text = "Se quita a {$p['current']} empleado(s).";

                        if ($p['scheduled'] > 0) {
                            $text .= " {$p['scheduled']} asignación(es) empiezan más adelante y no se tocan: se gestionan desde la ficha del empleado.";
                        }

                        return new HtmlString(e($text));
                    }),
            ])
            ->action(function (Deduction|Perception $record, array $data) use ($noun): void {
                $removed = app(CatalogAssignmentService::class)->remove($record, self::scopeFromData($data), "Removido masivamente desde el catálogo de {$noun}");

                Notification::make()
                    ->success()
                    ->title($removed > 0 ? "Removida de {$removed} empleado(s)" : 'Sin asignaciones vigentes')
                    ->send();
            });
    }

    /** Deducciones obligatorias activas, no de sistema, que no tienen asignada a algún empleado activo. */
    public static function applyMissing(): Action
    {
        return Action::make('applyMissing')
            ->label('Aplicar a los que faltan')
            ->icon('heroicon-o-user-plus')
            ->color('warning')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('update_employee'))
            ->visible(fn (Deduction $record): bool => $record->is_mandatory && $record->is_active && ! $record->isSystem()
                && app(CatalogAssignmentService::class)->missingEmployeesCount($record) > 0)
            ->requiresConfirmation()
            ->modalHeading('Aplicar la deducción obligatoria')
            ->modalDescription(fn (Deduction $record): string => 'Hay '.app(CatalogAssignmentService::class)->missingEmployeesCount($record)." empleado(s) activo(s) sin «{$record->name}». Se asigna desde hoy, sin fecha de fin; los recibos ya generados no cambian.")
            ->modalSubmitActionLabel('Sí, aplicar')
            ->action(function (Deduction $record): void {
                $result = app(CatalogAssignmentService::class)->applyMissing($record, 'Aplicada a los empleados que faltaban desde el catálogo de deducciones');

                Notification::make()->success()->title('Asignada a '.($result['assigned'] + $result['reactivated']).' empleado(s)')->send();
            });
    }

    /** Acción masiva de Empleados: asignar un concepto a los empleados seleccionados. */
    public static function bulkAssign(): BulkAction
    {
        return BulkAction::make('assign_catalog_concept')
            ->label('Asignar percepción o deducción')
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('update_employee'))
            ->modalHeading('Asignar un concepto a los empleados seleccionados')
            ->modalSubmitActionLabel('Asignar')
            ->fillForm(['start_date' => today()->toDateString()])
            ->form([
                Select::make('kind')
                    ->label('Tipo')
                    ->options(['perception' => 'Percepción', 'deduction' => 'Deducción'])
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('concept_id', null))
                    ->required(),

                Select::make('concept_id')
                    ->label('Concepto')
                    ->options(fn (Get $get): array => match ($get('kind')) {
                        'perception' => Perception::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
                        'deduction' => Deduction::query()->where('is_active', true)->whereNotIn('code', Deduction::SYSTEM_CODES)->orderBy('name')->pluck('name', 'id')->all(),
                        default => [],
                    })
                    ->native(false)
                    ->searchable()
                    ->required()
                    ->disabled(fn (Get $get): bool => blank($get('kind'))),

                DatePicker::make('start_date')->label('Desde')->native(false)->displayFormat('d/m/Y')->required(),

                DatePicker::make('end_date')->label('Hasta')->native(false)->displayFormat('d/m/Y')->afterOrEqual('start_date')
                    ->helperText('Vacío = sin fecha de fin.'),

                TextInput::make('custom_amount')->label('Monto propio')->numeric()->minValue(0)->prefix('₲')
                    ->helperText('Vacío = el monto o porcentaje del catálogo.'),
            ])
            ->action(function (Collection $records, array $data): void {
                $concept = $data['kind'] === 'perception' ? Perception::find($data['concept_id']) : Deduction::find($data['concept_id']);

                if ($concept === null || ! $concept->is_active) {
                    Notification::make()->danger()->title('El concepto no está disponible')->send();

                    return;
                }

                $result = app(CatalogAssignmentService::class)->assignToEmployees(
                    $concept,
                    $records->pluck('id')->all(),
                    'Asignado desde la selección de empleados',
                    $data['start_date'],
                    $data['end_date'] ?? null,
                    filled($data['custom_amount'] ?? null) ? $data['custom_amount'] : null,
                );

                $changed = $result['assigned'] + $result['reactivated'];

                Notification::make()
                    ->{$changed > 0 ? 'success' : 'warning'}()
                    ->title($changed > 0 ? "«{$concept->name}» asignada a {$changed} empleado(s)" : 'Sin cambios')
                    ->body("{$result['already']} ya la tenían vigente o programada; los empleados inactivos se omiten.")
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }
}
