{{-- Calendario de feriados: 12 meses por año, con los feriados resaltados por tipo, el alcance (todas las sucursales o solo algunas) y filtro por sucursal. --}}
<div x-data="{
        year: {{ $years[0] }},
        branch: '',
        entries: @js($entries),
        colors: @js($colors),
        visible(date) {
            return (this.entries[date] || []).filter(e => this.branch === '' || e.branches.length === 0 || e.branches.includes(Number(this.branch)));
        },
        style(date) {
            const list = this.visible(date);
            if (list.length === 0) return '';
            const partial = list.every(e => e.branches.length > 0);
            return 'background:' + (this.colors[list[0].type] || this.colors.national_fixed) + ';font-weight:600;' + (partial ? 'box-shadow: inset 0 0 0 2px rgba(var(--warning-600), .9);' : '');
        },
        title(date) {
            return this.visible(date).map(e => e.name + (e.branches.length ? ' (solo algunas sucursales)' : '')).join(' / ');
        },
    }" class="flex flex-col gap-4">
    @if (count($branches) > 1)
        <label class="flex flex-wrap items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
            Sucursal
            <select x-model="branch" class="rounded-lg border-gray-300 text-sm dark:border-white/20 dark:bg-gray-900">
                <option value="">Todas (lo que rige en cualquiera)</option>
                @foreach ($branches as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <div class="flex flex-wrap items-center gap-2">
        @foreach ($years as $y)
            <button type="button" x-on:click="year = {{ $y }}"
                    x-bind:class="year === {{ $y }} ? 'font-semibold underline' : ''"
                    class="rounded-lg px-3 py-1 text-sm ring-1 ring-gray-950/10 dark:ring-white/20">{{ $y }}</button>
        @endforeach
        <span class="ms-auto flex flex-wrap gap-3 text-xs text-gray-600 dark:text-gray-300">
            <span><span style="background: rgba(var(--primary-500), .25)" class="inline-block h-3 w-3 rounded-sm"></span> Fijo</span>
            <span><span style="background: rgba(var(--warning-500), .30)" class="inline-block h-3 w-3 rounded-sm"></span> Móvil</span>
            <span><span style="background: rgba(var(--info-500), .25)" class="inline-block h-3 w-3 rounded-sm"></span> No laborable</span>
            <span><span style="box-shadow: inset 0 0 0 2px rgba(var(--warning-600), .9)" class="inline-block h-3 w-3 rounded-sm"></span> Solo algunas sucursales</span>
            <span class="text-gray-400">Domingos en gris</span>
        </span>
    </div>

    @foreach ($years as $y)
        <div x-show="year === {{ $y }}" x-cloak style="display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 12px;">
            @for ($m = 1; $m <= 12; $m++)
                @php($first = \Carbon\Carbon::create($y, $m, 1))
                <div class="rounded-xl p-2 ring-1 ring-gray-950/5 dark:ring-white/10">
                    <p class="mb-1 text-xs font-semibold capitalize text-gray-950 dark:text-white">{{ $first->locale('es')->monthName }}</p>
                    <div style="display: grid; grid-template-columns: repeat(7, 1fr); gap: 2px; font-size: 11px; text-align: center;">
                        @foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $d)
                            <span class="text-gray-400">{{ $d }}</span>
                        @endforeach
                        @for ($i = 1; $i < $first->dayOfWeekIso; $i++)
                            <span></span>
                        @endfor
                        @for ($day = 1; $day <= $first->daysInMonth; $day++)
                            @php($date = $first->copy()->day($day))
                            <span x-bind:title="title('{{ $date->toDateString() }}')"
                                  x-bind:style="style('{{ $date->toDateString() }}')"
                                  style="border-radius: 4px; padding: 1px 0; @if ($date->isSunday()) background: rgba(128,128,128,.15); @endif"
                                  class="text-gray-950 dark:text-white">{{ $day }}</span>
                        @endfor
                    </div>
                </div>
            @endfor
        </div>
    @endforeach
</div>
