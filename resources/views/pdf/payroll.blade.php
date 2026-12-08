<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Recibo de Salario #{{ $payroll->id }}</title>
    @include('pdf._payroll-styles')
</head>

<body>
    @include('pdf._payroll-body')
</body>

</html>
