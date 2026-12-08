{{-- Importación del catálogo de productos: carga, vista previa y confirmación. --}}
<x-filament-panels::page>
    @php($money = fn ($v) => 'Gs. '.number_format((float) $v, 0, ',', '.'))

    @if ($result)
        <x-filament::section heading="Importación terminada">
            <p style="margin:0;">
                <strong>{{ $result['created'] }}</strong> productos nuevos, <strong>{{ $result['updated'] }}</strong> actualizados
                y {{ $result['unchanged'] }} sin cambios.
                @if ($result['errors'] > 0)
                    {{ $result['errors'] }} filas con errores quedaron sin importar.
                @endif
            </p>
            <div style="margin-top:1rem;">
                <x-filament::button tag="a" :href="\App\Filament\Resources\MerchandiseProductResource::getUrl('index')">Ver el catálogo</x-filament::button>
            </div>
        </x-filament::section>
    @endif

    @if ($rows === [])
        <x-filament::section heading="1. Subir el archivo" description="Completar la plantilla (botón Descargar plantilla) y subirla. Todavía no se guarda nada: antes se muestra una vista previa.">
            <form wire:submit="preview">
                {{ $this->form }}
                <div style="margin-top:1rem;">
                    <x-filament::button type="submit" icon="heroicon-o-eye" wire:loading.attr="disabled" wire:target="preview">Ver vista previa</x-filament::button>
                </div>
            </form>
        </x-filament::section>
    @else
        @php($create = $this->countBy('create'))
        @php($update = $this->countBy('update'))
        @php($same = $this->countBy('same'))
        @php($errors = $this->countBy('error'))

        <x-filament::section heading="2. Revisar antes de importar" description="Las filas con errores no se importan. Un producto existente se actualiza por su código.">
            <p style="margin:0 0 1rem;">
                <strong>{{ $create }}</strong> nuevos · <strong>{{ $update }}</strong> con cambios · {{ $same }} sin cambios
                @if ($errors > 0) · <strong>{{ $errors }}</strong> con errores @endif
            </p>

            <div style="display:flex; flex-direction:column; gap:.5rem;">
                @foreach ($rows as $row)
                    @php($isError = $row['action'] === 'error')
                    <div wire:key="row-{{ $row['row'] }}" style="border:1px solid {{ $isError ? 'rgb(var(--danger-600))' : 'rgba(128,128,128,.35)' }}; border-radius:.5rem; padding:.5rem .875rem; font-size:.875rem;">
                        <div style="display:flex; justify-content:space-between; gap:1rem; flex-wrap:wrap;">
                            <strong>Fila {{ $row['row'] }} · {{ $row['code'] !== '' ? $row['code'] : 'sin código' }} · {{ $row['name'] }}</strong>
                            <span>
                                @if ($row['price'] !== null) {{ $money($row['price']) }} · @endif
                                {{ ['create' => 'Nuevo', 'update' => 'Se actualiza', 'same' => 'Sin cambios', 'error' => 'Error'][$row['action']] }}
                            </span>
                        </div>
                        @foreach ($row['errors'] as $error)
                            <p style="margin:.25rem 0 0; font-size:.8125rem; color: rgb(var(--danger-600));">Error: {{ $error }}</p>
                        @endforeach
                        @foreach ($row['changes'] as $change)
                            <p style="margin:.25rem 0 0; font-size:.8125rem; opacity:.85;">{{ $change }}</p>
                        @endforeach
                    </div>
                @endforeach
            </div>

            <div style="display:flex; gap:.75rem; flex-wrap:wrap; margin-top:1rem;">
                @if ($create + $update > 0)
                    <x-filament::button icon="heroicon-o-check" wire:click="confirm" wire:loading.attr="disabled" wire:target="confirm"
                        wire:confirm="Se crearán y actualizarán los productos válidos. ¿Continuar?">
                        Importar los productos válidos
                    </x-filament::button>
                @endif
                <x-filament::button color="gray" wire:click="cancel">Cancelar y elegir otro archivo</x-filament::button>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
