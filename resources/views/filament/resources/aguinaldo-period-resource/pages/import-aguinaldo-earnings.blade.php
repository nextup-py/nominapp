<x-filament-panels::page>
    @php($money = fn ($v) => 'Gs. '.number_format((float) $v, 0, ',', '.'))
    @php($months = \App\Services\AguinaldoEarningsService::MONTH_NAMES)

    {{-- Resultado de la última importación --}}
    @if ($result)
        <x-filament::section heading="Carga terminada">
            <p style="margin:0;">
                <strong>{{ $result['months'] }}</strong> meses guardados de <strong>{{ $result['employees'] }}</strong> empleados.
                @if ($result['skipped'] > 0) {{ $result['skipped'] }} meses se omitieron porque ya tienen nómina en el sistema. @endif
                @if ($result['errors'] > 0) {{ $result['errors'] }} filas con errores quedaron sin cargar. @endif
            </p>
            <div style="margin-top:1rem;">
                <x-filament::button tag="a" :href="\App\Filament\Resources\AguinaldoPeriodResource::getUrl('view', ['record' => $record])">Volver al período</x-filament::button>
            </div>
        </x-filament::section>
    @endif

    @if ($rows === [])
        <x-filament::section :heading="'1. Subir el archivo — año '.$record->year" description="Completar la plantilla con lo devengado por mes (salario, horas extra y bonos habituales) y subirla. Todavía no se guarda nada: antes se muestra una vista previa.">
            <form wire:submit="preview">
                {{ $this->form }}
                <div style="margin-top:1rem;">
                    <x-filament::button type="submit" icon="heroicon-o-eye" wire:loading.attr="disabled" wire:target="preview">Ver vista previa</x-filament::button>
                </div>
            </form>
        </x-filament::section>
    @else
        @php($valid = $this->validCount())
        <x-filament::section heading="2. Revisar antes de cargar" description="Las filas con errores no se cargan. Los meses con nómina en el sistema se omiten.">
            <p style="margin:0 0 1rem;"><strong>{{ $valid }}</strong> filas válidas · <strong>{{ count($rows) - $valid }}</strong> con errores</p>

            <div style="display:flex; flex-direction:column; gap:.5rem;">
                @foreach ($rows as $row)
                    @php($isError = $row['errors'] !== [])
                    <div wire:key="row-{{ $row['row'] }}" style="border:1px solid {{ $isError ? 'rgb(var(--danger-600))' : 'rgba(128,128,128,.35)' }}; border-radius:.5rem; padding:.5rem .875rem; font-size:.875rem;">
                        <div style="display:flex; justify-content:space-between; gap:1rem; flex-wrap:wrap;">
                            <strong>Fila {{ $row['row'] }} · {{ $row['ci'] !== '' ? $row['ci'] : 'sin CI' }} · {{ $row['name'] }}</strong>
                            <span>{{ count($row['months']) }} meses · {{ $money($row['total']) }}</span>
                        </div>
                        @foreach ($row['errors'] as $error)
                            <p style="margin:.25rem 0 0; font-size:.8125rem; color: rgb(var(--danger-600));">Error: {{ $error }}</p>
                        @endforeach
                        @if ($row['skipped'] !== [])
                            <p style="margin:.25rem 0 0; font-size:.8125rem; opacity:.85;">
                                Se omiten por tener nómina: {{ collect($row['skipped'])->map(fn ($m) => $months[$m])->implode(', ') }}.
                            </p>
                        @endif
                    </div>
                @endforeach
            </div>

            <div style="display:flex; gap:.75rem; flex-wrap:wrap; margin-top:1rem;">
                @if ($valid > 0)
                    <x-filament::button icon="heroicon-o-check" wire:click="confirm" wire:loading.attr="disabled" wire:target="confirm"
                        wire:confirm="Se guardarán los montos de las filas válidas. ¿Continuar?">
                        Cargar las filas válidas
                    </x-filament::button>
                @endif
                <x-filament::button color="gray" wire:click="cancel">Cancelar y elegir otro archivo</x-filament::button>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
