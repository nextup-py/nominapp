{{-- Importación de retiros de mercadería: carga, vista previa y confirmación. --}}
<x-filament-panels::page>
    @php($money = fn ($v) => 'Gs. '.number_format((float) $v, 0, ',', '.'))

    @if ($result)
        <x-filament::section heading="Importación terminada">
            <p style="margin:0;">
                Se crearon <strong>{{ $result['created'] }}</strong> retiros con <strong>{{ $result['items'] }}</strong> productos, en estado Pendiente.
                @if ($result['skipped'] > 0)
                    {{ $result['skipped'] }} quedaron sin importar por errores o por posible duplicado.
                @endif
            </p>
            <div style="margin-top:1rem;">
                <x-filament::button tag="a" :href="\App\Filament\Resources\MerchandiseWithdrawalResource::getUrl('index')">Ver los retiros</x-filament::button>
            </div>
        </x-filament::section>
    @endif

    @if ($groups === [])
        <x-filament::section heading="1. Subir el archivo" description="Completar la plantilla (botón Descargar plantilla) y subirla. Todavía no se guarda nada: antes se muestra una vista previa.">
            <form wire:submit="preview">
                {{ $this->form }}
                <div style="margin-top:1rem;">
                    <x-filament::button type="submit" icon="heroicon-o-eye" wire:loading.attr="disabled" wire:target="preview">Ver vista previa</x-filament::button>
                </div>
            </form>
        </x-filament::section>
    @else
        @php($invalid = count(array_filter($groups, fn ($g) => $g['errors'] !== [])))
        @php($duplicates = count(array_filter($groups, fn ($g) => $g['errors'] === [] && $g['warnings'] !== [])))
        @php($ready = $this->readyCount())

        <x-filament::section heading="2. Revisar antes de importar"
            description="Los retiros con errores no se importan. Los que tienen aviso de posible duplicado solo se importan si se tildan.">
            <p style="margin:0 0 1rem;">
                <strong>{{ $ready }}</strong> listos
                @if ($duplicates > 0) · <strong>{{ $duplicates }}</strong> con posible duplicado @endif
                @if ($invalid > 0) · <strong>{{ $invalid }}</strong> con errores @endif
            </p>

            <div style="display:flex; flex-direction:column; gap:.75rem;">
                @foreach ($groups as $group)
                    @php($hasErrors = $group['errors'] !== [])
                    @php($hasWarnings = ! $hasErrors && $group['warnings'] !== [])
                    <div wire:key="group-{{ $loop->index }}" style="border:1px solid {{ $hasErrors ? 'rgb(var(--danger-600))' : ($hasWarnings ? 'rgb(var(--warning-600))' : 'rgba(128,128,128,.35)') }}; border-radius:.5rem; padding:.75rem 1rem;">
                        <div style="display:flex; justify-content:space-between; gap:1rem; flex-wrap:wrap;">
                            <strong>
                                Retiro {{ $group['number'] !== '' ? $group['number'] : 'sin número' }} · {{ $group['employee'] !== '' ? $group['employee'] : 'CI '.$group['ci'] }}
                            </strong>
                            <span>
                                {{ $money($group['total']) }} · {{ $group['installments'] }} {{ $group['installments'] === 1 ? 'cuota' : 'cuotas' }}
                                @if ($group['first_due_date'])
                                    · primera el {{ \Carbon\Carbon::parse($group['first_due_date'])->format('d/m/Y') }}
                                @endif
                            </span>
                        </div>
                        <p style="margin:.25rem 0 0; font-size:.8125rem; opacity:.85;">
                            {{ count($group['items']) }} {{ count($group['items']) === 1 ? 'producto' : 'productos' }}:
                            {{ collect($group['items'])->map(fn ($i) => $i['quantity'].' x '.$i['name'])->implode(', ') }}
                            (filas {{ implode(', ', $group['rows']) }})
                        </p>

                        @foreach ($group['errors'] as $error)
                            <p style="margin:.25rem 0 0; font-size:.8125rem; color: rgb(var(--danger-600));">Error: {{ $error }}</p>
                        @endforeach

                        @foreach ($group['warnings'] as $warning)
                            <p style="margin:.25rem 0 0; font-size:.8125rem; color: rgb(var(--warning-600));">Aviso: {{ $warning }}</p>
                        @endforeach

                        @if ($hasWarnings)
                            <label style="display:flex; gap:.5rem; align-items:center; margin-top:.5rem; font-size:.875rem;">
                                <input type="checkbox" wire:model="include" value="{{ $group['key'] }}">
                                Importar igual
                            </label>
                        @endif
                    </div>
                @endforeach
            </div>

            <div style="display:flex; gap:.75rem; flex-wrap:wrap; margin-top:1rem;">
                @if ($ready + $duplicates > 0)
                    <x-filament::button icon="heroicon-o-check" wire:click="confirm" wire:loading.attr="disabled" wire:target="confirm"
                        wire:confirm="Se crearán los retiros válidos en estado Pendiente. ¿Continuar?">
                        Importar los retiros válidos
                    </x-filament::button>
                @endif
                <x-filament::button color="gray" wire:click="cancel">Cancelar y elegir otro archivo</x-filament::button>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
