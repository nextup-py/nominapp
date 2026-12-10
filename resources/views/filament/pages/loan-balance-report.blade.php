{{-- Saldo de préstamos: préstamos entregados con cuotas pendientes, por empleado, con las cuotas ya vencidas a la vista. --}}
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

        <x-filament::input.wrapper class="w-64">
            <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Buscar por nombre o CI" />
        </x-filament::input.wrapper>

        <label class="flex items-center gap-2 pb-2 text-sm">
            <x-filament::input.checkbox wire:model.live="onlyOverdue" />
            <span>Solo con cuotas vencidas</span>
        </label>
    </div>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        Préstamos en estado Desembolsado con cuotas pendientes. Las cuotas vencidas (con fecha anterior a hoy y sin descontar) se cobran junto con las del período en la próxima nómina que se genere.
    </p>

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <table class="w-full text-sm">
            <thead class="text-left text-xs text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-3 py-2">Empleado</th>
                    <th class="px-3 py-2">Sucursal</th>
                    <th class="px-3 py-2 text-right">Cuotas pendientes</th>
                    <th class="px-3 py-2 text-right">Saldo pendiente</th>
                    <th class="px-3 py-2 text-right">Cuotas vencidas</th>
                    <th class="px-3 py-2 text-right">Monto vencido</th>
                    <th class="px-3 py-2">Próximo vencimiento</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-t border-gray-100 dark:border-white/5" wire:key="prestamo-{{ $row['employee_id'] }}">
                        <td class="px-3 py-2">
                            <details>
                                <summary class="cursor-pointer">{{ $row['employee'] }} <span class="text-xs text-gray-500">CI {{ $row['ci'] }}</span></summary>
                                <ul class="mt-2 space-y-1 text-xs text-gray-600 dark:text-gray-300">
                                    @foreach ($row['loans'] as $loan)
                                        <li>
                                            Préstamo N.º {{ $loan['id'] }} · Gs. {{ $fmt($loan['amount']) }} · {{ $loan['payment_method'] }}
                                            · {{ $loan['pending_count'] }} de {{ $loan['installments_count'] }} cuotas pendientes
                                            @if ($loan['overdue_count'] > 0)
                                                · <span class="text-danger-600 dark:text-danger-400">{{ $loan['overdue_count'] }} vencida(s)</span>
                                            @endif
                                        </li>
                                    @endforeach
                                    @foreach ($row['installments'] as $installment)
                                        @if ($installment['overdue'])
                                            <li class="text-danger-600 dark:text-danger-400">
                                                Cuota {{ $installment['number'] }} del préstamo {{ $installment['loan_id'] }} · venció {{ $installment['due_date'] }}
                                                · {{ $installment['days_late'] }} días de atraso · Gs. {{ $fmt($installment['amount']) }}
                                            </li>
                                        @endif
                                    @endforeach
                                </ul>
                            </details>
                        </td>
                        <td class="px-3 py-2">{{ $row['branch'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $row['pending_count'] }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($row['balance']) }}</td>
                        <td class="px-3 py-2 text-right">{{ $row['overdue_count'] }}</td>
                        <td class="px-3 py-2 text-right">Gs. {{ $fmt($row['overdue_amount']) }}</td>
                        <td class="px-3 py-2">{{ $row['next_due'] ?? 'Sin vencimientos futuros' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-3 py-6 text-center text-gray-500">No hay préstamos entregados con cuotas pendientes.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
