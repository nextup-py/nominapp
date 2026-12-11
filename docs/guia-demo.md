# Guía para presentar la demo

Recorrido corto para quien presenta Nominapp con la demo cargada. Los datos son ficticios y se rearman con `DemoSeeder` (borra todo) o se completan sin borrar con `php artisan db:seed --class=DemoScenariosSeeder` (es idempotente: correrlo de nuevo no duplica).

## Usuarios

Todos los usuarios por rol usan la contraseña de `DEMO_USERS_PASSWORD` (por defecto `DemoNominapp2026`).

| Usuario | Rol | Qué mostrar |
|---|---|---|
| `rrhh@demo.nextup.com.py` | RRHH | Empleados, asistencia, licencias, amonestaciones |
| `nomina@demo.nextup.com.py` | Contador/Nómina | Preparación de nómina, créditos, pagos, reportes |
| `jefe@demo.nextup.com.py` | Jefe de equipo | Mi equipo y pedidos de horas extra |
| `soporte@demo.nextup.com.py` | Soporte TI | Terminales y salud del sistema |
| `lectura@demo.nextup.com.py` | Solo Lectura | Que no puede modificar nada |

## Recorrido sugerido

1. **Asistencia hoy:** Monitor en vivo y Por resolver (jornadas sin salida, fallos de marcación). `demo:refresh` mantiene vigente el día de hoy.
2. **Preparación de nómina** (Nóminas): cinco empleados «Caso» con un problema cada uno (sin contrato, salario en cero, bajo el mínimo, sin IPS, débito sin cuenta).
3. **Créditos:** un préstamo entregado con 2 cuotas vencidas (reporte «Saldo de préstamos»), adelantos entregados sin descontar (reporte «Adelantos sin descontar») y retiros de mercadería armados desde el catálogo de productos.
4. **Licencias y amonestaciones:** licencias pendiente, aprobada, rechazada y anulada; amonestaciones con suspensión, un reincidente y una anulada (reporte «Amonestaciones»).
5. **Liquidación y aguinaldo:** una liquidación calculada con más de una semana sin cerrar (aviso semanal) y devengado cargado a mano para meses sin nómina.
6. **Calendario y horas extra:** un día especial de temporal (las llegadas tarde de ese día no cuentan), un feriado de solo algunas sucursales y pedidos de horas extra en tres estados.
7. **Cobros:** «Rechazos del banco» con dos renglones por reintentar o pagar en efectivo, y una planilla en «Pagos en efectivo» pendiente de firma.
8. **Saldos:** un embargo judicial en cuotas (reporte «Saldos de deducciones») y un bono en cuotas.

> Los casos de nómina real (recibos, simulación) dependen de los recibos que ya trae `DemoSeeder`; las aplicaciones de saldo se enlazan a esos recibos.
