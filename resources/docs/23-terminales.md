# Terminales de Marcación

Un **terminal** es el dispositivo fijo de una sucursal (tablet o PC) desde el que todos los empleados marcan asistencia con reconocimiento facial. Este capítulo explica cómo crearlo, **vincularlo** al sistema, monitorear su estado y resolver los problemas más comunes.

> Para el modo de marcación con el celular propio del empleado, ver **Dispositivo personal (vinculación)** en el capítulo **Asistencias**. Para el reconocimiento facial y la revisión de fallos de marcación, ver el mismo capítulo.

**Requisitos para gestionar terminales**

- El módulo de **Marcación biométrica** debe estar activo (se elige en el asistente de configuración inicial). Si no lo está, el menú de terminales no aparece.
- El usuario necesita el permiso **Editar Terminal** (grupo *Asistencia* en la pantalla de roles). Lo tienen los roles **Super Admin** y **RRHH**. Es el mismo permiso que se exige para aprobar vinculaciones, revocar accesos y desactivar terminales (ver **Roles y Permisos**).

---

## Cómo funciona

1. El administrador **crea el terminal** en el panel y obtiene su URL.
2. El dispositivo físico abre esa URL. La primera vez, hay que **vincularlo**: el servidor le entrega un acceso propio que queda guardado en su navegador.
3. Una vez vinculado, el terminal descarga los rostros de los empleados activos de su sucursal y puede **marcar aunque se corte internet**: guarda las marcaciones y las envía cuando vuelve la conexión.
4. Cada ~90 segundos informa al servidor que sigue vivo. Con esa señal el panel muestra el estado de conectividad.

> Cada terminal tiene **un solo dispositivo vinculado**. Si se vincula otro, el acceso del anterior se revoca de inmediato.

---

## Crear un terminal

Ir a **Terminales y dispositivos → Terminales**.

![Listado de terminales](/docs-images/23-terminales-listado.png)

1. Clic en **Nuevo Terminal**
2. Completar:
   - **Nombre** — identificador descriptivo (ej: "Terminal Recepción")
   - **Sucursal** — sucursal a la que pertenece. Solo se ofrecen sucursales de empresas activas
   - **Equipo móvil** — activar si el terminal es un celular o tablet que puede salir de la sucursal (por ejemplo, el celular de ventas). Ver **Equipo móvil: ubicación** más abajo
   - **Responsable y garantía** — **Responsable del equipo** y su **teléfono** (a quién llamar si falla), **Fecha de compra** y **Garantía hasta**. Es todo opcional y lo carga una persona: ningún navegador puede detectarlo. El teléfono va sin espacios ni guiones (ej: 0981123456)
   - **Marcación y monitoreo** (opcional) — confirmación de salida y descansos, umbral de desconexión y horario de vigilancia; sin definir, usa Configuración General y el horario de la sucursal. Ver **Monitoreo del terminal**
   - **Dispositivo** — marca, modelo, número de serie, MAC y notas (todo opcional, sirve para inventario). Marca y modelo se completan solos al vincular cuando el navegador los informa
   - **Instalación** — **Fecha de instalación** (hoy por defecto) e **Instalado por** (el usuario actual por defecto)
3. Guardar

Las secciones **Marcación y monitoreo**, **Dispositivo** y **Responsable y garantía** arrancan cerradas y se abren solas si el terminal ya tiene datos cargados; **Instalación** también, al editar. El campo **Estado** (Activo o Inactivo) solo aparece al editar: un terminal nuevo siempre nace activo, y desactivarlo desvincula el dispositivo. Al cambiar la **Sucursal** de un terminal ya vinculado, el formulario avisa que reconocerá a los empleados de la nueva sucursal.

Al guardar, el sistema abre el detalle del terminal con el cuadro para **generar el enlace de configuración** (ver más abajo). Si se va a vincular por código o con una ventana de vinculación, ese cuadro se puede cerrar.

### URL y código QR

El sistema genera un **código único de 8 caracteres** que forma la URL del terminal (ej: `https://sistema.com/terminal/a3x9bc7q`). Desde el detalle del terminal se ven:

- La **URL de acceso**, con botón para copiarla
- Un **código QR** de esa URL

![Detalle de un terminal](/docs-images/23-terminal-detalle.png)

> La URL y su QR **solo cargan la pantalla** del terminal. Abrirlos no vincula el dispositivo: para eso hay que seguir uno de los métodos de las secciones siguientes.

### Marcación en sucursal diferente

Si un empleado marca desde un terminal de una sucursal distinta a la suya, el sistema registra el evento igualmente pero lo marca internamente como **marcación en sucursal diferente** (`branch_mismatch`). Esto permite detectar situaciones atípicas sin bloquear al empleado.

---

## Vincular un terminal con código (método recomendado)

No hace falta generar ni enviar enlaces: el propio dispositivo muestra un código y un administrador lo aprueba desde el panel. Puede hacerlo una persona en el local y otra, a distancia, desde el panel.

### En el dispositivo

1. Abrir la **URL del terminal** en el navegador definitivo del dispositivo y tocar **Comenzar**.
2. Si el terminal no está vinculado, aparece **Terminal sin vincular** con un **código de 6 letras y números**.

![Pantalla de terminal sin vincular](/docs-images/23-terminal-sin-vincular.png)

3. Dejar esa pantalla abierta y avisar el código al administrador. El código **vence a los 10 minutos**; al recargar la página se conserva el mismo código mientras siga vigente.

### En el panel

1. Ir a **Terminales y dispositivos → Solicitudes de vinculación**. El menú muestra un contador con las pendientes y a los usuarios con permiso les llega una notificación en la campanita.
2. Ubicar la solicitud del terminal (nombre, sucursal, modelo e IP del dispositivo) y hacer clic en **Aprobar**.
3. Escribir el código **tal como se ve en la pantalla del dispositivo** y confirmar con **Sí, aprobar**.

![Aprobar una vinculación](/docs-images/23-aprobar-vinculacion.png)

> El código **no aparece** en el panel ni en la notificación, a propósito: hay que leerlo del dispositivo. Así se evita aprobar por error la solicitud de otro dispositivo cuando hay más de una pendiente.

### Al aprobar

En unos segundos el dispositivo recibe su acceso y recarga la página. Hay que tocar **Comenzar** otra vez. A partir de ahí descarga los empleados y puede marcar. Las marcaciones que el dispositivo tuviera pendientes de enviar **no se pierden** al vincularse de nuevo.

### Si ya había un dispositivo vinculado

La solicitud aparece marcada como **Reemplaza dispositivo** y el cuadro de aprobación muestra el **dispositivo vinculado hoy** (marca y modelo, IP, cuándo se vinculó y su último latido). Si ese dispositivo está en línea, el cuadro agrega una advertencia: *este terminal está en línea en otro dispositivo*. Aprobarla **revoca el acceso del dispositivo anterior**, que vuelve a pedir un código. Aprobar solo si realmente se quiere cambiar el equipo. Cuando el terminal está en línea en otro dispositivo (o el equipo que pide el código ya es otro terminal), además del código hay que **escribir el nombre del terminal** para confirmar: sin eso no se aprueba. Evita cortar por costumbre un equipo que está marcando.

El cuadro también dice si quien pide es **el mismo dispositivo que está vinculado** (perdió su acceso, por ejemplo porque el navegador borró sus datos: es seguro aprobar) o **otro dispositivo distinto** (si los dos siguen en uso se dejan sin acceso uno al otro). Esa comparación se hace con el **ID del dispositivo**; en los equipos que todavía no lo informaron, el cuadro no la muestra.

Cuando el equipo que pide el código **ya funciona como otro terminal** (por ejemplo, un celular que es el terminal «Celular» y abrió por error el enlace del terminal principal), el cuadro agrega: *este equipo ya funciona como otro terminal*, con su nombre. Aprobarlo ahí lo deja **sin ser el otro terminal**, que pasa a verse desconectado; lo correcto es pedirle a quien lo usa que abra el enlace de su terminal. La **Bitácora** también lo anota en la solicitud.

> **Un terminal admite un solo dispositivo.** Si dos equipos tienen abierta la misma URL, cada código aprobado deja sin acceso al otro y los dos se la pasan pidiendo códigos. Antes de aprobar, comparar la **IP** y el **tipo de dispositivo** de la solicitud con los del dispositivo vinculado, y dejar un solo equipo por terminal.

---

## Bandeja de solicitudes de vinculación

Ir a **Terminales y dispositivos → Solicitudes de vinculación** para ver todas las solicitudes de todos los terminales. La tabla se actualiza sola cada 15 segundos.

![Solicitudes de vinculación](/docs-images/23-solicitudes-vinculacion.png)

| Columna | Qué muestra |
|---------|-------------|
| **Terminal** | Nombre y sucursal |
| **Estado** | Pendiente, Aprobada, Rechazada, Vencida o Vinculada (el dispositivo ya recibió el acceso) |
| **Reemplazo** | *Primer vínculo* o *Reemplaza dispositivo* |
| **Dispositivo** | Modelo (si el navegador lo informa) e IP |
| **Solicitada** | Hace cuánto se pidió |
| **Aprobada por** | Usuario que la aprobó |

- Por defecto se muestran solo las **Pendientes**. El filtro **Estado** permite ver las resueltas o vencidas.
> El cartel rojo del panel (arriba de cada pantalla, para quien gestiona terminales) muestra además **Esperan aprobación** con la cantidad de códigos pendientes de cada terminal sin vincular y el enlace **Aprobar ahora**. Mientras un terminal esté sin vincular, nadie puede marcar en esa sucursal.

- **Aprobar** y **Rechazar** están en cada fila. Al rechazar, el dispositivo lo informa y ofrece pedir un código nuevo.
- Cada terminal admite hasta **3 solicitudes pendientes** a la vez; si se piden más, vence la más antigua.
- Las mismas solicitudes, filtradas por terminal, están en la pestaña **Solicitudes de vinculación** del detalle de cada terminal.

---

## Vincular con enlace de configuración (alternativa)

Sirve cuando alguien está físicamente con el dispositivo y prefiere un enlace o QR en lugar de un código.

1. Abrir el detalle del terminal y hacer clic en **Generar enlace de configuración**.
2. Elegir la **Vigencia del enlace** (**30 minutos**, **4 horas** o **24 horas**) y hacer clic en **Generar enlace**.
3. Se muestra un **código QR** y la URL del enlace (con botón **Copiar**), con su fecha de vencimiento.
4. Abrir ese enlace **una sola vez**, con el dispositivo conectado a internet y **en el navegador donde va a quedar el terminal**, y tocar **Vincular este dispositivo**.

![Enlace de configuración](/docs-images/23-terminal-enlace-configuracion.png)

- El enlace es de **un solo uso** y vence según la vigencia elegida.
- El enlace se muestra **una sola vez**: el sistema no lo guarda, así que al cerrar el cuadro no se puede volver a ver. Si hace falta, **Generar enlace de configuración** crea uno nuevo, que **invalida el anterior** aunque no se haya usado.
- Si el enlace no sirve, la pantalla dice por qué: **venció** (generar uno nuevo), **ya se usó** (si hay que vincular otro dispositivo, generar uno nuevo) o es **inválido** (por ejemplo, fue reemplazado por uno más nuevo).
- Si el terminal ya estaba vinculado, quien use el enlace nuevo **reemplaza** al dispositivo actual: su acceso queda revocado.
- Usar el enlace desde otro navegador o perfil diferente del que va a usar el terminal es la causa más común de terminales que no marcan: el acceso queda guardado en el navegador que abrió el enlace.

---

## Ventana de vinculación (sin aprobar cada código)

Sirve cuando el **personal del local** va a configurar el dispositivo y no hay nadie para aprobar el código en el momento, o cuando se instalan varios terminales seguidos.

1. En el listado (menú de acciones de la fila) o en el detalle del terminal (**Más acciones**), elegir **Abrir ventana de vinculación** y confirmar con **Sí, abrir ventana**.
2. Durante **15 minutos**, el **primer dispositivo** que abra la URL del terminal y pida vincularse queda vinculado **sin que nadie apruebe el código**.
3. La ventana se **cierra sola** en cuanto un dispositivo la aprovecha (o a los 15 minutos). También se puede cerrar antes con **Cerrar ventana de vinculación**.

- Para abrir la ventana en **varios terminales a la vez**, seleccionarlos en el listado y usar **Abrir ventana de vinculación** del menú de acciones masivas. Se omiten los terminales inactivos y los que ya tienen la ventana abierta.
- Mientras la ventana está abierta, el listado muestra la etiqueta **Abierta hasta HH:MM** en la columna **Ventana de vinculación** (y se puede filtrar con **Ventana de vinculación abierta**), y el detalle muestra la sección **Ventana de vinculación** con la hora de cierre y **quién la abrió**.
- Si la ventana **vence sin que ningún dispositivo la use**, se cierra sola y a quien la abrió le llega una notificación en la campanita (*La ventana de vinculación venció sin usarse*).
- Requiere el mismo permiso que el resto de la gestión de terminales (**Editar Terminal**).

![Confirmación para abrir la ventana de vinculación](/docs-images/23-terminal-ventana-vinculacion.png)

> ⚠️ Mientras la ventana está abierta, **cualquiera que abra la URL del terminal** podría vincular su dispositivo. Abrirla **justo antes** de que el personal del local configure el equipo. Si el terminal ya tenía un dispositivo vinculado, el nuevo lo reemplaza.

Quién abrió la ventana queda registrado: en el detalle, **Vinculado mediante** indica *Ventana de vinculación (abierta por …)*.

---

## Hoja de instalación para el local

Para que el personal del local pueda configurar el dispositivo sin depender de instrucciones sueltas, el detalle del terminal ofrece una **hoja imprimible**: **Más acciones → Hoja de instalación (PDF)** (también en el menú de acciones de cada fila del listado).

La hoja incluye el **código QR y la URL del terminal**, los pasos para vincularlo (con código o con ventana de vinculación) y cómo dejarlo listo (cámara, instalar la app, prueba de marcación). **No contiene ningún enlace de configuración ni código de vinculación**: se puede imprimir y dejar en el local sin riesgo.

---

## Estados y monitoreo

El listado y el detalle muestran el estado de cada terminal.

### Estado

| Estado | Significado |
|--------|-------------|
| **Activo** | Puede marcar y sincronizar |
| **Inactivo** | Fuera de servicio (ver **Activar y desactivar**) |

### Conectividad

Se calcula con el último latido exitoso del terminal. Los estados se evalúan en este orden:

| Estado | Significado | Qué hacer |
|--------|-------------|-----------|
| **Sin vincular** | No tiene un acceso vigente: nunca se vinculó, se desvinculó o el acceso venció | Vincularlo (con código o enlace) |
| **Nunca conectado** | Está vinculado, pero todavía no envió ningún latido | Esperar un par de minutos tras vincular; si persiste, abrir la URL en el dispositivo y tocar **Comenzar** |
| **En línea** | Envió un latido dentro del umbral | — |
| **Desconectado** | Pasó más tiempo que el umbral sin recibir un latido, dentro de su horario de vigilancia | Revisar que el dispositivo esté encendido, con internet y con la página del terminal abierta |
| **Fuera de horario** | Pasó más tiempo que el umbral sin latido, pero **fuera** del horario de vigilancia del terminal (por ejemplo, de noche en un local que cierra) | Nada: no se avisa. Al abrir el horario, si sigue sin reportar, pasa a **Desconectado** |

> El umbral de **Desconectado** es el del propio terminal si lo definió (ver **Monitoreo del terminal**) o, si no, el general de **Configuración → Configuración General → Terminales de Marcación → Umbral de desconexión** (por defecto 120 minutos). Los estados *Sin vincular* y *Nunca conectado* no dependen de ese valor.

### Monitoreo del terminal

Al crear o editar un terminal, la sección **Marcación y monitoreo** permite ajustar cuándo se lo considera desconectado y cuándo vale la pena vigilarlo. Todo es opcional:

| Campo | Qué hace |
|-------|----------|
| **Considerar desconectado tras** | Minutos sin latido para pasar a **Desconectado** (mínimo 5; el terminal reporta cada ~90 segundos). Vacío = usa el umbral general |
| **Días que se vigila** | Días de la semana en los que se avisa de una desconexión. Ninguno marcado = todos |
| **Vigilar desde / hasta** | Franja horaria (hora de Asunción). Vacío = todo el día. Se completan **las dos** o ninguna. Un rango que cruza la medianoche (por ejemplo, 22:00 a 06:00) pertenece al día en que empieza |
| **Horas distintas en ciertos días** | Para un día con otro horario: **Agregar un día con otro horario**, elegir el día y sus horas. Por ejemplo, de lunes a sábado de 06:30 a 19:00 pero el sábado solo hasta las 13:00, así el sábado por la tarde no figura como corte. Los demás días usan las horas de arriba; un día no se puede repetir |

![Sección Monitoreo del formulario de un terminal](/docs-images/23-terminal-monitoreo.png)

Sin horario propio, el terminal usa el **horario de atención de su sucursal** (se define en **Organización → Sucursales**, sección **Horario de atención**): así se configura una sola vez para todos los terminales del local. El horario propio del terminal, si lo tiene, tiene prioridad. Sin ninguno de los dos, el terminal se vigila las 24 horas, todos los días. El detalle muestra el **Umbral de desconexión** y el **Horario de vigilancia** vigentes; si lo hereda de la sucursal lo aclara con *(de la sucursal)*.

Para no cargarlo terminal por terminal, en el listado se seleccionan varios y se usa la acción masiva **Configurar monitoreo**: se elige el umbral y el horario (los mismos campos de arriba) y se aplican a todos los seleccionados, reemplazando los que tenían. Con **Quitar el umbral y el horario propios** vuelven a vigilarse las 24 horas con el umbral general. Cada cambio queda en la **Bitácora** de cada terminal (**Monitoreo configurado**). Requiere el permiso **Editar Terminal**.

### Cola de sincronización

Complementa a la conectividad: un terminal puede verse **En línea** y tener marcaciones atascadas.

| Estado | Significado |
|--------|-------------|
| **Sin pendientes** | Todas las marcaciones se enviaron |
| **Con pendientes** | Hay marcaciones guardadas en el dispositivo esperando conexión |
| **Con conflictos** | Alguna marcación hecha sin conexión fue rechazada al sincronizar por un motivo de formato o de empleado. Revisar en **Terminales y dispositivos → Fallos de Marcación**. Las que el servidor rechaza porque la secuencia ya no es válida (por ejemplo, un segundo «Inicio descanso» guardado por otro equipo) **no** quedan contadas acá: el terminal las quita de su cola apenas el servidor las registra, y RR.HH. las resuelve en **Fallos de Marcación** |

### Estado del dispositivo

El detalle incluye la sección **Estado del dispositivo** con lo que el terminal informó en su último latido. Cada dato depende de lo que permita el navegador: lo que no informa aparece como *Sin dato*.

![Estado del dispositivo](/docs-images/23-terminal-estado-dispositivo.png)

| Dato | Qué indica |
|------|------------|
| **Versión de la app** | Si el terminal corre la versión actual (*al día*) o una vieja (*desactualizada, recargar el terminal*). Con una versión vieja, el terminal en línea se recarga solo en cuanto queda en reposo (sin marcaciones en curso), sin esperar el comando **Recargar app** |
| **Modo** | Cómo corre: **Instalada como app**, **Pantalla completa (modo kiosko)** o **En el navegador (sin instalar)**, o sea en una pestaña. Si la pestaña estaba oculta o minimizada se agrega *· pestaña oculta*. También indica si el service worker está activo (sin él no funciona sin conexión) |
| **Batería** | Nivel y si está cargando. Solo la informan algunos navegadores (Chrome en Android, por ejemplo); iPhone y iPad no |
| **Cámara** | **Permitida**, **Bloqueada** (el terminal no puede identificar) o **Sin decidir** (falta aceptar el permiso) |
| **Empleados en caché** | Cuántos rostros tiene descargados para identificar sin conexión |
| **Pantalla encendida** | **Activa** si el terminal logró mantener la pantalla encendida; **Inactiva** si no (el equipo puede dormirse y dejar de marcar: revisar el ahorro de batería y el plan de energía). Cuando está inactiva se indica el **motivo** que informó el navegador: *no lo concedió* (ahorro de energía, pestaña oculta o falta una interacción), *no lo permite* (navegador sin soporte) o *lo interrumpió*; y *la pestaña del terminal está oculta o minimizada* cuando el navegador lo suelta por eso. Mientras el navegador todavía lo está concediendo (los primeros segundos tras cargar) no se informa nada en vez de mostrar «Inactiva». El terminal lo reintenta solo cada minuto |
| **Desfase de reloj** | Diferencia entre el reloj del dispositivo y el del servidor; se advierte si pasa de un minuto |
| **Almacenamiento** | Espacio usado del navegador en el dispositivo |
| **Tiempo de identificación** | Cuánto tarda este equipo en reconocer a una persona, medido por su propio navegador en las últimas 20 identificaciones: el tiempo **habitual** (mediana) y el que tarda el **10 % más lento**. Es lo único que el servidor no puede ver, porque el reconocimiento pasa por completo en el equipo. Se pone en naranja y avisa *lento: revisar el equipo* cuando lo habitual llega a **8 segundos** (suele ser un equipo sin aceleración gráfica, con poca memoria o con otro navegador). Las medidas arrancan de cero cada vez que se recarga el terminal, así que al principio dice *Todavía no hubo marcaciones desde que se abrió* |
| **ID del dispositivo** | Identificador aleatorio que genera el propio equipo (se muestran los primeros 8 caracteres). Sirve para distinguir dos equipos con la misma IP y navegador |
| **Sistema y navegador** | Sistema operativo y navegador del dispositivo vinculado (por ejemplo *Windows · Chrome 120*), tomados de lo que informa el navegador al vincularse |
| **Equipo** | Memoria aproximada, núcleos y plataforma, para diagnosticar equipos lentos o poco aptos como terminal. Solo lo informan algunos navegadores |
| **Conexión y pantalla** | Velocidad de la conexión (4G, 3G...), por dónde sale (Wi-Fi o datos móviles, solo si el navegador lo informa), si el ahorro de datos está activo, resolución de pantalla, idioma y zona horaria. El 4G es una medida de velocidad: un Wi-Fi rápido también figura como 4G |

### Detalle del terminal

![Conectividad de un terminal](/docs-images/23-terminal-conectividad.png)

La sección **Conectividad** del detalle muestra el estado, el **último latido**, el último sync de empleados y de marcaciones, la cola de sincronización (pendientes y en conflicto) y la última carga de página. Debajo hay tres pestañas: **Solicitudes de vinculación**, **Bitácora** (ver más abajo) y **Marcaciones** (las registradas desde este terminal).

La sección **Dispositivo vinculado** (solo si hay un acceso vigente) muestra desde cuándo está vinculado, **cómo se vinculó** (enlace de configuración, código aprobado por un usuario o ventana de vinculación), la IP desde la que se vinculó, el dispositivo y su último contacto.

![Dispositivo vinculado](/docs-images/23-terminal-dispositivo-vinculado.png)

### Dispositivos

La pestaña **Dispositivos** del detalle es de solo lectura y guarda el **historial** de los equipos que estuvieron vinculados al terminal, el más reciente primero. Cada vinculación crea un registro y cierra el anterior:

| Columna | Qué indica |
|---------|------------|
| **Estado** | **Vinculado ahora**, **Reemplazado por otro dispositivo**, **Desvinculado desde el panel** o **Terminal desactivado** |
| **Dispositivo** | Marca y modelo, si se detectaron (los celulares Android con Chrome los informan; las PC y los iPhone no) |
| **Sistema** y **Navegador** | Lo que informó el navegador al vincularse |
| **IP** | Desde qué IP se vinculó |
| **ID** | Los primeros 8 caracteres del identificador del equipo; pasando el cursor se ve completo. *Aún no informado* en los equipos vinculados antes de que existiera, hasta su próximo latido |
| **Vinculado** | Cuándo entró |
| **Última vez en línea** | Su último latido antes de salir |
| **Salió** | Cuándo dejó de estar vinculado y, si lo desvinculó una persona, quién |

El filtro **Vinculación** separa el vinculado ahora de los anteriores. Sirve, por ejemplo, para ver que dos equipos se estaban reemplazando uno al otro.

> **Privacidad:** el **ID del dispositivo** identifica al **equipo**, no a una persona. Lo genera el propio dispositivo de forma aleatoria (no sale de la huella del navegador ni del número de serie) y se guarda en el navegador. Si se borran los datos del navegador, el equipo pasa a ser un dispositivo nuevo para el sistema. Los datos del equipo (memoria, núcleos, conexión, pantalla, idioma) son los que el navegador entrega por sí solo; el número de serie y la MAC nunca se pueden leer desde un navegador y se cargan a mano.

### Confiabilidad

La pestaña **Confiabilidad** del detalle muestra cómo le fue al terminal día por día, para ver si un equipo se cae seguido o si tarda en reconocer. Por defecto abre los últimos 30 días; el filtro **Período** permite elegir cualquier rango con **Desde** y **Hasta**. Sobre la tabla hay un resumen de todo el período.

| Columna | Qué muestra |
|---------|-------------|
| **Disponibilidad** | Porcentaje de su **horario de vigilancia** en que el terminal estuvo en línea (verde: igual o por encima del mínimo configurado; amarillo: hasta 10 puntos por debajo; rojo: menos). Usa la misma definición de **En línea** que la columna *Conectividad*; los minutos fuera de horario no cuentan |
| **Cortes** | Cuántas veces pasó a **Desconectado** y volvió. Un corte se cuenta el día en que termina |
| **Tiempo sin conexión** y **Corte más largo** | Suma de los minutos desconectado y duración del corte más largo del día |
| **Marcaciones** | Marcaciones registradas desde este terminal ese día |
| **Conflictos** | Marcaciones de este terminal que el servidor rechazó al sincronizar (quedan en **Fallos de Marcación**) |
| **No reconocidos** | Porcentaje de intentos de identificación en que la cámara no reconoció a nadie (rostro sin coincidencia o ambiguo), sobre el total de intentos |
| **Tiempo de identificación** | Promedio de lo que tarda el equipo en reconocer a una persona |

Los datos se acumulan **desde que se instala esta versión**: no hay historial de antes. Un día sin datos muestra *Sin datos*, no 0%. Si el equipo no informa identificaciones (versión vieja de la app abierta), esas dos columnas quedan vacías.

**Exportar a Excel.** En el listado de terminales, el botón **Exportar confiabilidad** pide un período y descarga una fila por terminal (empresa, sucursal, responsable, disponibilidad, cortes, marcaciones, conflictos e identificación). Respeta los filtros que tenga el listado.

**Aviso semanal.** Cada lunes, quien gestiona terminales recibe un único aviso con los terminales que estuvieron en línea menos del mínimo durante la semana anterior (se ignoran los que tuvieron muy pocas horas medidas). El mínimo y la retención del historial se configuran en **Configuración General → Terminales de Marcación** (ver el capítulo de Configuración); con el mínimo en **0** no se avisa.

### Bitácora

La pestaña **Bitácora** del detalle es de solo lectura y lista, de lo más nuevo a lo más viejo, cada cambio de vinculación del terminal: **fecha**, **evento**, **usuario** que lo provocó (si lo hizo el dispositivo o el sistema figura *Dispositivo o sistema*) y **detalle** (IP, vigencia del enlace, motivo del cierre de una ventana...). Se puede filtrar por tipo de evento.

![Bitácora de un terminal](/docs-images/23-terminal-bitacora.png)

| Evento | Cuándo se registra |
|--------|--------------------|
| **Solicitud de vinculación** | Un dispositivo pidió un código |
| **Vinculación aprobada** / **rechazada** | Un usuario aprobó o rechazó la solicitud |
| **Vinculación aprobada por ventana** | La solicitud se aprobó sola porque había una ventana abierta |
| **Código canjeado por el dispositivo** | El dispositivo recibió su acceso tras la aprobación |
| **Ventana de vinculación abierta** / **cerrada** | Quién la abrió y por qué se cerró: a mano, la aprovechó un dispositivo o venció sin usarse |
| **Enlace de configuración generado** | Quién lo generó y con qué vigencia |
| **Dispositivo vinculado** | Vía enlace o código, e IP |
| **Dispositivo desvinculado** | Quién lo desvinculó |
| **El dispositivo perdió el vínculo** | El servidor todavía tenía el acceso vigente y el terminal, sin latir hace más de 3 minutos, pidió vincularse de nuevo: el navegador perdió su copia local. El detalle indica el motivo informado, si el navegador no conserva datos y hace cuánto fue el último latido. Se registra una vez cada 30 minutos por terminal |
| **Dispositivo reemplazado** | Un dispositivo nuevo se vinculó sobre uno que ya tenía acceso. El detalle indica la IP del dispositivo anterior y si estaba en línea |
| **Dos equipos usan el mismo terminal** | Dos equipos distintos pidieron vincularse al mismo terminal en 24 horas. El detalle indica cuántos |
| **Marcaciones en conflicto** | El terminal acumuló 5 o más marcaciones rechazadas por conflicto de sincronización en el día. El detalle indica cuántas y la fecha. Se registra una vez por terminal y por día |
| **Sigue sin conexión** | Recordatorio, a las 4 horas del primer aviso, de que el terminal sigue caído |
| **Sin conexión** / **Reconectado** | El sistema detectó que pasó a Desconectado o que volvió a reportar |
| **Quedó sin vincular** | Un terminal vinculado perdió su acceso |
| **Cola de marcaciones atascada** / **normalizada** | La cola dejó de vaciarse o volvió a la normalidad |
| **Batería baja** / **recuperada** | El nivel cruzó el porcentaje configurado |
| **Sigue con la batería baja** | La batería sigue baja y sin cargador 2 horas después del primer aviso (se registra una sola vez) |
| **Sin cargador** / **Cargador conectado** | El terminal lleva el tiempo configurado sin cargador (por defecto 30 minutos) / se enchufó de nuevo |
| **Fuera de la sucursal** / **De vuelta en la sucursal** | Un equipo móvil mandó dos lecturas seguidas de ubicación fuera del radio de su sucursal / volvió. El detalle indica la distancia |
| **Sucursal sin empleados enrolados** / **con empleados enrolados** | La sucursal del terminal se quedó sin ningún empleado activo con rostro registrado, o volvió a tenerlos |
| **Caché de empleados vacía** / **normalizada** | El terminal en línea reportó 0 empleados en caché habiendo empleados enrolados, o volvió a tenerlos |
| **Reloj desajustado** / **normalizado** | El reloj del dispositivo pasó (o dejó de pasar) el desfase tolerado |
| **App desactualizada** / **actualizada** | El terminal en línea siguió con una versión anterior de la app durante más de 2 horas (o ya se actualizó) |
| **Abierto en una pestaña** / **Ya no corre en una pestaña** | El terminal en línea, dentro de su horario de vigilancia, siguió más de 2 horas en una pestaña del navegador (o pasó a una app o pantalla completa) |
| **Pestaña oculta** / **Pestaña visible** | La pestaña del terminal siguió más de 2 horas oculta o minimizada (o volvió a verse) |
| **Monitoreo configurado** | Un usuario cambió el umbral u horario de vigilancia con la acción masiva |
| **Comando enviado** / **ejecutado** / **falló** / **vencido** | Ciclo de un comando remoto (ver [Comandos remotos](#comandos-remotos)) |

No se registra un evento por cada latido: solo los cambios. Los eventos se eliminan automáticamente pasada la **retención** configurada (por defecto 90 días; ver **Configuración General → Terminales de Marcación**).

### Avisos automáticos

Cada minuto el sistema revisa los terminales activos y avisa por la **campanita** a los usuarios con el permiso **Editar Terminal**. **Solo avisa cuando algo cambia**: nunca repite un aviso mientras la situación siga igual. Cada usuario puede apagar los avisos que no le sirven, elegir el correo o recibirlos en un resumen diario desde **Mis notificaciones** (ver el capítulo del mismo nombre).

| Aviso | Cuándo |
|-------|--------|
| **Terminal sigue sin conexión** | Si pasan **4 horas** y el terminal sigue caído, se avisa **una sola vez más** (no se repite cada hora). Se marca leído cuando el terminal vuelve a reportar |
| **Terminal sin conexión** | Pasó a **Desconectado** (solo dentro de su horario de vigilancia). El aviso incluye la **causa probable** según el último reporte del dispositivo (pantalla que no se mantenía encendida, abierto en el navegador, sin cargador, reloj desajustado, app vieja) y, si el terminal tiene **Responsable del equipo**, su nombre y teléfono para llamarlo; también queda en la bitácora |
| **N terminales sin conexión** | Si varios terminales pasan a Desconectado en la misma revisión (por ejemplo al abrir el horario de vigilancia) llega **un solo aviso** con la lista (con el responsable de cada terminal que lo tenga) y la causa probable más frecuente, en vez de uno por terminal |
| **Terminal reconectado** | Volvió a reportar después de haber avisado la desconexión. **Desactivado por defecto**: la reconexión queda en la bitácora y el aviso de desconexión de ese terminal se marca como leído solo |
| **Terminal sin vincular** | Un terminal que estaba vinculado perdió su acceso (se desvinculó o venció) |
| **Cola de marcaciones atascada** | Con el terminal en línea, las marcaciones **pendientes** no se envían hace más del tiempo configurado. Las marcaciones **en conflicto** no cuentan: el servidor ya las rechazó y quedan en **Fallos de Marcación** para revisar |
| **Batería baja en terminal** | El nivel bajó del porcentaje configurado y no está cargando (solo si el navegador informa la batería) |
| **Terminal sigue con la batería baja** | Si pasan **2 horas** y el equipo sigue con la batería baja y sin cargador, se avisa **una sola vez más**: está por apagarse y dejar de marcar. El aviso incluye al **Responsable del equipo**, si el terminal lo tiene |
| **Terminal sin cargador** | El terminal en línea lleva más de los minutos configurados sin cargador (por defecto 30), antes de que la batería esté baja. Dice cómo corregirlo: enchufarlo y dejar la pantalla encendida y la app visible. Una sola vez hasta que se enchufe (solo si el navegador informa la batería) |
| **Terminal sin empleados enrolados** | La sucursal del terminal no tiene ningún empleado activo con rostro registrado: no podrá identificar a nadie. Enrolar a los empleados o revisar a qué sucursal pertenecen |
| **Terminal sin empleados en caché** | El terminal está en línea pero reporta 0 empleados en su caché, aunque su sucursal tiene empleados enrolados. Enviar el comando remoto **Limpiar caché** o **Recargar app** |
| **Terminal con la app desactualizada** | El terminal está en línea pero sigue con una versión anterior de la app más de 2 horas después de reportarla así. Enviar el comando remoto **Recargar app** |
| **Reloj del terminal desajustado** | El reloj del dispositivo difiere del servidor por más del valor tolerado en tres reportes seguidos. Activar la fecha y hora automáticas del dispositivo |
| **Terminal en una pestaña del navegador** | El terminal en línea, dentro de su horario de vigilancia, lleva más de 2 horas abierto en una pestaña del navegador, sin instalar como app ni en modo kiosko: puede quedar oculto o suspenderse. Instalarlo o usar el modo kiosko (ver **Modo kiosko en Windows**) |
| **Pestaña del terminal oculta** | La pestaña del terminal lleva más de 2 horas oculta o minimizada: el navegador la frena y suelta el bloqueo de pantalla. Dejarlo a la vista o usar el modo kiosko |
| **Terminal con marcaciones en conflicto** | Un terminal acumuló **5 o más marcaciones rechazadas por conflicto de sincronización** en el día (se revisa cada hora, de 07:00 a 21:00). Suele indicar un equipo con la cola de marcaciones desordenada o dos equipos usando el mismo terminal. Un aviso por terminal y por día; el detalle de cada fallo está en **Fallos de marcación** |
| **Terminal que se corta todos los días** | Un terminal se cortó **3 o más veces por día en al menos 3 de los últimos 5 días**, aunque su porcentaje en línea sea alto (se revisa todas las mañanas, a las 08:35). Es el patrón de un equipo que se suspende. El aviso trae las recomendaciones del equipo (sin cargador, en una pestaña, sin mantener la pantalla encendida) y el responsable con su teléfono. Un aviso por terminal cada 7 días mientras siga igual; queda en la bitácora como *Se corta todos los días* |
| **Terminales con poca disponibilidad** | Resumen semanal (lunes) de los terminales que estuvieron en línea menos del mínimo durante la semana anterior, con su porcentaje y sus cortes. Ver *Confiabilidad* |

Los umbrales de la cola atascada, la batería baja y el desfase de reloj tolerado se editan en **Configuración General → Terminales de Marcación**. Los terminales **inactivos** no se evalúan, y al aplicar esta función por primera vez el sistema solo toma una foto del estado actual, sin avisar de lo que ya estaba así. Que la cola se normalice o que la batería se recupere queda en la **Bitácora**, sin notificación.

### Escritorio

El **Escritorio** muestra la tarjeta **Salud de los terminales** para quien puede ver terminales: cuántos están **en línea**, **desconectados** y **sin vincular** (con los nombres de los que tienen problemas y un enlace al listado ya filtrado) y cuántos tienen **alertas del dispositivo** (cola atascada, batería baja, caché vacía, reloj desajustado o sucursal sin empleados enrolados). Solo cuenta terminales activos.

Debajo de las tarjetas, la tabla **Salud de los terminales** muestra una fila por terminal activo con un semáforo, ordenada del más grave al menos grave:

| Semáforo | Cuándo |
|---|---|
| **Con problemas** (rojo) | Sin vincular, desconectado o con disponibilidad por debajo del mínimo semanal |
| **Con alertas** (ámbar) | Sin primer latido, cola atascada, conflictos de marcación en la semana, batería baja, sin empleados en caché o enrolados, reloj desajustado, app desactualizada, identificación lenta o garantía vencida o por vencer |
| **Sin alertas** (verde) | Ninguna de las anteriores |

Gana siempre la peor señal. Cada fila muestra la conectividad y el último latido, la disponibilidad y los conflictos de los últimos 7 días, la mediana de identificación, el responsable (con su teléfono) y el detalle de las alertas; el nombre del terminal abre su detalle. Una disponibilidad solo se evalúa con al menos 120 minutos medidos.

![Salud de los terminales en el panel de inicio](/docs-images/23-terminales-widget-dashboard.png)

### Filtros del listado

**Empresa** (si hay más de una), **Sucursal**, **Estado**, **Conectividad** (incluye **Fuera de horario**), **Modo de ejecución** (**App o kiosko** o **Pestaña**, según el último reporte), **Ventana de vinculación abierta**, **Cola de sync** y **Garantía** (**Vigente**, **Por vencer** —vence en 60 días o menos—, **Vencida** o **Sin datos de garantía**). Las columnas **Responsable** y **Garantía** del listado están ocultas por defecto y se activan desde el selector de columnas. La columna **Modo** del listado muestra lo mismo de un vistazo: un terminal en **Pestaña** puede quedar oculto detrás de otras ventanas y dejar que el equipo se suspenda. Por ejemplo, filtrar por *Conectividad: Sin vincular* lista de una vez los terminales que no pueden marcar.

---

## Comandos remotos

Permiten pedirle al dispositivo, sin ir hasta el local, que haga algo. Requieren el permiso **Editar Terminal** y solo se ofrecen si el terminal está **activo** y **vinculado**. Están en el menú **Comandos remotos** del detalle, en el menú de acciones de cada fila del listado y como acción masiva (**Enviar comando remoto**, que omite los terminales inactivos o sin vincular).

| Comando | Qué hace el terminal |
|---------|----------------------|
| **Forzar sincronización** | Sincroniza los empleados y vacía su cola de marcaciones |
| **Recargar app** | Recarga la aplicación (útil después de una actualización; ver la versión en **Estado del dispositivo**). Queda **Hecho** solo si, tras recargar, el terminal ya corre la versión vigente; si recargó pero sigue con la anterior figura **Falló** (*Recargó pero sigue con la versión anterior de la app*) |
| **Limpiar caché** | Borra la caché de la app y de empleados, la reconstruye desde el servidor y recarga |
| **Reenviar reporte** | Envía de inmediato un reporte completo de su estado |

![Menú de comandos remotos del detalle del terminal](/docs-images/23-terminal-comandos-menu.png)

- **Cuándo llegan:** el terminal los recibe en su próximo contacto con el servidor (hasta unos **90 segundos**). Si no se conecta en **15 minutos**, el comando pasa a **Vencido** y no se ejecuta después.
- **Recargar app espera más:** si el terminal está apagado, dormido o sin internet, la recarga queda **Pendiente** hasta **24 horas** y se aplica apenas el terminal vuelva a conectarse; así se puede enviar a todos de una vez sin esperar a que cada tablet esté despierto. Si en 24 horas no vuelve, pasa a **Vencido** y quien la envió recibe un aviso en la campanita para revisar el dispositivo en el lugar. Una vez entregada, tiene los 15 minutos normales para confirmarse.
- **Recargar** y **Limpiar caché** esperan a que nadie esté marcando: se ejecutan en el reposo o con el terminal esperando un rostro, sin interrumpir a quien se está identificando o eligiendo el tipo de marcación (esas pantallas vuelven solas en segundos). Si no llega ese momento en unos 6 minutos, el comando queda como **Falló**.
- **Limpiar caché nunca borra las marcaciones pendientes de sincronizar ni el acceso del dispositivo:** no se pierde ninguna marcación ni hace falta volver a vincular. Si el terminal no logra bajar los empleados (sin red), la caché actual se conserva.
- No se acumulan duplicados: si ya hay un comando igual sin resolver, no se vuelve a enviar y el panel lo avisa (en la acción masiva, el aviso cuenta cuántos terminales ya lo tenían esperando).
- Los terminales con una versión vieja de la aplicación no entienden comandos: el comando vence y se ve en la bitácora. Una vez que el terminal se recargue con la versión nueva, funcionan.

La pestaña **Comandos** del detalle (solo lectura) lista cada comando con su **estado** (*Pendiente*, *Entregado*, *Ejecutado*, *Falló*, *Vencido*), quién lo envió, cuándo se resolvió y el detalle del error si falló. Cada paso queda además en la **Bitácora**.

![Comandos remotos de un terminal](/docs-images/23-terminal-comandos.png)

---

## Activar y desactivar

- **Desactivar** — el terminal deja de aceptar marcaciones y su pantalla muestra **Terminal fuera de servicio**. Útil para mantenimiento o equipos retirados.
- **Activar** — vuelve a habilitarlo.

> ⚠️ Al desactivar, el sistema **revoca el acceso** del dispositivo. Al reactivar el terminal hay que **vincularlo de nuevo** (con código o enlace).

---

## Desvincular el dispositivo

Si el dispositivo se perdió, se reemplazó o se sospecha que está comprometido, usar **Desvincular dispositivo** (menú de acciones del terminal; solo aparece si hay un acceso vigente).

- El dispositivo pierde el acceso **de inmediato**: no puede sincronizar ni marcar.
- Si la página sigue abierta, pasa a **Terminal sin vincular** y muestra un código para volver a vincularse.
- La desvinculación queda registrada en la **Bitácora** del terminal, con el usuario que la hizo.

---

## PIN de administrador

Protege la acción de **pasar un equipo a otro terminal** (el botón **Usar este equipo en este terminal** de la pantalla **Este equipo ya funciona como otro terminal**), que borra el vínculo y las marcaciones pendientes del terminal anterior. Es **opcional**: sin PIN todo funciona como siempre.

**Definirlo:** en **Terminales → Editar** abrir la sección **PIN de administrador** y escribir de 4 a 8 dígitos. Para cambiarlo, escribir uno nuevo; para quitarlo, marcar **Quitar el PIN**. El detalle del terminal muestra **Definido** o **Sin PIN** (nunca el número) y cada cambio queda en la **Bitácora**.

**Cómo funciona:**
- El equipo recibe el PIN en la **próxima sincronización** y lo verifica **sin conexión**. Hasta entonces sigue con el PIN anterior (o sin PIN).
- Al tocar **Usar este equipo en este terminal**, el equipo pide el PIN **del terminal que tenía vinculado**. Tras **3 intentos fallidos** se bloquea durante 1 minuto.
- Si se olvidó el PIN, definir uno nuevo en el panel y abrir el enlace del terminal anterior en ese equipo para que sincronice.

> El PIN **no protege el primer emparejamiento** ni **Pedir código nuevo**: un equipo que todavía no está vinculado no conoce ningún PIN, y vincularlo requiere de todos modos que un usuario apruebe el código en el panel. Tampoco reemplaza la seguridad física: quien tenga acceso a las herramientas del navegador del equipo puede leer el dato con el que se verifica.

---

## Cambiar la URL del terminal

Si la URL fue compartida por error, usar **Cambiar URL del terminal** (menú **Más acciones** del detalle) para generar un código nuevo.

> ⚠️ La URL anterior deja de funcionar y el dispositivo debe abrir la nueva. **No** afecta el acceso ya vinculado: el terminal sigue sincronizando mientras tanto.

---

## Configurar el dispositivo para que no se duerma

Un terminal que figura **Desconectado** a media mañana casi siempre es un equipo (una tablet o una PC) que apagó la pantalla o se suspendió: mientras duerme no reporta, y recién vuelve a hacerlo cuando alguien lo toca para marcar. El terminal pide al navegador mantener el equipo despierto apenas carga la página, vuelve a pedirlo cada minuto si lo pierde (por ejemplo al despertar de una suspensión) y también al tocar la pantalla, sin esperar a **Comenzar**; pero no todos los navegadores lo conceden, así que el equipo también debe quedar configurado para no dormirse. Al instalar el dispositivo conviene:

1. **Pantalla siempre encendida mientras carga:** en los ajustes de pantalla del equipo, desactivar el apagado automático (en Android, *Opciones de desarrollador → Mantener activo*, o *Pantalla → Tiempo de espera* al máximo).
2. **Dejarlo enchufado:** el estado del dispositivo informa la batería y avisa cuando baja del umbral sin cargador.
3. **Instalarlo como app** (menú del navegador → *Instalar aplicación* o *Añadir a pantalla de inicio*): el detalle del terminal muestra el **Modo** (instalado o en pestaña del navegador) y un terminal instalado se suspende menos, pero instalarlo **no impide** que el equipo apague la pantalla: los puntos 1 y 4 siguen siendo necesarios. Cuando el equipo despierta, el terminal vuelve a reportar de inmediato sin esperar al siguiente ciclo.
4. **Sin ahorro de energía para el navegador:** quitar el navegador o la app instalada de la lista de optimización de batería.
5. **Fecha y hora automáticas:** si el reloj se desajusta, el panel avisa (**Reloj del terminal desajustado**). Las marcaciones se corrigen con el desfase detectado, pero conviene dejar la hora automática.
6. **Permiso de cámara concedido** y la página del terminal abierta (sin cerrar la pestaña).

### Celular o tablet Android

1. Abrir la URL del terminal en **Chrome** y vincularlo (código de emparejamiento o enlace de configuración).
2. **Instalar como app:** en el menú **⋮** de Chrome elegir **Instalar aplicación** (o **Añadir a pantalla de inicio**, según la versión), o tocar **Instalar app** en el cartel **Cómo dejar el equipo** de la pantalla de reposo del terminal. Aparece un ícono en la pantalla de inicio: **abrir siempre el terminal desde ese ícono**, no desde Chrome. En el detalle del terminal, el **Modo** pasa a **Instalada como app**.
3. Conceder el permiso de **cámara** cuando lo pida.
4. **Enchufar el equipo** y, en los ajustes, activar que la pantalla se mantenga encendida mientras carga (*Opciones de desarrollador → Permanecer activo*, o *Pantalla → Tiempo de espera* al máximo).
5. En *Batería*, quitar la app de la optimización de batería.
6. **Dejar la app visible:** el terminal debe quedar en primer plano, sin minimizarla ni cambiar a otra aplicación. Si el equipo se usa para otra cosa (por ejemplo, un celular de ventas), volver al terminal al terminar y no dejar el equipo bloqueado. Con la app oculta el navegador frena el terminal, suelta el bloqueo de pantalla y no se puede marcar hasta que vuelva a mostrarse.
7. Verificar en el panel que el detalle muestre **Instalada como app**, **Pantalla encendida: Activa** y el estado **En línea**.

### PC con Windows

En las PCs de escritorio el ajuste que más pesa es el **plan de energía**:

1. Abrir la configuración de energía de Windows: en Windows 11, **Configuración → Sistema → Energía y batería → Pantalla y suspensión**; en Windows 10, **Configuración → Sistema → Inicio/apagado y suspensión**.
2. En **Con la PC enchufada, suspender después de** (Windows 10: *Cuando está enchufado, suspender después de*), elegir **Nunca**. El apagado de la pantalla puede quedar en unos minutos: lo importante es que el equipo no se suspenda.
3. Desactivar la **hibernación** y el **inicio rápido** si el equipo se queda dormido igual (Panel de control → Opciones de energía → *Elegir el comportamiento de los botones de inicio/apagado*).
4. Dejar el navegador del terminal **abierto y visible** (no minimizado): con la pestaña oculta el navegador suelta el bloqueo de pantalla.
5. Verificar en el panel: el detalle del terminal debe mostrar **Pantalla encendida: Activa** y el estado **En línea** durante todo el horario de atención.

> Si la PC se apaga por completo al cerrar el local, es esperado: definir el **horario de vigilancia** para que no avise (ver más abajo). Lo que no debe pasar es que se suspenda **en medio de la jornada**.

Si aun así el terminal se apaga de noche o fuera de horario, definir el **horario de atención** de la sucursal o el **horario de vigilancia** del terminal (ver **Monitoreo del terminal**) para que no se avise de desconexiones esperadas.

### Modo kiosko en Windows (recomendado)

Para una PC que se usa **solo como terminal**, lo más estable es abrirlo en **modo kiosko**: pantalla completa, sin pestañas ni barra de direcciones, con un perfil de navegador propio y arranque automático. Así nadie lo deja minimizado ni detrás de otras pestañas (con la pestaña oculta el navegador suelta el bloqueo de pantalla y la PC puede suspenderse) y el terminal no se mezcla con el uso normal del navegador.

**Con el script (recomendado).** Soporte entrega el archivo `Configurar-Terminal.ps1`:

1. Copiarlo a la PC del terminal (por ejemplo, al Escritorio).
2. Clic derecho en el botón de Inicio y abrir **Windows PowerShell (Administrador)** (o **Terminal (Administrador)**). Sin permisos de administrador el script igual crea los accesos directos, pero no cambia la energía.
3. Ejecutar el script con la **URL de acceso** del terminal (**Terminales y dispositivos → Terminales**, detalle del terminal), por ejemplo:
   `powershell -ExecutionPolicy Bypass -File "$env:USERPROFILE\Desktop\Configurar-Terminal.ps1" -Url https://su-dominio/terminal/CODIGO -Launch`
4. Permitir la cámara la primera vez que se abra el terminal.
5. Verificar en el panel: **Pantalla encendida: Activa**, **Modo** y el estado **En línea**.

El script usa Chrome (o Edge si no está Chrome), crea el acceso directo **Terminal Nominapp** en el Escritorio y en la carpeta de Inicio de Windows (arranca solo al encender la PC) y deja la energía en **nunca suspender, nunca hibernar y pantalla siempre encendida**. Opciones:

| Opción | Qué hace |
|--------|----------|
| `-Browser Chrome` o `-Browser Edge` | Fuerza el navegador (por defecto, Chrome y, si no está, Edge) |
| `-NoKiosk` | Abre una ventana propia, sin pestañas ni barra de direcciones, en vez de pantalla completa |
| `-NoStartup` | No agrega el acceso directo a la carpeta de Inicio |
| `-NoPowerSettings` | No toca el plan de energía |
| `-Launch` | Abre el terminal al terminar |

> Para cerrar el modo kiosko usar **Alt + F4**; se vuelve a abrir con el acceso directo del Escritorio. Windows no permite cambiar desde un script la hora automática, el permiso de cámara ni el inicio de sesión automático: quedan a mano.

**A mano, sin script:**

1. Instalar el sitio como aplicación desde el menú del navegador (en Chrome, el ícono de instalación de la barra de direcciones; en Edge, **Aplicaciones → Instalar este sitio como aplicación**; el nombre exacto varía según la versión). El detalle del terminal pasa a mostrar **Instalada como app**.
2. Para que arranque con Windows: **Windows + R**, escribir `shell:startup` y copiar ahí el acceso directo de la aplicación.
3. Ajustar la energía con los pasos de **PC con Windows**.

### Equipo móvil: ubicación

Un terminal marcado como **Equipo móvil** compara su ubicación con la de la **sucursal** (las coordenadas que tiene cargadas) para detectar que se lo llevaron y siguen marcando como si estuvieran allí. Las PC fijas no lo necesitan ni piden ningún permiso.

- El equipo pide el **permiso de ubicación** una vez y lee su posición **cada 10 minutos**, junto al reporte de estado. Solo se guarda la **última lectura** y la distancia: no hay historial de recorridos.
- El radio es el de la sucursal (**Radio en metros**) y, si no lo tiene, el **radio por defecto** de Configuración General (150 m).
- Se avisa cuando hay **dos lecturas seguidas fuera del radio** (unos 10 minutos), con el equipo en línea y dentro de su horario de vigilancia. Una lectura imprecisa (peor que el radio) no cuenta. El aviso **Terminal fuera de la sucursal** llega a quien gestiona terminales, aparece en el cartel del panel y las marcaciones **siguen funcionando** con normalidad.
- Si la sucursal **no tiene coordenadas**, no se verifica nada; el detalle lo dice. Si el equipo no da permiso de ubicación, el detalle muestra **Sin permiso de ubicación** y una recomendación.
- En el detalle, **Estado del dispositivo → Ubicación** muestra la distancia y la hora de la lectura.

### Recomendaciones

En el detalle del terminal aparece la sección **Recomendaciones** cuando el último reporte del equipo muestra algo que corregir: **enchufar el equipo**, **mantener la pantalla encendida**, **dejar la app visible**, **abrir como app o en modo kiosko**, **corregir la fecha y hora** o **actualizar la app**. Desaparece sola cuando todo está bien.

**Equipo que también se usa para otra cosa:** un celular de ventas, por ejemplo, puede ser terminal sin ser exclusivo. Lo que importa es que esté **enchufado**, con la **pantalla encendida** y con **esta app visible** cuando alguien tenga que marcar. Si queda desenchufado, el propio terminal lo indica en reposo, en el cartel **Cómo dejar el equipo** (**Este equipo no está enchufado…**), y nunca impide marcar. Con la **batería baja** (por debajo del porcentaje de **Configuración General**, el mismo que usa el panel) el aviso es más fuerte: un cartel bajo el encabezado, visible también mientras alguien se identifica, que dice **Batería baja (N%). Avise a la encargada para enchufar el equipo.** El botón **Entendido** lo oculta solo 5 minutos y vuelve a aparecer; con la batería en **10 % o menos** el cartel se vuelve rojo, dice que está por apagarse y no se puede ocultar. Tampoco impide marcar.

**Marcaciones que no se pueden enviar:** si el terminal tiene marcaciones guardadas solo en el equipo y lleva más de 15 minutos sin lograr sincronizar (sin internet, vínculo perdido u otro equipo que se quedó con el terminal), aparece un cartel **rojo** bajo el encabezado, en cualquier pantalla: **N marcaciones están guardadas solo en este equipo y no se pudieron enviar**. Se puede seguir marcando, pero hay que avisar a soporte de inmediato y no apagar ni limpiar el equipo. El cartel no se puede ocultar y desaparece solo cuando las marcaciones se envían.

---

## Qué se ve en el dispositivo

| Pantalla | Cuándo aparece |
|----------|----------------|
| **Toque para comenzar** | Al abrir la URL. El toque activa el sonido y la cámara (el navegador lo exige), pero **no hace falta para sincronizar**: desde que carga la página el terminal ya se conecta con el servidor, descarga empleados, envía marcaciones pendientes y recibe comandos remotos. Un terminal recién recargado o reiniciado aparece **En línea** en el panel aunque nadie lo haya tocado todavía; para marcar sí hay que tocar **Comenzar** |
| **Terminal sin vincular** | No hay acceso vigente. Muestra el código para aprobar en el panel |
| **Terminal fuera de servicio** | El terminal está desactivado |
| **Cómo dejar el equipo** | Cartel de la pantalla de reposo para quien está frente al equipo. Aparece **solo si algo falla** y desaparece cuando todo está en orden. Lista lo que se puede corregir y marca con un visto lo que ya está bien: **conexión a internet** (sin conexión las marcaciones se guardan en el equipo y se envían al volver), **app instalada** (si corre en una pestaña ofrece **Instalar app** cuando el navegador lo permite), **cargador** (tras el tiempo configurado sin enchufar), **pantalla encendida** (avisa si el navegador no logra mantenerla encendida y el equipo puede suspenderse), **permiso de la cámara**, **marcaciones sin enviar** (20 o más), **versión nueva de la app** y **navegador que no conserva los datos**. **Ocultar** lo esconde 30 minutos y vuelve a aparecer si el problema sigue. Nunca impide marcar. El menú **⋮** también tiene **Instalar app** cuando el terminal corre en una pestaña. El cartel de **batería baja** es aparte porque se ve en cualquier pantalla |
| **Aviso de privacidad** | Solo si la empresa cargó uno (**Organización → Empresas → Aviso de privacidad**). Aparece como el enlace **Aviso de privacidad** al pie de la pantalla de reposo, como una línea breve debajo de la cámara mientras se identifica el rostro y como el ícono **ⓘ** del encabezado. Al tocarlo se abre el texto completo de la empresa y, si cargó un enlace, su código QR para abrir la política desde el celular; **Entendido** (o la tecla Esc) lo cierra. Se actualiza solo con cada sincronización y funciona sin conexión. Es informativo: no bloquea ni exige aceptarlo para marcar |
| **Terminal sin empleados** | El terminal no tiene a nadie en su caché, así que la cámara se mantiene **apagada**. Muestra un mensaje simple y, en **Ver detalle**, la causa: *sincronizando por primera vez*, *sin conexión y sin empleados descargados*, *la sucursal no tiene empleados activos*, *tiene N empleados activos pero ninguno con rostro registrado* o *tiene N con rostro pero este terminal no los descargó*. Reintenta la sincronización cada 30 segundos (o con **Sincronizar ahora**) y vuelve solo a identificación apenas llegan empleados |
| **Reposo** | Terminal listo; se activa al detectar a una persona o al tocar la pantalla |
| **Identificación** | La cámara ocupa casi toda la pantalla (en tablet vertical, horizontal, celular y monitor) con el óvalo guía. Se ve la **imagen completa** de la cámara, sin recortar: en un monitor ancho y bajo pueden quedar franjas negras a los lados; el estado ("Posicione su rostro dentro del óvalo…", "Acérquese un poco más…") aparece superpuesto abajo y el borde cambia de color según el resultado |
| **Selección de tipo** | Botones grandes de **Entrada**, **Inicio descanso**, **Fin descanso** y **Salida**, pensados para tocar con el dedo |
| **¿Entrada o salida?** | Es la misma pantalla de selección, con solo **Entrada** y **Salida**. Aparece cuando el empleado todavía no tiene marcaciones ese día y la hora actual está más cerca del fin de su turno que de su inicio (por ejemplo, a las 16:59 con turno de 08:00 a 17:00): casi seguro olvidó marcar al llegar. Quien llega tarde de verdad elige **Entrada**. Si elige **Salida**, el terminal muestra una pantalla naranja *Salida enviada a revisión* con el aviso *Hoy no tiene una entrada registrada. Su salida quedó guardada y RR.HH. la revisará*, y la salida queda como fallo en **Terminales y dispositivos → Fallos de Marcación** (se aprueba agregando la entrada del horario). Sin horario ese día no se pregunta y la entrada se registra sola, como siempre. Los botones de descanso aparecen aunque el empleado no tenga horario; con un turno sin descanso configurado no. **Cerca de la salida no se ofrece «Inicio descanso»:** desde 1 hora antes de la hora de salida del horario y hasta 4 horas después, quien está trabajando ve solo **Salida** (con su confirmación), porque a esa hora casi nadie se va a descansar y marcarlo por error dejaba la jornada sin salida. Sin horario ese día se ofrece lo de siempre. El **celular** (`/marcar`) hace lo mismo con la hora de salida del horario que le informa el servidor, también sin conexión |
| **Marcación registrada** | Fondo verde con la foto, el nombre, el tipo y la hora en tamaño grande, para confirmar de un vistazo quién marcó. Un error se muestra con fondo rojo |
| **Sin conexión** | Aviso en la parte superior. Se sigue marcando: las marcaciones se guardan y se envían al volver internet |

![Pantalla de terminal sin empleados](/docs-images/23-terminal-sin-empleados.png)

### Sincronizar

El terminal se sincroniza solo, pero también se puede forzar desde tres lugares, que hacen lo mismo y muestran el mismo resultado: el ícono de flechas del encabezado, **Sincronizar ahora** en el menú **⋮** y el botón **Sincronizar** de la pantalla de reposo.

| Resultado | Qué significa |
|-----------|---------------|
| **Sincronizando…** | Hay una sincronización en curso; los botones quedan deshabilitados |
| **Al día · hace N min** | Todo enviado; indica hace cuánto fue el último contacto con el servidor |
| **N pendientes de enviar** | Hay marcaciones guardadas en el dispositivo que todavía no llegaron al servidor (punto ámbar en el ícono). Se envían solas al volver la conexión |
| **N marcaciones requieren revisión** | Hubo marcaciones rechazadas por datos inválidos o empleado no encontrado, que RR.HH. debe resolver en **Fallos de marcación** (punto rojo). Los rechazos por secuencia inválida ya no dejan este aviso fijo en el terminal: quedan solo en **Fallos de marcación** |
| **No se pudo sincronizar: …** | Indica el motivo: *sin conexión*, *el servidor no respondió* o *el terminal ya no está vinculado* (punto rojo). El aviso se limpia solo cuando vuelve a haber contacto con el servidor |

En el menú **⋮**, debajo del resultado, se ve cuántos empleados tiene descargados el terminal y cuántas marcaciones están pendientes de enviar.

Cuando hay una versión nueva de la app aparece **Actualizar app** (en el menú **⋮** y en la pantalla de reposo): recarga el terminal sin perder las marcaciones pendientes. Si nadie lo toca, el terminal se actualiza solo al quedar en reposo.

### Confirmación de la salida y los descansos

Al reconocer a un empleado, la **entrada** se registra sola, pero la **salida** y los **descansos** piden un toque en **Marcar** (o en el tipo que corresponda). Así una salida no se marca por pasar frente a la cámara después de haber marcado.

- La pantalla de selección muestra una cuenta regresiva (**Vuelve a la cámara en N s**). Si nadie toca nada, vuelve a la cámara **sin registrar nada**.
- El botón **Cancelar** vuelve a la cámara de inmediato. El empleado cancelado o vencido no se vuelve a identificar durante unos segundos, para que quien sigue pasando frente a la cámara no reabra la pantalla.
- Se configura en **Configuración → General → Terminales de Marcación**: **Confirmar la salida y los descansos en el terminal** (activado por defecto; apagado = la salida se registra sola como antes) y **Espera de la pantalla de selección** (15 segundos por defecto; **0** = sin límite). El cambio llega a los terminales con su siguiente sincronización.
- **Por terminal:** el formulario del terminal (sección **Marcación**) y la acción masiva **Confirmar salida y descansos** del listado permiten fijar este valor en un terminal o en varios: **Heredar** (usa lo de Configuración General, el valor por defecto), **Sí, pedir confirmación** o **No, registrar directamente**. Sirve para probar sin confirmación en una sucursal sin cambiar las demás. El detalle del terminal indica el valor vigente y si viene de Configuración General. Con **No**, una salida o un descanso se registra apenas se reconoce a la persona: es más rápido, pero permite marcarlos por error.

### Reposo de bajo consumo

Un celular que pasa todo el día enchufado, con la pantalla encendida y la cámara buscando rostros, se calienta. Por eso el terminal reduce lo que hace cuando nadie lo usa:

| Situación | Qué hace el terminal |
|-----------|----------------------|
| **2 minutos en reposo**, dentro del horario de atención | La pantalla pasa a negro con solo el reloj tenue y la detección de presencia se espacia (cada 5 segundos en vez de 2,5). Al acercarse alguien o tocar la pantalla vuelve sola a la normalidad |
| **Fuera del horario de vigilancia** del terminal o de su sucursal | La pantalla va a negro de inmediato y la **cámara y la detección se apagan**. La pantalla sigue encendida para que el equipo no se suspenda. Al tocarla, el terminal vuelve a funcionar; al abrir el horario se reanuda solo en el siguiente latido (hasta 90 segundos) |
| Terminal **sin horario de vigilancia** | Solo rige lo primero (el terminal se considera 24/7) |

> El negro ahorra consumo y calor sobre todo en pantallas **AMOLED** (por ejemplo, varios Samsung). En pantallas LCD el ahorro es menor; en ambos casos lo que más baja el calor es apagar la cámara fuera de horario y **desconectar el cargador al cerrar la sucursal**.

Para que el apagado fuera de horario funcione, cargar el **horario de vigilancia** en la sucursal o en el terminal (ver **Monitoreo del terminal**). Tener en cuenta que un celular desconectado toda la noche puede quedar sin batería y **no se enciende solo**: al abrir la sucursal hay que enchufarlo, encenderlo y abrir el terminal.

### Motivo de las horas extra

Si la salida se marca pasada la hora de salida del horario más la tolerancia de horas extra, antes de registrarla el terminal muestra la pantalla **Motivo de las horas extra** con un botón por motivo y una cuenta regresiva (*Se registrará sin motivo en N s*). Elegir uno lo guarda con la salida; si vence la espera, la salida se registra igual sin motivo. Si en **Configuración → Horas extra** el motivo es **obligatorio**, no hay cuenta regresiva (*Elija un motivo para registrar la salida*) y la salida espera hasta elegir uno. Con el último latido el terminal ya tiene la lista y la tolerancia, así que funciona sin conexión. Ver **Motivo de las horas extra** en el capítulo de Asistencias.

### Controles de la cámara

El mismo menú **⋮** tiene tres controles de la cámara. Son del dispositivo: se recuerdan en ese navegador y no cambian lo que ven otros terminales.

| Control | Qué hace |
|---------|----------|
| **Apagar cámara** / **Encender cámara** | Apaga la cámara a mano (por ejemplo, para limpiar la pantalla o cuando nadie debe marcar). Mientras está apagada nadie se identifica y la pantalla muestra **Cámara apagada** con el botón **Encender cámara**. Se enciende sola pasado el tiempo definido en **Configuración → General → Terminales de Marcación → Reencendido de la cámara apagada** (2 minutos por defecto; **0** = queda apagada hasta encenderla a mano) |
| **Cámara a usar** | Elegir otra cámara del dispositivo (frontal, trasera, externa). Solo aparece si el dispositivo tiene más de una. Si la elegida deja de estar disponible, el terminal vuelve a la frontal |
| **Ver imagen en espejo** | Voltea la vista previa como un espejo. No afecta el reconocimiento |

---

## Problemas frecuentes

| Problema | Causa probable | Qué hacer |
|----------|----------------|-----------|
| El dispositivo no muestra un código | Está viendo una versión guardada de la página | Recargar la página una o dos veces y tocar **Comenzar** |
| "El código venció" | Pasaron más de 10 minutos | Tocar **Pedir código nuevo** y avisar el nuevo código |
| El código no coincide al aprobar | Se pidió un código nuevo y se leyó el anterior | Usar el que se ve en la pantalla en este momento |
| No aparece **Solicitudes de vinculación** en el menú | El usuario no tiene permiso de Editar terminales, o el módulo de marcación biométrica está desactivado | Revisar el rol del usuario (ver **Roles y Permisos**) y los módulos activos |
| Un terminal figura **Sin vincular** pero "andaba" | Alguien lo desvinculó, lo desactivó o vinculó otro dispositivo | Revisar con quién gestiona los terminales y volver a vincular |
| Un terminal pide vincularse una y otra vez aunque se aprobó hace minutos | El navegador **no conserva sus datos**: ventana privada o de invitado, «borrar datos al cerrar», perfil que se restaura en cada arranque, equipo con congelado o un limpiador automático. El servidor no lo desvinculó (no hay un evento **Dispositivo desvinculado**; sí **El dispositivo perdió el vínculo** en la bitácora y un aviso **Terminal perdió el vínculo**) | Vincular y recargar la página con **F5**: si vuelve a pedir vínculo, el navegador no guarda datos. Usar un navegador o perfil exclusivo que sí los guarde, sin modo privado ni borrado al cerrar (ver **PC con Windows**) |
| Aparece el aviso **Este navegador no conserva los datos del terminal** (en el cartel **Cómo dejar el equipo** o en la pantalla sin vincular) | El terminal hizo una prueba de escritura y lectura y el navegador no devolvió lo guardado | Es una advertencia: el terminal sigue funcionando y se puede vincular, pero se desvinculará solo. Corregir el navegador como en la fila anterior |
| Aviso **Vinculación sin atender** | Una o más solicitudes de vinculación **vencieron (10 minutos) sin que nadie las aprobara**. El aviso no desaparece al vencer: sigue sin leer hasta que el terminal se vincule | Abrir la **Ventana de vinculación** del terminal y pedir que recarguen la página del equipo, o aprobar el código que muestre su pantalla en **Solicitudes de vinculación** |
| El modal de aprobar un código dice **Este equipo tiene N marcaciones guardadas sin enviar** | El equipo que pide vincularse todavía tiene en su memoria marcaciones que no pudo enviar (el vínculo se perdió mientras seguían marcando). Se ve también en la **Bitácora** (**Vínculo perdido**) | Aprobar el código **sin tocar el equipo**: si es el mismo equipo, las marcaciones se envían solas al vincularse. No usar **Usar este equipo en este terminal** ni borrar los datos del navegador antes, porque esas marcaciones se perderían |
| Aviso **Terminal con marcaciones en conflicto** | El terminal acumuló 5 o más marcaciones rechazadas por conflicto en el día: casi siempre es el equipo, no las personas | Abrir el terminal y revisar si hay dos equipos usando la misma URL o marcaciones sin enviar; los fallos se resuelven en **Fallos de marcación** (los que solo llegaron desordenados se recuperan con `attendance:recover-sync-conflicts`, a pedido de soporte) |
| Aviso **Dos equipos usan el mismo terminal** | Dos equipos distintos pidieron vincularse al mismo terminal en 24 horas; se van a quitar el acceso uno al otro | Dejar un solo equipo por terminal o crear otro terminal para el segundo (una vez por terminal cada 24 horas) |
| Cartel rojo arriba del panel: **N terminales necesitan atención** | Hay terminales **sin vincular** o **sin conexión desde hace 30 minutos o más dentro de su horario de vigilancia**. El cartel resume la cantidad por motivo (por ejemplo «2 sin conexión · 1 sin vincular») y en **Ver el detalle** los terminales figuran agrupados por su **responsable** (con su teléfono, para saber a quién llamar) y al final los que no tienen responsable cargado. Para que de noche no figuren como caídos, cargar el **horario de atención** de cada sucursal. Se ve en el Escritorio, en **Terminales**, en **Por resolver**, en el **Monitor en vivo** y en **Solicitudes de vinculación**, y se puede cerrar con la **X**: queda oculto en ese navegador hasta que cambie el problema (otro terminal o motivo) o pasen 24 horas. Lo ve quien puede editar terminales; se actualiza una vez por minuto y desaparece cuando todos están en línea | Entrar a **Ver terminales** y resolver cada uno |
| Un terminal pide vincularse una y otra vez desde dos equipos distintos (por ejemplo una PC y un celular) | Hay **dos dispositivos abiertos en la misma URL del terminal**. Cada vez que uno se vincula, el otro queda sin acceso y vuelve a pedir un código. En la **Bitácora** aparece **Dispositivo reemplazado** y llega el aviso **Dispositivo reemplazado en un terminal** | Elegir qué equipo es el terminal, cerrar o desinstalar la app en el otro y aprobar un solo código. Si se necesitan los dos equipos, crear otro terminal para el segundo |
| Aviso **Terminal perdió el vínculo** y el dispositivo correcto sigue funcionando | Otro dispositivo abrió la URL del terminal mientras el verdadero seguía en línea | Si el terminal sigue latiendo el sistema no lo toma como pérdida: aparece como una **Solicitud de vinculación** común (con *Reemplaza al dispositivo actual*). Rechazarla y cerrar la página del otro dispositivo |
| La pantalla dice **Este equipo ya funciona como otro terminal** | Ese navegador ya estaba vinculado a un terminal distinto y se abrió el enlace de otro | Tocar **Ir a mi terminal**. **Usar este equipo en este terminal** es un cambio deliberado: pide el **PIN de administrador** (si el terminal anterior tiene uno), pide confirmación y borra los datos locales del terminal anterior, **incluidas sus marcaciones pendientes de enviar**. Usar un navegador o perfil exclusivo para cada terminal, y borrar el ícono de la app que ya no corresponde |
| Por la mañana todos ven **¡Hasta mañana! Tu jornada del día ha sido completada** y no pueden marcar la entrada | Antes, sin conexión con el servidor, el equipo creía que la jornada de ayer seguía cerrada. Ahora una salida de otro día no cuenta y se ofrece **Entrada**. Si igual aparece, el equipo tiene una versión vieja de la aplicación | Recargar la página del terminal (o enviar **Recargar app**) y revisar que esté **En línea**; si figura **Sin vincular** o **Desconectado**, resolver eso primero (ver las filas de vinculación) |
| Dice **Sin empleados sincronizados** | El terminal todavía no descargó rostros | Verificar conexión y tocar **Sincronizar ahora**. Solo se descargan los empleados **activos** de la **sucursal del terminal** que tengan su **registro facial** completo |
| El terminal figura **Desconectado** | Dispositivo apagado, sin internet o con la página cerrada | Encenderlo, verificar internet y abrir la URL del terminal |
| Recibo avisos de desconexión de noche o los fines de semana | El local está cerrado y el terminal se apaga | Definir el **horario de atención** de la sucursal (o el **horario de vigilancia** del terminal en su sección **Monitoreo**) |
| Aviso de **Terminal sin empleados enrolados** | Ningún empleado activo de la sucursal del terminal tiene rostro registrado (o los empleados figuran en otra sucursal) | Enrolar a los empleados o corregir su sucursal en su ficha |
| La pantalla dice **Terminal sin empleados** | Mirar **Ver detalle**: sin empleados activos o sin rostros registrados en la sucursal (enrolar a los empleados), o sin conexión / sin descargar (revisar internet y **Sincronizar ahora**) | La pantalla se cierra sola al llegar empleados; no hace falta recargar |
| Aviso de **Terminal sin empleados en caché** | El terminal en línea descargó 0 empleados aunque la sucursal tiene enrolados | Enviar **Limpiar caché** y, si sigue igual, **Recargar app** |
| La cámara se ve congelada o negra después de que el equipo estuvo suspendido | Al suspenderse la PC la cámara se corta | El terminal la detecta y la reabre solo (reintenta cada 5 segundos). Si no vuelve, comprobar que ninguna otra aplicación la use y recargar la página del terminal |
| El estado dice **Cámara: Bloqueada** o **Sin decidir** | El navegador no tiene permiso para usar la cámara | Permitir la cámara para el sitio en la configuración del navegador y recargar el terminal |
| El estado dice **Versión: desactualizada** | El terminal sigue con código viejo en caché | Si está en línea se recarga solo en cuanto nadie esté marcando (una vez por versión). Si no, recargar la página del terminal o enviar **Recargar app** (la página se pide siempre al servidor y solo se usa la copia guardada si no hay internet o tarda más de unos 4 segundos) |
| El estado dice **Pantalla encendida: Inactiva** | El navegador no concedió mantener la pantalla encendida (ahorro de energía, pestaña oculta o minimizada, navegador sin soporte) o el equipo entró en ahorro de batería | Dejar el equipo enchufado, con el navegador visible y sin suspensión (ver **PC con Windows**), y recargar el terminal. El motivo figura en el mismo estado y el terminal reintenta solo cada minuto |
| Un comando remoto figura **Vencido** | El terminal no se conectó a tiempo (15 minutos; 24 horas en **Recargar app**) o corre una versión vieja de la aplicación que no entiende comandos | Verificar que esté encendido y con internet, recargar su página dos veces y volver a enviar el comando |
| Un comando remoto figura **Falló** con el detalle *El terminal estuvo ocupado* | Había una marcación en curso durante todo ese tiempo | Volver a enviar el comando cuando el terminal esté en reposo |
| **Limpiar caché** falló con un error de red | El terminal no pudo descargar los empleados | Verificar su conexión y reenviar el comando. La caché que tenía se conserva y no se pierde ninguna marcación |
| Un comando figura **Entregado** y no cambia | El terminal lo recibió pero no confirmó (por ejemplo, se apagó o la pantalla se suspendió) | Pasados los 15 minutos pasa solo a **Falló**. Si el terminal confirma después de ese plazo, el comando se corrige a **Ejecutado** y la bitácora indica *Confirmado con retraso*; si no, reenviarlo cuando el terminal vuelva |

---

## Seguridad

- Sin **aprobación explícita** de un usuario con permiso (o un enlace de un solo uso, o una ventana de vinculación abierta a propósito) no se entrega acceso: el terminal descarga rostros de empleados, que son datos sensibles.
- El código de vinculación es de **un solo uso y vida corta** (10 minutos) y hay límites de intentos por IP y por terminal.
- El código no se muestra en el panel ni en la notificación: se verifica contra la pantalla del dispositivo.
- Cada terminal tiene **un solo dispositivo vinculado**; vincular otro revoca el anterior y queda en la pestaña **Dispositivos** y en la **Bitácora**.
- Quién aprobó cada vinculación se ve en la columna **Aprobada por** de la bandeja (en las vinculadas por ventana figura quien la abrió); aprobaciones, rechazos, ventanas abiertas y cerradas, enlaces generados y desvinculaciones quedan además en la pestaña **Bitácora** del terminal.
- El enlace de configuración viaja en el **fragmento** de la URL (lo que va después del `#`), que el navegador no envía al servidor al abrirla, así que no queda en los registros de acceso. En la base solo se guarda su huella (hash), nunca el enlace.
- Los enlaces de configuración con el formato anterior (token en la ruta) ya no se aceptan: hay que generar uno nuevo.

## Si el terminal queda en «Cargando sistema»

Si el arranque no avanza en 20 segundos, el terminal deja de mostrar la barra de carga y presenta un error con el avance alcanzado (por ejemplo, «se quedó detenido al 40 % de la carga») y el botón para recargar. Si se repite, revisar que la **fecha y hora del equipo** sean correctas (activar la hora automática) y que tenga conexión. Si la pantalla está completamente congelada (el reloj no avanza), el navegador está bloqueado: cerrar la aplicación y volver a abrirla.
