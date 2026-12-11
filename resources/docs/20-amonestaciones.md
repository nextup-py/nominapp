# Amonestaciones

El módulo de Amonestaciones permite registrar formalmente las sanciones disciplinarias emitidas a los empleados. Cada amonestación queda documentada en el sistema y puede generarse en PDF para firmar.

## Tipos de amonestación

| Tipo | Descripción |
|------|-------------|
| **Verbal** | Llamado de atención oral, registrado de forma preventiva |
| **Escrita** | Sanción formal con documentación firmada |
| **Grave** | Falta grave con posibles consecuencias disciplinarias mayores |

## Motivos predefinidos

| Motivo | |
|--------|-|
| Tardanza reiterada | Uso indebido de recursos |
| Ausencia injustificada | Desobediencia a superiores |
| Incumplimiento de normas | Conflicto con compañeros |
| Conducta inapropiada | Bajo rendimiento |
| Negligencia en el trabajo | Otro |

## Registrar una amonestación

### Desde el listado general

![Nueva amonestación](/docs-images/20-amonestacion-nueva.png)

1. Ir a **Empleados → Amonestaciones**
2. Clic en **Nueva Amonestación**
3. Completar:
   - **Empleado** (solo se muestran empleados activos)
   - **Tipo** (Verbal, Escrita o Grave)
   - **Motivo** (categoría predefinida)
   - **Fecha de emisión** (hoy por defecto; se puede cargar una amonestación de días anteriores con su fecha real, nunca una fecha futura)
   - **Descripción del hecho** (detalle libre)
4. Guardar

> Al elegir el empleado, el formulario muestra sus **Antecedentes**: cuántas amonestaciones vigentes tiene en los últimos 12 meses, de qué tipo y cuántas llevaron suspensión, para decidir la gravedad. Las anuladas no cuentan.
>
> El emisor se registra automáticamente con el usuario logueado. Este formulario **no** tiene un campo de observaciones adicionales — para eso, cargar la amonestación desde el perfil del empleado (ver abajo).

### Desde el perfil del empleado

1. Abrir el perfil del empleado
2. Ir a la pestaña **Amonestaciones**
3. Clic en **Nueva Amonestación**
4. Completar el formulario — acá sí hay un campo adicional **Observaciones adicionales** (opcional) — y guardar

## Editar, anular o eliminar una amonestación

Desde la vista de detalle, clic en **Editar**. En el formulario de edición están disponibles adicionalmente:

- **Emitida por** — si se necesita cambiar el emisor
- **Documento Firmado** — para adjuntar el PDF escaneado con la firma del empleado

La **Fecha de emisión** se puede corregir desde la edición (no permite fechas futuras).

### Anular

Una amonestación que se cargó por error o que ya no corresponde se **anula** en lugar de eliminarse, así el registro queda como historial:

1. Abrir la amonestación y clic en **Anular** (en la fila del listado también está disponible)
2. Escribir el **motivo de la anulación** (obligatorio)
3. Confirmar con **Sí, anular**

La amonestación pasa a **Anulada** y guarda el motivo, quién la anuló y cuándo (sección **Anulación** del detalle). Una anulada ya no se edita, no cuenta en los antecedentes del empleado y su PDF lleva la marca **Documento anulado**. Si tenía **suspensión disciplinaria**, se eliminan sus descuentos y se recalcula la asistencia de esos días; si el empleado ya tiene una nómina que cubre esas fechas, no se puede anular y se avisa.

> Anular requiere el permiso **Anular** de Amonestaciones (RR.HH. lo tiene). Las amonestaciones anteriores a esta función no tienen anulaciones.

### Eliminar

**Eliminar** solo aparece en las amonestaciones que **nunca tuvieron efecto**: sin suspensión disciplinaria, sin documento firmado y no anuladas. Es una acción irreversible desde el encabezado de la pantalla de edición. En el borrado masivo se omiten las que no cumplen eso y se informa cuántas.

## Documento PDF

Cada amonestación puede generarse como documento formal en PDF:

- **Desde la tabla:** botón **PDF** en la fila del registro
- **Desde la vista de detalle:** botón **Descargar PDF** en el encabezado

El documento incluye los datos del empleado (nombre, CI, cargo, departamento), el tipo y motivo de la amonestación, la descripción del hecho, y espacio para firmas del representante de la empresa y el empleado.

## Subir el PDF firmado

Una vez que el empleado firme el documento impreso, se puede adjuntar el escaneado:

1. Abrir la amonestación y clic en **Editar**
2. Expandir la sección **Documento Firmado**
3. Subir el archivo PDF (solo PDF, máximo 5 MB)

El título de la edición muestra el nombre del empleado (**Editar amonestación: …**) y, si el empleado pasó a inactivo después de emitirla, sigue apareciendo en el campo **Empleado**.
4. Guardar

> El archivo se guarda en un almacenamiento privado: solo se abre desde el sistema, con sesión iniciada y permiso para ver la amonestación. La opción **Documento firmado** aparece en el menú de tres puntos de cada fila, en **Más acciones** de la ficha y en una sección propia del detalle, solo cuando hay un PDF adjunto. Si el archivo ya no existe en el servidor, el sistema no lo abre.

## Pestañas del listado

El listado abre en **Vigentes** y cada pestaña muestra su cantidad:

| Pestaña | Qué muestra |
|---------|-------------|
| **Vigentes** | Las amonestaciones no anuladas |
| **Con suspensión** | Las vigentes con suspensión disciplinaria |
| **Sin documento firmado** | Las vigentes escritas o graves sin el PDF firmado (la verbal no lo exige) |
| **Anuladas** | Las anuladas, que no aparecen en las demás pestañas salvo en **Todas** |
| **Todas** | Todo, anuladas incluidas |

## Acciones del listado y de la ficha

En la ficha, **Editar** queda a la vista y **Descargar PDF**, **Documento firmado** y **Anular** (en rojo, al final) están en **Más acciones**. En cada fila del listado, el menú de tres puntos agrupa **Documento firmado** y **Anular**.

## Filtros y búsqueda

El listado permite filtrar por:

- **Tipo** (Verbal, Escrita, Grave)
- **Motivo**
- **Empleado**
- **Rango de fechas** de emisión

## Reporte «Amonestaciones»

Ir a **Reportes → Amonestaciones** para ver las amonestaciones emitidas en un período. Lo ve quien puede ver Amonestaciones. Abre en el año en curso y muestra:

- **Totales:** amonestaciones, empleados, reincidentes, amonestaciones con suspensión y días de suspensión.
- **Por tipo** y **Por motivo:** cantidad y días de suspensión de cada uno.
- **Por empleado:** cantidad de verbales, escritas y graves, días de suspensión, la fecha de la última y si es reincidente. Al abrir el nombre se ve cada amonestación, con enlace a su ficha.

**Reincidente** es quien tiene 2 o más amonestaciones vigentes en los 12 meses que terminan en la fecha «hasta» del reporte (hoy si está vacía), sin importar los demás filtros.

Los filtros son: fechas de emisión, tipo, motivo, empresa (solo con más de una activa), sucursal y búsqueda por nombre o CI, más tres casillas: **Solo reincidentes**, **Solo con suspensión** e **Incluir anuladas**. Las anuladas no cuentan para los totales ni para la reincidencia: con la casilla se muestran tachadas dentro del detalle.

**Exportar a Excel** respeta los filtros y trae las hojas **Por empleado**, **Amonestaciones**, **Por tipo** y **Por motivo**.

## Exportar a Excel

Hay dos formas de exportar:

- **Exportar Excel** (encabezado del listado) — descarga **todas** las amonestaciones registradas, incluyendo: Empleado, CI, Tipo, Motivo, Descripción, Fecha de emisión, Emitida por, Observaciones, Creado y Editado.
- **Exportar a Excel** (acción masiva sobre la tabla) — exporta solo las amonestaciones seleccionadas con el checkbox.
