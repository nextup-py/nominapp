<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Recibos de salario</title>
    @include('pdf._payroll-styles')
</head>

<body>
    {{-- Un recibo por página (o por hoja en modo print); cada uno trae sus datos de empresa --}}
    @foreach ($receipts as $receipt)
        <div @if (! $loop->last) style="page-break-after: always;" @endif>
            @include('pdf._payroll-body', $receipt)
        </div>
    @endforeach
</body>

</html>
