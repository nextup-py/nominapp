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

    {{-- Paso 4: generar los recibos por tandas (retomable) --}}
    @if ($step === 'generate' && $period && $period->status === 'draft')
        @php($counts = $this->payrollCounts())
        @php($existing = array_sum($counts))
        @php($pending = app(\App\Services\PayrollPeriodWorkflow::class)->pendingEmployeesCount($period))
        <x-filament::section heading="4. Generar los recibos" description="Se generan por tandas de a {{ \App\Filament\Pages\PayrollGenerator::BATCH_SIZE }} empleados. Lo ya generado queda guardado: si se interrumpe, se continúa donde quedó.">
            @if ($batchRunning)
                {{ $this->batchProgress() }}
                <p style="margin:.75rem 0 0; font-size:.875rem;">Generando recibos, no cierre esta pantalla hasta que termine.</p>
            @else
                <p style="margin:0 0 1rem;">
                    @if ($existing > 0)
                        La generación se interrumpió: hay <strong>{{ $existing }}</strong> recibos generados y faltan <strong>{{ $pending }}</strong> empleados.
                    @else
                        Se van a generar los recibos de <strong>{{ $pending }}</strong> empleados.
                    @endif
                    Los netos bajos o negativos solo se marcan para revisar en el paso siguiente: no frenan la generación.
                </p>
                <div style="display:flex; gap:.75rem; flex-wrap:wrap;">
                    @if ($this->can('generate_payrolls_period') && $pending > 0)
                        <x-filament::button icon="heroicon-o-document-plus" wire:click="startBatchGeneration" wire:loading.attr="disabled" wire:target="startBatchGeneration">
                            {{ $existing > 0 ? 'Continuar generando' : 'Generar recibos' }}
                        </x-filament::button>
                    @elseif (! $this->can('generate_payrolls_period'))
                        <p style="margin:0; font-size:.875rem;">No se tiene permiso para generar recibos.</p>
                    @endif
                    @if ($existing === 0)
                        <x-filament::button color="gray" wire:click="goTo('simulate')">Volver a la simulación</x-filament::button>
                    @endif
                </div>
            @endif
        </x-filament::section>
    @endif

    {{-- Paso 5: revisar, aprobar, pagar el efectivo y cerrar --}}
    @if (in_array($step, ['generate', 'review'], true) && $period && $period->status !== 'draft')
        @php($review = $this->review())
        @php($money = fn ($v) => 'Gs. '.number_format((float) $v, 0, ',', '.'))
        @php($labels = \App\Models\Payroll::getStatusLabels())
        @php($closed = $period->status === 'closed')

        @if ($batchRunning)
            <x-filament::section heading="Generando recibos">
                {{ $this->batchProgress() }}
            </x-filament::section>
        @endif

        <x-filament::section :heading="$closed ? '5. Planilla cerrada' : '5. Revisar y cerrar la planilla'"
            :description="$closed ? 'La planilla ya está cerrada. Para modificarla hay que reabrirla desde su pantalla.' : 'Aprobar los recibos, pagar el efectivo y cerrar la planilla.'">
            @if ($this->regenProgress())
                <div style="margin-bottom:1rem;">{{ $this->regenProgress() }}</div>
            @endif

            <ul style="margin:0 0 1rem; padding-left:1.25rem;">
                @foreach ($review['summary'] as $status => $row)
                    <li><strong>{{ $row['count'] }}</strong> {{ $labels[$status] ?? $status }} · neto {{ $money($row['net']) }}</li>
                @endforeach
            </ul>

            @if ($review['close_blockers'] && ! $closed)
                <p style="margin:0 0 1rem; font-size:.875rem;">Para cerrar falta resolver: {{ $review['close_blockers'] }}.</p>
            @endif

            @if (! $closed)
                <div style="display:flex; gap:.75rem; flex-wrap:wrap;">
                    @if ($review['drafts'] > 0 && $this->can('approve_payroll'))
                        <x-filament::button icon="heroicon-o-check-circle" color="success" wire:click="approveAll"
                            wire:confirm="{{ $this->approveDescription() }}" wire:loading.attr="disabled" wire:target="approveAll">
                            Aprobar todos
                        </x-filament::button>
                    @endif
                    @if ($review['cash'] > 0 && $this->can('mark_paid_payroll'))
                        <x-filament::button icon="heroicon-o-banknotes" color="success" wire:click="markCashPaid"
                            wire:confirm="Se marcarán como pagados {{ $review['cash'] }} recibo(s) aprobados en efectivo."
                            wire:loading.attr="disabled" wire:target="markCashPaid">
                            Marcar efectivo como pagado
                        </x-filament::button>
                    @endif
                    @if ($this->can('close_payroll_period') && ! $review['close_blockers'])
                        <x-filament::button icon="heroicon-o-lock-closed" color="danger" wire:click="closePeriod"
                            wire:confirm="{{ $this->closeDescription() }}" wire:loading.attr="disabled" wire:target="closePeriod">
                            Cerrar planilla
                        </x-filament::button>
                    @endif
                    @if ($this->regenerableCount() > 0 && $this->can('regenerate_payroll') && $period->status === 'processing')
                        <x-filament::button icon="heroicon-o-arrow-path" color="warning" wire:click="startRegeneration"
                            wire:confirm="Se recalcularán los {{ $this->regenerableCount() }} recibos en borrador (percepciones, deducciones, horas extra, ausencias y cuotas). Los aprobados y pagados no se tocan."
                            wire:loading.attr="disabled" wire:target="startRegeneration,regenerateNext">
                            Regenerar borradores
                        </x-filament::button>
                    @endif
                    <x-filament::button tag="a" color="gray" :href="$this->periodUrl()" icon="heroicon-o-arrow-top-right-on-square">
                        Abrir la planilla
                    </x-filament::button>
                </div>
            @else
                <x-filament::button tag="a" color="gray" :href="$this->periodUrl()" icon="heroicon-o-arrow-top-right-on-square">Abrir la planilla</x-filament::button>
            @endif
        </x-filament::section>

        @php($bank = $this->bank())
        @if (! $closed && ($bank['summary']['eligible'] > 0 || $bank['batches']->isNotEmpty()))
            <x-filament::section heading="Pago por banco" description="Los recibos aprobados por transferencia entran en un lote; el TXT se descarga y se sube al banco.">
                @if ($bank['summary']['eligible'] > 0)
                    <p style="margin:0 0 .75rem; font-size:.875rem;">
                        <strong>{{ $bank['summary']['eligible'] }}</strong> recibo(s) por transferencia sin lote · total {{ $money($bank['summary']['total']) }}.
                    </p>

                    @if (count($bank['companies']) > 1)
                        <div style="margin-bottom:.75rem; max-width:20rem;">
                            <label style="font-size:.875rem;">Empresa del lote</label>
                            <x-filament::input.wrapper>
                                <x-filament::input.select wire:model.live="bankCompanyId">
                                    <option value="">Seleccionar</option>
                                    @foreach ($bank['companies'] as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </div>
                    @endif

                    @if ($bank['missing'] !== [])
                        <p style="margin:0 0 .5rem; font-size:.875rem;"><strong>{{ count($bank['missing']) }}</strong> empleado(s) sin cuenta bancaria principal activa: no se puede crear el lote hasta cargarla.</p>
                        <ul style="margin:0 0 .75rem; padding-left:1.25rem; font-size:.875rem;">
                            @foreach ($bank['missing'] as $row)
                                <li>{{ $row['name'] }} (CI {{ $row['ci'] }})</li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($this->can('create_disbursement_batch') && $bank['missing'] === [])
                        <div style="display:flex; gap:.75rem; align-items:end; flex-wrap:wrap;">
                            <div>
                                <label style="font-size:.875rem;">Fecha de acreditación</label>
                                <x-filament::input.wrapper>
                                    <x-filament::input type="date" wire:model="bankDate" min="{{ today()->toDateString() }}" />
                                </x-filament::input.wrapper>
                            </div>
                            <x-filament::button icon="heroicon-o-building-library" wire:click="createBankBatch" wire:loading.attr="disabled" wire:target="createBankBatch"
                                wire:confirm="Se creará el lote con los recibos aprobados por transferencia sin lote.">
                                Crear lote
                            </x-filament::button>
                        </div>
                    @endif
                @endif

                @if ($bank['batches']->isNotEmpty())
                    <ul style="margin:1rem 0 0; padding-left:1.25rem; font-size:.875rem;">
                        @foreach ($bank['batches'] as $batch)
                            <li wire:key="batch-{{ $batch->id }}">
                                Lote #{{ $batch->id }} · {{ $batch->company?->name }} · {{ $batch->payrolls_count }} recibo(s) · {{ \App\Models\DisbursementBatch::getStatusLabel($batch->status) }}
                                · <a href="{{ $this->batchUrl($batch->id) }}" style="text-decoration:underline;">Abrir lote</a>
                                @if ($batch->isPending())
                                    · <a href="{{ route('disbursement-batches.txt', $batch) }}" style="text-decoration:underline;">Descargar TXT</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>
        @endif

        @php($delivery = $this->delivery())
        @if ($delivery['summary']['deliverable'] > 0)
            <x-filament::section heading="Entrega de recibos" description="Recibos aprobados en adelante: descargar para imprimir o enviar por correo a cada empleado.">
                @if ($this->sendProgress())
                    <div style="margin-bottom:1rem;">{{ $this->sendProgress() }}</div>
                @endif

                <p style="margin:0 0 .75rem; font-size:.875rem;">
                    <strong>{{ $delivery['summary']['deliverable'] }}</strong> recibo(s) entregables ·
                    {{ $delivery['summary']['sent'] }} enviados por correo ·
                    {{ $delivery['summary']['pending'] }} sin enviar
                    @if ($delivery['summary']['no_email'] > 0) · {{ $delivery['summary']['no_email'] }} sin correo válido @endif
                    @if ($delivery['summary']['failed'] > 0) · {{ $delivery['summary']['failed'] }} con error de envío @endif
                </p>

                <div style="display:flex; gap:.75rem; flex-wrap:wrap;">
                    <x-filament::button tag="a" color="gray" icon="heroicon-o-archive-box-arrow-down" :href="route('payroll-receipts.zip', $period)">
                        Descargar ZIP con los PDF
                    </x-filament::button>
                    <x-filament::button tag="a" color="gray" icon="heroicon-o-printer" :href="route('payroll-receipts.pdf', $period)" target="_blank">
                        PDF único para imprimir
                    </x-filament::button>

                    @if ($this->can('update_payroll'))
                        @if ($delivery['mail'])
                            <x-filament::button icon="heroicon-o-envelope" wire:click="startReceiptSending(false)" wire:loading.attr="disabled" wire:target="startReceiptSending,sendNextReceipts"
                                wire:confirm="Se enviará el recibo por correo a quienes todavía no lo recibieron. Cada empleado recibe su PDF.">
                                Enviar por correo
                            </x-filament::button>
                            @if ($delivery['summary']['sent'] > 0)
                                <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="startReceiptSending(true)" wire:loading.attr="disabled" wire:target="startReceiptSending,sendNextReceipts"
                                    wire:confirm="Se volverá a enviar el recibo a TODOS, incluidos quienes ya lo recibieron.">
                                    Reenviar a todos
                                </x-filament::button>
                            @endif
                        @else
                            <span style="font-size:.875rem; align-self:center;">El envío por correo requiere configurar el correo en Configuración general.</span>
                        @endif
                    @endif
                </div>

                @if ($delivery['problems']->isNotEmpty())
                    <ul style="margin:1rem 0 0; padding-left:1.25rem; font-size:.875rem;">
                        @foreach ($delivery['problems'] as $payroll)
                            <li wire:key="delivery-{{ $payroll->id }}">
                                {{ $payroll->employee?->full_name }} (CI {{ $payroll->employee?->ci }}):
                                {{ $payroll->email_status === 'no_email' ? 'sin correo válido en la ficha' : 'error de envío' }}
                                @if ($payroll->email_status === 'failed' && $payroll->email_error) · {{ $payroll->email_error }} @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>
        @endif

        @if ($review['low_net'] !== [])
            <x-filament::section heading="Netos bajos o negativos" description="Quedan en borrador: «Aprobar todos» no los aprueba. Revisar cada recibo y aprobarlo a mano.">
                <ul style="margin:0; padding-left:1.25rem;">
                    @foreach ($review['low_net'] as $row)
                        <li wire:key="low-{{ $row['id'] }}">
                            <a href="{{ $this->payrollUrl($row['id']) }}" style="text-decoration:underline;">{{ $row['name'] }}</a> (CI {{ $row['ci'] }})
                            · {{ $row['level'] === 'negative' ? 'neto negativo' : 'neto bajo' }}: <strong>{{ $money($row['net']) }}</strong>
                            @if ($row['top_deductions'] !== [])
                                · mayores deducciones:
                                {{ collect($row['top_deductions'])->map(fn ($d) => $d['description'].' '.$money($d['amount']))->implode(', ') }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endif

        @if ($review['missing'] !== [])
            <x-filament::section heading="Empleados sin recibo" description="Deberían tener recibo en esta planilla y no se generó. Volver a generar o revisar su contrato.">
                <ul style="margin:0; padding-left:1.25rem;">
                    @foreach ($review['missing'] as $row)
                        <li>{{ $row['name'] }} (CI {{ $row['ci'] }})</li>
                    @endforeach
                </ul>
                @if (! $closed && $this->can('generate_payrolls_period'))
                    <div style="margin-top:1rem;">
                        <x-filament::button icon="heroicon-o-document-plus" wire:click="startBatchGeneration" wire:loading.attr="disabled" wire:target="startBatchGeneration">
                            Generar los que faltan
                        </x-filament::button>
                    </div>
                @endif
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
