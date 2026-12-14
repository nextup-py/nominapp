# Nóminas

El módulo de Nóminas gestiona la liquidación salarial de los empleados por período. Soporta frecuencias mensual, quincenal y semanal, y tanto empleados mensuales como jornaleros.

## Conceptos clave

- **Planilla (período de nómina):** rango de fechas al que corresponde la liquidación
- **Recibo de salario:** liquidación generada para un empleado dentro de una planilla
- **Ítem de nómina:** cada línea de percepción o deducción dentro de un recibo
- **Percepción:** ingreso adicional al salario base (bono, horas extra, viáticos, etc.)
- **Deducción:** descuento aplicado al salario (IPS, préstamo, ausencia, etc.)

---

## Planillas (Períodos de Nómina)

Las planillas definen el rango de fechas de cada liquidación. Todo el proceso de nómina se gestiona desde **Nóminas → Planillas**.

### Crear una planilla

1. Ir a **Nóminas → Planillas**
2. Clic en **Nueva Planilla**
3. Seleccionar la **empresa** y la **frecuencia:** Mensual, Quincenal o Semanal — al elegirla, el sistema propone automáticamente las fechas de inicio y fin del período actual (se pueden ajustar). Si las fechas se pisan con otra planilla de la misma empresa y frecuencia, el sistema no deja guardar y nombra la planilla en conflicto (cada día debe estar en una sola planilla; así no se generan dos recibos por el mismo trabajo)
4. El **nombre** se genera automáticamente:
   - Mensual: "Enero 2026"
   - Quincenal: "Quincena 01/01/2026 - 15/01/2026"
   - Semanal: "Semana del 05/01/2026 al 11/01/2026"
5. Guardar

> No se puede crear dos planillas con la misma empresa, frecuencia y rango de fechas exacto.

### Estados de la planilla

| Estado | Descripción |
|--------|-------------|
| **Borrador** | Planilla creada, sin recibos generados |
| **En Proceso** | Con recibos en curso |
| **Cerrado** | Finalizada — los recibos no pueden modificarse |

### Generar recibos de la planilla

Desde la vista de la planilla (clic en la planilla para abrirla):

1. Clic en **Generar Recibos** — procesa a todos los empleados activos cuyo contrato tenga la **misma frecuencia de pago** que la planilla y un salario configurado, y que todavía no tengan recibo en ella
   La generación se hace **por tandas de 20 empleados** y se ve una barra de avance bajo el título de la planilla: no cerrar la pantalla hasta que termine. Si se corta la conexión o se cierra el navegador, lo ya generado se conserva: volver a pulsar **Generar Recibos** continúa con los empleados que faltan
2. El sistema calcula automáticamente para cada empleado:
   - Salario base (proporcional si el período es parcial)
   - Percepciones activas en el período
   - Horas extra desde las asistencias registradas
   - Día de descanso semanal remunerado (para jornaleros)
   - Deducciones activas (IPS, préstamos, adelantos, retiros de mercadería, ausencias injustificadas)
   - Bonificación familiar IPS (solo hijos menores de 18 años al fin del período, con cédula del menor o certificado cargado)

**Revisar antes de generar:** el cuadro de confirmación de **Generar Recibos** muestra, cuando corresponde, una lista de avisos con la cantidad de casos. No bloquean la generación; sirven para corregir antes de calcular:

| Aviso | Qué significa |
|-------|---------------|
| Empleados activos sin contrato vigente | No entran en la nómina. |
| Empleados con contrato sin descuento de IPS vigente | No se les descuenta el aporte; asignar la deducción desde su pestaña **Deducciones** (**Asignar obligatorias**). |
| Percepciones salariales o de tipo Otro que no aportan al IPS | Un plus fijo que no aporta queda fuera de la base del IPS; revisar el interruptor **Aporta a IPS** en **Percepciones**. |
| Contratos con salario por debajo del mínimo legal | Informativo. |
| Pago por débito bancario sin cuenta principal activa | Cargar la cuenta del empleado o cambiar el método de pago; el archivo del banco los incluiría sin cuenta. |
| Jornadas del período sin salida registrada | Corregirlas en **Asistencias** (**Corregir marcaciones**); sin salida no hay horas calculadas. |
| Jornadas con horas extra sin aprobar | Aprobarlas o descartarlas en **Asistencias**; solo las aprobadas se pagan. |
| Jornadas con tardanza sin decidir | Aprobar el descuento o descartarla; mientras tanto no se descuenta. |
| Ausencias del período sin revisar | Justificarlas o marcarlas injustificadas en **Ausencias**; las pendientes no se descuentan. |
| Ausencias pendientes en días que tienen marcaciones | Son una inconsistencia, no una falta: revisar la jornada en **Asistencias** antes de descontar. |
| Empleados con 5 o más ausencias pendientes en el período | Suele ser una licencia o vacaciones sin cargar: confirmar con el empleado o su jefe antes de marcarlas injustificadas. |
| Fallos de marcación del período sin resolver | Aprobarlos o descartarlos en **Fallos de marcación**. |

Si algún empleado no pudo procesarse, el sistema lo informa con el motivo en una notificación aparte (no bloquea la generación del resto). También avisa si, tras generar, quedan empleados con contrato por vencer dentro de los próximos días configurados.

Para agregar manualmente un empleado que no fue incluido: clic en **Agregar Recibo** y seleccionarlo.

**Regenerar recibos:** para recalcular todos los recibos de la planilla de una sola vez (por ejemplo, tras corregir una asistencia o un contrato), usar **Regenerar Recibos** en el menú de acciones — revierte a Borrador cualquier recibo ya aprobado y vuelve a calcular percepciones, deducciones, horas extra, ausencias y cuotas. También se puede regenerar un recibo individual desde su propia fila (ver más abajo).

### Preparación de nómina (antes de la primera nómina)

**Nóminas → Preparación de nómina** lista, por empleado, lo que conviene corregir antes de generar. No depende de ninguna planilla: muestra cómo están los datos hoy. Con más de una empresa activa se elige la empresa arriba (**Todas** por defecto). Cada sección se puede plegar y trae el total, las primeras 100 filas y un enlace **Abrir** a la ficha del empleado o, en los casos de salario, a su contrato (el enlace aparece solo si el usuario puede abrir esa pantalla).

| Sección | Qué significa |
|---------|---------------|
| **Sin contrato vigente** | Empleado activo sin contrato activo: no entra en la nómina |
| **Contrato con salario en cero** | El contrato tiene salario o jornal en 0: no entra en la nómina |
| **Salario bajo el mínimo legal** | Muestra el salario, el mínimo y cuánto falta. Puede ser un error de carga o un caso legítimo (medio tiempo): se decide uno por uno en el contrato |
| **Sin descuento de IPS vigente hoy** | El recibo saldría sin descuento de IPS: asignar la deducción desde la ficha |
| **Pago por débito sin cuenta principal activa** | No se puede incluir en el lote bancario: cargar la cuenta o cambiar la forma de pago |

Solo informa: no cambia ningún dato ni bloquea la generación. Las secciones sin casos no aparecen. La asistencia sin resolver depende del período y se revisa en el paso **Verificar** del generador de salarios. Lo ve quien puede ver el listado de Períodos de Nómina.

### Generador de salarios (paso a paso)

**Nóminas → Generador de salarios** recorre el mes de la nómina en cinco pasos, apoyándose en las mismas pantallas y cálculos de siempre. Los pasos hechos se marcan, y se puede retomar otro día: la dirección de la pantalla lleva la planilla (`?planilla=`) y el avance sale del estado de la planilla.

1. **Período:** elegir la **empresa** y la **frecuencia**. Con Mensual se elige el **mes** y el **año** en dos desplegables; con Quincenal, el mes, el año y la quincena (del 1 al 15 o del 16 al fin de mes); con Semanal, las fechas **Desde** y **Hasta**. El año ofrece el actual y los dos anteriores. Por defecto trae el mes anterior. Si la planilla de ese período ya existe se retoma; si no, se crea en **Borrador** (hace falta permiso para crear planillas). Si el rango se pisa con otra planilla de la misma empresa y frecuencia, el sistema lo informa y no crea nada.
2. **Verificar:** muestra los avisos del período en dos grupos. **Resolver antes de generar** reúne lo que cambia lo que se paga o se descuenta: jornadas sin salida, horas extra y tardanzas sin decidir, ausencias sin revisar, fallos de marcación sin resolver y pagos por débito sin cuenta bancaria. **Informativos** reúne el resto (sin contrato, sin descuento de IPS, salarios bajo el mínimo, percepciones que no aportan al IPS, deducciones obligatorias sin asignar, cuotas de préstamos y de retiros de mercadería vencidas de períodos anteriores que se cobrarán, y cuotas de préstamos que superan el tope legal del salario). Cada aviso tiene un enlace **Abrir** a la pantalla donde se resuelve, si el usuario tiene acceso. **Actualizar verificación** vuelve a contar después de resolver. Ningún aviso bloquea: con avisos de «resolver antes» hay que marcar *Entiendo los avisos y quiero continuar igual* para pasar a la simulación.
3. **Simular:** calcula la nómina con la asistencia de hoy sin guardar nada (ver **Simular la nómina sin guardar**) y permite descargar el Excel.
4. **Generar:** botón **Generar recibos** (requiere el permiso de generar recibos). Se generan por tandas de 20 empleados con una barra de avance; no cerrar la pantalla hasta que termine. Lo ya generado queda guardado: si se interrumpe, el paso muestra **Continuar generando** y sigue donde quedó. Los netos bajos o negativos no frenan la generación; se revisan en el paso siguiente. Al terminar, la planilla pasa a **En Proceso**.
5. **Revisar y cerrar:** muestra los recibos por estado con su neto, la lista de **Netos bajos o negativos** (con enlace al recibo y sus tres mayores deducciones) y los **Empleados sin recibo**, con el botón **Generar los que faltan**. Desde ahí se pueden **Aprobar todos** (no aprueba los de neto bajo), **Marcar efectivo como pagado** y **Cerrar planilla**, cada uno con confirmación y con el mismo permiso que en la pantalla de la planilla; el botón no aparece si falta el permiso. **Cerrar planilla** solo aparece cuando no quedan borradores ni aprobados sin pagar.

   - **Regenerar borradores** (permiso `regenerate_payroll`): recalcula por tandas solo los recibos en borrador; los aprobados y pagados no se tocan. Muestra una barra de avance y, si un recibo falla, avisa cuáles.
   - **Pago por banco** (permiso `create_disbursement_batch`): lista cuántos recibos aprobados por transferencia no tienen lote y su total. Si algún empleado no tiene cuenta bancaria principal activa, los nombra y no deja crear el lote hasta cargar la cuenta. Con la fecha de acreditación (hoy o futura) y, si hay varias empresas, la empresa, **Crear lote** arma el lote; luego **Descargar TXT** baja el archivo para subir al banco y **Abrir lote** lleva a su pantalla para confirmar el resultado. Los lotes ya creados de la planilla quedan listados con su estado.

   - **Entrega de recibos:** aparece desde que hay recibos aprobados (los borradores no se entregan, porque su neto todavía puede cambiar). Muestra cuántos se enviaron por correo, cuántos faltan y cuáles no tienen correo válido o fallaron, con el motivo. **Descargar ZIP con los PDF** baja un PDF por empleado y **PDF único para imprimir** abre todos los recibos juntos; ambos van sin clave. **Enviar por correo** manda a cada empleado su recibo en PDF, por tandas y con barra de avance, solo a quienes todavía no lo recibieron; **Reenviar a todos** repite el envío a todos. Requiere el permiso de editar recibos y el correo configurado en **Configuración → Configuración general → Correo**; sin correo el botón no aparece y la pantalla lo avisa. Un recibo sin correo en la ficha del empleado queda marcado «sin correo válido» y se completa editando al empleado.
   - **Configuración del envío** (**Configuración → Configuración de nómina → Entrega de recibos**, solo Super Admin): clave del PDF que va por correo (**Sin clave**, **Número de cédula** o **Cédula y fecha de nacimiento** en formato ddmmaaaa; sin fecha cargada se usa solo la cédula), asunto y texto del correo con las variables `{empleado}`, `{periodo}` y `{empresa}` (si el PDF lleva clave, el correo agrega cómo abrirlo), copia oculta a RR.HH. y el interruptor **Enviar al cerrar la planilla desde el generador**, apagado de fábrica.

   El botón **Abrir la planilla** sigue llevando a la pantalla completa de la planilla.

**Otras ayudas del generador**

- **Planillas en curso:** en el paso 1, debajo del formulario, la lista de planillas en Borrador o En Proceso con el botón **Continuar**, que abre cada una en el paso que le corresponde.
- **Período sin terminar:** si el período incluye el día de hoy o días futuros, un aviso indica que la asistencia de los días que faltan todavía no existe y que los descuentos y las horas saldrían parciales.
- **Quién entra:** la verificación indica cuántos empleados entran en la nómina y cuántos quedan afuera (sin contrato vigente, con contrato de otra frecuencia de pago o sin salario), con un enlace a **Ver empleados**.
- **Enlaces ya acotados:** los enlaces **Abrir** de asistencia, ausencias y fallos de marcación llevan las fechas de la planilla ya cargadas en el filtro.
- **Descargar avisos en Excel:** baja la lista de avisos con su cantidad (grupo, aviso y cantidad) para pasarla a quien deba resolverlos.
- **Historial:** si se continúa con avisos de «resolver antes» sin resolver, la pestaña **Historial de cambios** de la planilla registra quién siguió, cuándo y con qué avisos (una sola vez por conjunto de avisos).
- **Comparación con la planilla anterior:** después de simular, se compara el número de empleados y el neto total con la última planilla cerrada anterior de la misma empresa y frecuencia; si no hay ninguna, lo indica.

> Una vez generados los recibos ya no se puede volver a verificar ni simular: esos pasos son previos a la generación. Quien tiene **Ver listado** de Períodos de Nómina abre el generador; crear la planilla exige además poder crear períodos.

### Simular la nómina sin guardar

Para ensayar un mes, o compararlo contra un cálculo manual, ir a **Nóminas → Simulación de Nómina**:

1. Elegir la **empresa**, la **frecuencia de pago** y el rango de fechas (**Desde** y **Hasta**); por defecto trae el mes en curso.
2. Clic en **Simular**.

La simulación usa el mismo cálculo que **Generar Recibos**, con la asistencia tal como está hoy, pero **no guarda nada**: no crea recibos ni planillas y no marca cuotas, adelantos ni vacaciones como pagados. Muestra los avisos previos (los de **Revisar antes de generar**), los totales (salario base, percepciones, IPS, otros descuentos, neto por transferencia y en efectivo), los empleados omitidos con su motivo y el resumen por empleado.

Si algún empleado queda con el neto negativo o bajo, aparece la sección **Neto bajo o negativo** con el bruto, los descuentos, el neto, los tres descuentos de mayor monto (para saber cuál revisar primero) y el enlace **Ver ficha** para ajustar sus deducciones. Un neto es bajo cuando es menor al porcentaje configurado del bruto (salario base más percepciones); el neto negativo siempre se marca. El porcentaje se define en **Ajustes → Nómina**, sección **Neto bajo** (50% de fábrica; 0 = marcar solo el neto negativo). La marca solo informa: no cambia ningún monto.

**Descargar Excel** trae dos hojas: **Resumen** (una fila por empleado, con la cédula para cruzar con el cálculo del cliente y la columna **Alerta de neto**) y **Detalle** (cada percepción y deducción de cada recibo).

> A mitad de mes la simulación es parcial: toma las asistencias registradas hasta hoy. Un período que ya tiene recibos generados no se puede simular. Quien tiene **Ver listado** de Períodos de Nómina puede simular.

### Cerrar una planilla

El botón **Cerrar Planilla** solo está habilitado cuando **no** quedan recibos en estado Borrador o Aprobado (el botón muestra un tooltip explicando qué falta si está deshabilitado). Al cerrar, los recibos quedan bloqueados y no se pueden generar más. El aviso de confirmación también indica cuántos recibos faltan y cuántas jornadas del período se registraron **sin horario esperado** (sin tardanza ni horas extra calculadas), para revisarlas antes de cerrar; no bloquea el cierre.

> Si hay empleados activos sin recibo al momento de cerrar, el sistema lo informa como advertencia en el modal de confirmación, pero permite continuar.

**Reabrir una planilla:** una planilla cerrada puede reabrirse con **Reabrir Planilla**, que la vuelve a estado "En Proceso" y permite modificarla de nuevo.

**Revertir a Borrador:** desde "En Proceso", **Revertir a Borrador** elimina todos los recibos que todavía estén en Borrador y devuelve la planilla a ese estado — solo funciona si no queda ningún recibo Aprobado o Pagado.

---

## Recibos de Salario

Cada recibo corresponde a la liquidación de un empleado en una planilla.

![Detalle de una planilla con sus recibos](/docs-images/12-planilla-detalle.png)

**Neto bajo o negativo:** en el listado de **Recibos**, el salario neto lleva la leyenda **Neto negativo** (rojo) o **Neto bajo** (amarillo) cuando las deducciones lo dejaron por debajo del porcentaje configurado del bruto (ver [Simular la nómina sin guardar](#simular-la-nomina-sin-guardar)). El filtro **Neto bajo o negativo** muestra solo esos recibos para revisarlos antes de aprobarlos. Es solo un aviso: el recibo no se modifica.

### Flujo de estados

El flujo varía según el método de pago del recibo:

**Acreditación bancaria (transferencia):**
```
Borrador → Aprobado → Acreditado → Pagado
```

**Efectivo:**
```
Borrador → Aprobado → Pagado
```

| Estado | Descripción |
|--------|-------------|
| **Borrador** | Generado, pendiente de revisión. Se puede regenerar o editar. |
| **Aprobado** | Revisado y aprobado. Para transferencias, pasa a Acreditado al confirmarse el depósito. Para efectivo, pasa directo a Pagado. |
| **Acreditado** | El banco confirmó el depósito (solo transferencias) — ver el capítulo **Lotes de Pagos Bancarios**. |
| **Pagado** | Pago registrado y completado. El recibo guarda quién lo marcó y cuándo (visible en el historial de cambios). |

### Acciones disponibles por estado

Desde la vista del recibo (la mayoría también como acción de fila en la tabla de recibos de la planilla):

| Estado | Acciones disponibles |
|--------|---------------------|
| Borrador | Aprobar, Regenerar, Editar (método de pago y notas), Agregar ajuste HE (horas extra manuales), Eliminar (solo si no está en un lote bancario; la eliminación masiva omite los recibos que no estén en borrador) |
| Aprobado | Marcar Acreditado (transferencia), Marcar Pagado (efectivo), Desaprobar, Descargar PDF |
| Acreditado | Marcar Pagado, Revertir a Aprobado (si no está en un lote bancario), Descargar PDF |
| Pagado | Revertir Pago (transferencia vuelve a Acreditado, efectivo a Aprobado), Descargar PDF |

> **Editar** solo permite cambiar el método de pago y las notas del recibo — no los montos calculados.

### Acciones sobre toda la planilla

Desde la vista de la planilla:

- **Aprobar Todos** — aprueba en un solo paso los recibos en Borrador **sin alertas de neto**. Los de neto bajo o negativo quedan en Borrador para revisarlos uno por uno (filtro **Neto bajo** de la lista); el modal indica cuántos son.
- **Marcar Efectivo como Pagado** — solo disponible con la planilla **En Proceso**: no se registran pagos con la planilla cerrada (hay que reabrirla primero). Marca como Pagados únicamente los recibos **en efectivo** que estén Aprobados. Los recibos por transferencia pasan a Pagado a través de la confirmación del lote bancario (ver **Lotes de Pagos Bancarios**), no desde este botón.
- **Enviar al Banco** — arma un lote con los recibos aprobados por transferencia para generar el archivo bancario (ver **Lotes de Pagos Bancarios**).
- **Reporte de Salarios** — abre el reporte de salarios filtrado por esta planilla.

---

## Descarga del recibo en PDF

Desde la vista de un recibo o desde la tabla de la planilla (botón **PDF** en la fila), se abre un modal para elegir el formato:

| Formato | Descripción |
|---------|-------------|
| **Para imprimir** | Hoja A4 horizontal con dos copias: *COPIA EMPLEADO* y *COPIA EMPRESA*, separadas por una línea punteada de corte |
| **Para empleado** | Hoja A4 vertical con una sola copia, ideal para enviar por correo electrónico |

También es posible descargar los PDFs de varios recibos a la vez seleccionándolos en la tabla y usando la acción bulk **Descargar PDFs**. Si se selecciona un solo recibo se descarga el PDF directamente; si son varios, se genera un archivo ZIP.

> Los PDF de los recibos contienen salarios y descuentos: se guardan en un disco privado y solo se abren con sesión iniciada y permiso para ver recibos; no tienen una dirección pública. Los recibos generados antes de este cambio se movieron al disco privado al actualizar el sistema.

---

## Percepciones y Deducciones

Las percepciones son ingresos adicionales al salario base (bonos, viáticos); las deducciones son descuentos (IPS, préstamos, embargos). Ambas se administran desde **Nóminas → Percepciones** / **Nóminas → Deducciones** y se asignan a cada empleado desde su perfil, pestañas **Percepciones** / **Deducciones**.

> Ver el capítulo **Percepciones y Deducciones** para el detalle completo: tipos, creación, asignación individual y masiva, y la lista de códigos reservados que usa el sistema internamente (`IPS001`, `PRE001`, `ADE001`, `MER001`, `LIC001`, `AUS-INJ`).

---

## Horas extra en nómina

Las horas extra calculadas automáticamente desde las asistencias se incluyen como percepciones en la nómina. También se pueden cargar horas extra manuales sobre un recibo en Borrador con el botón **Agregar ajuste HE**.

Los multiplicadores de recargo se configuran en **Ajustes → Nómina** (valores por defecto):

| Tipo | Recargo | Multiplicador |
|------|---------|----------------|
| Diurnas | +50% | 1.5× |
| Nocturnas | +160% | 2.6× |
| Feriado / Domingo | +100% | 2.0× |
| Feriado Nocturno | +160% | 2.6× |

---

## Exportar nómina

No hay un botón para exportar todos los recibos de la planilla de una vez. Para exportar a Excel, seleccionar los recibos deseados en la tabla (o todos, con el checkbox del encabezado) y usar la acción bulk **Export** (aparece sin traducir).
