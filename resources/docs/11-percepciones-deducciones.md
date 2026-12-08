# Percepciones y Deducciones

El catálogo de Percepciones y Deducciones define los conceptos que se pueden asignar a empleados y que el sistema incluye automáticamente en cada nómina.

- **Percepciones:** ingresos adicionales al salario base (bonos, comisiones, viáticos, etc.)
- **Deducciones:** descuentos sobre el salario (IPS, préstamos, embargos, descuentos voluntarios, etc.)

---

## Percepciones

![Catálogo de Percepciones](/docs-images/11-percepciones.png)

### Tipos de percepción

| Tipo | Afecta IPS | Descripción |
|------|-----------|-------------|
| **Salarial** | Sí (automático) | Bono, comisión y similares — forma parte del salario cotizable para IPS |
| **Viáticos** | No (automático) | Viáticos y gastos de representación |
| **Subsidio** | No (automático) | Subsidio de alimentación, transporte, etc. |
| **Otro** | Configurable | El usuario decide si afecta o no al IPS |

### Crear una percepción

1. Ir a **Nóminas → Percepciones**
2. Clic en **Nueva percepción**
3. Completar:
   - **Nombre** y **Código** (único, ej: `BON-TRANS`). Si ya existe un concepto con un nombre igual o parecido, el campo **Nombre** lo avisa (por ejemplo «Ya existe «Bonificación por Desempeño» (BON-DES)») para evitar duplicados; es solo un aviso y no impide guardar
   - **Tipo:** Salarial, Viáticos, Subsidio u Otro
   - **Tipo de cálculo:** Monto Fijo (Gs.) o Porcentaje del salario
   - **Monto** o **porcentaje** según el tipo de cálculo elegido
   - **Afecta IPS** (solo editable si el tipo es "Otro" — en los demás tipos el sistema lo fija automáticamente)
4. Guardar

### Activar, desactivar, duplicar y eliminar una percepción

El listado abre en la pestaña **Activas** (también hay **Inactivas** y **Todas**, con su conteo). En el menú de la fila, y en **Más acciones** del detalle:

- **Desactivar / Activar:** una percepción inactiva no aparece al asignar a empleados, pero su historial se conserva. **No se puede desactivar mientras algún empleado la tenga asignada con vigencia actual o futura**: primero usar **Remover de Todos**.
- **Duplicar:** crea una copia con otro nombre y código, sin asignaciones.
- **Eliminar** (en Editar): solo aparece si la percepción **nunca se asignó**. Con cualquier asignación, vigente o ya finalizada, hay que desactivarla para conservar el historial de las nóminas.

El **código** no se puede cambiar una vez que la percepción está asignada a empleados.

### Cambiar el monto o el cálculo

Si empleados la tienen asignada con vigencia actual o futura, el formulario de edición avisa a cuántos alcanza y pide confirmar el cambio de monto, porcentaje o tipo de cálculo. El cambio rige desde la próxima nómina de todos ellos; los recibos ya generados no se modifican. Cada cambio queda en la pestaña **Historial de cambios**.

---

## Deducciones

![Catálogo de Deducciones](/docs-images/11-deducciones.png)

### Tipos de deducción

| Tipo | Descripción |
|------|-------------|
| **Legal** | Obligaciones legales (IPS, IRP) — también el tipo por defecto (ej. `IPS001`, `AUS-INJ`) |
| **Judicial** | Embargos judiciales, alimentaria |
| **Voluntaria** | Descuentos optativos acordados con el empleado (seguros, cooperativas, ej. `LIC001`) |
| **Préstamo / Adelanto** | Cuotas de préstamos, adelantos de salario y retiros de mercadería (`PRE001`, `ADE001`, `MER001`) |
| **Otros** | Cualquier otro descuento que no encaje en los tipos anteriores |

### Activar, desactivar, duplicar y eliminar una deducción

Funciona igual que en percepciones (pestañas **Activas / Inactivas / Todas**, **Duplicar**, **Historial de cambios**, aviso al cambiar monto o cálculo con empleados asignados). Además:

- Las **deducciones de sistema** (`AUS-INJ`, `SUS-DIS`, `LIC001`, `PRE001`, `ADE001`, `MER001`) y la **deducción de IPS** configurada en Configuración de nómina no se desactivan ni se eliminan, y su código no se puede cambiar.
- La deducción de IPS debe calcularse como **porcentaje**; si el porcentaje difiere del aporte definido en la configuración de nómina, el formulario lo advierte.
- En **Configuración de nómina**, el código de la deducción de IPS debe existir en el catálogo y estar activo.

### Deducciones obligatorias

Marcar una deducción como **Obligatoria** la asigna sola a los empleados **nuevos**, pero no a los que ya existen. Para que no queden diferencias sin notar:

- Al marcar **Deducción Obligatoria** en una deducción nueva (o que no lo era), el formulario pide confirmar que se asignará a cada empleado nuevo —con el monto fijo, si lo tiene— y recuerda que a los actuales no se les asigna sola.
- La columna **Sin asignar** del listado cuenta los empleados activos que no la tienen, y el formulario de edición lo repite.
- La acción **Aplicar a los que faltan** (menú de la fila) la asigna desde hoy a esos empleados, con confirmación. Nunca se asigna sola al guardar.
- El verificador previo de **Generar Recibos** avisa, por cada deducción obligatoria (salvo IPS, que tiene su propio aviso), cuántos empleados de la nómina no la tienen vigente en el período. Solo informa, no bloquea.

### Crear una deducción

1. Ir a **Nóminas → Deducciones**
2. Clic en **Nueva deducción**
3. Completar:
   - **Nombre** y **Código** (único, ej: `IPS001`)
   - **Tipo** de deducción
   - **Tipo de cálculo:** Monto Fijo (Gs.) o Porcentaje del salario
   - **Monto** o **porcentaje**
   - **Deducción Obligatoria:** marca la deducción como obligatoria — no la asigna retroactivamente a empleados existentes. Se asigna automáticamente solo a **empleados nuevos** al crearlos; a un empleado ya existente hay que asignársela con la acción **Asignar obligatorias** desde su pestaña de Deducciones
   - **Aplicar tope legal Art. 245 CLT** (solo visible en tipo Judicial): limita el embargo al 25% del excedente del salario mínimo; desactivar para prestaciones alimentarias
4. Guardar

---

## Asignar a un empleado

### Asignación individual

Desde el perfil del empleado:

1. Ir a **Empleados** y abrir el empleado
2. Ir a la pestaña **Percepciones** o **Deducciones**
3. Clic en **Asignar percepción / Asignar deducción**
4. Seleccionar el concepto
5. Definir:
   - **Fecha de inicio** (obligatoria)
   - **Fecha de fin** (opcional — dejar en blanco si es indefinida)
   - **Monto personalizado** (opcional — sobreescribe el monto global del concepto)
6. Guardar

### Asignación masiva

Desde el menú de la fila del listado (acción disponible solo si el concepto está **Activo**) y requiere permiso de edición de empleados:

1. Clic en **Asignar a Todos**
2. Acotar opcionalmente por empresa, sucursal, **departamento**, **cargo** y **tipo de contrato** (los tres últimos según el contrato vigente; se combinan; con una sola empresa activa no se pide la empresa)
3. Revisar el **Alcance**: a cuántos empleados se asigna, cuántos ya la tienen vigente o programada y cuántos ya tienen el recibo del período generado (les rige desde la próxima nómina)
4. Confirmar

La asignación rige desde hoy y cada una queda en el historial de cambios.

### Asignar a empleados seleccionados

Desde el listado de **Empleados**, seleccionar las filas y elegir **Asignar percepción o deducción** (requiere permiso de edición de empleados):

1. Elegir el **tipo** (percepción o deducción) y el **concepto** (solo activos; las deducciones de sistema no se ofrecen)
2. Definir **Desde**, **Hasta** (opcional) y **Monto propio** (opcional; vacío usa el monto o porcentaje del catálogo)
3. Confirmar

Los empleados inactivos se omiten y a quienes ya tienen el concepto vigente o programado no se les duplica; la notificación indica cuántos se asignaron y cuántos ya lo tenían.

### Ajustar montos masivamente

Para cambiar el monto de un concepto en muchos empleados a la vez, sin editar una por una:

- **Desde el catálogo:** en **Percepciones** o **Deducciones**, menú de la fila → **Ajustar montos**. Se puede acotar por empresa, sucursal, departamento, cargo o tipo de contrato.
- **Desde Empleados:** seleccionar empleados → **Ajustar monto de percepción o deducción**, elegir el tipo y el concepto.

Se elige el cambio (**Aumentar o bajar un porcentaje**, **Sumar o restar un monto** o **Monto nuevo fijo**) y la fecha **Rige desde**. La vista previa muestra cuántas asignaciones cambian, ejemplos de montos y cuáles se omiten.

- La asignación actual termina el día anterior a la fecha elegida y se abre una nueva con el monto resultante (si empezaba justo ese día, solo se cambia el monto). El historial se conserva.
- El monto se redondea al guaraní entero. Si la asignación no tenía monto propio, el cálculo parte del monto del concepto y la nueva queda con monto propio.
- **Si la fecha cae a mitad de un período** que aún no tiene recibo, ese recibo cobra el monto anterior por los días que rigió y el nuevo por el resto (días calendario del período, redondeado al guaraní entero), en una sola línea. Lo mismo vale para cualquier concepto cuyas asignaciones se suceden una a otra dentro del período. Si dos asignaciones del mismo concepto coinciden en el tiempo, o llevan saldo, se cobran completas cada una. Una asignación única que empieza o termina a mitad de período se cobra completa, como siempre.
- **Se omiten:** empleados con recibo generado desde esa fecha, deducciones con saldo (se ajustan desde la ficha), conceptos calculados por porcentaje sin monto propio (el porcentaje se cambia desde el catálogo, salvo con **Monto nuevo fijo**), asignaciones que no cambian de monto y casos con otra asignación que empieza ese día.

> Los recibos ya generados no cambian: para que tomen el monto nuevo hay que regenerarlos.

### Remover masivamente

Desde el detalle de la percepción o deducción:

1. Clic en **Remover de Todos**
2. Acotar opcionalmente con los mismos filtros (empresa, sucursal, departamento, cargo y tipo de contrato)
3. Revisar el **Alcance**: a cuántos empleados se quita; las asignaciones que empiezan más adelante no se tocan (se gestionan desde la ficha del empleado)
4. Confirmar

El sistema marca la fecha de fin de las asignaciones vigentes con la fecha de hoy. Los recibos ya generados no cambian y los registros históricos se conservan.

---

## Eliminar o desactivar una asignación

Una asignación de percepción o deducción a un empleado **solo se puede eliminar si nunca se aplicó**: si el empleado ya tiene una nómina generada (aprobada, desembolsada o pagada) cuyo período coincide con la vigencia de la asignación, **Eliminar** no aparece y hay que usar **Desactivar** con una fecha de fin, que conserva el historial. Las nóminas en borrador no cuentan. Las deducciones del sistema (préstamos, adelantos, mercadería, ausencias, suspensiones y licencias) nunca se eliminan a mano. La eliminación masiva omite las protegidas e informa cuántas omitió.

## Deducciones del sistema (no editar)

El sistema usa códigos reservados para descuentos generados automáticamente. No deben eliminarse ni modificarse:

| Código | Uso |
|--------|-----|
| `IPS001` | Aporte IPS (9% del salario) |
| `PRE001` | Cuotas de préstamos |
| `ADE001` | Adelantos de salario |
| `MER001` | Cuotas de retiros de mercadería |
| `LIC001` | Descuento por permiso parcial |
| `AUS-INJ` | Ausencias injustificadas (se crea automáticamente la primera vez que se necesita, si no existe) |

---

## Filtros disponibles

**Percepciones:**

| Filtro | Opciones |
|--------|----------|
| Tipo de Percepción | Salarial / Viáticos / Subsidio / Otro |
| Tipo de Cálculo | Monto Fijo / Porcentaje |
| Afecta IPS | Todos / Sí / No |

**Deducciones:**

| Filtro | Opciones |
|--------|----------|
| Tipo de Deducción | Legal / Judicial / Voluntaria / Préstamo-Adelanto / Otros |
| Tipo de Cálculo | Monto Fijo / Porcentaje |
| Obligatorio | Todos / Obligatorios / No Obligatorios |

El estado se elige con las pestañas **Activas / Inactivas / Todas**. La búsqueda global (`Ctrl+K`) también encuentra deducciones y percepciones por nombre o código.

---

## Reporte de percepciones y deducciones

Ir a **Reportes → Percepciones y deducciones** (requiere ver períodos de nómina, porque muestra montos). Compara, para un rango de fechas, lo **estimado** con las asignaciones vigentes frente a lo **pagado** en los recibos de los períodos de nómina que tocan ese rango.

| Pestaña | Qué muestra |
|---------|-------------|
| **Por concepto** | Una fila por percepción o deducción: empleados y monto estimados, empleados y monto pagados, y la diferencia. |
| **Por empleado** | Una fila por empleado con sus totales estimados y pagados de percepciones y deducciones, y la lista de sus conceptos. |

Filtros: **Desde / Hasta** (por defecto el mes en curso), empresa (solo con más de una activa), sucursal, departamento, cargo, percepciones o deducciones, y tipo de deducción. **Exportar a Excel** genera tres hojas: **Por concepto**, **Por empleado** y **Matriz** (empleado × concepto, con lo pagado y, si no hay recibo, lo estimado).

> El monto estimado usa el salario mensual del contrato (un jornal con porcentaje no se estima y queda en cero). El pagado agrupa por el nombre del concepto tal como figura en el recibo: los conceptos que el sistema calcula solo, como horas extra o bonificación familiar, aparecen únicamente en lo pagado.

---

## Percepciones con saldo (bonos en cuotas y topes)

Al asignar una percepción a un empleado (pestaña **Percepciones** de su ficha) se puede completar **Monto total a pagar**. Sirve para dos casos:

- **Bono en cuotas:** un bono de Gs. 1.200.000 en 6 cuotas de Gs. 200.000 (monto propio de la asignación o el del concepto, y total = cuota × cantidad de cuotas).
- **Tope acumulado:** una percepción variable (por ejemplo un porcentaje del salario) que se paga cada mes hasta alcanzar el total.

En cada recibo se paga el monto habitual, **nunca más de lo que falta**: la última cuota se recorta al saldo. La columna **Saldo** muestra lo que resta (al pasar el cursor, el total y lo ya pagado) y, al completarse, figura **Completada**, la asignación se cierra sola con la fecha del último pago y ya no aparece en los recibos. La base del IPS usa el monto efectivamente pagado.

Si un mes no se paga (no hubo recibo o la percepción se omitió), la cuota queda en el saldo y se paga en el próximo recibo. Si un recibo se elimina o se regenera, el saldo se recalcula y la asignación se reabre. El recibo en PDF muestra la sección **Saldos pendientes** con el total, lo acumulado y el saldo. El **Ajuste masivo de montos** omite estas asignaciones: se ajustan desde la ficha del empleado.

## Deducciones con saldo (embargos, seguros y cooperativas)

Al asignar una deducción a un empleado (pestaña **Deducciones** de su ficha) se puede completar **Monto total a descontar**. Con ese dato:

- Cada recibo descuenta la cuota habitual, pero **nunca más de lo que falta**: la última cuota se recorta al saldo restante.
- Cuando el saldo llega a cero, la asignación figura como **Saldada** y deja de descontar (no aparece más en los recibos).
- La columna **Saldo** muestra lo que falta; al pasar el cursor se ve el total y lo ya descontado.
- Para un embargo con tope legal, se descuenta hasta el tope del período y **lo no descontado sigue en el saldo** para los recibos siguientes.
- Si un recibo se elimina o se regenera, el saldo se recalcula: lo que ese recibo había descontado vuelve al saldo.

El monto total se calcula como cuota × cantidad de cuotas (por ejemplo, 12 cuotas de Gs. 100.000 → total Gs. 1.200.000). Sin monto total, la deducción funciona como siempre: se descuenta en cada recibo mientras esté vigente.

- Al saldarse, la asignación **se cierra sola**: queda con la fecha del último descuento como fecha de fin (si ya tenía una fecha de fin propia, se conserva). Si ese recibo se elimina o se regenera, la asignación se reabre.
- El **recibo en PDF** muestra una sección **Saldo de deducciones** con el total, lo descontado hasta ese recibo y el saldo (o **Saldada**).
- Cada día, el sistema avisa por la campanita (**Deducciones con saldo por saldarse**, desde **Mis notificaciones**) de las que tienen una sola cuota por descontar o se saldaron en los últimos 7 días.
- El reporte **Saldos de deducciones** (en **Reportes**) lista cada asignación con total, descontado, saldo y cuota, filtrable por pendientes o saldadas, con exportación a Excel.
