<x-filament-panels::page>
    @php($sections = $this->sections())
    @php($companies = $this->companyOptions())

    {{-- Selector de empresa (solo con más de una activa) --}}
    @if ($companies !== [])
        <x-filament::section>
            <label for="readiness-company" style="font-size:.875rem; font-weight:600;">Empresa</label>
            <select id="readiness-company" wire:model.live="companyId" style="margin-left:.5rem; padding:.25rem .5rem; border:1px solid rgba(128,128,128,.4); border-radius:.375rem; background:transparent;">
                <option value="">Todas</option>
                @foreach ($companies as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </x-filament::section>
    @endif

    @if ($sections === [])
        <x-filament::section heading="Todo en orden">
            <p style="margin:0;">No hay empleados con datos pendientes para generar la nómina. Las verificaciones del período (asistencia sin resolver, por ejemplo) se hacen en el paso Verificar del generador de salarios.</p>
        </x-filament::section>
    @else
        <p style="margin:0; font-size:.875rem; opacity:.85;">
            Esto solo informa: no cambia ningún dato ni bloquea la generación. La asistencia sin resolver del período se revisa en el paso Verificar del generador de salarios.
        </p>

        @foreach ($sections as $section)
            <x-filament::section :heading="$section['title'].' ('.$section['count'].')'" :description="$section['hint']" collapsible wire:key="readiness-{{ $section['key'] }}">
                <div style="display:flex; flex-direction:column; gap:.375rem;">
                    @foreach ($section['rows'] as $row)
                        @php($url = $this->rowUrl($section['key'], $row))
                        <div style="display:flex; justify-content:space-between; gap:1rem; flex-wrap:wrap; border:1px solid rgba(128,128,128,.3); border-radius:.5rem; padding:.375rem .75rem; font-size:.875rem;">
                            <span><strong>{{ $row['name'] }}</strong> · CI {{ $row['ci'] }}</span>
                            <span style="display:flex; gap:.75rem; align-items:center;">
                                <span style="opacity:.85;">{{ $row['detail'] }}</span>
                                @if ($url)
                                    <a href="{{ $url }}" style="color: rgb(var(--primary-600)); font-weight:600;">Abrir</a>
                                @endif
                            </span>
                        </div>
                    @endforeach
                    @if ($section['count'] > count($section['rows']))
                        <p style="margin:.25rem 0 0; font-size:.8125rem; opacity:.8;">Se muestran los primeros {{ count($section['rows']) }} de {{ $section['count'] }}.</p>
                    @endif
                </div>
            </x-filament::section>
        @endforeach
    @endif
</x-filament-panels::page>
