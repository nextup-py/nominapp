{{-- Percepciones y deducciones: estimado con las asignaciones vigentes frente a lo pagado en recibos, por concepto o por empleado. --}}
<x-filament-panels::page>
    @php($options = $this->options())
    @php($fmt = fn ($n) => number_format((float) $n, 0, ',', '.'))

    <div class="flex flex-wrap items-end gap-3">
        <label class="text-xs text-gray-600 dark:text-gray-300">Desde
            <x-filament::input.wrapper class="w-40"><x-filament::input type="date" wire:model.live="from" /></x-filament::input.wrapper>
        </label>
        <label class="text-xs text-gray-600 dark:text-gray-300">Hasta
            <x-filament::input.wrapper class="w-40"><x-filament::input type="date" wire:model.live="until" /></x-filament::input.wrapper>
        </label>
        @if (count($options['companies']) > 1)
            <x-filament::input.wrapper class="w-48">
                <x-filament::input.select wire:model.live="companyId">
                    <option value="">Todas las empresas</option>
                    @foreach ($options['companies'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        @endif
        <x-filament::input.wrapper class="w-48">
            <x-filament::input.select wire:model.live="branchId">
                <option value="">Todas las sucursales</option>
                @foreach ($options['branches'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
        <x-filament::input.wrapper class="w-48">
            <x-filament::input.select wire:model.live="departmentId">
                <option value="">Todos los departamentos</option>
                @foreach ($options['departments'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
        <x-filament::input.wrapper class="w-48">
            <x-filament::input.select wire:model.live="positionId">
                <option value="">Todos los cargos</option>
                @foreach ($options['positions'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
        <x-filament::input.wrapper class="w-44">
            <x-filament::input.select wire:model.live="kind">
                <option value="">Percepciones y deducciones</option>
                @foreach (\App\Services\ConceptReportService::kindOptions() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
        <x-filament::input.wrapper class="w-44">
            <x-filament::input.select wire:model.live="deductionType">
                <option value="">Todo tipo de deducción</option>
                @foreach ($options['deduction_types'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </div>

    <x-filament::tabs>
        <x-filament::tabs.item :active="$tab === 'concept'" wire:click="$set('tab', 'concept')">Por concepto</x-filament::tabs.item>
        <x-filament::tabs.item :active="$tab === 'employee'" wire:click="$set('tab', 'employee')">Por empleado</x-filament::tabs.item>
    </x-filament::tabs>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        Estimado: asignaciones cuya vigencia toca el rango, con el salario mensual del contrato (un jornal con porcentaje no se estima). Pagado: lo cargado en los recibos de los períodos de nómina que tocan el rango. La matriz empleado × concepto está en el Excel.
    </p>

    <x-filament::section :compact="true">
        <div class="overflow-x-auto">
            @if ($tab === 'concept')
                @php($rows = $this->conceptRows())
                <table class="w-full text-start text-sm">
                    <thead class="text-xs text-gray-500 dark:text-gray-400">
                        <tr>
                            @foreach (['Tipo', 'Concepto', 'Empleados (est.)', 'Estimado (Gs.)', 'Empleados (pag.)', 'Pagado (Gs.)', 'Diferencia (Gs.)'] as $h)
                                <th class="px-2 py-2 text-start font-medium">{{ $h }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @forelse ($rows as $r)
                            <tr>
                                <td class="px-2 py-2">{{ \App\Services\ConceptReportService::kindLabel($r['kind']) }}</td>
                                <td class="px-2 py-2">{{ $r['name'] }}</td>
                                <td class="px-2 py-2">{{ $r['estimated_employees'] }}</td>
                                <td class="px-2 py-2">{{ $fmt($r['estimated']) }}</td>
                                <td class="px-2 py-2">{{ $r['paid_employees'] }}</td>
                                <td class="px-2 py-2">{{ $fmt($r['paid']) }}</td>
                                <td class="px-2 py-2">{{ $fmt($r['difference']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-2 py-6 text-center text-gray-500">Sin conceptos en el rango y filtros elegidos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @else
                @php($rows = $this->employeeRows())
                <table class="w-full text-start text-sm">
                    <thead class="text-xs text-gray-500 dark:text-gray-400">
                        <tr>
                            @foreach (['CI', 'Empleado', 'Sucursal', 'Percep. est.', 'Percep. pag.', 'Deduc. est.', 'Deduc. pag.', 'Conceptos'] as $h)
                                <th class="px-2 py-2 text-start font-medium">{{ $h }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @forelse ($rows as $r)
                            <tr>
                                <td class="px-2 py-2">{{ $r['ci'] }}</td>
                                <td class="px-2 py-2">{{ $r['name'] }}</td>
                                <td class="px-2 py-2">{{ $r['branch'] }}</td>
                                <td class="px-2 py-2">{{ $fmt($r['perceptions_estimated']) }}</td>
                                <td class="px-2 py-2">{{ $fmt($r['perceptions_paid']) }}</td>
                                <td class="px-2 py-2">{{ $fmt($r['deductions_estimated']) }}</td>
                                <td class="px-2 py-2">{{ $fmt($r['deductions_paid']) }}</td>
                                <td class="px-2 py-2 text-xs">{{ implode(', ', $r['concepts']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-2 py-6 text-center text-gray-500">Sin empleados con conceptos en el rango y filtros elegidos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>
    </x-filament::section>
</x-filament-panels::page>
