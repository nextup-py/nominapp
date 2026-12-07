{{-- Saldos de deducciones: embargos, seguros y cooperativas con total, descontado y saldo. --}}
<x-filament-panels::page>
    @php($rows = $this->rows())
    @php($fmt = fn ($n) => number_format((float) $n, 0, ',', '.'))

    <x-filament::input.wrapper class="w-56">
        <x-filament::input.select wire:model.live="status">
            <option value="pending">Con saldo pendiente</option>
            <option value="settled">Saldadas</option>
            <option value="">Todas</option>
        </x-filament::input.select>
    </x-filament::input.wrapper>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        Solo asignaciones con monto total a descontar. Lo descontado sale de los recibos generados; una asignación saldada se cierra sola con la fecha del último descuento.
    </p>

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <table class="w-full text-sm">
            <thead class="text-left text-xs text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-3 py-2">Empleado</th>
                    <th class="px-3 py-2">Concepto</th>
                    <th class="px-3 py-2 text-right">Total</th>
                    <th class="px-3 py-2 text-right">Descontado</th>
                    <th class="px-3 py-2 text-right">Saldo</th>
                    <th class="px-3 py-2 text-right">Cuota</th>
                    <th class="px-3 py-2">Estado</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-t border-gray-100 dark:border-white/5">
                        <td class="px-3 py-2">{{ $row['employee'] }} <span class="text-xs text-gray-500">CI {{ $row['ci'] }}</span></td>
                        <td class="px-3 py-2">{{ $row['concept'] }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($row['total']) }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($row['paid']) }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($row['balance']) }}</td>
                        <td class="px-3 py-2 text-right">{{ $row['installment'] !== null ? 'Gs. '.$fmt($row['installment']) : 'Sin cuota fija' }}</td>
                        <td class="px-3 py-2">{{ $row['status'] }}{{ $row['settled_at'] ? ' el '.$row['settled_at'] : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-3 py-6 text-center text-gray-500">No hay deducciones con saldo en este estado.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
