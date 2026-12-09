{{-- Adelantos sin descontar: entregados y todavía sin recibo de nómina, por empleado con su detalle. --}}
<x-filament-panels::page>
    @php($rows = $this->rows())
    @php($fmt = fn ($n) => number_format((float) $n, 0, ',', '.'))

    <div class="flex flex-wrap items-end gap-3">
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

        <x-filament::input.wrapper class="w-48">
            <x-filament::input.select wire:model.live="paymentMethod">
                <option value="">Todos los métodos</option>
                @foreach ($this->paymentMethodOptions() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>

        <x-filament::input.wrapper class="w-40">
            <x-filament::input type="number" min="0" wire:model.live.debounce.500ms="minDays" placeholder="Días mínimos" />
        </x-filament::input.wrapper>

        <x-filament::input.wrapper class="w-64">
            <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Buscar por nombre o CI" />
        </x-filament::input.wrapper>
    </div>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        Adelantos en estado Entregado que todavía no figuran en ningún recibo de nómina. Se descuentan en la próxima nómina que se genere; «Días sin descontar» cuenta desde la entrega.
    </p>

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <table class="w-full text-sm">
            <thead class="text-left text-xs text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-3 py-2">Empleado</th>
                    <th class="px-3 py-2">Sucursal</th>
                    <th class="px-3 py-2 text-right">Adelantos</th>
                    <th class="px-3 py-2 text-right">Monto sin descontar</th>
                    <th class="px-3 py-2">Entrega más antigua</th>
                    <th class="px-3 py-2 text-right">Días sin descontar</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-t border-gray-100 dark:border-white/5" wire:key="adelanto-{{ $row['employee_id'] }}">
                        <td class="px-3 py-2">
                            <details>
                                <summary class="cursor-pointer">{{ $row['employee'] }} <span class="text-xs text-gray-500">CI {{ $row['ci'] }}</span></summary>
                                <ul class="mt-2 space-y-1 text-xs text-gray-600 dark:text-gray-300">
                                    @foreach ($row['advances'] as $advance)
                                        <li>
                                            N.º {{ $advance['id'] }} · Gs. {{ $fmt($advance['amount']) }} · {{ $advance['payment_method'] }}
                                            · entregado {{ $advance['disbursed_at'] ?? 'sin fecha' }} · {{ $advance['days'] }} días
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        </td>
                        <td class="px-3 py-2">{{ $row['branch'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $row['count'] }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($row['total']) }}</td>
                        <td class="px-3 py-2">{{ $row['oldest'] ?? 'Sin fecha de entrega' }}</td>
                        <td class="px-3 py-2 text-right">{{ $row['days'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-3 py-6 text-center text-gray-500">No hay adelantos entregados sin descontar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
