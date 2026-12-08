<x-filament-panels::page>
    {{-- Formulario del período a simular --}}
    <x-filament::section>
        <form wire:submit="simulate" class="space-y-4">
            {{ $this->form }}

            <div style="display:flex; gap:.75rem; align-items:center; flex-wrap:wrap;">
                <x-filament::button type="submit" icon="heroicon-o-beaker" wire:loading.attr="disabled" wire:target="simulate">
                    Simular
                </x-filament::button>
                <span wire:loading wire:target="simulate" style="font-size:.875rem;">Calculando la nómina, puede tardar unos segundos…</span>
            </div>
        </form>

        <p style="margin-top:.75rem; font-size:.8125rem; opacity:.8;">
            La simulación usa el mismo cálculo que la generación real, con la asistencia tal como está hoy, y <strong>no guarda nada</strong>:
            no crea recibos ni marca cuotas, adelantos o vacaciones como pagados.
        </p>
    </x-filament::section>

    @if ($error)
        <x-filament::section>
            <p style="color: rgb(var(--danger-600)); font-weight:600;">{{ $error }}</p>
        </x-filament::section>
    @endif

    @if ($result)
        @include('filament.pages.partials.payroll-simulation-result', ['showWarnings' => true])
    @endif
</x-filament-panels::page>
