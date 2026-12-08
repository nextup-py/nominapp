{{-- Cuerpo del recibo de un empleado. Variables requeridas: $payroll, $mode y los datos de la empresa ($companyLogo, $companyName, $companyRuc, $companyAddress, $companyPhone, $companyEmail, $employerNumber, $city). --}}
    @php
        $freqLabels = ['monthly' => 'Mensual', 'biweekly' => 'Quincenal', 'weekly' => 'Semanal'];
        $perceptionTypeLabels = ['salary' => 'Salariales', 'viaticos' => 'Viáticos', 'subsidy' => 'Subsidios', 'other' => 'Otros'];
        $deductionTypeLabels  = ['legal' => 'Legales', 'judicial' => 'Judiciales', 'voluntary' => 'Voluntarias'];
        $perceptions = $payroll->items->where('type', 'perception');
        $deductions  = $payroll->items->where('type', 'deduction');
        $balanceLines = $payroll->balanceLines();
        $isDayLaborer = $payroll->employee->employment_type === 'day_laborer';
        $perceptionGroups = $perceptions->groupBy('perception_type');
        $groupOrder = ['salary', 'other', 'viaticos', 'subsidy', null];
        $sortedGroups = collect($groupOrder)
            ->filter(fn($k) => $perceptionGroups->has($k))
            ->mapWithKeys(fn($k) => [$k => $perceptionGroups->get($k)]);
        $perceptionGroups->each(function($items, $key) use (&$sortedGroups, $groupOrder) {
            if (!in_array($key, $groupOrder, true)) {
                $sortedGroups->put($key, $items);
            }
        });
        $showGroups = $sortedGroups->count() > 1;
        $deductionGroups = $deductions->groupBy('deduction_type');
        $deductionGroupOrder = ['legal', 'judicial', 'voluntary', null];
        $sortedDeductionGroups = collect($deductionGroupOrder)
            ->filter(fn($k) => $deductionGroups->has($k))
            ->mapWithKeys(fn($k) => [$k => $deductionGroups->get($k)]);
        $deductionGroups->each(function($items, $key) use (&$sortedDeductionGroups, $deductionGroupOrder) {
            if (!in_array($key, $deductionGroupOrder, true)) {
                $sortedDeductionGroups->put($key, $items);
            }
        });
        $showDeductionGroups = $sortedDeductionGroups->count() > 1;
    @endphp

    @if ($mode === 'print')
        {{-- Landscape: COPIA EMPLEADO | línea de corte vertical | COPIA EMPRESA --}}
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                @foreach (['COPIA EMPLEADO', 'COPIA EMPRESA'] as $copyLabel)
                    <td style="width: 50%; vertical-align: top; padding: 9mm 11mm 7mm 11mm; {{ ! $loop->last ? 'border-right: 1px dashed #888;' : '' }}">
                        @include('pdf._payroll-copy')
                    </td>
                @endforeach
            </tr>
        </table>
    @else
        {{-- Portrait: copia única para el empleado --}}
        @php $copyLabel = 'COPIA EMPLEADO'; @endphp
        <div style="padding: 12mm 16mm 8mm 16mm;">
            @include('pdf._payroll-copy')
        </div>
    @endif
