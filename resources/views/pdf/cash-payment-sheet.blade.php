<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Planilla de entrega en efectivo #{{ $sheet->id }}</title>
    <style>
        @page { size: A4 {{ $orientation }}; margin: 0; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; font-size: 10px; line-height: 1.5; padding: 15mm 15mm; }
        .company-header { text-align: center; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px solid #000; }
        .company-logo { max-height: 40px; max-width: 120px; margin-bottom: 6px; }
        .company-name { font-size: 14px; font-weight: bold; text-transform: uppercase; margin-bottom: 3px; }
        .company-info { font-size: 9px; }
        .title { text-align: center; font-size: 13px; font-weight: bold; text-transform: uppercase; margin: 14px 0 4px 0; }
        .subtitle { text-align: center; font-size: 10px; margin-bottom: 14px; }
        table.items { width: 100%; border-collapse: collapse; }
        table.items th { border-bottom: 1px solid #000; padding: 5px 4px; font-size: 9px; text-transform: uppercase; text-align: left; }
        table.items td { border-bottom: 1px solid #ccc; padding: 9px 4px; vertical-align: bottom; }
        .num { text-align: right; }
        .sign-col { width: 28%; }
        .total-row td { border-top: 1px solid #000; border-bottom: none; font-weight: bold; padding-top: 7px; }
        .signature-section { margin-top: 45px; display: table; width: 100%; }
        .signature-item { display: table-cell; width: 50%; text-align: center; padding: 0 25px; }
        .signature-line { border-top: 1px solid #000; margin-bottom: 5px; padding-top: 5px; }
        .signature-label { font-size: 10px; font-weight: bold; }
        .footer { margin-top: 30px; text-align: center; font-size: 8px; border-top: 1px solid #ccc; padding-top: 8px; }
    </style>
</head>

<body>
    {{-- Encabezado de la empresa --}}
    <div class="company-header">
        @if ($companyLogo)
            <img src="{{ $companyLogo }}" alt="Logo" class="company-logo">
        @endif
        <div class="company-name">{{ $sheet->company->name }}</div>
        <div class="company-info">
            @if ($sheet->company->ruc)RUC: {{ $sheet->company->ruc }}@endif
            @if ($sheet->company->address) | {{ $sheet->company->address }}@endif
        </div>
    </div>

    <div class="title">Planilla de entrega de pagos en efectivo</div>
    <div class="subtitle">
        {{ $typeLabel }}@if ($sheet->period) - {{ $sheet->period->name }}@endif
        | Fecha de pago: {{ $sheet->payment_date->format('d/m/Y') }}
        | Planilla N.° {{ $sheet->id }}
    </div>

    {{-- Renglones --}}
    <table class="items">
        <thead>
            <tr>
                <th>N.°</th>
                <th>Empleado</th>
                <th>CI</th>
                <th>Concepto</th>
                <th class="num">Monto (Gs.)</th>
                <th class="sign-col">Firma</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sheet->items->sortBy(fn ($i) => $i->employee?->last_name.' '.$i->employee?->first_name) as $item)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $item->employee?->full_name }}</td>
                    <td>{{ $item->employee?->ci }}</td>
                    <td>{{ $item->concept }}</td>
                    <td class="num">{{ number_format((float) $item->amount, 0, ',', '.') }}</td>
                    <td class="sign-col"></td>
                </tr>
            @endforeach
            <tr class="total-row">
                <td colspan="4">Total ({{ $sheet->items->count() }} pagos)</td>
                <td class="num">{{ number_format($sheet->total(), 0, ',', '.') }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

    @if ($sheet->notes)
        <p style="margin-top: 12px;"><strong>Notas:</strong> {{ $sheet->notes }}</p>
    @endif

    {{-- Firmas --}}
    <div class="signature-section">
        <div class="signature-item">
            <div class="signature-line"><span class="signature-label">Entregó</span></div>
        </div>
        <div class="signature-item">
            <div class="signature-line"><span class="signature-label">Controló</span></div>
        </div>
    </div>

    <div class="footer">
        Generado el {{ now()->format('d/m/Y H:i') }}@if ($sheet->createdBy) por {{ $sheet->createdBy->name }}@endif
    </div>
</body>

</html>
