{{-- Reporte de liquidaciones: resumen por tipo de baja y detalle por liquidación, con los días que llevan sin cerrarse. --}}
<x-filament-panels::page>
    @php($rows = $this->rows())
    @php($summary = $this->summary())
    @php($totals = $this->totals())
    @php($fmt = fn ($n) => number_format((float) $n, 0, ',', '.'))

    <div class="flex flex-wrap items-end gap-3">
        <x-filament::input.wrapper class="w-44">
            <x-filament::input type="date" wire:model.live="from" aria-label="Baja desde" />
        </x-filament::input.wrapper>

        <x-filament::input.wrapper class="w-44">
            <x-filament::input type="date" wire:model.live="to" aria-label="Baja hasta" />
        </x-filament::input.wrapper>

        <x-filament::input.wrapper class="w-44">
            <x-filament::input.select wire:model.live="status">
                <option value="">Todos los estados</option>
                @foreach ($this->statusOptions() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>

        <x-filament::input.wrapper class="w-56">
            <x-filament::input.select wire:model.live="terminationType">
                <option value="">Todos los tipos de baja</option>
                @foreach ($this->typeOptions() as $value => $label)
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

    <p class="text-xs text-gray-500 dark:text-gray-400">
        Los filtros de fecha se aplican a la fecha de baja. Los días sin cerrar solo se cuentan en las liquidaciones calculadas: mientras siguen abiertas, el empleado figura como activo.
    </p>

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <table class="w-full text-sm">
            <thead class="text-left text-xs text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-3 py-2">Tipo de baja</th>
                    <th class="px-3 py-2 text-right">Cantidad</th>
                    <th class="px-3 py-2 text-right">Haberes</th>
                    <th class="px-3 py-2 text-right">Descuentos</th>
                    <th class="px-3 py-2 text-right">Neto</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($summary as $item)
                    <tr class="border-t border-gray-100 dark:border-white/5" wire:key="resumen-{{ $item['type'] }}">
                        <td class="px-3 py-2">{{ $item['label'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $item['count'] }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($item['haberes']) }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($item['deductions']) }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($item['net']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-3 py-6 text-center text-gray-500">No hay liquidaciones con esos filtros.</td></tr>
                @endforelse
            </tbody>
            @if ($totals['count'] > 0)
                <tfoot class="border-t border-gray-200 text-sm font-medium dark:border-white/10">
                    <tr>
                        <td class="px-3 py-2">Total</td>
                        <td class="px-3 py-2 text-right">{{ $totals['count'] }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($totals['haberes']) }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($totals['deductions']) }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($totals['net']) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <table class="w-full text-sm">
            <thead class="text-left text-xs text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-3 py-2">Empleado</th>
                    <th class="px-3 py-2">Sucursal</th>
                    <th class="px-3 py-2">Baja</th>
                    <th class="px-3 py-2">Tipo</th>
                    <th class="px-3 py-2">Estado</th>
                    <th class="px-3 py-2 text-right">Haberes</th>
                    <th class="px-3 py-2 text-right">Descuentos</th>
                    <th class="px-3 py-2 text-right">Neto</th>
                    <th class="px-3 py-2 text-right">Días sin cerrar</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-t border-gray-100 dark:border-white/5" wire:key="liquidacion-{{ $row['id'] }}">
                        <td class="px-3 py-2">
                            <a href="{{ \App\Filament\Resources\LiquidacionResource::getUrl('view', ['record' => $row['id']]) }}" class="text-primary-600 hover:underline dark:text-primary-400">{{ $row['employee'] }}</a>
                            <span class="text-xs text-gray-500">CI {{ $row['ci'] }}</span>
                        </td>
                        <td class="px-3 py-2">{{ $row['branch'] }}</td>
                        <td class="px-3 py-2">{{ $row['termination_date'] }}</td>
                        <td class="px-3 py-2">{{ $row['type_label'] }}</td>
                        <td class="px-3 py-2">{{ $row['status_label'] }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($row['haberes']) }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($row['deductions']) }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($row['net']) }}</td>
                        <td class="px-3 py-2 text-right">{{ $row['days_waiting'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-3 py-6 text-center text-gray-500">No hay liquidaciones con esos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
