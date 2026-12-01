<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Constancias de entrega en efectivo #{{ $sheet->id }}</title>
    <style>
        @page { size: A4 {{ $orientation }}; margin: 0; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; font-size: 10px; line-height: 1.5; }
        .page-break { page-break-after: always; }
        table.copies { width: 100%; border-collapse: collapse; }
        table.copies td { width: 50%; vertical-align: top; padding: 10mm 9mm; }
        td.cut { border-right: 1px dashed #888; }
        .copy-label { text-align: right; font-size: 8px; text-transform: uppercase; margin-bottom: 4px; }
        .company-header { text-align: center; margin-bottom: 12px; padding-bottom: 8px; border-bottom: 1px solid #000; }
        .company-logo { max-height: 36px; max-width: 110px; margin-bottom: 4px; }
        .company-name { font-size: 13px; font-weight: bold; text-transform: uppercase; margin-bottom: 2px; }
        .company-info { font-size: 9px; }
        .title { text-align: center; font-size: 12px; font-weight: bold; text-transform: uppercase; margin: 12px 0 10px 0; }
        .row { margin-bottom: 4px; }
        .amount { font-size: 14px; font-weight: bold; margin: 10px 0; }
        .text { margin: 10px 0 30px 0; text-align: justify; }
        .signature-line { border-top: 1px solid #000; margin: 38px 25px 4px 25px; padding-top: 4px; text-align: center; font-size: 10px; font-weight: bold; }
        .signature-sub { text-align: center; font-size: 9px; }
    </style>
</head>

<body>
    @foreach ($sheet->items->sortBy(fn ($i) => $i->employee?->last_name.' '.$i->employee?->first_name) as $item)
        <table class="copies">
            <tr>
                @foreach (['Copia empleado', 'Copia empresa'] as $copyLabel)
                    <td @class(['cut' => $loop->first])>
                        <div class="copy-label">{{ $copyLabel }}</div>
                        <div class="company-header">
                            @if ($companyLogo)
                                <img src="{{ $companyLogo }}" alt="Logo" class="company-logo">
                            @endif
                            <div class="company-name">{{ $sheet->company->name }}</div>
                            <div class="company-info">@if ($sheet->company->ruc)RUC: {{ $sheet->company->ruc }}@endif</div>
                        </div>

                        <div class="title">Constancia de entrega en efectivo</div>

                        <div class="row"><strong>Empleado:</strong> {{ $item->employee?->full_name }}</div>
                        <div class="row"><strong>CI:</strong> {{ $item->employee?->ci }}</div>
                        <div class="row"><strong>Concepto:</strong> {{ $item->concept }}</div>
                        <div class="row"><strong>Fecha:</strong> {{ $sheet->payment_date->format('d/m/Y') }}</div>
                        <div class="amount">Gs. {{ number_format((float) $item->amount, 0, ',', '.') }}</div>

                        <p class="text">
                            Recibí de {{ $sheet->company->name }} la suma indicada, en efectivo y a mi entera conformidad,
                            por el concepto detallado.
                        </p>

                        <div class="signature-line">Firma del empleado</div>
                        <div class="signature-sub">Aclaración y CI</div>
                    </td>
                @endforeach
            </tr>
        </table>
        @unless ($loop->last)
            <div class="page-break"></div>
        @endunless
    @endforeach
</body>

</html>
