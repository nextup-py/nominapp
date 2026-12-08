{{-- Saldo de mercadería por empleado: retiros aprobados con cuotas por descontar. --}}
<x-filament-panels::page>
    @php($rows = $this->rows())
    @php($fmt = fn ($n) => number_format((float) $n, 0, ',', '.'))

    <x-filament::input.wrapper class="w-64">
        <x-filament::input.select wire:model.live="branchId">
            <option value="">Todas las sucursales</option>
            @foreach ($this->branchOptions() as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </x-filament::input.select>
    </x-filament::input.wrapper>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        Solo retiros aprobados. El saldo baja a medida que las cuotas se descuentan en nómina; «Termina de pagar» es el vencimiento de la última cuota pendiente.
    </p>

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <table class="w-full text-sm">
            <thead class="text-left text-xs text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-3 py-2">Empleado</th>
                    <th class="px-3 py-2">Sucursal</th>
                    <th class="px-3 py-2 text-right">Retiros</th>
                    <th class="px-3 py-2 text-right">Total retirado</th>
                    <th class="px-3 py-2 text-right">Saldo</th>
                    <th class="px-3 py-2 text-right">Cuotas pendientes</th>
                    <th class="px-3 py-2">Próximo vencimiento</th>
                    <th class="px-3 py-2">Termina de pagar</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-t border-gray-100 dark:border-white/5" wire:key="saldo-{{ $row['employee_id'] }}">
                        <td class="px-3 py-2">{{ $row['employee'] }} <span class="text-xs text-gray-500">CI {{ $row['ci'] }}</span></td>
                        <td class="px-3 py-2">{{ $row['branch'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $row['withdrawals'] }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($row['total']) }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($row['balance']) }}</td>
                        <td class="px-3 py-2 text-right">{{ $row['pending_installments'] }}</td>
                        <td class="px-3 py-2">{{ $row['next_due'] ?? 'Sin cuotas pendientes' }}</td>
                        <td class="px-3 py-2">{{ $row['last_due'] ?? 'Sin cuotas pendientes' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-6 text-center text-gray-500">Ningún empleado tiene saldo de mercadería.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
