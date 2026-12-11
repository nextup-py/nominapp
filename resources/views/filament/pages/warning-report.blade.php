{{-- Reporte de amonestaciones: resumen por tipo y motivo, y detalle por empleado con marca de reincidente. --}}
<x-filament-panels::page>
    @php($employees = $this->employees())
    @php($byType = $this->byType())
    @php($byReason = $this->byReason())
    @php($totals = $this->totals())

    <div class="flex flex-wrap items-end gap-3">
        <x-filament::input.wrapper class="w-44">
            <x-filament::input type="date" wire:model.live="from" aria-label="Emisión desde" />
        </x-filament::input.wrapper>

        <x-filament::input.wrapper class="w-44">
            <x-filament::input type="date" wire:model.live="to" aria-label="Emisión hasta" />
        </x-filament::input.wrapper>

        <x-filament::input.wrapper class="w-44">
            <x-filament::input.select wire:model.live="type">
                <option value="">Todos los tipos</option>
                @foreach ($this->typeOptions() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>

        <x-filament::input.wrapper class="w-56">
            <x-filament::input.select wire:model.live="reason">
                <option value="">Todos los motivos</option>
                @foreach ($this->reasonOptions() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>

        @if ($this->showCompanyFilter())
            <x-filament::input.wrapper class="w-56">
                <x-filament::input.select wire:model.live="companyId">
                    <option value="">Todas las empresas</option>
                    @foreach ($this->companyOptions() as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        @endif

        <x-filament::input.wrapper class="w-56">
            <x-filament::input.select wire:model.live="branchId">
                <option value="">Todas las sucursales</option>
                @foreach ($this->branchOptions() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>

        <x-filament::input.wrapper class="w-64">
            <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Buscar por nombre o CI" />
        </x-filament::input.wrapper>
    </div>

    <div class="flex flex-wrap items-center gap-6 text-sm">
        <label class="flex items-center gap-2"><x-filament::input.checkbox wire:model.live="onlyRepeat" /> Solo reincidentes</label>
        <label class="flex items-center gap-2"><x-filament::input.checkbox wire:model.live="onlySuspension" /> Solo con suspensión</label>
        <label class="flex items-center gap-2"><x-filament::input.checkbox wire:model.live="includeCancelled" /> Incluir anuladas</label>
    </div>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        Reincidente: {{ \App\Services\WarningReportService::REPEAT_MIN }} o más amonestaciones vigentes en los {{ \App\Models\Warning::HISTORY_MONTHS }} meses que terminan en la fecha «hasta» (hoy si está vacía), sin importar los demás filtros. Las anuladas no cuentan para la reincidencia ni para los totales.
    </p>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
        @foreach ([
            'Amonestaciones' => $totals['count'],
            'Empleados' => $totals['employees'],
            'Reincidentes' => $totals['repeat_employees'],
            'Con suspensión' => $totals['with_suspension'],
            'Días de suspensión' => $totals['suspension_days'],
        ] as $label => $value)
            <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</div>
                <div class="text-xl font-semibold">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        @foreach ([['Por tipo', $byType, 'tipo'], ['Por motivo', $byReason, 'motivo']] as [$title, $summary, $key])
            <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-gray-500 dark:text-gray-400">
                        <tr>
                            <th class="px-3 py-2">{{ $title }}</th>
                            <th class="px-3 py-2 text-right">Cantidad</th>
                            <th class="px-3 py-2 text-right">Días de suspensión</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($summary as $item)
                            <tr class="border-t border-gray-100 dark:border-white/5" wire:key="resumen-{{ $key }}-{{ $item['key'] }}">
                                <td class="px-3 py-2">{{ $item['label'] }}</td>
                                <td class="px-3 py-2 text-right">{{ $item['count'] }}</td>
                                <td class="px-3 py-2 text-right">{{ $item['suspension_days'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-6 text-center text-gray-500">No hay amonestaciones con esos filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endforeach
    </div>

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <table class="w-full text-sm">
            <thead class="text-left text-xs text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-3 py-2">Empleado</th>
                    <th class="px-3 py-2">Sucursal</th>
                    <th class="px-3 py-2 text-right">Verbales</th>
                    <th class="px-3 py-2 text-right">Escritas</th>
                    <th class="px-3 py-2 text-right">Graves</th>
                    <th class="px-3 py-2 text-right">Días de suspensión</th>
                    <th class="px-3 py-2">Última</th>
                    <th class="px-3 py-2">Reincidente</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($employees as $row)
                    <tr class="border-t border-gray-100 align-top dark:border-white/5" wire:key="empleado-{{ $row['employee_id'] }}">
                        <td class="px-3 py-2">
                            <details>
                                <summary class="cursor-pointer">{{ $row['employee'] }} <span class="text-xs text-gray-500">CI {{ $row['ci'] }}</span></summary>
                                <ul class="mt-2 space-y-1 text-xs text-gray-600 dark:text-gray-300">
                                    @foreach ($row['warnings'] as $warning)
                                        <li @class(['text-gray-400 line-through' => $warning['cancelled']])>
                                            <a href="{{ \App\Filament\Resources\WarningResource::getUrl('view', ['record' => $warning['id']]) }}" class="text-primary-600 hover:underline dark:text-primary-400">{{ $warning['issued_at'] }}</a>
                                            · {{ $warning['type_label'] }} · {{ $warning['reason_label'] }}
                                            @if ($warning['suspension_days'] > 0)
                                                · {{ $warning['suspension_days'] }} día(s) de suspensión
                                            @endif
                                            @if ($warning['cancelled'])
                                                · Anulada
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        </td>
                        <td class="px-3 py-2">{{ $row['branch'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $row['verbal'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $row['written'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $row['severe'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $row['suspension_days'] }}</td>
                        <td class="px-3 py-2">{{ $row['last_date'] }}</td>
                        <td class="px-3 py-2">
                            @if ($row['repeat'])
                                <span class="font-medium text-danger-600 dark:text-danger-400">Sí</span>
                            @else
                                No
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-6 text-center text-gray-500">No hay amonestaciones con esos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
