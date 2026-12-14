# Retiros de Mercadería

Un retiro de mercadería es una compra a crédito de productos del catálogo del empleador. El monto total se descuenta en cuotas mensuales iguales directamente en la nómina, sin interés.

A diferencia de los préstamos, un empleado puede tener varios retiros activos al mismo tiempo.

## Estados de un retiro

| Estado | Descripción |
|--------|-------------|
| **Pendiente** | Creado, con productos cargados. Puede editarse, aprobarse o rechazarse. |
| **Aprobado** | Aprobado, con cuotas generadas. Los descuentos se aplican automáticamente en nómina. |
| **Pagado** | Todas las cuotas fueron descontadas. Estado final. |
| **Rechazado** | Rechazado por el administrador. Estado final. |
| **Cancelado** | Cancelado luego de aprobado, antes de completarse (solo si no hay cuotas ya descontadas). Estado final. |

> **Cancelar solo está disponible desde Aprobado**, no desde Pendiente — un retiro pendiente se gestiona con Aprobar o Rechazar. Editar y Eliminar sí están disponibles mientras está Pendiente.

## Crear un retiro

1. Ir a **Créditos → Retiros de Mercadería**
2. Clic en **Nuevo Retiro**
3. Completar:
   - **Empleado** (solo empleados activos)
   - **Cantidad de Cuotas**
   - **Separación entre cuotas** — **Mensual** (el mismo día de cada mes; el día 31 pasa al último día de los meses cortos), **Cada 30 días** o **Quincenal** (cada 15 días). Viene precargada con el valor de Configuración de nómina.
   - **Primer vencimiento** — **En X días desde la aprobación** (precargado con el valor configurado) o **En una fecha exacta** (desde hoy y hasta un año). Si la fecha ya pasó al aprobar, la primera cuota vence el día de la aprobación.
   - **Notas** (opcional)
4. Guardar

> El empleado y la cantidad de cuotas **no se pueden modificar** una vez creado el retiro. El primer vencimiento y la separación entre cuotas sí se pueden cambiar mientras el retiro esté **Pendiente**: las cuotas se generan al aprobar, y el cambio queda en el historial. Los retiros importados desde Excel usan separación mensual.

## Importar retiros desde Excel

Para cargar muchos retiros juntos (por ejemplo, los que Macro ya tiene en una planilla): **Créditos → Retiros de Mercadería → Importar desde Excel** (requiere permiso para crear retiros).

1. Clic en **Descargar plantilla** y completarla con **una fila por producto**. Columnas: **Nº de retiro**, **CI**, **Código**, **Producto**, **Precio (Gs.)**, **Cantidad**, **Cuotas**, **Primera cuota (dd/mm/aaaa)** (opcional) y **Notas** (opcional).
2. Las filas con el mismo **Nº de retiro** y la misma **CI** forman un solo retiro con varios productos. Las cuotas y la fecha de primera cuota deben ser iguales en todas las filas del retiro.
3. Subir el archivo y clic en **Ver vista previa**. Todavía no se guarda nada: cada retiro aparece con su total, sus productos y, si corresponde, sus errores o avisos.
4. Clic en **Importar los retiros válidos**. Se crean en estado **Pendiente** y se aprueban después, uno por uno o en bloque desde el listado.

| Resultado en la vista previa | Qué pasa |
|---|---|
| Sin observaciones | Se importa. |
| **Error** (empleado inexistente, inactivo o sin contrato vigente; precio, cantidad o fecha inválidos; cuotas sobre el máximo; total sobre el monto máximo por retiro; primera cuota con fecha pasada) | No se importa; corregir el archivo y subirlo de nuevo. |
| **Aviso de posible duplicado** (ya hay un retiro pendiente o aprobado del mismo empleado por el mismo total) | No se importa salvo que se tilde **Importar igual**. |

Si se indica **Primera cuota**, el vencimiento de la primera cuota es esa fecha exacta cuando se apruebe el retiro (si para entonces ya pasó, se usa la fecha de aprobación); las demás cuotas siguen mes a mes. Sin fecha rigen los **Días hasta primera cuota** configurados.

## Catálogo de productos

En **Catálogos → Productos de mercadería** se mantiene la lista de productos con **código**, **producto**, **descripción**, **precio** y estado **Activo**. Se cargan a mano con **Nuevo producto** o en bloque con **Importar desde Excel**:

1. Clic en **Importar desde Excel** y descargar la plantilla (Código, Producto, Descripción, Precio).
2. Subir el archivo y revisar la **vista previa**: cada fila figura como Nuevo, Se actualiza (con el detalle del cambio de precio o nombre), Sin cambios o Error. Nada se guarda todavía.
3. **Importar los productos válidos** crea los nuevos y actualiza los existentes **por código**. Una descripción vacía en el archivo no borra la que ya tenía el producto.

Un producto que ya figura en retiros no se elimina: se **desactiva** y deja de ofrecerse, sin alterar lo ya retirado.

## Agregar productos

Después de crear el retiro, ir a la pestaña de productos para cargar los ítems:

1. Clic en **Agregar Producto**
2. Opcional: elegir un **Producto del catálogo** (se busca por código o nombre): completa código, nombre, descripción y precio, que siguen siendo editables. El ítem guarda su propio precio, así que un cambio posterior en el catálogo no modifica retiros ya cargados. Sin elegir del catálogo, el producto se escribe libre como siempre.
3. Ingresar o revisar:
   - **Código** — código interno libre (puede ser el código del catálogo)
   - **Nombre del Producto**
   - **Descripción** (opcional)
   - **Precio Unitario**
   - **Cantidad**
4. El **subtotal** se calcula automáticamente (precio × cantidad)
4. El **total del retiro** se actualiza automáticamente al guardar cada producto

> Los productos solo pueden editarse mientras el retiro esté en estado **Pendiente**.

## Ciclo de vida y acciones

**Desde Pendiente:**
- **Aprobar** — genera las cuotas y habilita el descuento en nómina. El monto de cada cuota es `total ÷ cantidad de cuotas`.
- **Rechazar** — rechaza el retiro; se puede registrar un motivo.
- **Editar** — disponible mientras el retiro sigue pendiente.

**Desde Aprobado:**
- **Cancelar** — cancela el retiro y anula las cuotas pendientes; **el motivo es obligatorio** y el sistema guarda quién canceló y cuándo (sección **Cancelación** del detalle y pestaña Historial). Solo disponible si ninguna cuota fue descontada aún en nómina.
- **Descargar PDF** — genera el documento del retiro con los productos y el plan de cuotas.
- **Subir comprobante firmado** — ver «Comprobante firmado».

> El retiro pasa a **Pagado** automáticamente al procesar en nómina la última cuota pendiente.

## Cuotas y descuento en nómina

Al generar la nómina de un período, el sistema incluye automáticamente como deducción las cuotas pendientes que vencen hasta el último día del período, **incluidas las vencidas de períodos anteriores que nunca se descontaron** (por ejemplo, de meses en que no se generó nómina). Se descuentan juntas en esa nómina. No es necesario agregarlas manualmente.

En el paso **Verificar** del generador de salarios aparece un aviso informativo con las cuotas de mercadería vencidas de períodos anteriores que se cobrarán. El sistema solo avisa: RR.HH. decide si corresponde ajustar algo antes de generar.

> Si se elimina un recibo en borrador, sus cuotas vuelven a quedar pendientes y el saldo del retiro se restaura.

Para ver el detalle de cuotas, abrir el retiro y revisar la pestaña de cuotas (solo lectura). Cada cuota muestra:
- Número de cuota (ej: "Cuota 3/12")
- Monto
- Fecha de vencimiento y, si corresponde, fecha de pago
- Estado: Pendiente, Pagada o Cancelada

La lista de cuotas también se puede exportar con el botón **Exportar a Excel**.

![Detalle de un retiro de mercadería](/docs-images/16-retiro-mercaderia.png)

## Documento PDF

Desde la vista del retiro aprobado o pagado, el botón **Descargar PDF** genera el documento con:
- Datos del empleado y la empresa
- Listado detallado de productos (código, nombre, precio, cantidad, subtotal)
- Resumen del pago (total, cuotas, monto por cuota, saldo pendiente)
- Plan de cuotas completo con fechas de vencimiento
- Declaración de conformidad del empleado y sección de firmas

Un retiro **pendiente** también tiene el botón **Imprimir vale**: genera el mismo documento (sin plan de cuotas, que se arma al aprobar) para que el empleado lo firme.

## Comprobante firmado

El vale firmado en papel se adjunta al retiro, pendiente, aprobado o pagado (no es obligatorio para aprobar):

1. Abrir el retiro y hacer clic en **Subir comprobante firmado**.
2. Elegir el archivo (PDF, JPG o PNG de hasta 5 MB; sirve una foto del celular) y **Guardar comprobante**.

Con el comprobante cargado aparece **Ver comprobante firmado** y la sección **Comprobante firmado** del detalle muestra quién lo subió y cuándo. **Reemplazar comprobante** sustituye el archivo anterior y el cambio queda en la pestaña Historial. El archivo se guarda en un almacenamiento privado: solo lo abre quien puede ver el retiro.

En el listado, la columna **Firmado** y el filtro **Comprobante firmado** (Con comprobante / Sin comprobante) permiten ubicar los retiros que todavía no tienen el vale. Subir, reemplazar y ver requieren el permiso de editar retiros (subir y reemplazar) o de verlos (ver).

## Listado y reporte

El listado principal tiene pestañas para filtrar rápido por estado (Todos, Pendientes, Aprobados, Pagados, Cancelados, Rechazados), con la cantidad de cada uno en el badge.

El botón **Ver Reporte** abre una pantalla de reporte aparte, con sus propios filtros y exportación, para análisis agregados de los retiros.

### Aprobar y rechazar en bloque

Para resolver varios retiros a la vez, seleccionar las filas del listado (por ejemplo, en la pestaña **Pendientes**) y usar el menú de acciones masivas:

- **Aprobar** — aprueba los retiros seleccionados que estén **Pendientes** y genera sus cuotas. Es lo mismo que aprobar de a uno.
- **Rechazar** — rechaza los seleccionados que estén **Pendientes**; el motivo es opcional y se guarda en las notas de cada retiro.

Al terminar, un aviso indica cuántos se procesaron, cuántos se omitieron por no estar Pendientes y, de los que no se pudieron aprobar (por ejemplo, un empleado sin contrato activo), el motivo de cada uno. Cada acción masiva solo aparece para quien tiene el permiso correspondiente (**Aprobar** o **Rechazar** retiro de mercadería).

> Un empleado con varias cuotas que vencen el mismo día tiene **una sola deducción por día** en su recibo, con la suma de esas cuotas.

Al aprobar un retiro, el cuadro de confirmación avisa si el empleado **ya tiene otros retiros aprobados** y cuánto suma su saldo.

### Saldo por empleado

**Reportes → Créditos → Saldo de mercadería por empleado** muestra una fila por empleado con retiros aprobados: cantidad de retiros, total retirado, **saldo**, cuotas pendientes, **próximo vencimiento** y **termina de pagar** (vencimiento de la última cuota pendiente). Se ordena por mayor saldo, se puede filtrar por sucursal y se exporta con **Exportar a Excel**. Es solo de consulta y la ven quienes pueden ver los retiros de mercadería.

## Límites y configuración

Los límites se configuran en **Ajustes → Nómina**, sección **Retiros de Mercadería**:

| Parámetro | Descripción |
|-----------|-------------|
| **Monto máximo por retiro** | Límite en Guaraníes por cada retiro individual |
| **Máximo de cuotas** | Cantidad máxima de cuotas permitidas por retiro |
| **Días hasta primera cuota** | Valor por defecto que se precarga al crear un retiro (se puede ajustar por retiro) |

### Eliminar un retiro

**Eliminar** solo está disponible para retiros **Pendientes**, **Rechazados** o **Cancelados** sin cuotas descontadas. Un retiro aprobado se cancela y uno pagado se conserva como historial.
