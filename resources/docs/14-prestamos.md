# Préstamos

El módulo de préstamos permite otorgar créditos a empleados con descuento automático en cuotas mensuales a través de la nómina. Soporta préstamos sin interés y con interés con amortización francesa.

## Estados de un préstamo

| Estado | Descripción |
|--------|-------------|
| **Pendiente** | Creado, aún no revisado. Puede editarse, aprobarse, rechazarse o cancelarse. |
| **Aprobado** | Aprobado por el administrador. Pendiente de entrega del dinero al empleado. |
| **Desembolsado** | El dinero fue entregado al empleado. Las cuotas se descuentan en la próxima nómina. |
| **Pagado** | Todas las cuotas fueron saldadas. Estado final automático. |
| **Rechazado** | Rechazado por el administrador. Estado final. |
| **Cancelado** | Cancelado antes de entregarse. Estado final. |

## Ciclo de vida y acciones

```
Pendiente → Aprobado → Desembolsado → Pagado (automático)
          ↘ Rechazado
          ↘ Cancelado
Aprobado  → Cancelado
```

**Desde Pendiente:**
- **Aprobar** — valida los límites configurados y genera el plan de cuotas. El préstamo queda en espera de la entrega del dinero.
- **Rechazar** — rechaza la solicitud. **El motivo es obligatorio** y el sistema guarda quién rechazó y cuándo (sección **Rechazo** del detalle y pestaña Historial). Los préstamos rechazados antes de este registro muestran «Sin registro».
- **Cancelar** — cancela la solicitud sin efecto en la nómina.

**Desde Aprobado:**
- **Marcar Entregado** — confirma que el dinero llegó al empleado y pasa el préstamo a **Desembolsado**. A partir de este momento el sistema comienza a descontar las cuotas en cada nómina. Se puede adjuntar el **comprobante de entrega** (PDF o imagen de hasta 5 MB); es opcional. El sistema guarda la fecha y quién lo marcó (sección **Entrega** del detalle). El comprobante se guarda en un almacenamiento privado y solo lo abre quien puede ver el préstamo.
- **Cancelar** — cancela el préstamo antes de entregar el dinero. Si ya está en un lote de pago bancario no se puede cancelar: primero hay que retirarlo del lote; las cuotas generadas se anulan. **El motivo es obligatorio** y el sistema guarda quién canceló y cuándo (sección **Cancelación** del detalle y pestaña Historial). Los préstamos cancelados antes de este registro muestran «Sin registro».

**Desde Desembolsado:**
- Sin acciones de mutación. El préstamo sigue su curso hasta ser saldado.

> El préstamo pasa a **Pagado** automáticamente al procesar en nómina la última cuota pendiente.

En el detalle del préstamo, **Aprobar** o **Marcar como Entregado** (según el estado) y **Editar** quedan a la vista; **Descargar PDF**, **Rechazar** y **Cancelar** (en rojo, al final) están en el menú **Más acciones**. En el listado, cada fila deja visibles **Aprobar** o **Marcar Entregado** y agrupa **Cambiar método de pago**, **Rechazar** y **Descargar PDF** en el menú de tres puntos.

![Detalle de un préstamo aprobado](/docs-images/14-prestamo-detalle.png)

## Crear un préstamo

1. Ir a **Créditos → Préstamos**
2. Clic en **Nuevo Préstamo**
3. Completar los campos:

| Campo | Descripción |
|-------|-------------|
| **Empleado** | Empleado que solicita el préstamo. |
| **Monto total** | Capital del préstamo en Gs. |
| **Cantidad de cuotas** | Número de cuotas mensuales (máximo configurable en Ajustes). |
| **Tasa de interés anual** | Porcentaje anual. Dejar en 0 para un préstamo sin interés. |
| **Días hasta la primera cuota** | Ver nota abajo. |
| **Motivo** | Descripción de la razón del préstamo (opcional). |
| **Notas** | Observaciones internas (opcional). |

> **Cuota estimada:** el sistema calcula y muestra la cuota en tiempo real mientras se completan los campos, antes de guardar.

### Días hasta la primera cuota

Este campo define cuántos días después de la **aprobación** vence la primera cuota. Por ejemplo:

- Si el préstamo se aprueba el 1 de junio y los días son **30**, la primera cuota vence el 1 de julio.
- Las cuotas siguientes vencen cada 30 días a partir de la primera.

El valor por defecto se configura en **Ajustes → Nómina** (`Días hasta la primera cuota`). Se puede ajustar individualmente por préstamo al momento de crearlo.

## Cuotas y descuento en nómina

Las cuotas se generan automáticamente al **aprobar** el préstamo. Sin embargo, el descuento en nómina solo ocurre una vez que el préstamo pasa al estado **Desembolsado** — un préstamo aprobado pero no desembolsado **no** genera deducción.

Al generar la nómina de un período, el sistema incluye automáticamente las cuotas pendientes que vencen hasta el último día del período, **incluidas las vencidas de períodos anteriores que nunca se descontaron** (por ejemplo, de meses en que no se generó nómina). Se descuentan juntas en esa nómina. No es necesario agregarlas manualmente.

En el paso **Verificar** del generador de salarios aparecen dos avisos informativos: las cuotas vencidas de períodos anteriores que se cobrarán, y los empleados cuyas cuotas de la nómina superan el tope legal del salario. El sistema solo avisa: RR.HH. decide si corresponde ajustar algo antes de generar.

> Si se elimina un recibo en borrador, sus cuotas vuelven a quedar pendientes y el saldo del préstamo se restaura (un préstamo que había quedado **Pagado** vuelve a **Desembolsado**).

Los vencimientos se calculan el mismo día de cada mes desde la primera cuota; si el mes no tiene ese día (por ejemplo, el 31), la cuota vence el último día del mes sin arrastrar el corrimiento a las siguientes.

Para ver el detalle de cuotas, abrir el préstamo y revisar la sección **Cuotas**. Cada cuota muestra:

| Campo | Descripción |
|-------|-------------|
| **N.° de cuota** | Ej: "Cuota 3/12" |
| **Monto total** | Capital + interés de esa cuota |
| **Capital** | Porción que reduce el saldo del préstamo |
| **Interés** | Porción correspondiente a la tasa pactada |
| **Fecha de vencimiento** | Fecha en que la cuota cae en la nómina |
| **Estado** | Pendiente, Pagada o Cancelada |

## Interés y amortización francesa

Cuando se ingresa una **tasa de interés anual** mayor a 0, el sistema usa el método de amortización francesa (cuota fija mensual): la cuota total es constante en todas las cuotas, pero la proporción entre capital e interés cambia — al inicio se paga más interés y al final más capital.

**Fórmula de cuota (PMT):**

```
r = tasa_anual / 100 / 12   (tasa mensual)
PMT = Capital × r × (1+r)^n / ((1+r)^n - 1)
```

Donde `n` es la cantidad de cuotas. Con tasa 0%, la cuota es simplemente `Capital / n`.

> La última cuota puede diferir levemente de las anteriores para absorber el redondeo acumulado.

## Contrato de préstamo en PDF

Desde la vista del préstamo, el botón **Descargar PDF** genera el contrato del préstamo listo para imprimir o archivar. Disponible en los estados **Aprobado**, **Desembolsado** y **Pagado**.

## Reporte de Préstamos

Ir a **Reportes → Reporte de Préstamos** para ver todos los préstamos de la empresa en una sola tabla, con saldo pendiente y cuota mensual calculados.

**Columnas:** Empleado, CI, Empresa, Sucursal, Monto, Cuotas, Cuota Mensual, Saldo Pendiente, Método de pago, Estado, Fecha de Otorgamiento, Aprobado por.

**Filtros:** Estado, Empresa, Sucursal, Empleado, Método de pago, Período (fecha de otorgamiento).

**Exportar:** solo a **Excel** (con selector de columnas) — este reporte no ofrece exportación a PDF; para el contrato en PDF de un préstamo individual usar **Descargar PDF** desde su vista de detalle.

![Reporte de Préstamos](/docs-images/14-reporte-prestamos.png)

## Reporte «Saldo de préstamos»

Ir a **Reportes → Saldo de préstamos** para ver cuánto debe cada empleado de préstamos ya entregados (estado **Desembolsado**) y qué cuotas ya vencieron sin descontarse.

**Columnas:** Empleado, Sucursal, Cuotas pendientes, Saldo pendiente, Cuotas vencidas, Monto vencido y Próximo vencimiento. Al abrir a un empleado se ven sus préstamos y el detalle de cada cuota vencida con los días de atraso.

**Filtros:** Empresa (solo si hay más de una activa), Sucursal, Método de pago, **Solo con cuotas vencidas** y búsqueda por nombre o CI.

> Una cuota está **vencida** cuando su fecha es anterior a hoy y todavía no se descontó. La nómina cobra las cuotas vencidas junto con las del período, así que este reporte permite ver cuánto se va a descontar de una sola vez antes de generar.

**Exportar:** botón **Exportar a Excel**, con las hojas **Resumen** (una fila por empleado) y **Detalle** (una cuota pendiente por fila, con el indicador de vencida). Respeta los filtros elegidos. Lo ve quien puede ver Préstamos.

## Límites y validaciones

### Límite de cuota por salario (Art. 245 CLT)

La cuota mensual no puede superar el porcentaje del salario definido en **Ajustes → Nómina** (`% máximo de cuota sobre salario`). El sistema lo valida al aprobar el préstamo y muestra un error si la cuota calculada supera ese límite.

> Por defecto el límite es del **25%** del salario mensual bruto, conforme al Art. 245 del Código Laboral.

### Límites configurables (Ajustes → Nómina)

| Parámetro | Descripción |
|-----------|-------------|
| **Monto máximo** | Importe máximo que puede tener un préstamo (Gs.) |
| **Cuotas máximas** | Cantidad máxima de cuotas permitidas |
| **Tasa de interés máxima** | Tasa anual máxima que se puede ingresar (%) |
| **% máximo de cuota sobre salario** | Límite de la cuota como porcentaje del salario |
| **Días hasta la primera cuota** | Valor por defecto al crear un préstamo |

### Un préstamo activo por empleado

Un empleado solo puede tener un préstamo en estado **Pendiente**, **Aprobado** o **Desembolsado** a la vez. El sistema bloquea la creación de un segundo préstamo si ya existe uno activo.

### Eliminar un préstamo

**Eliminar** solo está disponible para préstamos **Pendientes**, **Rechazados** o **Cancelados** que nunca tuvieron cuotas descontadas ni lote bancario. Un préstamo aprobado se **cancela** (no se borra) y uno con cuotas ya descontadas se conserva como historial.
