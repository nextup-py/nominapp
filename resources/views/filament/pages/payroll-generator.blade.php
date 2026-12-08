{{-- Generador de salarios guiado: cinco pasos (período, verificar, simular, generar, revisar y cerrar). --}}
<x-filament-panels::page>
    @php
        $period = $this->period();
        $stateStyles = [
            'done' => 'border-color: rgb(var(--success-600)); color: rgb(var(--success-600));',
            'current' => 'border-color: rgb(var(--primary-600)); background: rgba(var(--primary-500), .12); color: rgb(var(--primary-600)); font-weight:600;',
            'pending' => 'border-color: rgba(128,128,128,.35); opacity:.75;',
        ];
    @endphp

    {{-- Pasos --}}
    <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
        @foreach ($this->steps() as $index => $item)
            <button type="button" wire:click="goTo('{{ $item['key'] }}')" wire:key="step-{{ $item['key'] }}"
                style="border:1px solid; border-radius:.5rem; padding:.4rem .8rem; font-size:.8125rem; cursor:pointer; background:transparent; {{ $stateStyles[$item['state']] }}">
                {{ $index + 1 }}. {{ $item['label'] }}{{ $item['state'] === 'done' ? ' (hecho)' : '' }}
            </button>
        @endforeach
    </div>

    @if ($period)
        <p style="font-size:.8125rem; opacity:.85; margin:0;">
            Planilla <strong>{{ $period->name }}</strong> · {{ $period->company?->name }} ·
            {{ $period->start_date->format('d/m/Y') }} al {{ $period->end_date->format('d/m/Y') }} ·
            {{ \App\Models\PayrollPeriod::statusOptions()[$period->status] ?? $period->status }}
        </p>
    @endif

    @if ($error)
        <x-filament::section>
            <p style="color: rgb(var(--danger-600)); font-weight:600; margin:0;">{{ $error }}</p>
        </x-filament::section>
    @endif

    @if ($step !== 'period' && ($notice = $this->unfinishedNotice()))
        <x-filament::section>
            <p style="margin:0; color: rgb(var(--warning-600)); font-weight:600;">{{ $notice }}</p>
        </x-filament::section>
    @endif

    {{-- Paso 1: período --}}
    @if ($step === 'period')
        <x-filament::section heading="1. Elegir el período" description="Si la planilla de ese período ya existe se retoma; si no, se crea en Borrador.">
            <form wire:submit="startPeriod" class="space-y-4">
                {{ $this->form }}

                <div style="display:flex; gap:.75rem; align-items:center; flex-wrap:wrap;">
                    <x-filament::button type="submit" icon="heroicon-o-arrow-right" wire:loading.attr="disabled" wire:target="startPeriod">
                        Continuar
                    </x-filament::button>
                </div>
            </form>
        </x-filament::section>

        @php($openPeriods = $this->openPeriods())
        @if ($openPeriods->isNotEmpty())
            <x-filament::section heading="Planillas en curso" description="Planillas en Borrador o En Proceso: se retoman en el paso que les corresponde.">
                <div style="overflow-x:auto;">
                    <table style="width:100%; border-collapse:collapse; font-size:.8125rem;">
                        <thead>
                            <tr style="text-align:left; border-bottom:1px solid rgba(128,128,128,.35);">
                                <th style="padding:.4rem;">Planilla</th>
                                <th style="padding:.4rem;">Empresa</th>
                                <th style="padding:.4rem;">Período</th>
                                <th style="padding:.4rem;">Estado</th>
                                <th style="padding:.4rem; text-align:right;">Recibos</th>
                                <th style="padding:.4rem;"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($openPeriods as $open)
                                <tr style="border-bottom:1px solid rgba(128,128,128,.15);" wire:key="open-period-{{ $open->id }}">
                                    <td style="padding:.4rem;">{{ $open->name }}</td>
                                    <td style="padding:.4rem;">{{ $open->company?->name }}</td>
                                    <td style="padding:.4rem;">{{ $open->start_date->format('d/m/Y') }} al {{ $open->end_date->format('d/m/Y') }}</td>
                                    <td style="padding:.4rem;">{{ \App\Models\PayrollPeriod::statusOptions()[$open->status] ?? $open->status }}</td>
                                    <td style="padding:.4rem; text-align:right;">{{ $open->payrolls_count }}</td>
                                    <td style="padding:.4rem; text-align:right;">
                                        <x-filament::button size="xs" wire:click="openPeriod({{ $open->id }})">Continuar</x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif
    @endif

    {{-- Paso 2: verificar --}}
    @if ($step === 'verify' && $period)
        <x-filament::section heading="2. Verificar antes de generar" description="Lo que figura como «resolver antes» cambia lo que se paga o se descuenta. Ningún aviso bloquea la generación.">
            @if (! empty($coverage))
                <p style="margin:0 0 1rem; font-size:.875rem;">
                    <strong>{{ $coverage['included'] }}</strong> empleados entran en esta nómina.
                    @php($left = array_filter(['sin contrato vigente' => $coverage['no_contract'], 'con contrato de otra frecuencia de pago' => $coverage['other_frequency'], 'con contrato sin salario' => $coverage['no_salary']]))
                    @if ($left !== [])
                        Quedan afuera:
                        @foreach ($left as $label => $total)
                            <strong>{{ $total }}</strong> {{ $label }}{{ $loop->last ? '.' : ',' }}
                        @endforeach
                        @if (\App\Filament\Resources\EmployeeResource::canViewAny())
                            <a href="{{ \App\Filament\Resources\EmployeeResource::getUrl('index') }}" target="_blank" style="color:rgb(var(--primary-600));">Ver empleados</a>
                        @endif
                    @endif
                </p>
            @endif

            @php($groups = [
                ['key' => 'resolve', 'title' => 'Resolver antes de generar', 'color' => 'warning'],
                ['key' => 'info', 'title' => 'Informativos', 'color' => 'gray'],
            ])

            @foreach ($groups as $group)
                @if (! empty($warnings[$group['key']]))
                    <div style="margin-bottom:1rem;" wire:key="warnings-{{ $group['key'] }}">
                        <div style="font-weight:600; margin-bottom:.35rem; color: rgb(var(--{{ $group['color'] }}-600));">{{ $group['title'] }}</div>
                        <ul style="margin:0; padding-left:1.25rem;">
                            @foreach ($warnings[$group['key']] as $warning)
                                <li wire:key="warning-{{ $warning['key'] }}">
                                    <strong>{{ $warning['count'] }}</strong> {{ $warning['label'] }}
                                    @if ($url = $this->warningUrl($warning['key']))
                                        <a href="{{ $url }}" target="_blank" style="margin-left:.4rem; color:rgb(var(--primary-600));">Abrir</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach

            @if (empty($warnings['resolve']) && empty($warnings['info']))
                <p style="margin:0;">No hay avisos para este período.</p>
            @endif

            @if (! empty($warnings['resolve']))
                <label style="display:flex; gap:.5rem; align-items:center; margin-top:.5rem;">
                    <input type="checkbox" wire:model.live="acknowledged">
                    <span>Entiendo los avisos de «resolver antes» y quiero continuar igual.</span>
                </label>
            @endif

            <div style="display:flex; gap:.75rem; margin-top:1rem; flex-wrap:wrap;">
                <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="loadVerification">Actualizar verificación</x-filament::button>
                @if (! empty($warnings['resolve']) || ! empty($warnings['info']))
                    <x-filament::button color="gray" tag="a" :href="$this->verificationExportUrl()" icon="heroicon-o-arrow-down-tray">Descargar avisos en Excel</x-filament::button>
                @endif
                <x-filament::button icon="heroicon-o-arrow-right" wire:click="goTo('simulate')" :disabled="$this->mustAcknowledge()">Continuar a la simulación</x-filament::button>
            </div>
        </x-filament::section>
    @endif

    {{-- Paso 3: simular --}}
    @if ($step === 'simulate' && $period)
        <x-filament::section heading="3. Simular la nómina" description="Usa el mismo cálculo que la generación real, con la asistencia tal como está hoy, y no guarda nada.">
            <div style="display:flex; gap:.75rem; align-items:center; flex-wrap:wrap;">
                <x-filament::button icon="heroicon-o-beaker" wire:click="runSimulation" wire:loading.attr="disabled" wire:target="runSimulation">
                    {{ $result ? 'Simular de nuevo' : 'Simular' }}
                </x-filament::button>
                <span wire:loading wire:target="runSimulation" style="font-size:.875rem;">Calculando la nómina, puede tardar unos segundos…</span>
            </div>
        </x-filament::section>

        @if ($result)
            @include('filament.pages.partials.payroll-simulation-result', ['showWarnings' => false])

            @if ($comparison)
                @php($money = fn ($v) => 'Gs. '.number_format((float) $v, 0, ',', '.'))
                <x-filament::section :heading="'Comparación con '.$comparison['name']" description="Última planilla cerrada anterior de la misma empresa y frecuencia.">
                    <ul style="margin:0; padding-left:1.25rem;">
                        <li>Empleados: <strong>{{ $comparison['prev_employees'] }}</strong> antes, <strong>{{ $comparison['employees'] }}</strong> ahora.</li>
                        <li>
                            Neto total: <strong>{{ $money($comparison['prev_net']) }}</strong> antes, <strong>{{ $money($comparison['net']) }}</strong> ahora
                            @if ($comparison['percent'] !== null)
                                ({{ $comparison['percent'] > 0 ? '+' : '' }}{{ number_format($comparison['percent'], 1, ',', '.') }}%).
                            @endif
                        </li>
                    </ul>
                </x-filament::section>
            @else
                <p style="margin:0; font-size:.8125rem; opacity:.8;">No hay una planilla cerrada anterior de esta empresa y frecuencia para comparar.</p>
            @endif

            <div style="display:flex; gap:.75rem; flex-wrap:wrap;">
                <x-filament::button color="gray" wire:click="goTo('verify')">Volver a la verificación</x-filament::button>
                <x-filament::button icon="heroicon-o-arrow-right" wire:click="goTo('generate')">Continuar a generar</x-filament::button>
            </div>
        @endif
    @endif

    {{-- Pasos 4 y 5: generar, aprobar y cerrar se hacen desde la planilla --}}
    @if (in_array($step, ['generate', 'review'], true) && $period)
        @php($counts = $this->payrollCounts())
        <x-filament::section :heading="$step === 'generate' ? '4. Generar los recibos' : '5. Revisar y cerrar la planilla'"
            description="Los recibos se generan por tandas, se aprueban y la planilla se cierra desde su pantalla.">
            @if ($counts !== [])
                <ul style="margin:0 0 1rem; padding-left:1.25rem;">
                    @foreach ($counts as $status => $total)
                        <li><strong>{{ $total }}</strong> {{ \App\Models\Payroll::getStatusLabels()[$status] ?? $status }}</li>
                    @endforeach
                </ul>
            @else
                <p style="margin:0 0 1rem;">Todavía no hay recibos generados.</p>
            @endif

            <div style="display:flex; gap:.75rem; flex-wrap:wrap;">
                <x-filament::button tag="a" :href="$this->periodUrl()" icon="heroicon-o-arrow-top-right-on-square">Abrir la planilla</x-filament::button>
                @if (\App\Services\PayrollGeneratorProgress::stage($period) === 'verify')
                    <x-filament::button color="gray" wire:click="goTo('simulate')">Volver a la simulación</x-filament::button>
                @endif
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
