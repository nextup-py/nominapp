# Notificaciones: campanita, preferencias, correo y deduplicación

Detalle movido desde `CLAUDE.md` (sin cambios de contenido). `CLAUDE.md` indica cuándo leer este archivo.

### Notificaciones de campanita — construir `toDatabase()` con `Filament\Notifications\Notification`

Una clase `Notification` de Laravel con canal `database` que retorna un **array plano** en `toDatabase()` persiste el registro en `notifications` y el mail (si tiene canal `mail`) llega con normalidad, pero la campanita del panel Filament **no la muestra** — Filament espera que `data` tenga el formato que genera su propio builder (incluye `data->format = 'filament'`, `title`, `body`, `icon`, `iconColor`, `actions`, etc.).

**Correcto:**
```php
public function toDatabase(object $notifiable): array
{
    return \Filament\Notifications\Notification::make()
        ->title('Terminal provisionado')
        ->body("El terminal \"{$this->terminal->name}\" reclamó su token de sincronización.")
        ->icon('heroicon-o-computer-desktop')
        ->success() // o ->warning()/->danger()
        ->actions([
            \Filament\Notifications\Actions\Action::make('view')
                ->label('Ver terminal')
                ->url(TerminalResource::getUrl('view', ['record' => $this->terminal])),
        ])
        ->getDatabaseMessage() + [
            'entity_id' => $this->terminal->id, // claves extra propias, ej. para deduplicación
        ];
}
```

Aplica a toda notificación de BD que deba aparecer en la campanita del panel — no solo a canal `mail`+`database` combinados.

### Preferencias de notificaciones por usuario («Mis notificaciones»)

Cada usuario elige qué avisos recibe, por qué canal (campanita, correo) y con qué frecuencia (al instante o en un resumen diario a la hora que prefiera). Pantalla: `App\Filament\Pages\MyNotifications` (slug `mis-notificaciones`, fuera de la barra lateral; entrada «Mis notificaciones» en el menú de usuario, `AdminPanelProvider::userMenuItems()`), sin permiso propio: cada quien edita lo suyo. Guía: capítulo `resources/docs/24-notificaciones.md`.

- **Catálogo único:** `App\Support\NotificationCatalog::all()` (clave `categoría.aviso`, etiqueta, descripción, categoría, `permission`, `mandatory`, valores por defecto). **Agregar un aviso nuevo = una entrada acá + que su notificación use el trait `HonorsPreferences` y declare `preferenceKey()`**; un test (`NotificationPreferencesTest`) exige que cada clave de las notificaciones exista en el catálogo y que no sobren entradas.
- **Despacho:** el trait `App\Notifications\Concerns\HonorsPreferences` implementa `via()` con `NotificationPreferenceService::channelsFor()`: `[]` si el usuario no tiene el permiso del módulo o apagó el aviso, `[DigestChannel::class]` si lo difiere al resumen, o los canales elegidos. Las notificaciones **no definen `via()`**; el `toMail()` genérico del trait arma el correo con el título, el texto y el primer enlace del `toDatabase()` (una clase puede definir el suyo, como `TerminalProvisionedNotification`). Los puntos que hacen `User::all()->each->notify()` o `Terminal::managers()` no cambian: el filtro por permiso y por elección ocurre en `via()`. **Efecto a recordar:** un usuario sin el permiso del módulo ya no recibe el aviso aunque antes lo recibiera por ser «admin»; los tests de notificaciones deben crear al destinatario con el permiso (helper `adminWithPermission()` en `AdminNotificationsTest`).
- **Valores por defecto = comportamiento de antes**, salvo `terminal.recovered` (apagado: la reconexión queda en la bitácora y `TerminalHealthService::markOfflineAlertsRead()` marca como leído el aviso de desconexión de ese terminal) y `terminal.provisioned`, que no le llega a quien dejó listo el vínculo (`Terminal::linkPreparedById()`: autor de la ventana de vinculación vigente, o del enlace de configuración / aprobación en las últimas 24 h). **Obligatorios** (`mandatory`: no se apagan ni se difieren, solo se elige el canal): `terminal.unlinked` y `device.mobile_relinked`.
- **No difieribles (`digestable: false`):** `attendance.open_shifts`, `attendance.no_schedule` y `contract.alert` ya son un aviso diario que se deduplica contra las notificaciones **no leídas** en la base; en un resumen se acumularían repetidos, así que `resolve()`/`store()` los fuerzan a «al instante» y la pantalla bloquea su frecuencia. **Regla para los comandos que deduplican por «aviso sin leer»:** mirar a **todos** los usuarios (`DatabaseNotification::query()->whereNull('read_at')`), nunca a un usuario de referencia —con `via()` filtrado por permiso, el primero puede no recibir el aviso y el comando duplicaría a diario (así estaba `NotifyExpiringContracts`; cubierto por test). Leer `data->clave` en PHP (`$n->data['contract_id']`): `pluck('data->clave')` falla en MariaDB.
- **Almacenamiento:** `notification_preferences` (user, key, enabled, channels, frequency) guarda **solo lo que difiere del defecto** (`NotificationPreferenceService::store()` borra la fila si coincide, así los cambios futuros del catálogo les llegan a todos); `users.notification_digest_hour` (0–23, 8 por defecto).
- **Resumen diario:** `DigestChannel` no entrega: guarda el aviso en `notification_digest_items` (con los canales resueltos). `notifications:send-digests` (cada hora, `--hour=`/`--force`) junta por usuario, a la hora que eligió, una sola `NotificationDigestNotification` (campanita con «N × etiqueta» por tipo; correo con una línea por aviso) y vacía la cola; descarta lo que lleva más de `RETENTION_DAYS` = 14 días sin entregarse. Si el envío falla se registra y la cola se conserva.
- **Formulario:** las claves del catálogo llevan punto, que chocaría con la ruta de estado de Filament: `MyNotifications::stateKey()` los cambia por `__` (`rows.terminal__offline.enabled`). Se lee `$this->data` tras `$this->form->validate()`; los campos de un aviso obligatorio van `disabled()` + `dehydrated()`.

### Correo configurable desde el panel (`MailConfigurator`)

Configuración General → Correo (solo Super Admin): `mail_enabled`, host, puerto, cifrado, usuario, clave (propiedad **cifrada** de Spatie, `encrypted()` + `addEncrypted`; el formulario nunca la muestra y vacía = conservar) y remitente. `MailConfigurator::applyRuntime()` se engancha en `AppServiceProvider` al resolver `mail.manager` (no lee la base en peticiones sin correo) y pisa el `.env` solo si `isEnabled()` (activo + host + remitente); nunca debe tirar la app. La acción `sendTestMail` prueba con los datos del formulario, guardados o no. Con el correo activo, los avisos con flag `mail_when_configured` en `NotificationCatalog` (`terminal.offline`, `terminal.unlinked`, `contract.alert`) suman el canal `mail` por defecto (`effectiveChannels()`); quien eligió canales los conserva. `ReportMailFailure` escucha `NotificationFailed` del canal `mail` y avisa a los Super Admin (`MailFailedNotification`, sin repetir mientras haya uno sin leer). `approvals:notify-pending` (08:50) manda `PendingApprovalsNotification` a quien puede aprobar (permiso = lista, `NotificationCatalog::userCan()`).

### Deduplicación de notificaciones de campanita

Cuando un comando diario envía notificaciones (ej. contratos por vencer), evitar duplicados verificando las notificaciones no leídas existentes antes de enviar:

```php
private function getAlreadyNotifiedIds(User $anyUser): array
{
    return $anyUser->unreadNotifications()
        ->where('type', MyNotification::class)
        ->pluck('data->entity_id')
        ->map(fn ($id) => (int) $id)
        ->filter()
        ->unique()
        ->values()
        ->toArray();
}

// En handle():
$alreadyNotified = $this->getAlreadyNotifiedIds($users->first());
$pending = MyModel::whereNotIn('id', $alreadyNotified)->get();
```

La lógica: si al menos un usuario ya tiene la notificación no leída para ese registro, se asume que todos los usuarios ya fueron notificados. Al leer la notificación, el registro vuelve a ser elegible en la próxima corrida — comportamiento correcto si el estado aún persiste.
