# Asistencias

El módulo de Asistencias registra las entradas y salidas de los empleados y calcula automáticamente horas trabajadas, horas extra, tardanzas y ausencias, en base al horario fijo o patrón de rotación vigente de cada empleado.

> Para configurar horarios y patrones de rotación (incluyendo el planificador visual de turnos), ver el capítulo **Horarios**.

## Por resolver

Ir a **Asistencias → Por resolver** para ver en una sola pantalla todo lo que RR.HH. tiene pendiente. Cada tarjeta muestra un contador y la fecha más antigua; el botón **Resolver** abre la lista correspondiente ya filtrada, donde están las acciones para resolver cada caso.

![Pantalla Por resolver con una tarjeta por tipo de pendiente](/docs-images/07-asistencias-por-resolver.png)

| Tarjeta | Qué cuenta | Dónde se resuelve |
|---------|-----------|-------------------|
| **Jornadas sin salida** | Jornadas anteriores a hoy con entrada y sin salida | **Asistencias**, con el filtro *Sin salida registrada* (acción **Corregir marcaciones**, o **Cerrar con la salida esperada** para varias a la vez) |
| **Tardanzas por aprobar** | Minutos de atraso sin decisión de descuento | **Asistencias**, pestaña *Requieren atención* |
| **Horas extra por aprobar** | Horas sobre el horario sin aprobar | **Asistencias**, pestaña *Requieren atención* |
| **Jornadas sin horario ese día** | Jornadas con marcaciones y sin horario esperado (el empleado no tiene horario o trabajó en un día libre): no se les calculan tardanza ni extras | **Asistencias**, pestaña *Requieren atención* |
| **Ausencias por revisar** | Ausencias en estado *Pendiente* | **Ausencias**, pestaña *Pendientes* |
| **Fallos de marcación** | Fallos *Pendientes* que se pueden resolver (no cuenta los rostros no reconocidos) | **Fallos de marcación**, pestaña *Para revisar* |
| **Empleados sin horario** | Empleados activos sin horario fijo, rotación ni turnos planificados (no se les calculan horas, tardanzas ni ausencias) | **Empleados**, filtro *Sin horario asignado* (acción **Asignar horario**) |
| **Empleados sin ninguna marcación** | Empleados activos que no marcaron nada en los últimos 7 días y no están de vacaciones ni con licencia aprobada (ni ingresaron hace menos de 7 días) | Aviso semanal en la campanita, los lunes 08:58 (ver **Notificaciones**) |
| **Llegadas tarde masivas** | Sucursales donde 4 o más personas (y al menos el 40% de quienes ya marcaron) llegaron tarde hoy y no hay un día especial cargado | Aviso en la campanita, de lunes a sábado entre 08:15 y 12:15, un aviso por día. Permite cargar un **Día especial** (temporal, lluvia) antes de que cuente como atraso |
| **Hábitos de marcación repetidos** | Personas que, en 3 de las últimas 4 semanas, marcaron solo la salida, dejaron la jornada sin salida, entraron más de una hora tarde (suele ser un horario mal asignado) o tocaron el botón equivocado (fallos descartados automáticamente) | Resumen semanal en la campanita, los lunes 09:02, con las fechas de cada hábito. Solo informa: la conversación con la persona la hace RR.HH. |
| **Sucursal casi sin marcaciones** | Sucursales donde marcó el 20 % o menos de quienes ya debían haber marcado (mínimo 3 personas con turno iniciado) | Aviso diario en la campanita, de lunes a sábado a las 10:30 (ver **Notificaciones**); primero revisar los terminales de esa sucursal |
| **Celulares habilitados sin vincular** | Empleados activos habilitados para marcar desde el celular que todavía no vincularon el suyo (no pueden marcar hasta que lo hagan) | **Empleados**, filtro *Estado del celular* = *Habilitado, sin vincular* (acción **Avisar por WhatsApp** al habilitar, o pedirles que abran el enlace de vinculación) |
| **Contratos vencidos sin renovar** | Empleados activos cuyo contrato venció y que no tienen otro vigente (siguen cobrando y marcando hasta que se renueve o termine el contrato) | **Empleados**, filtro *Contrato vencido sin renovar* (acciones **Renovar** o **Terminar** desde el contrato) |

- Las tres primeras tarjetas consideran solo los últimos 30 días; lo más viejo se revisa desde el listado completo.
- El menú **Por resolver** muestra la suma de pendientes como insignia.
- Cada tarjeta aparece solo si el usuario puede ver el módulo correspondiente (por ejemplo, quien no ve Ausencias no ve esa tarjeta).
- Cuando no hay nada pendiente, la pantalla muestra **Todo al día**.

## Monitor en vivo

Ir a **Asistencias → Monitor en vivo** para ver, mientras ocurre, qué pasa hoy con la asistencia. La página se actualiza sola cada 20 segundos (no hace falta recargar) y solo consulta: no modifica nada.

**Qué muestra:**

| Zona | Contenido |
|------|-----------|
| **Aviso de terminales** | Franja roja arriba cuando algún terminal está **sin conexión o sin vincular**, con su nombre y sucursal. Un terminal caído no registra marcaciones, así que lo que figura como **Sin marcar** o **Ausente** en esa sucursal puede no ser real: revisar el equipo antes de dar la falta por cierta. Incluye un enlace a **Terminales** |
| **Tarjetas** | Una sola fila con Presentes ahora, Con retraso, Sin marcar, Ausentes, Sin salida, En descanso, Aún no inician, Terminaron y De permiso. Los números de **Sin marcar**, **Ausentes** y los demás que piden acción se pintan de color cuando son mayores que cero. Un clic en una tarjeta filtra la lista por ese estado; otro clic lo quita |
| **Empleados hoy** | Una fila por empleado activo con su estado, horario de hoy, última marcación y detalle (minutos de retraso, tiempo en descanso, cuánto falta para que entre). Lo que requiere atención aparece primero. El nombre abre la ficha mensual del empleado. Con los botones **Lista plana** y **Agrupar por sucursal** se elige cómo verla: agrupada, cada sucursal tiene su bloque con la cantidad de empleados |
| **Por sucursal** | Una fila por sucursal con **Presentes** (sobre el total), **Sin marcar** y **Ausentes** (en rojo cuando hay), la hora de la última marcación de ese día y el estado de sus terminales (**En línea**, **Desconectado**, **Sin vincular**, **Nunca conectado** o **Fuera de horario**; al pasar el cursor se ve el nombre y el último latido). Las sucursales que piden acción aparecen primero |
| **Alertas del momento** | Quien debía entrar y no marcó, quien se fue sin marcar la salida, descansos de más de 60 minutos y marcaciones de hoy fuera de radio o sin ubicación que siguen sin revisar |
| **Últimas marcaciones** | Las 15 marcaciones más recientes de hoy |

**Estados:**

| Estado | Significado |
|--------|-------------|
| **En turno** | Marcó entrada (o terminó un descanso) y no salió. Incluye turnos nocturnos que empezaron ayer y siguen abiertos |
| **Sin salida** | Su turno terminó hace más de 1 hora y su última marcación sigue abierta (entrada o descanso sin cerrar): se fue sin marcar la salida. Es el momento de preguntarle, mientras se acuerda; después se corrige en **Por resolver** |
| **En descanso** | Marcó inicio de descanso y no marcó el fin |
| **Terminó** | Marcó su salida |
| **Sin marcar** | Su turno ya empezó y no tiene ninguna marcación |
| **Aún no inicia** | Tiene turno hoy, pero todavía no es la hora de entrada |
| **Ausente** | El sistema detectó la ausencia y RR.HH. todavía no la justificó, o la marcó como injustificada |
| **De permiso** | Ausencia justificada, permiso, vacaciones o día excluido del cálculo |
| **Sin turno hoy** | No tiene horario ese día (se oculta con **Solo quienes tienen turno hoy**) |

**Filtros:** empresa (solo si hay más de una), sucursal, departamento, búsqueda por nombre o CI y la casilla **Solo quienes tienen turno hoy** (activada por defecto).

**Pantalla grande:** el botón **Pantalla grande** oculta el menú y los filtros, agranda la letra y deja las tarjetas, el aviso de terminales, la lista, el resumen por sucursal y las alertas; **Pantalla completa** pone el navegador a pantalla completa. Sirve para dejar la página fija en un monitor de RR.HH. La dirección conserva los filtros, la forma de la lista y el modo (`?pantalla=1`, `?agrupar=1`), así que se puede guardar como favorito.

> El horario de cada empleado se consulta con una memoria corta (5 minutos): si se cambia un horario, el monitor lo refleja en unos minutos. Para resolver lo pendiente (tardanzas, ausencias, jornadas sin salida) usar **Por resolver**.

Para ver la página hace falta el mismo permiso que para el listado de **Asistencias**.

## Mi equipo

Ir a **Mi equipo** (en el menú, arriba) para ver el estado de hoy de las personas a tu cargo: quién está en turno, en descanso, sin marcar, ausente, con retraso o de permiso. La foto de hoy es de **solo consulta**, se actualiza sola cada 30 segundos y usa los mismos contadores del Monitor en vivo (tocar una tarjeta filtra la lista; hay buscador por nombre o CI). La aprobación de tardanzas, extras y permisos sigue siendo de RR.HH. Debajo de la lista están los **Pedidos de horas extra** del equipo y el botón **Pedir horas extra** (ver **Pedido previo de horas extra**).

Quién aparece en tu equipo depende de tus permisos y de la ficha vinculada a tu usuario:

| Permiso | A quién ves |
|---------|-------------|
| **Ver su equipo** | A quienes te reportan, directa o indirectamente (campo **Reporta a** de la ficha del empleado). |
| **Ver su sucursal** | Además, a todo el personal activo de tu sucursal. |

> Tu usuario debe estar vinculado a tu ficha de empleado (se hace en el perfil o desde **Usuarios**). Sin esa ficha, o si nadie te tiene como superior, la página lo avisa en vez de mostrar una lista vacía. Tampoco aparecés vos en tu propio equipo. Los roles sugeridos **Jefe de equipo** y **Supervisor de sucursal** traen estos permisos.

---

## Modos de marcación

Ir a **Terminales y dispositivos → Modos de Marcación** para ver los enlaces y códigos QR de cada modo.

### Terminal compartida (kiosco)
Un dispositivo fijo en la sucursal (tablet o PC). Todos los empleados marcan desde ese mismo equipo. No requiere que el empleado tenga cuenta en el sistema. El reconocimiento facial identifica automáticamente quién está marcando.

Cada terminal tiene su propia URL con un código único (ej: `/terminal/a3x9bc7q`) y debe vincularse una vez al sistema. Ver el capítulo **Terminales de Marcación**.

### Modo móvil
El empleado usa su propio dispositivo (celular o tablet). Puede marcar desde cualquier lugar. Útil para empleados remotos o en campo. A diferencia de la terminal compartida, cada dispositivo se vincula a un único empleado — ver la sección **Dispositivo personal (vinculación)** más abajo.

> **Por defecto se marca solo desde el terminal.** El modo móvil se habilita por empleado, sucursal o empresa — ver **Quién puede marcar desde el celular**.

---

## Gestión de Terminales

Ir a **Terminales y dispositivos → Terminales** para administrar los dispositivos físicos de marcación: crearlos, **vincularlos** al sistema (con un código que aprueba un administrador, o con un enlace de configuración), ver si están en línea, activarlos, desactivarlos o revocar su acceso.

> El detalle completo —paso a paso de la vinculación, estados de conectividad, solicitudes de vinculación y solución de problemas— está en el capítulo **Terminales de Marcación**.

### Marcar en el terminal de otra sucursal

Cada terminal reconoce solo a los empleados de su propia sucursal. Para que quienes ocupan un cargo (por ejemplo, **Supervisor de Sucursal**) puedan marcar también en otros locales, ir a **Organización → Cargos**, editar el cargo y elegir en **Marcación en terminales**:

| Opción | Dónde pueden marcar |
|--------|--------------------|
| **Solo en su sucursal** | Solo en el terminal de su sucursal (de fábrica) |
| **En su sucursal y en las que se elijan** | En la propia más las que se agreguen en **Sucursales adicionales** |
| **En cualquier sucursal** | En el terminal de cualquier sucursal |

- Vale para todos los que ocupan el cargo, incluidos los futuros. Se toma el cargo de su contrato vigente; si cambia de cargo, se actualiza solo.
- Los terminales incorporan o quitan a esas personas en su próxima sincronización (unos minutos). Para reconocerlas, **el rostro de quienes ocupan el cargo se copia a los terminales** de esas sucursales; por eso conviene mencionarlo en el aviso de privacidad de la empresa.
- La marcación queda registrada como cualquier otra, con la sucursal donde se hizo, y **no** se señala como atípica.
- Una marcación en el terminal de una sucursal donde la persona **no** tiene permiso sigue marcándose como **marcación en sucursal diferente** (se registra igual pero queda señalada, para detectar situaciones atípicas sin bloquear al empleado).
- Si lo único que se necesita es que marquen desde su celular, alcanza con **Marcación desde el celular** (el celular no depende de la sucursal).

---

## Dispositivo personal (vinculación)

A diferencia de la terminal compartida, el dispositivo personal (celular o tablet propio del empleado) se vincula a un único empleado y **no requiere que un administrador genere ningún enlace**: el propio empleado se vincula desde `/vincular-dispositivo`.

### Quién puede marcar desde el celular

El campo **Marcación desde el celular** tiene tres valores: **Heredar**, **Sí, puede marcar desde el celular** y **No, solo desde el terminal**. Se define en cinco niveles y gana el más específico (**Heredar** significa «que decida el nivel siguiente»):

1. La ficha del **empleado** (sección **Asignación Laboral**).
2. El **cargo** (**Organización → Cargos**, campo **Marcación desde el celular**): sirve para habilitar de una vez a todos los Supervisores o Gerentes, incluidos los que se incorporen después. Se toma el cargo del contrato vigente del empleado.
3. La **sucursal** (sección **Información general**).
4. La **empresa** (sección **Configuración**).
5. **Configuración → Configuración General → Configuración Laboral → Permitir marcar desde el celular por defecto** (apagado de fábrica: solo terminal).

En **Empleados** se ve la columna **Marca desde el celular** (con el nivel que la define, por ejemplo «No (de la sucursal)») y el filtro **Marcación desde el celular**. Para cambiar varios a la vez: seleccionar y usar la acción masiva **Marcación desde el celular**. Para una sola persona, sin abrir la ficha: en el menú de acciones de la fila, **Habilitar celular** / **Deshabilitar celular** (pide confirmación) y, cuando ya puede marcar pero todavía no vinculó su celular, **Avisar por WhatsApp (vincular celular)**.

**Estado del celular.** El detalle de la columna **Marca con** del listado de Empleados (también en la ficha, como **Estado del celular**) y su filtro **Estado del celular** resumen en qué punto está cada persona:

| Estado | Qué significa | Qué hacer |
|--------|---------------|-----------|
| **No habilitado** | No puede marcar desde el celular (solo desde el terminal) | Nada, salvo que lo necesite: **Habilitar celular** |
| **Habilitado, sin vincular** | Tiene el permiso pero todavía no vinculó su celular | Pedirle que abra el enlace de vinculación (el botón **Avisar por WhatsApp** de **Habilitar celular** lo envía) |
| **Vinculado, sin conexión** | Vinculó el celular pero todavía no se conectó | Pedirle que abra la app de marcación una vez |
| **Activo** | Se conectó en los últimos 7 días | Nada |
| **Sin uso reciente** | Lleva más de 7 días sin conectarse | Revisar si todavía lo usa; si perdió el celular, **Revocar** el dispositivo |

Al pasar el cursor sobre el estado se ve la fecha de la última conexión. **Estos estados no generan avisos**: un celular duerme y solo informa mientras la app está abierta, así que «sin uso reciente» no es una falla. Los habilitados sin vincular aparecen en la tarjeta **Celulares habilitados sin vincular** de **Por resolver**.

- Al **deshabilitar** a un empleado (o a su cargo, sucursal o empresa) se **revoca en el momento** su celular vinculado; el celular deja de marcar en su próxima conexión.
- Si alguien sin permiso intenta vincular su celular, ve el mensaje «Tu usuario no está habilitado para marcar desde el celular» y RR.HH. recibe el aviso **Vinculación de celular sin permiso** (no se repite mientras no se lea).

**Habilitar a una persona en pocos pasos:** desde el aviso de la campanita, **Ver empleado y habilitar** abre su ficha. Ahí, el botón **Habilitar celular** (menú **Más acciones**, arriba junto a **Editar**) pide confirmación y le da el permiso solo a esa persona. Al terminar aparece el aviso **Celular habilitado** con el botón **Avisar por WhatsApp**, que abre un mensaje listo para enviarle con el enlace de vinculación y lo que tiene que hacer (cédula y fecha de nacimiento). El botón solo aparece si el empleado está activo, todavía no puede marcar desde el celular y quien mira tiene permiso para editar empleados. La ficha tiene además la sección **Marcación: rostro y celular**: el estado del rostro, el estado del celular (con la fecha de vinculación si ya lo vinculó), si puede marcar (y de dónde sale ese permiso) y cuándo se conectó por última vez.

### Cómo se vincula un empleado

1. El empleado abre `/vincular-dispositivo` desde su celular
2. Ingresa su **CI** y **fecha de nacimiento**
3. Si los datos coinciden con un empleado activo **habilitado para marcar desde el celular**, el sistema emite un token de sincronización para ese dispositivo
4. El empleado ya puede usar `/marcar` desde su celular con reconocimiento facial, igual que en la terminal compartida

> La CI + fecha de nacimiento **no reemplaza** el reconocimiento facial como control real — es solo el paso para que el dispositivo identifique a qué empleado pertenece. Cada marcación sigue exigiendo que el rostro coincida.

### Un solo dispositivo vinculado a la vez

Cada empleado puede tener **un único dispositivo activo**. Si vincula uno nuevo (por ejemplo, cambió de celular), el sistema:

- Revoca automáticamente el acceso del dispositivo anterior
- Notifica a los administradores con acceso a dispositivos de empleados (campanita + email; cada usuario puede ajustarlo en **Mis notificaciones**)

### Ver el historial de dispositivos

Ir a **Terminales y dispositivos → Dispositivos de Empleados** para ver todas las vinculaciones, pasadas y presentes, de todos los empleados. A diferencia de las Terminales, este historial es de **solo lectura por diseño**: los registros se crean automáticamente al vincularse, nunca a mano.

| Columna | Descripción |
|---------|-------------|
| **Empleado** | Dueño del dispositivo |
| **Estado** | Vinculado o Desvinculado |
| **Dispositivo** | Marca y modelo, cuando el navegador los reporta automáticamente (no todos los navegadores lo hacen — por ejemplo, Safari/iPhone nunca) |
| **Vinculado** | Fecha de vinculación |
| **Desvinculado** | Fecha en que dejó de estar activo (vacío si sigue vinculado) |
| **MAC** | Dirección MAC, si se cargó manualmente |

Desde el detalle de un dispositivo se pueden completar a mano los datos que el navegador no reportó (marca, modelo, número de serie, MAC, notas) — igual que en la ficha de una Terminal.

### Revocar un dispositivo

Si un empleado perdió su celular o cambió de dispositivo sin avisar, un administrador puede revocar el acceso manualmente:

1. Ir a **Terminales y dispositivos → Dispositivos de Empleados**
2. Localizar el dispositivo activo del empleado
3. Clic en **Revocar** (solo aparece con permiso para editar dispositivos de empleados)
4. Confirmar

Al revocar, el dispositivo pierde acceso de inmediato. El empleado deberá vincularse de nuevo con CI + fecha de nacimiento la próxima vez que quiera marcar desde el celular.

---

## Reconocimiento facial

El sistema usa reconocimiento facial para identificar al empleado sin usuario ni contraseña. El proceso tiene dos etapas: **registro** y **aprobación**.

### Proceso completo de registro facial

Para encontrar a quienes todavía no tienen rostro, ir a **Empleados** y filtrar **Reconocimiento facial → Sin rostro registrado**. Hay dos formas de enrolar a un empleado activo, ambas desde el menú de acciones de su fila o desde la sección **Marcación: rostro y celular** de su detalle:

**Opción A — Enrolar rostro (el administrador captura):**

1. Clic en **Enrolar rostro** (**Re-enrolar rostro** o **Actualizar rostro** si ya tiene uno, lo que reemplaza el anterior)
2. Capturar el rostro con la cámara del equipo, con el empleado presente
3. El registro queda **Aprobado** de inmediato: no requiere aprobación posterior

**Opción B — Enlace de enrolamiento (el empleado captura):**

1. Clic en **Generar enlace de enrolamiento** (o, en **Terminales y dispositivos → Registro Facial**, el botón **Generar Enlace** con vigencia de 4, 24 o 72 horas). El enlace vence según el tiempo configurado en **Configuración General**
2. El empleado abre el enlace en su celular o PC con cámara y sigue la captura (el sistema toma varias muestras). Si su empresa cargó un aviso de privacidad, primero debe tildar **He leído y acepto el aviso de privacidad**: sin eso la cámara no arranca. El registro queda **Pendiente de aprobación**
3. Ir a **Terminales y dispositivos → Registro Facial**, buscar el registro, revisar la imagen y el score de calidad, y clic en **Aprobar** (o **Rechazar** si la calidad es insuficiente)
4. Si el enlace venció o se perdió, usar **Ver Enlace** o **Regenerar Enlace** en esa misma lista

Una vez aprobado, el terminal de la sucursal incorpora el rostro en su siguiente sincronización y el empleado puede marcar.

### Consentimiento del aviso de privacidad

Si la empresa cargó un **aviso de privacidad** (**Organización → Empresas → Aviso de privacidad**), se le pide aceptarlo al empleado en dos momentos: al registrar su rostro por enlace (Opción B) y la **primera vez que vincula su celular** en `/vincular-dispositivo` (el aviso aparece después de ingresar CI y fecha de nacimiento, con una casilla obligatoria). Cada aceptación guarda quién, cuándo, desde qué dispositivo y **qué versión** del aviso aceptó, junto con una copia del texto de ese momento.

En **Empleados** hay una columna **Aviso de privacidad** (oculta por defecto) y un filtro del mismo nombre:

| Estado | Significado |
|--------|-------------|
| **Vigente** | Aceptó la versión actual del aviso de su empresa |
| **Desactualizado** | Aceptó una versión anterior: la empresa cambió el aviso desde entonces |
| **Sin registro** | Nunca registró una aceptación (por ejemplo, quienes se enrolaron o vincularon antes de esta función, o los enrolados por un administrador) |
| **Sin aviso** | Su empresa no cargó ningún aviso |

> El sistema **no vuelve a pedir** la aceptación cuando cambia la versión: el estado **Desactualizado** sirve para que RR.HH. decida si hace falta pedirla de nuevo. El enrolamiento con el administrador presente (Opción A) y los empleados ya vinculados no pasan por la casilla.

### Estados del registro facial

| Estado | Descripción |
|--------|-------------|
| **Pendiente de Captura** | Enlace generado, el empleado aún no capturó |
| **Pendiente de Aprobación** | Rostro capturado, esperando revisión del admin |
| **Aprobado** | Activo, el empleado puede marcar |
| **Rechazado** | Captura rechazada, debe generarse un nuevo enlace |
| **Expirado** | El token venció antes de completar la captura |

### Calidad del registro

| Nivel | Score | Color |
|-------|-------|-------|
| Alta | ≥ 0.85 | Verde |
| Media | ≥ 0.70 | Amarillo |
| Baja | < 0.70 | Rojo |

Se recomienda aprobar solo registros con calidad media o alta.

### Expiración

Los registros faciales tienen una vigencia configurable (en **Configuración General**). Al expirar, el empleado debe renovar su registro repitiendo el proceso desde el Paso 1.

---

## Tipos de eventos de marcación

Cada vez que un empleado interactúa con el sistema de asistencia, se registra un evento:

| Tipo | Descripción |
|------|-------------|
| **Entrada jornada** | Inicio del turno |
| **Inicio descanso** | Pausa (ej: almuerzo) |
| **Fin descanso** | Regreso de pausa |
| **Salida jornada** | Fin del turno |

> Estando en pausa también se puede marcar **Salida** directamente (por ejemplo, quien se va sin marcar el fin del descanso). Esa pausa no se descuenta de las horas trabajadas, porque no tiene fin.

### Segundo turno el mismo día

Después de marcar la **salida**, el empleado puede marcar una **nueva entrada** el mismo día (por ejemplo, quien cubre dos turnos seguidos o un turno partido). Cada par entrada/salida es un **tramo** de la misma jornada:

- Las **horas trabajadas** son la suma de los tramos; el tiempo entre una salida y la siguiente entrada **no se cuenta**.
- La **tardanza** se calcula con la **primera entrada** del día y la **salida anticipada** con la **última salida**.
- Mientras el segundo tramo está abierto (hay entrada sin salida) el día aparece **incompleto** y no muestra hora de salida ni horas trabajadas.
- Las horas que superen las esperadas por el horario se calculan como **horas extra**, que RR.HH. aprueba como cualquier otra (ver **Aceptar doble turno como jornada normal** más abajo).
- Entre la salida y la nueva entrada debe pasar un **mínimo** (5 minutos por defecto, configurable en **Configuración → Configuración General → Configuración Laboral**). Antes de ese tiempo el terminal no ofrece la entrada, para evitar reentradas por error.
- Después de la **entrada** también debe pasar un mínimo antes de poder marcar la **salida** (2 minutos por defecto): una salida segundos después de entrar no se acepta. Y una jornada abierta de ayer con la última marcación de hace más de 16 horas (límite configurable) ya no recibe la salida; queda para corregir desde **Sin salida registrada**.
- En el **terminal**, tras una salida la nueva entrada **nunca se registra sola**: el empleado debe tocar **Entrada** en la pantalla. En el celular hay que tocar **Marcar**.
- Tras marcar la **entrada**, la pantalla de confirmación del terminal recuerda la hora de fin del turno (*Tu turno termina a las HH:MM. No olvides marcar la salida.*) cuando el empleado tiene horario ese día y el terminal lo pudo consultar.
- Si el terminal estuvo **sin conexión** y recuerda una jornada abierta con más horas que el **límite de jornada nocturna abierta** (por defecto 16 h), la ignora y ofrece solo **Entrada**, igual que hace el servidor. Así una salida olvidada hace días no bloquea la marcación del empleado.

### Jornadas sin salida

Si un empleado marca **entrada** y nunca marca **salida**, la jornada queda abierta: no se calculan sus horas. Para que no pase inadvertido:

- **Filtro "Sin salida registrada"** en **Asistencias** (listado de jornadas): muestra las jornadas de días anteriores a hoy cuyo último evento no es una salida (se cuentan desde el día siguiente al turno, así un turno nocturno de ayer ya terminado aparece y uno de hoy en curso no). Se combina con las pestañas, por ejemplo **Incompletos**.
- **Aviso diario en la campanita** (08:52) para quienes pueden ver asistencias: indica cuántas jornadas quedaron sin salida y cuál es la más antigua, con un botón **Ver jornadas** que abre el listado con el filtro activo. No se repite mientras el aviso anterior siga sin leer. Si algunas se pueden cerrar con la hora de salida del horario, el aviso indica cuántas: es la propuesta diaria, que RR.HH. revisa y aprueba con **Cerrar jornadas sin salida** (nada se cierra solo). Se consideran los últimos 30 días.
- **Para corregirla**, abrir la jornada y agregar la salida que falta desde sus marcaciones.

**Cerrar varias jornadas a la vez:** en **Asistencias**, con el filtro *Sin salida registrada* activo, marcar las jornadas (o **Seleccionar todos**) y elegir **Cerrar con la salida esperada** en el menú de acciones masivas. La ventana de confirmación resume cuántas se cerrarán y cuántas se omitirán, y por qué. A cada jornada se le agrega como salida la **hora de fin de su horario esperado** (en un turno que cruza medianoche, del día siguiente); queda como marcación **Manual** y la jornada se recalcula. Se omiten, y quedan para corregir a mano con **Corregir marcaciones**:

- las que quedaron **en un descanso** (hay que decidir cómo cerrarlas),
- las **sin horario esperado** (no hay hora de salida para proponer),
- las cuya salida esperada es **anterior a su última marcación**,
- las cuya **primera entrada está a más de 3 horas del inicio del horario**: suele ser la salida del turno anterior marcada como entrada, y cerrarla con la salida del horario daría una jornada de casi 24 horas,
- las **dentro de una nómina ya generada** del empleado,
- las con **extras o tardanza aprobadas**, ajuste manual o doble turno aceptado como jornada normal.

![Ventana de confirmación de Cerrar jornadas sin salida con el resumen de cuántas se cierran y cuántas se omiten](/docs-images/07-asistencias-cerrar-sin-salida.png)

> Es una ayuda para no cargar a mano decenas de jornadas olvidadas: la hora propuesta es la del horario, no la real. Si las horas reales importan (por ejemplo, para horas extra), corregirlas una por una.

**Descartar jornadas sin horario (marcaciones de prueba):** en el listado de Asistencias, con las jornadas *sin horario esperado* seleccionadas, la acción masiva **Descartar jornadas sin horario** las elimina junto con sus marcaciones. Sirve para limpiar lo que dejó la instalación de un terminal. Solo la ve quien puede eliminar jornadas, el modal indica cuántas se eliminarán y **no se puede deshacer**. Se omiten las jornadas que ya tienen horario esperado o aún no están calculadas, las dentro de una nómina ya generada y las con extras o tardanza aprobadas, ajuste manual o doble turno aceptado.

> **Mínimo entre salida y nueva entrada en turnos nocturnos:** el mínimo configurado también se aplica cuando la salida quedó en la jornada del día anterior. Una entrada marcada en el mismo minuto de esa salida ya no abre una jornada nueva por error.

Si el empleado después marca una **salida** y la jornada abierta es de hace 2 o más días, el sistema no la cuelga de esa jornada vieja: queda como **conflicto** en **Fallos de Marcación**, con una sección **Jornada abierta anterior** que enlaza a la jornada sin salida. Primero se corrige esa jornada y recién después se resuelve el conflicto.

### Orígenes

| Origen | Descripción |
|--------|-------------|
| **Terminal (kiosco)** | Desde dispositivo compartido de la sucursal |
| **Móvil** | Desde el dispositivo personal del empleado |
| **Manual (admin)** | Ingresado manualmente por el administrador |

---

## Control de ubicación del celular

Cuando alguien marca desde su celular, el sistema guarda dónde estaba. Según cómo se configure, esa ubicación solo se registra o además se compara con su lugar de trabajo.

| Caso | Cómo se configura | Qué pasa al marcar |
|------|-------------------|--------------------|
| **De campo** (sin lugar fijo) | No cargar nada | Solo se registra la ubicación de cada marcación. Si el celular no la entrega, no deja marcar hasta activar la ubicación |
| **Lugar fijo propio** (casa, oficina de un cliente) | En la ficha del empleado: **Lugar de trabajo** (latitud y longitud) y, si hace falta, **Radio de marcación** | Se compara con su punto |
| **Sucursal** | En la sucursal: activar **Controlar la ubicación del celular** (usa las coordenadas de la sucursal) y, si hace falta, **Radio de la sucursal** | Se compara con la sucursal. Un empleado con su propio punto usa el suyo |

El radio sale, en este orden, del empleado, de la sucursal o de **Configuración → Configuración General → Configuración Laboral → Radio de marcación desde el celular** (150 metros de fábrica). Se acepta entre 25 y 2000 metros.

**Qué pasa fuera del radio:** la marcación **se acepta igual** (así un GPS impreciso no bloquea a nadie) pero queda señalada. La comparación se hace en el servidor al sincronizar, por lo que funciona también si el celular marcó sin conexión.

**Dónde se revisa:**
- **Marcaciones** (buscar con **Ctrl+K**): columnas **Control de ubicación** (con la distancia en metros) y **Revisión de ubicación**, y el filtro **Control de ubicación**. Con permiso para editar marcaciones, la fila ofrece **Aprobar ubicación** o **Descartar ubicación**; queda registrado quién decidió y cuándo. Descartar no elimina la marcación: para corregirla usar **Corregir marcaciones** en la jornada. El detalle de la marcación (**Ver**) muestra el mapa, la distancia al punto de trabajo, el radio permitido, un enlace al punto y quién revisó la ubicación y cuándo (el punto y el radio son los vigentes hoy).
- **Por resolver**: tarjeta **Marcaciones fuera de radio** con las que siguen sin revisar.

> La ubicación es un dato personal: el aviso de privacidad que carga la empresa (**Empresas → Aviso de privacidad**) debe mencionarla. Se acepta al vincular el celular.

## Marcaciones manuales

Si un empleado no puede marcar por problema técnico, olvido u otra razón, el administrador puede agregar eventos manualmente.

### Crear una marcación desde el listado de marcaciones

1. Abrir **Marcaciones** (no está en el menú: buscar «Marcaciones» con **Ctrl+K**)
2. Clic en **Nueva marcación**
3. Seleccionar **empleado**, **tipo de evento** (entrada, salida, etc.) y **fecha y hora**
4. Guardar

> **Ir a la jornada de una marcación:** en **Marcaciones**, el botón **Ver jornada** de cada fila abre el día de asistencia al que pertenece, donde se ven todas sus marcaciones juntas. Para corregir varias de una vez, usar **Corregir marcaciones** desde **Asistencias → Asistencias**. El botón solo aparece a quien puede ver las asistencias.

### Crear una marcación desde el detalle del día

Desde el detalle de un registro de asistencia (**Asistencias → Asistencias** → clic en el registro), se puede gestionar directamente la lista de marcaciones del día:

1. Ir a la sección **Marcaciones** al pie de la página
2. Clic en **Nueva marcación**
3. Seleccionar el tipo de evento y la hora
4. Guardar — el sistema recalcula automáticamente el resumen del día

### Editar una marcación existente

Desde la sección **Marcaciones** del detalle del día, clic en el ícono de edición del evento.

> ⚠️ Al editar una marcación, solo se puede modificar el **tipo de evento** y la **hora**. La fecha no puede cambiarse para evitar mover el evento a otro día de forma accidental.

> Al guardar se valida el día completo igual que en **Corregir marcaciones**: no se admiten horas futuras ni una secuencia imposible (por ejemplo, una salida de descanso sin inicio de descanso); en ese caso no se cambia nada y se explica el motivo. Si se guarda, la marcación queda con canal **Manual** y la jornada se recalcula.

Después de editar, usar el botón **Recalcular** en el encabezado para actualizar los totales del día.

### Eliminar una marcación

Desde la sección **Marcaciones** del detalle del día, clic en el ícono de eliminar del evento.

> ⚠️ Eliminar una marcación puede afectar el cálculo del día. Después de eliminar, usar el botón **Recalcular** para actualizar los totales.

> Una marcación **no se puede eliminar si el empleado ya tiene una nómina generada que incluye esa fecha**: el sistema avisa y no hace nada. Una jornada tampoco se elimina con nómina generada ni con decisiones de RR.HH. (aprobaciones de extras o tardanza, ajuste manual, doble turno aceptado o exclusión del cálculo): primero hay que revocarlas.

---

## Revisión de fallos de marcación

Cuando un intento de marcación (terminal o dispositivo personal) no puede completarse — rostro no reconocido, empleado no encontrado, o un **conflicto de sincronización** al subir eventos capturados offline — el sistema **nunca lo descarta en silencio**: queda registrado para revisión en **Terminales y dispositivos → Fallos de Marcación**.

### Tipos de fallo más comunes

| Tipo | Cuándo ocurre |
|------|---------------|
| **Rostro no reconocido** | El rostro capturado no coincide con ningún empleado enrolado dentro del umbral configurado |
| **Rostro ambiguo** | El rostro coincide con dos o más empleados sin diferencia suficiente entre ellos |
| **Sin empleados enrolados** | La terminal no tiene ningún descriptor facial sincronizado todavía (ver **Problemas frecuentes** en el capítulo **Terminales de Marcación**) |
| **Empleado no encontrado / inactivo** | El empleado fue desactivado o eliminado después de la vinculación del dispositivo |
| **Sin sucursal asignada / sucursal sin coordenadas** | Falta configuración de ubicación necesaria para registrar la marcación |
| **Secuencia de evento inválida** | Se intentó, por ejemplo, marcar una salida sin una entrada previa ese día |
| **Conflicto al sincronizar (offline)** | El dispositivo capturó el evento sin conexión, pero para cuando volvió a tener red, otra marcación ya había cambiado el estado del empleado ese día (por ejemplo, alguien cargó la marcación manualmente mientras tanto) |
| **Salida sin entrada** | El empleado marcó su salida pero ese día no tiene entrada (olvidó marcarla al llegar). Es un conflicto de sincronización: la salida queda guardada con su hora real y se aprueba agregando la entrada (ver abajo) |

### Revisar un fallo

1. Ir a **Terminales y dispositivos → Fallos de Marcación**. La lista abre en la pestaña **Para revisar** (conflictos de sincronización, secuencias inválidas y otros fallos que RR.HH. puede resolver). **Rostros no reconocidos** reúne los intentos donde el terminal no identificó a nadie o el rostro fue ambiguo: no hay empleado ni marcación que aprobar, y el botón **Descartar rostros no reconocidos** (arriba a la derecha) los descarta todos de una vez, con confirmación y sin tocar los de *Para revisar*. **Todos**, **Terminal** y **Móvil** muestran el historial por modo. La columna **Qué hacer** resume el paso siguiente de cada fallo (por ejemplo, *Aprobar si el empleado sí estuvo, o descartar*, o *Sin datos para aprobar: ver diagnóstico*). **Modo**, **Sucursal**, **Mensaje** e **IP** están ocultas por defecto y se activan desde el selector de columnas. El resumen de empleados con fallos recurrentes está al pie de la página
2. Clic en un registro para ver el detalle completo: empleado (si se pudo identificar), sucursal, mensaje de error, IP, coordenadas GPS y metadatos adicionales
3. Usar el botón **Diagnóstico** para ver una explicación en lenguaje simple de qué pudo haber causado el fallo

### Aprobar un fallo (reconstruir la marcación)

Solo disponible cuando el fallo trae datos suficientes para reconstruir el evento — típicamente los **conflictos de sincronización**, donde el dispositivo sí capturó una marcación válida en su momento, solo que el servidor la rechazó por el estado que tenía en ese instante.

1. Abrir el fallo y clic en **Aprobar**
2. Revisar (y ajustar si hace falta) el **tipo de evento** y la **fecha y hora**
3. Agregar notas si corresponde
4. Confirmar — el sistema crea la marcación de asistencia correspondiente y marca el fallo como **Aprobado**

**Salida sin entrada.** Cuando el terminal pregunta *¿Entrada o salida?* y el empleado elige **Salida** porque olvidó marcar al llegar, el fallo muestra *Aprobar agregando la entrada del horario, o descartar*. El modal de **Aprobar** trae un campo **Entrada a agregar** con la hora de inicio de su horario de ese día (o del día anterior en un turno nocturno): corregirla si el empleado llegó a otra hora. Al confirmar se crean la **entrada** (canal **Manual**) y la **salida** (con su hora real) y la jornada queda completa. Si el empleado no tiene horario no hay hora sugerida y hay que indicarla. La campanita avisa con el título *Salida sin entrada para revisar*. Estas se aprueban **una por una**: **Aprobar seleccionados** las omite porque necesitan decidir la hora de entrada.

**Entrada tocada al irse.** Cuando un fallo de **Entrada** llega con el día ya abierto (la persona tiene entrada y no salida) y su hora está más cerca de la salida del horario que de la entrada, casi siempre fue la salida marcada con el botón equivocado. El modal de **Aprobar** abre con el tipo **Salida** preseleccionado y un aviso que dice a qué hora fue la entrada del día, y la columna **Qué hacer** muestra *Parece una salida tocada como entrada: aprobar como salida, o descartar*. Es solo una sugerencia: se puede cambiar el tipo antes de confirmar. No se sugiere nada si el día está vacío o cerrado, si hay marcaciones posteriores a la hora del fallo o si la persona no tiene horario ese día.

### Limpiar los conflictos que ya no piden acción

Con la cola de un terminal atrasada o con dos equipos en la misma sucursal, es habitual que queden conflictos de sincronización que ya no necesitan nada: la marcación real quedó registrada, o la persona está inactiva. Arriba a la derecha de la lista hay dos botones, que aparecen solo si hay conflictos pendientes:

| Botón | Qué hace |
|---|---|
| **Recuperar conflictos** | Carga en orden cronológico las marcaciones que solo fueron rechazadas por llegar desordenadas, si el día completo queda con una secuencia válida, y las aprueba. Lo que no se puede recuperar solo queda para revisión manual |
| **Descartar ruido** | Descarta los conflictos de empleados inactivos y los de una marcación que ya estaba registrada (doble toque, o salida cargada por otro equipo). Una salida sin entrada con el día vacío no se descarta: pide decisión |

Los dos muestran antes de confirmar cuántos fallos se afectan, el motivo de cada grupo y, en el descarte, las primeras filas con el empleado y la hora. Ninguno borra marcaciones. Hacen lo mismo que los comandos `attendance:recover-sync-conflicts` y `attendance:dismiss-noise-failures`; y los fallos de más de 24 horas siguen descartándose solos cada madrugada. Exigen el mismo permiso que **Aprobar** y **Descartar**.

### Resolver varios a la vez

![Lista de fallos de marcación con dos filas seleccionadas](/docs-images/07-fallos-marcacion-lista.png)

En la lista, marcar las casillas de los fallos y usar, en el menú **Abrir acciones**, **Aprobar seleccionados** o **Descartar seleccionados** (requiere permiso para editar fallos de marcación):

- **Aprobar seleccionados** registra la marcación original de cada fallo que se pueda reconstruir, con su tipo de evento y hora originales (sin ajustes). Los ya revisados, los que no tienen datos suficientes y las salidas sin entrada (se aprueban una por una) se omiten. Si hay que corregir el tipo o la hora de uno, usar **Aprobar** en su fila.
- **Descartar seleccionados** los marca como revisados sin crear ninguna marcación; admite una nota opcional.

Al terminar, una notificación indica cuántos se procesaron y cuántos se omitieron.

> **Aprobar** y **Descartar** (también los masivos) solo aparecen para quien tiene permiso para editar fallos de marcación; quien solo puede ver conserva el **Diagnóstico**.

> El botón **Aprobar** solo aparece si el fallo puede resolverse. Fallos genéricos (rostro no reconocido, empleado no encontrado) no tienen suficiente información para reconstruir una marcación — en esos casos, si el empleado sí estuvo presente, usar la acción **Registrar asistencia** desde el módulo de Ausencias en su lugar.

### Descartar un fallo

Cuando el conflicto ya no aplica — por ejemplo, la marcación real se cargó manualmente por otro medio — se puede descartar sin crear ninguna marcación:

1. Abrir el fallo (no aparece como acción de fila, solo desde la vista de detalle)
2. Clic en **Descartar**
3. Agregar notas si corresponde
4. Confirmar

> Descartar es una acción irreversible — no tiene "deshacer". Usarla solo cuando el fallo ya no requiere ninguna acción.

### Descarte automático del ruido

Todos los días a las 05:45 el sistema descarta solo los fallos de **conflicto de secuencia** con más de 24 horas que ya no piden ninguna acción, porque la marcación real de la persona quedó registrada:

| Motivo | Ejemplo |
|--------|---------|
| Empleado inactivo | Marcación de alguien que ya no trabaja |
| La marcación ya estaba registrada | Doble toque de **Salida**, o una salida que RR.HH. ya cargó a mano |
| Otra marcación del mismo momento ya quedó registrada | Tocó **Entrada** al irse y la **Salida** quedó un minuto después |

Un fallo de **salida sin entrada** con el día vacío **no** se descarta: necesita que RR.HH. decida la hora de entrada. El fallo descartado queda en el listado con estado **Descartado** y una nota que dice el motivo; no se borra ni se toca ninguna marcación. Soporte puede simular o correr el descarte a mano con `attendance:dismiss-noise-failures --dry-run`.

### Filtros disponibles

**Modo** (Terminal / Móvil / Desconocido), **Tipo de fallo**, **Sucursal**, **Estado de revisión** (Pendiente / Aprobado / Descartado) y **Período** (rango de fechas).

---

## Resumen diario de asistencia

Ir a **Asistencias → Asistencias** para ver el resumen calculado de cada empleado por día. La tabla muestra únicamente los días con estado **Presente**.

![Resumen diario de asistencias](/docs-images/07-asistencias-resumen.png)

### Pestañas de filtrado

El listado abre en **Requieren atención**: lo que RR.HH. tiene que resolver. Cada pestaña muestra un contador.

| Pestaña | Descripción |
|---------|-------------|
| **Requieren atención** | Jornadas de los **últimos 30 días** que están **sin salida** (de días anteriores a hoy), con **tardanza por aprobar**, con **horas extra por aprobar** o **sin horario ese día**. Al resolver una (aprobar, **descartar**, corregir la salida, aceptar el doble turno) sale de la lista |
| **Ayer** | Todas las jornadas de ayer, para revisar el día completo |
| **Hoy** | Las jornadas de hoy, en curso |
| **Todos** | Todos los registros presentes |
| **Calculados** | Registros donde ya se ejecutó el cálculo de horas |
| **Sin calcular** | Registros pendientes de cálculo (recién creados o con eventos nuevos) |
| **Incompletos** | Registros sin horas calculadas (por ejemplo, con entrada y sin salida) |

> **Descartar horas extra y tardanza.** Para dar por revisadas, **sin pagarlas ni descontarlas**, las horas extra o la tardanza pendientes de varias jornadas, seleccionarlas y usar, en el menú de acciones masivas, **Descartar horas extra** o **Descartar tardanza** (requiere permiso para editar asistencias; omite las jornadas con nómina generada). La jornada conserva el dato: solo deja de figurar como pendiente en **Por resolver** y en **Requieren atención**. Para aprobar el pago o el descuento, usar **Aprobar**.

> **Sin horario ese día:** un empleado sin horario asignado puede marcar entrada y salida con normalidad, pero la jornada se calcula sin horas esperadas (sin tardanza ni extras) y no se le detectan faltas. Esas jornadas quedan marcadas con el motivo *Sin horario ese día* hasta que se le asigne un horario (y, si corresponde, se recalculen). Además, **cada día a las 08:55** la campanita avisa a quienes pueden asignar horarios cuántos empleados activos siguen sin uno (no se repite mientras el aviso anterior esté sin leer). Quien no tiene horario sí puede marcar **Inicio descanso** y **Fin descanso** (el descanso real se descuenta de las horas trabajadas); el botón de inicio de descanso solo se oculta cuando el turno de ese día no tiene descanso configurado o cuando el cargo del empleado tiene desactivado **Marca descanso** (ver **Organización → Cargos**). En esos cargos las horas netas descuentan el descanso del horario si el empleado no marcó uno real.

> Una jornada ya resuelta no aparece en **Requieren atención**, y tampoco las de hace más de 30 días. Para verlas (por ejemplo, para revocar una aprobación o revisar algo antiguo) abrir **Todos** o **Incompletos**.

### Columnas de la tabla

| Columna | Descripción |
|---------|-------------|
| **Fecha** | Día del registro |
| **Empleado** | Nombre y CI del empleado |
| **Sucursal** | Sucursal a la que pertenece el empleado |
| **Estado** | Estado del día (Presente, Ausente, etc.). Oculta por defecto para que los botones de fila entren sin scroll; se activa desde el selector de columnas |
| **Entrada** | Hora de entrada marcada, con indicador de color |
| **Salida** | Hora de salida marcada, con indicador de color |
| **Tardanza** | Minutos de retraso respecto al horario esperado |
| **Horas trabajadas** | Total de horas marcadas en el día |
| **Hrs Extra** | Horas extras calculadas (en amarillo si hay) |
| **Motivo de horas extra** | Por qué se quedó, según lo que eligió al marcar la salida; **Sin motivo** si no eligió. Oculta por defecto; se activa desde el selector de columnas |
| **Pendiente** | Qué falta resolver en el día: **Sin salida**, **Tardanza por aprobar** y/o **Extras por aprobar**. Si no falta nada muestra **Al día** |

Las columnas de tardanza, horas extra y pendiente se muestran por defecto. **Sucursal** y **Horas trabajadas** quedan ocultas para que los botones de cada fila entren en pantalla; se activan desde el selector de columnas de la tabla.

### Indicadores de color en Entrada y Salida

| Color | Significado |
|-------|-------------|
| **Gris** | No hay marcación registrada para esa columna |
| **Verde** | Marcación en horario (sin tardanza ni salida anticipada) |
| **Rojo** | Entrada con tardanza |
| **Naranja** | Salida anticipada respecto al horario |

### Acciones en la tabla (fila a fila)

Cada fila tiene dos botones y dos menús:

- **Corregir marcaciones** (ícono de lápiz; al pasar el cursor muestra su nombre): abre una ventana con todas las marcaciones del día, sin salir del listado. Se puede cambiar el tipo o la fecha y hora de una marcación, agregar una con **Agregar marcación** o quitarla con el ícono de papelera. Al **Guardar correcciones** la jornada se recalcula. Una salida de madrugada se carga con la fecha del día siguiente. No se admiten horas futuras ni una secuencia imposible (por ejemplo, dos entradas seguidas); en ese caso no se guarda nada y se explica el motivo. Las marcaciones agregadas o modificadas quedan con canal **Manual**. Requiere permiso para editar marcaciones.

![Ventana Corregir marcaciones con las marcaciones del día](/docs-images/07-asistencias-corregir.png)

- **Ver ficha del mes** (ícono de calendario): abre la ficha mensual del empleado, en el mes de esa jornada (ver **Ficha mensual del empleado**).
- **Aprobar** (ícono de check): reúne las decisiones sobre el día.
- **Más**: ajustar, recalcular y exportar.

**Menú Aprobar**

| Acción | Cuándo aparece | Qué hace |
|--------|----------------|----------|
| **Aprobar / Revocar** (horas extra) | El día tiene horas extras calculadas | Aprueba o revoca la aprobación. Solo las HE aprobadas se incluyen en la nómina |
| **Aceptar doble turno como jornada normal** / **Volver a revisar doble turno** | El día tiene más de un turno y horas sobre el horario | Las horas del segundo turno dejan de contarse como extra (el empleado no cobra recargo por ellas) y el día sale de los pendientes. Queda registrado en el historial y se puede deshacer |
| **Aprobar Tardanza / Revocar Tardanza** | El día tiene minutos de tardanza | Aprueba o revoca el descuento por tardanza en nómina |

**Menú Más**

| Acción | Cuándo aparece | Qué hace |
|--------|----------------|----------|
| **Ajustar Horas Extra** | Siempre visible | Abre el formulario para ingresar horas extras manualmente |
| **Calcular / Recalcular** | Siempre visible | Ejecuta el cálculo de horas, tardanza y extras para ese día. En una jornada ya calculada ofrece **Volver a leer el horario vigente**: sin esa opción se conservan las horas esperadas guardadas, así que si el horario cambió hay que activarla. No se aplica a jornadas con aprobaciones, ajuste manual, doble turno aceptado o exclusión del cálculo |
| **Excluir del cálculo** / **Incluir en el cálculo** | Requiere el permiso de edición de asistencias | Para marcaciones de prueba o de instalación: pide un motivo, deja la jornada fuera del cálculo (sin tardanza, extras, pago ni pendientes) y conserva las marcaciones. Se ve en la pestaña **Excluidos del cálculo** y se puede deshacer. No se permite si el empleado ya tiene nómina generada para esa fecha |
| **Exportar PDF** | Siempre visible | Descarga el comprobante PDF del día de asistencia |

> **Marcaciones repetidas:** si el mismo empleado marca el mismo tipo de evento con pocos segundos de diferencia (doble toque, reintento), el servidor lo toma como ya registrado y no genera un conflicto en **Fallos de Marcación**.

> **Ausencias automáticas:** no se generan ausencias para empleados de una sucursal cuyos terminales aún no están vinculados (por ejemplo, el día de la instalación), salvo que el empleado tenga su celular vinculado.

### Acciones globales del encabezado

Desde el encabezado del listado de asistencias están disponibles:

| Acción | Descripción |
|--------|-------------|
| **Exportar** | Descarga el listado visible en Excel según los filtros activos |
| **Aprobar HE del período** | Aprueba masivamente las horas extras pendientes de un rango de fechas, salvo las que requieren revisión individual (ver más abajo) |
| **Registrar Horas Extras** | Registra horas extras para empleados que no marcaron ese día (ver sección más abajo) |

### Filtros disponibles

- **Empleado** — buscar por nombre, apellido o CI; selección múltiple. El buscador de la tabla también encuentra por nombre completo (por ejemplo, «Gissela Piris») y por cédula
- **Sucursal** — selección múltiple
- **Motivo de horas extra** — jornadas con horas extra por motivo, o **Sin motivo**
- **Rango de fechas** — acceso rápido (hoy, esta semana, quincena, mes) o fechas manuales

---

## Ficha mensual del empleado

Para ver el mes completo de un empleado en una sola pantalla, usar el botón **Ver ficha del mes** (ícono de calendario) de cualquier fila de **Asistencias → Asistencias**. La ficha abre en el mes de esa jornada. Es solo de consulta: no modifica nada.

![Ficha mensual de un empleado con los totales y la cuadrícula de días](/docs-images/07-ficha-mensual.png)

**Encabezado:** nombre, CI, sucursal y cargo del empleado, y los botones **Anterior**, **Siguiente** y **Mes actual** para cambiar de mes, y **Volver a Asistencias**.

**Totales del mes** (cuatro bloques):

| Bloque | Qué cuenta |
|--------|-----------|
| **Días** | Presente, ausente, ausencia justificada, permiso, vacaciones y feriados o francos |
| **Horas** | Horas trabajadas, esperadas, extras y extras aprobadas |
| **Tardanzas** | Días con tardanza, minutos totales y minutos con descuento aprobado |
| **Pendientes de resolver** | Jornadas sin salida, tardanzas por aprobar y extras por aprobar |

**Cuadrícula de días:** una celda por día, de lunes a domingo. Cada celda tiene un color según el estado y muestra la entrada y salida, las horas trabajadas, los minutos de tardanza y las horas extra, y las alertas del día (**Sin salida**, **Aprobar tardanza**, **Aprobar extras**).

| Estado | Color |
|--------|-------|
| Presente | Verde |
| Ausente | Rojo |
| Ausencia justificada, permiso y vacaciones | Azul |
| Feriado, franco y días sin registro | Gris |

El día de hoy se destaca con un borde. Los días que todavía no llegaron quedan vacíos y los pasados sin jornada dicen **Sin registro**. Un clic en un día con jornada abre su detalle, donde están **Corregir marcaciones** y las aprobaciones.

> La ficha aparece solo para quien puede ver las asistencias y no figura en el menú: se abre desde el botón de cada fila.

## Vista de detalle de un día de asistencia

Clic en cualquier fila de la tabla para abrir el detalle completo del día. Desde aquí se puede ver toda la información calculada y ejecutar las acciones disponibles.

### Información que muestra el detalle

- **Empleado** — nombre, CI, empresa, sucursal, cargo y departamento
- **Estado** — del día y del cálculo (calculado / pendiente)
- **Tiempos** — entrada y salida esperada vs. marcada, minutos de tardanza y salida anticipada
- **Horas** — esperadas, trabajadas, netas (sin descanso) y extras (diurnas y nocturnas), con el motivo de las horas extra
- **Marcaciones** — tabla con todos los eventos del día (hora, tipo, origen)

### Acciones disponibles desde el detalle

| Acción | Descripción |
|--------|-------------|
| **Editar** | Edita campos generales del registro (estado, notas, banderas) |
| **Aprobar / Revocar Horas Extra** | Igual que en la tabla; visible solo si hay horas extras |
| **Aceptar doble turno como jornada normal** | Igual que en la tabla; visible solo si el día tiene más de un turno |
| **Aprobar / Revocar Tardanza** | Igual que en la tabla; visible solo si hay tardanza |
| **Ajustar Horas Extra** | Ingresa horas extras manualmente sin necesidad de volver al listado |
| **Exportar PDF** | Descarga el comprobante PDF del día |
| **Calcular / Recalcular** | Recalcula todos los totales del día a partir de las marcaciones (con la opción **Volver a leer el horario vigente**, igual que en el listado) |

---

## Horas extras manuales

El sistema calcula las horas extras automáticamente cuando hay marcaciones completas (entrada y salida). Sin embargo, hay situaciones donde el administrador debe registrarlas manualmente:

- El empleado trabajó horas extras pero **no marcó** entrada ni salida ese día
- El empleado marcó entrada pero **no marcó salida** y el cálculo automático no capturó las extras

El sistema distingue dos situaciones. Usar la acción correcta para cada caso:

---

### Caso 1 — El empleado tiene registro del día pero las HE no fueron calculadas

Usar cuando ya existe un registro de asistencia para el empleado en esa fecha (por ejemplo, marcó la entrada pero no la salida, o las HE calculadas no son correctas).

**Desde el listado:**

1. Ir a **Asistencias → Asistencias**
2. Localizar el registro del empleado en la fecha correspondiente
3. En la fila, abrir el menú "..." → **Ajustar HE**
4. Ingresar las horas extras diurnas y nocturnas por separado
5. Agregar notas si corresponde (ej: "Tarea especial autorizada por gerencia")
6. Clic en **Guardar**

**Desde el detalle del día:**

1. Abrir el registro haciendo clic en la fila
2. En el encabezado, clic en **Ajustar Horas Extra**
3. Ingresar las horas extras diurnas y nocturnas
4. Clic en **Guardar**

Al guardar, el sistema:
- Actualiza los campos de horas extras (diurnas, nocturnas y total)
- Marca el registro como **ajuste manual** (para que los recálculos automáticos no lo sobreescriban)
- Aprueba las horas extras automáticamente

---

### Caso 2 — El empleado no tiene ningún registro ese día

Usar cuando el empleado trabajó horas extras en un día donde no hay ningún registro en el sistema (no marcó ni entrada ni salida).

1. Ir a **Asistencias → Asistencias**
2. Clic en el botón **Registrar Horas Extras** (encabezado superior)
3. En el formulario:
   - **Empleado** — seleccionar (solo aparecen empleados activos)
   - **Fecha** — el día en que se trabajaron las horas extras
   - **Horas extras diurnas** — en pasos de 0.5 hrs
   - **Horas extras nocturnas** — en pasos de 0.5 hrs
   - **Notas** — campo opcional para justificar o documentar el motivo
4. Clic en **Registrar**

> ⚠️ Si ya existe un registro para ese empleado en esa fecha (por ejemplo, fue registrado como ausente), el sistema lo informará antes de guardar. Al confirmar, los valores de horas extras serán reemplazados y el estado del día pasará a **Presente**.

Al guardar, el sistema crea (o actualiza) el registro con:
- Estado: **Presente**
- Horas extras diurnas y nocturnas ingresadas
- Aprobación automática de las horas extras
- Marca de **ajuste manual**

---

### Diferencia entre horas extras diurnas y nocturnas

La clasificación determina el multiplicador salarial aplicado al momento de generar la nómina:

| Tipo | Referencia horaria | Multiplicador |
|------|-------------------|---------------|
| **Diurnas** | Trabajadas dentro del horario diurno | Configurado en Ajustes de Nómina |
| **Nocturnas** | Trabajadas en horario nocturno | Mayor multiplicador; configurado en Ajustes de Nómina |

Los multiplicadores exactos se definen en **Configuración → Ajustes de Nómina**. Al registrar horas extras manualmente, el formulario muestra el porcentaje vigente en el label de cada campo.

> 💡 Si no se conoce con exactitud la distribución diurna/nocturna, cargar todo en el campo que corresponda según el horario habitual del empleado y agregar una nota explicativa.

---

## Quién puede hacer horas extra

El campo **Horas extra** tiene tres valores: **Heredar**, **Sí, autorizadas** y **No autorizadas**. Se define en cinco niveles y gana el más específico, igual que la marcación desde el celular:

1. La ficha del **empleado** (sección **Asignación Laboral**).
2. El **cargo** (**Organización → Cargos**), según el contrato vigente.
3. La **sucursal** (sección **Marcación desde el celular**).
4. La **empresa** (sección **Horas extra**).
5. **Configuración → Horas extra → Autorizar horas extra por defecto** (activado de fábrica).

Las horas extra de quien **no está autorizado** se **registran igual** (la marcación es un hecho), pero la jornada queda marcada como **No autorizadas**: no figura en **Por resolver** ni en **Requieren atención**, y la aprobación por rango y la masiva la omiten (el aviso indica cuántas). Para verlas, usar el filtro **Horas extra no autorizadas** de la tabla de Asistencias. RR.HH. puede aprobar una a una con **Aprobar**: el modal lo advierte y la aprobación vale solo para esa jornada.

> El permiso rige para las jornadas que se calculen desde que se define; las ya calculadas conservan su estado hasta recalcularlas (**Recalcular**).

## Motivo de las horas extra

Cuando alguien marca una **salida** y ya pasó la hora de salida de su horario más la **tolerancia de horas extra** (**Configuración → Horas extra**), el **terminal** y el **celular** piden el motivo antes de registrar la salida. Quien sale a su hora no ve nada nuevo.

Los motivos de fábrica son **Cierre de caja**, **Cubrir a un compañero**, **Pedido del jefe**, **Trabajo pendiente** y **Otro**. Se pueden agregar, renombrar, reordenar y desactivar en **Configuración → Horas extra → Motivos disponibles**.

- **No bloquea la salida** (salvo que se active **Motivo obligatorio**). Si la persona no elige en unos segundos (hay una cuenta regresiva, 20 s de fábrica), la salida se registra igual **sin motivo** y RR.HH. la ve como **Sin motivo**. Con **Motivo obligatorio** encendido el selector no vence y no se registra la salida hasta elegir uno.
- Funciona **sin conexión**: la lista y la tolerancia llegan con el último latido del dispositivo, y la hora de salida esperada es la que ya se consultó ese día. Sin alguna de ellas no se pregunta.
- El motivo queda en la marcación de salida y en la jornada. Se ve en el modal de **Aprobar** horas extra, en el detalle del día (**Motivo de las Horas Extra**), en la columna **Motivo de horas extra** de la tabla de Asistencias (oculta por defecto, se activa desde el selector de columnas), y en el Excel y el PDF del reporte **Horas Extras y Tardanzas** (**Motivo HE**).
- En **Asistencias** el filtro **Motivo de horas extra** permite ver, por ejemplo, todas las jornadas por **Pedido del jefe** o las que quedaron **Sin motivo**.
- No cambia la aprobación ni el pago: es información para decidir. Los motivos desactivados siguen mostrándose en las marcaciones que ya los tenían.

## Pedido previo de horas extra

Las horas extra se pueden **autorizar de antemano** con un pedido. Lo piden el jefe directo (desde **Mi equipo → Pedir horas extra**), RR.HH. (**Asistencias → Pedidos de horas extra → Pedir horas extra**) o el propio empleado desde el celular (ver **Pedido del empleado desde el celular**).

| Campo | Qué es |
|-------|--------|
| **Empleado** | Un jefe elige entre las personas de su equipo; RR.HH. entre todos los activos |
| **Desde / Hasta (fecha)** | Una sola fecha es un día; el pedido puede cubrir hasta 32 días |
| **Horas máximas por día** | Entre 0,25 y el límite legal diario (**Configuración → Horas extra**) |
| **Hora desde / hasta** (opcional) | Ventana horaria: si se indica, las horas extra se aprueban solas solo si la salida no pasa de la hora «hasta» (más la tolerancia) |
| **Motivo** y **Detalle** | El motivo es de la lista de **Horas extra** en Configuración |

**Ciclo de vida:**

| Estado | Significado |
|--------|-------------|
| **Pendiente del jefe** | Espera la aprobación del superior directo |
| **Pendiente de RR.HH.** | Lo pidió un jefe (su pedido es su aprobación) o ya lo aprobó el jefe; falta la aprobación final |
| **Aprobado** | Vigente. Lo que pide RR.HH. queda aprobado de una vez |
| **Rechazado** | Con el motivo del rechazo; se avisa a quien lo pidió |
| **Cancelado** | Anulado por quien lo pidió o por RR.HH. mientras nadie lo usó |
| **Vencido** | Seguía pendiente cuando pasó su última fecha (se marca solo, a las 00:10) |

- Si el empleado no tiene superior («Reporta a») o el que pide es el propio jefe, decide solo RR.HH.
- **Aprobación automática:** con **Configuración → Horas extra → Aprobación automática hasta** (por ejemplo 2 horas por día), un pedido de hasta ese tope queda **aprobado** apenas lo aprueba el jefe (o lo pide el jefe), sin pasar por RR.HH.; el detalle del pedido lo indica en **Aprobación automática**. Por encima del tope sigue el camino normal.
- **Anticipación mínima:** se configura en **Configuración → Horas extra → Pedido previo** (0 = se puede pedir hasta el mismo día). **Solo RR.HH. puede cargar pedidos de fechas pasadas** para regularizar.
- No puede haber dos pedidos pendientes o aprobados que se superpongan para la misma persona.
- Un pedido ya aplicado a una jornada **no se puede cancelar**.

### Pedido del empleado desde el celular

En `/marcar` el menú tiene **Pedir horas extra** (solo con conexión): fecha, horas estimadas, motivo y un detalle opcional, y debajo la lista de **Mis pedidos** con su estado. El pedido queda **Pendiente del jefe** (el superior directo que tenga usuario en el panel) o, sin jefe, **Pendiente de RR.HH.**

- **Aviso al jefe:** recibe una notificación inmediata y el pedido aparece en **Mi equipo → Pedidos de horas extra**, donde lo aprueba o rechaza. También figura en el resumen diario de **Solicitudes pendientes de aprobar**.
- **Escalado:** si **Configuración → Horas extra → Escalar a RR.HH. si el jefe no responde en** tiene horas, el pedido que el jefe no resolvió en ese plazo pasa a **Pendiente de RR.HH.** (se controla cada hora) y se avisa a RR.HH.; el detalle muestra **Escalado a RR.HH.**
- **Regularización:** al marcar una **salida con horas extra**, si ese día no hay un pedido aprobado, al cerrar la confirmación el celular ofrece **pedir que se aprueben** esas horas. Es un pedido por las horas extra de **hoy** (no exige anticipación) y figura como **Regularización** en el detalle.
- El empleado ve el resultado (con el motivo si lo rechazan) en **Mis pedidos**.

**Efecto sobre la jornada:** cuando se calcula una jornada con horas extra y existe un pedido **aprobado** que cubre esa fecha, la jornada queda **autorizada** y, si las horas extra no pasan del tope pedido (ni de la ventana horaria ni de los límites legales), se **aprueban solas** para la nómina. Lo que excede el tope queda en **Por resolver** para decidirlo a mano. Esto ocurre la primera vez que se calcula la jornada con el pedido; si RR.HH. revoca después la aprobación, un recálculo no la vuelve a aprobar.

**Exigir pedido previo:** en la ficha del empleado, el cargo, la sucursal o la empresa (**Heredar / Sí / No**, igual que el permiso de horas extra) y, por defecto, en **Configuración → Horas extra**. Con «Sí», las horas extra de quien **no tiene un pedido aprobado** que cubra el día se registran igual pero quedan **no autorizadas** (como en **Quién puede hacer horas extra**); RR.HH. puede aprobarlas una a una. Rige para las jornadas que se calculen desde que se define.

### Avisos de horas extra acumuladas

Con **Tope semanal** y **Tope mensual** en **Configuración → Horas extra → Avisos de acumulación**, cada día a las 08:20 se avisa a **RR.HH.** (todas las personas) y a cada **jefe** (su equipo) de quienes superaron esas horas extra en la semana en curso (lunes a hoy) o el mes en curso. Cuentan las horas registradas, aprobadas o no, salvo las descartadas o aceptadas como turno normal. No se repite mientras el aviso anterior siga sin leer. Con 0 el aviso está apagado.

Los pedidos que esperan a RR.HH. figuran en la pestaña **Pendientes de RR.HH.** (con insignia en el menú) y en el resumen diario de **Solicitudes pendientes de aprobar**.

## Aprobación de horas extras

Las horas extras deben ser aprobadas para incluirse en el cálculo de la nómina. Las horas registradas pero no aprobadas no generan percepción adicional.

### Aprobación individual

En la tabla **Asistencias → Asistencias**, cuando un registro tiene horas extras calculadas, aparece el botón **Aprobar** en la fila. Hacer clic muestra un modal con:

- Total de horas extras y desglose (diurnas / nocturnas) con el porcentaje correspondiente
- El **motivo** que eligió el empleado al marcar la salida (o *sin motivo*)
- Total acumulado de la semana vs. el límite legal semanal
- Aviso si se excede el límite diario (Art. 202 CLT)

Clic en **Sí, aprobar** para confirmar. El botón cambia a **Revocar** para deshacer si es necesario.

La misma acción está disponible desde el detalle del registro (**Aprobar / Revocar Horas Extra** en el encabezado).

### Aprobación masiva por período

Para aprobar todas las horas extras pendientes de un rango de fechas en un solo paso:

1. Desde **Asistencias → Asistencias**, clic en **Aprobar HE del período** (encabezado)
2. Seleccionar la **fecha de inicio** y **fecha de fin**
3. El formulario muestra una vista previa: cuántos registros se aprobarán, cuántas horas en total y cuántos quedan para revisión individual
4. Clic en **Sí, aprobar todo**

> Quedan **sin aprobar** y deben revisarse uno por uno los días con el tope legal de horas extra excedido, los dobles turnos sin decidir (ver **Aceptar doble turno como jornada normal**) y los días cuyo período ya tiene nómina generada. Cada aprobación queda en el historial de la jornada.

> **Permisos y nómina:** aprobar, revocar, ajustar horas extra, recalcular y registrar horas extras exigen el permiso de edición de asistencias (`update_attendance_day`); un usuario con solo lectura no ve estas acciones. Si el empleado ya tiene nómina generada que incluye la fecha, la jornada no se puede modificar (ni desde el listado, ni masivamente, ni desde la edición); las acciones masivas la omiten e indican cuántas.

### Aprobación masiva por selección

Para aprobar un conjunto específico de registros seleccionados:

1. Marcar los registros en la tabla usando las casillas de verificación
2. En el menú de acciones masivas (pie de tabla), seleccionar **Aprobar Horas Extra**
3. Confirmar en el modal

---

## Aprobación del descuento por tardanza

Al igual que las horas extras, los descuentos por tardanza también deben aprobarse para aplicarse en nómina.

### Aprobación individual

En la tabla, cuando un registro tiene minutos de tardanza, aparece el botón **Aprobar Tardanza**. El modal muestra:

- Minutos de tardanza y nombre del empleado
- Importe aproximado del descuento en guaraníes

Clic en **Sí, aprobar**. El botón cambia a **Revocar** para deshacer.

La misma acción está disponible desde el detalle del registro.

### Aprobación masiva por selección

1. Seleccionar registros en la tabla
2. En acciones masivas → **Aprobar Descuento Tardanza**
3. Confirmar

---

## Calcular y recalcular

El cálculo del resumen diario se ejecuta automáticamente cada noche a las 23:00. Sin embargo, el administrador puede forzarlo en cualquier momento.

### Cuándo recalcular manualmente

- Después de agregar, editar o eliminar una marcación del día
- Cuando un registro aparece en la pestaña **Sin calcular**
- Cuando los datos del registro no parecen correctos (ej: el total de horas no coincide con las marcaciones)

> ⚠️ Recalcular un registro con **ajuste manual** activo (horas extras ingresadas manualmente) **no sobreescribe** las horas extras ajustadas. El flag de ajuste manual protege esos valores.

### Recalcular un registro

- **Desde la tabla:** menú "..." → **Recalcular**
- **Desde el detalle:** botón **Recalcular** en el encabezado

### Recalcular múltiples registros

1. Seleccionar registros en la tabla
2. En acciones masivas → **Calcular/Recalcular** (con **Volver a leer el horario vigente** si el horario cambió; las jornadas con aprobaciones o ajustes se omiten en esa parte y la notificación indica cuántas)
3. Confirmar

---

## Reporte de asistencias

Ir a **Asistencias → Reportes de Asistencia** para ver resúmenes por período.

**Filtros disponibles:** período (desde/hasta), empresa, sucursal, departamento.

**Pestaña Asistencias:** días presentes, ausentes, horas trabajadas, horas extra y tardanzas por empleado.

**Pestaña Ausencias:** total de ausencias, justificadas, injustificadas y descuentos por empleado.

Ambas pestañas permiten exportar a Excel (resumen y detalle).

---

## Reporte de trabajo en feriado y domingo

Ir a **Reportes → Trabajo en feriado y domingo** (requiere ver asistencias y contratos, porque muestra valores de salario).

Lista cada jornada con marcación en un feriado o domingo del período, por empleado y sucursal. **Filtros:** desde/hasta (por defecto, desde el inicio del año), tipo de día (feriados y domingos, solo feriados o solo domingos) y sucursal.

| Columna | Significado |
|---------|-------------|
| **Trabajadas** | Horas trabajadas ese día |
| **Extra** | Horas extra registradas; solo se pagan con el recargo si están aprobadas (se indica «sin aprobar») |
| **Turno** | Horas trabajadas menos las extra: el turno normal |
| **Valor hora** | Salario mensual ÷ horas mensuales del horario del empleado, con el contrato que regía ese día |
| **Recargo estimado** | Horas del turno × valor hora × (multiplicador de feriado − 1) |

Arriba se muestran los totales del período. **Exportar a Excel** descarga las mismas filas.

> El recargo estimado es solo una referencia: hoy el turno normal en feriado o domingo se paga como un día común, y este reporte **no cambia ningún pago**. Sirve para conversar con el asesor legal y el contador sobre si corresponde recargarlo. Las jornadas de empleados sin contrato mensual vigente ese día no tienen estimación.
