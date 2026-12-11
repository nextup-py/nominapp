# Contratos

El módulo de contratos gestiona el ciclo de vida laboral de cada empleado, desde la creación del contrato hasta su vencimiento, terminación o renovación.

---

## Estados de un contrato

| Estado | Descripción |
|--------|-------------|
| **Borrador** | Creado pero no activado. Puede editarse o eliminarse. No genera nómina. |
| **Vigente** | Contrato activo. El empleado participa en nómina normalmente. |
| **Suspendido** | Contrato pausado temporalmente. Percepciones y deducciones desactivadas. |
| **Vencido** | La fecha de fin fue alcanzada (el estado cambia solo a las 00:05 del día siguiente). Puede **renovarse** o volver a **Vigente** extendiendo la fecha de fin. |
| **Terminado** | Rescindido manualmente. El empleado queda inactivo automáticamente. |
| **Renovado** | Reemplazado por un nuevo contrato. Estado final sin acciones disponibles. |

> **"Por vencer" no es un estado real almacenado** — es una vista/filtro que muestra los contratos **Vigentes** cuya fecha de fin cae dentro de los días configurados en Ajustes Generales (`contract_alert_days`). El contrato sigue estando en estado Vigente hasta que vence de verdad.

---

![Detalle de un contrato](/docs-images/05-contrato-detalle.png)

## Crear un contrato

1. Ir a **Empleados → Contratos**
2. Clic en **Nuevo Contrato**
3. Completar las secciones del formulario: **Información del Contrato** (empleado y tipo), **Período del Contrato** (fechas y días de prueba), **Cargo y modalidad** (departamento, cargo y modalidad de trabajo) y **Remuneración** (tipo, salario y método de pago). Si el tipo no tiene plantilla en la empresa, el formulario avisa que el PDF saldrá sin cláusulas predefinidas. Las **Cláusulas Adicionales** aparecen colapsadas y se abren solo si hacen falta. Si el cargo tiene un rango salarial o plazas autorizadas, un aviso junto al **salario** (mensual) o al **cargo** indica que el salario queda fuera del rango o que las plazas ya están ocupadas; es solo informativo y el contrato se puede guardar igual
4. Elegir cómo guardar:
   - **Crear** — el contrato queda Vigente de inmediato
   - **Guardar borrador y previsualizar** — queda en Borrador para revisar el PDF antes de activar

> Solo se muestran empleados activos sin contrato vigente o en borrador. El sistema también valida esto al guardar: si el empleado ya tiene un contrato Vigente, bloquea la creación.

> **Art. 53 CLT — duración máxima:** los contratos de tipo **Por Plazo Determinado** y **De Aprendizaje** no pueden exceder 1 año entre la fecha de inicio y la de fin — el sistema lo valida y bloquea el guardado si se excede.

---

## Tipos de contrato

| Tipo | Descripción |
|------|-------------|
| **Por Tiempo Indefinido** | Sin fecha de fin. No tiene vencimiento automático. |
| **Por Plazo Determinado** | Con fecha de fin obligatoria, máximo 1 año (Art. 53 CLT). La segunda renovación se convierte automáticamente en Indefinido. |
| **Por Obra Determinada** | Vigente hasta completar la obra indicada. |
| **De Aprendizaje** | Para formación profesional. Máximo 1 año, igual que Plazo Determinado. |
| **Pasantía** | Para prácticas estudiantiles. |

---

## Ciclo de vida y transiciones

```
Borrador ──[Activar]──> Vigente
Vigente  ──[Suspender]──> Suspendido
Suspendido ──[Reactivar]──> Vigente
Vigente  ──[Renovar]──> Renovado (+ nuevo contrato Vigente)
Vigente  ──[Terminar]──> Terminado
Vigente  ──[Vence automáticamente a las 00:05]──> Vencido
Vencido  ──[Renovar]──> Renovado (+ nuevo contrato Vigente)
Vencido  ──[Editar y extender la fecha de fin]──> Vigente
Borrador ──[Eliminar]──> (eliminado)
```

Al pasar a **Terminado**, el empleado queda **Inactivo** automáticamente — salvo que tenga otro contrato activo. El vencimiento automático de las 00:05 cambia solo el estado del contrato, no el del empleado.

### Qué pasa con el empleado cuando vence su contrato

El vencimiento automático **cambia solo el estado del contrato**: el empleado **sigue Activo**, con su horario, percepciones y deducciones. No se lo desactiva solo porque desactivar a un empleado cierra su horario y da de baja sus percepciones y deducciones, y porque quien sigue trabajando tras el vencimiento de un contrato a plazo pasa a ser indefinido.

Para que no queden olvidados, el sistema los hace visibles:

- En **Empleados**, el filtro **Contrato vencido sin renovar** lista a los empleados con el contrato vencido y ningún otro vigente.
- En **Asistencias → Por resolver**, la tarjeta **Contratos vencidos sin renovar** muestra cuántos son y abre ese listado.
- La campanita diaria de las 08:00 avisa de los contratos vencidos (ver **Mis notificaciones**).

En el **Escritorio**, la tarjeta **Contratos por vencer y fines de prueba** reúne en una lista los contratos que vencen pronto (o ya vencieron) y los que terminan su período de prueba en los próximos días, con el **Motivo** de cada uno y las acciones **Renovar** y **Dar de baja** sin salir de la tarjeta.

Desde el contrato se resuelve cada caso: **Renovar** (o extender la fecha de fin) si la relación continúa, o **Terminar** si el empleado se va (eso lo pasa a Inactivo; para liquidar en el sistema, crear la **Liquidación** antes de terminar, o usar **Dar de baja** desde la ficha del empleado).

### Contrato vencido: renovar o extender la fecha

Un contrato **Vencido** se puede continuar de dos maneras:

- **Renovar** (recomendado): crea un contrato nuevo y deja el anterior como **Renovado**, con su historial. Es la vía que aplica la regla del Art. 53 CLT (la segunda renovación a plazo pasa a Indefinido).
- **Editar y cambiar la fecha de fin**: si la nueva fecha de fin es **hoy o posterior**, al guardar el contrato vuelve a **Vigente** (y el empleado, si estaba inactivo por ese vencimiento, vuelve a estar activo). Si la fecha sigue en el pasado, el contrato permanece Vencido. Este camino corrige la fecha del mismo contrato y **no** cuenta como renovación.

---

## Acciones disponibles

### Desde la tabla de contratos
Agrupadas en el menú **Más acciones** (⋮) de cada fila:
- **Suspender / Reactivar** — disponible por fila según estado
- **Renovar** — contratos Vigentes o Vencidos de tipo distinto a Indefinido
- **Terminar** — solo contratos Vigentes. Si el empleado se va, es preferible **Dar de baja** desde su ficha: registra fecha, tipo y motivo, y permite calcular la liquidación antes de terminar el contrato (crear una liquidación exige un contrato vigente)
- **Generar PDF** — genera el PDF del contrato según la plantilla de la empresa
- **Subir / Reemplazar Firmado** — para adjuntar el PDF escaneado con firmas (el label cambia a "Reemplazar" si ya hay uno subido)
- **Descargar Firmado**

### Acciones masivas (bulk)
Seleccioná varios contratos con el checkbox y usá el menú de acciones masivas:
- **Activar seleccionados** — activa todos los que estén en Borrador
- **Suspender seleccionados** — suspende todos los Vigentes
- **Terminar seleccionados** — termina todos los Vigentes

Cada operación informa cuántos se procesaron y cuántos se ignoraron por no estar en el estado esperado.

---

## Renovación (Art. 53 CLT)

Al renovar un contrato a plazo fijo por segunda vez, el sistema convierte automáticamente el nuevo contrato en **Indefinido**, cumpliendo el Art. 53 del Código del Trabajo.

El modal de renovación avisa al usuario cuando esto ocurrirá antes de confirmar.

**Excepción:** la conversión automática se puede ajustar de dos maneras.
- **Para todos los contratos:** en **Configuración → General → Configuración de Contratos**, el interruptor **Pasar a indefinido en la segunda renovación (Art. 53 CLT)** (encendido por defecto). Apagado, la segunda renovación no cambia sola el tipo de contrato.
- **Para una renovación puntual:** con el interruptor encendido, el formulario de renovación muestra **Mantener a plazo fijo (excepción al Art. 53 CLT)**. Al activarlo hay que indicar el **motivo** y la fecha de fin; el contrato nuevo queda a plazo fijo y el motivo se guarda en sus notas.

> La conversión a Indefinido responde al Art. 53 del Código del Trabajo. Antes de apagarla o de usar la excepción conviene validarlo con el contador o un abogado.

### Datos de la renovación

| Campo | Cómo funciona |
|-------|---------------|
| **Fecha de Inicio** | Se propone el **día siguiente** al fin del contrato anterior, para no dejar un hueco ni superponer dos contratos. Se puede cambiar. |
| **Fecha de Finalización** | Obligatoria salvo que el nuevo contrato sea Indefinido. En plazo fijo y aprendizaje debe ser posterior al inicio y **no pasar de 1 año** (Art. 53 CLT); si pasa, el sistema no deja renovar. |
| **Salario** | Se propone el del contrato anterior. Si ese salario está **por debajo del mínimo legal**, se puede renovar con el **mismo valor** (el formulario muestra un aviso), pero un salario **nuevo** no puede quedar por debajo del mínimo. |

### Renovaciones previas

El sistema cuenta las renovaciones previas por los contratos marcados **Renovado**. Si un contrato anterior se cargó a mano (sin usar **Renovar**), el sistema no sabe que era una renovación. Para eso, el formulario del contrato a plazo fijo tiene el campo **Renovaciones previas**: se carga cuántas veces ya se renovó. Con **1 o más**, la próxima renovación pasa a Indefinido. El cambio queda en el historial de auditoría.

---

## Plantillas de contrato PDF

Cada empresa puede personalizar el PDF de cada tipo de contrato desde **Configuración → Plantillas de Contratos**. Se puede editar:

- **Párrafo introductorio** — texto de apertura con variables dinámicas
- **Cuerpo / Cláusulas** — cláusulas principales del contrato
- **Texto de cierre** — párrafo final antes de las firmas
- **Notas en firmas** — texto bajo las líneas de firma
- **Etiquetas de firma** — etiqueta del lado empleado y del lado empleador
- **Título del documento** — reemplaza "CONTRATO INDIVIDUAL DE TRABAJO"
- **Subtítulo** — reemplaza el tipo derivado automáticamente (ej: "Por Tiempo Indefinido")
- **Referencia al artículo legal** — el texto "(En cumplimiento del Art. 48...)" puede editarse o borrarse para ocultarlo
- **Encabezado de empresa** — mostrar u ocultar logo, nombre y datos de contacto
- **Pie de página** — mostrar u ocultar "Documento generado el..."

### Variables disponibles en plantillas

Las variables se reemplazan automáticamente con los datos del contrato y el empleado al generar el PDF:

| Variable | Valor |
|----------|-------|
| `{nombre_empleado}` | Nombre completo del empleado |
| `{ci_empleado}` | Cédula de identidad |
| `{cargo}` | Nombre del cargo |
| `{salario}` | Monto del salario formateado |
| `{salario_en_palabras}` | Salario escrito en palabras |
| `{nombre_empresa}` | Razón social de la empresa |
| `{representante_legal}` | Nombre del representante legal |
| `{ciudad}` | Ciudad de la empresa |
| `{dia}` / `{mes}` / `{año}` | Fecha de inicio del contrato |
| `{dias_prueba}` | Días del período de prueba |
| `{duracion_contrato}` | Duración en palabras (ej: "seis (6) meses") |
| `{tipo_jornada}` | DIURNA / NOCTURNA / MIXTA |
| `{horas_semanales}` | Horas semanales de trabajo |

---

## Cláusulas adicionales

Al crear o editar un contrato, se puede agregar una sección de **Cláusulas Adicionales** específica para ese empleado. Estas se muestran en el PDF después de las cláusulas de la plantilla.

---

## Alertas y notificaciones

- **Badge en el menú lateral** — muestra en naranja la cantidad de contratos por vencer según los días configurados en Ajustes Generales
- **Tab "Por vencer"** en la lista — filtra automáticamente los contratos próximos a vencer
- **Notificación diaria en campanita** — a las 08:00 el sistema notifica sobre contratos vencidos o próximos a vencer; cada contrato se notifica una sola vez hasta que la notificación sea leída. Se puede apagar o pasar al correo desde **Mis notificaciones**
- **Alerta al generar nómina** — si hay contratos por vencer al momento de generar recibos, aparece un aviso con link al reporte

---

## Contrato firmado

El PDF del contrato firmado (**Subir Firmado** / **Descargar Firmado**) se guarda en un disco privado y solo se abre desde el panel con sesión iniciada y permiso. Los contratos subidos antes se movieron al disco privado al actualizar el sistema.

## Contratos vigentes de empleados dados de baja

Si un empleado se marca como **Inactivo** sin pasar por **Terminar contrato** o por **Liquidación**, su contrato sigue «Vigente» y aparece en los reportes y alertas. Un administrador del servidor lo regulariza con `php artisan contracts:close-stale --dry-run` (lista) y luego sin `--dry-run`: termina el contrato con fecha de baja igual a la última asistencia y deja constancia en las notas. Los empleados con una liquidación abierta se informan aparte: su contrato se cierra al **Cerrar** la liquidación. La fecha de terminación ahora se guarda también al usar **Terminar contrato**.

## Historial de cambios

Cada contrato registra automáticamente todos los cambios de estado, salario, cargo y fechas. El historial está disponible en el tab **Historial de cambios** dentro del detalle del contrato, mostrando quién hizo cada cambio y cuándo.

---

## Reporte de contratos

Ver **Empleados → Reporte de Contratos** para acceder a 7 vistas especializadas con filtros y exportación PDF/Excel. También accesible desde el botón **Ver Reporte** en el encabezado de la lista de contratos.

> Ver el capítulo **Reporte de Contratos** para el detalle completo de las 7 vistas disponibles.
