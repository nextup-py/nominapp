# Convenciones de Filament: Resources, Pages, RelationManagers, formularios, tablas e infolists

Detalle movido desde `CLAUDE.md` (sin cambios de contenido). `CLAUDE.md` indica cuándo leer este archivo.

### Admin Panel (Filament)
- Resources: `app/Filament/Resources/` — one Resource per Model
- Pages: `app/Filament/Pages/` — `ManageGeneralSettings`, `ManagePayrollSettings`
- Widgets: `app/Filament/Widgets/` — dashboard stats, attendance today, expiring contracts

#### Convenciones generales de RelationManagers

Las siguientes reglas aplican a **todos** los RelationManagers del proyecto, independientemente del recurso al que pertenezcan.

**`isReadOnly()`**
- Siempre declarar explícitamente `public function isReadOnly(): bool { return false; }` para que Filament no lo infiera del modo de la página padre (puede activarse en `ViewRecord`).

**`form()`**
- `->columns(1)` en el root form; los grupos de campos van en secciones o grids internos.
- Excepción aceptada: formularios con exactamente 2 campos sin agrupación lógica pueden usar `->columns(2)`.

**`table()` — layout mínimo**
- Siempre incluir `->emptyStateHeading()`, `->emptyStateDescription()` y `->emptyStateIcon()`.
- Siempre incluir `->defaultSort()` cuando hay un orden natural (ej. `'name'`, `'is_primary' desc`).
- Siempre incluir `->paginationPageOptions([10, 25, 50, 100])` — nunca la opción "Todos".

**`->bulkActions([])`**
- Por defecto los RMs no tienen bulk actions: usar `->bulkActions([])`.
- Solo agregar `DeleteBulkAction` si el modelo no tiene dependencias FK que lo hagan peligroso.
- Si se agrega `DeleteBulkAction`, validar con `->before()` o `->action()` override según la necesidad.

**Acciones de estado (domain actions)**
- Domain actions (`mark_primary`, `toggle_status`, `approve`, etc.) van en `->actions([])`.
- Siempre incluir `->requiresConfirmation()` + `->modalHeading()` + `->modalSubmitActionLabel('Sí, [verbo]')`.
- `EditAction` / `DeleteAction` en la misma lista de acciones, después de las domain actions.

**`placeholder('-')` → usar texto descriptivo**
- No usar `->placeholder('-')` — usar texto significativo: `->placeholder('Sin ID')`, `->placeholder('Sin teléfono')`, etc.

**RMs de solo lectura** (sin CRUD propio, el modelo tiene su propio Resource)
- `isReadOnly(): true`
- `->recordUrl()` apuntando al `ViewRecord` del Resource correspondiente
- `->searchable(query: ...)` override cuando la búsqueda involucra relaciones
- `->actions([])` y `->bulkActions([])` — ninguna acción de fila (el link al registro es suficiente)
- Export Excel como `headerAction` si hay volumen significativo

#### Convenciones de RelationManagers en EmployeeResource

`app/Filament/Resources/EmployeeResource/RelationManagers/` — cada RM sigue esta estructura:

**`form()`**
- Layout con `->columns(1)` en el root; cada grupo lógico es un `Section::make(...)->compact()->icon(...)->columns(N)`
- Secciones estándar en `ContractsRelationManager`:
  - *Contrato* (3 cols): `[type ── span 2 ──] [work_modality]` / `[start_date] [end_date*] [trial_days]`
  - *Remuneración* (2 cols): `[salary_type] [salary]` / `[payment_method] [payroll_type]` / `[advance_percent]` (solo visible si `salary_type === 'mensual'`)
  - *Cargo* (2 cols): `[department_id] [position_id]`
  - `Textarea notes` al root sin section, `->columnSpanFull()`
- Select encadenado `department_id → position_id`: department con `->live()->afterStateUpdated(fn(Set $set) => $set('position_id', null))`; position filtra opciones por `$get('department_id')`
- Ambos selects tienen `->createOptionForm()` + `->createOptionUsing()` para crear inline; el select de departamento en el form de posición va `->disabled()->dehydrated()`

**`table()`**
- Columnas: `type` (badge), `start_date` / `end_date` (toggleable hidden), `position.name`, `status` (badge)
- Acciones de fila:
  - `generate_pdf` → `->url(route(...))->openUrlInNewTab()` (nunca `->action()` para binarios)
  - `upload_signed` → acción con `->form([FileUpload...])` para subir PDF firmado
  - `download_signed` → `->action(fn() => response()->download(...))` — válido acá porque es un archivo ya en disco (no generado en tiempo real)
  - `ActionGroup` con `EditAction` (solo `status === active`) + `DeleteAction` (limpia `document_path` del disco antes)

**`headerActions()`**
- `CreateAction` con `->before()` para validar reglas de negocio (ej: no crear si ya hay contrato activo) — usar `$action->halt()` para cancelar con notificación de error
- `->mutateFormDataUsing()` para inyectar campos del sistema (`created_by_id`, limpiar `end_date` si indefinido)

#### Convenciones de Pages en Resources Filament

Cada Resource tiene sus Pages en `app/Filament/Resources/{Resource}Resource/Pages/`. Seguir estas convenciones:

**`ListRecords` (index)**
- `getHeaderActions()`: acción export Excel (con confirmación modal) **antes** de `CreateAction`
- El export usa `Action::make('export_excel')` con `->requiresConfirmation()`, dispara `Notification` de éxito y retorna `Excel::download(new FooExport(), 'foo_' . now()->format('Y_m_d_H_i_s') . '.xlsx')`
- Tabs opcionales (`getTabs()`) para filtrar por estado; calcular todos los counts en **una sola query GROUP BY** y cachear en propiedad `?array $fooCounts` — nunca hacer un `COUNT` separado por tab:
  ```php
  protected ?array $absenceCounts = null;

  protected function getAbsenceCounts(): array
  {
      if ($this->absenceCounts === null) {
          $counts = Absence::query()
              ->selectRaw('status, COUNT(*) as total')
              ->groupBy('status')
              ->pluck('total', 'status')
              ->toArray();

          $this->absenceCounts = [
              'all'         => array_sum($counts),
              'pending'     => $counts['pending'] ?? 0,
              'justified'   => $counts['justified'] ?? 0,
              'unjustified' => $counts['unjustified'] ?? 0,
          ];
      }
      return $this->absenceCounts;
  }
  ```
  `getTabs()` llama a `$this->getAbsenceCounts()` para leer los valores — 1 query por ciclo Livewire en lugar de N

**`CreateRecord`**
- `mutateFormDataBeforeCreate()`: capitalizar `name` con `preg_replace_callback('/(?:^|\s)\S/u', fn($m) => mb_strtoupper($m[0], 'UTF-8'), $data['name'])`
- `getCreatedNotification()`: retornar `Notification::make()->success()->title('...')->body('...')` — **NO llamar `->send()`**, Filament lo llama automáticamente

**`EditRecord`**
- `getHeaderActions()`: `[ViewAction::make()->icon('heroicon-o-eye')->color('primary'), DeleteAction::make()->label('Eliminar')->icon('heroicon-o-trash')->color('danger')->modalHeading(...)->modalDescription(...)->modalSubmitActionLabel('Sí, eliminar')->successNotificationTitle(...)->successRedirectUrl(index)]`
- `mutateFormDataBeforeSave()`: misma capitalización que en Create
- `getRedirectUrl()`: redirigir a `view` del record
- `getSavedNotification()`: retornar `Notification::make()->success()->title('...')->body('...')` — **NO llamar `->send()`**, Filament lo llama automáticamente

**`ViewRecord`**
- `getHeaderActions()`: `EditAction::make()->icon('heroicon-o-pencil-square')` a la vista; lo poco frecuente o destructivo va agrupado en «Más acciones» (ver «Convenciones de pantallas de detalle y catálogos»)
- **No agregar `DeleteAction` en `ViewRecord`** para módulos financieros (Préstamos, Adelantos) — la eliminación de registros financieros no debe hacerse desde la vista de detalle.

**Acciones en tabla (`->actions([])`)**
- No agregar `ViewAction` ni `EditAction` en las filas de la tabla: el clic sobre el registro ya navega a `ViewRecord` por defecto, y el usuario accede a edición desde el `EditAction` en el encabezado de `ViewRecord`
- Solo agregar acciones de fila para operaciones específicas del dominio (ej: `view_map`, `download`, `approve`)

**`->tooltip()` en acciones similares dentro de un `ActionGroup`**
Cuando un `ActionGroup` agrupa varias acciones con propósito parecido, usar `->tooltip()` para que el usuario entienda cuándo usar cada una sin tener que abrir el modal:

```php
ActionGroup::make([
    Action::make('register_attendance')
        ->tooltip('El empleado SÍ estuvo presente pero no marcó — crea marcaciones y justifica automáticamente'),
    Action::make('justify')
        ->tooltip('El empleado NO estuvo presente pero tiene razón válida — vincula un permiso aprobado, sin crear marcaciones'),
    Action::make('mark_unjustified')
        ->tooltip('El empleado faltó sin justificación válida — genera deducción salarial automática'),
])
```

### Convenciones de pantallas de detalle y catálogos

Reglas surgidas de Horarios (nov. 2026), válidas para todo catálogo con listado, detalle y pestañas:

- **Acciones del encabezado en `ViewRecord`:** **Editar** queda a la vista; lo poco frecuente y lo destructivo (Duplicar, Desactivar, Dar de baja…) va en un `ActionGroup` «Más acciones» (`->label('Más acciones')->icon('heroicon-m-ellipsis-vertical')->color('gray')->button()`), con la acción destructiva en rojo y **al final**, siempre habilitada (si no procede, avisa al pulsarla). Las filas del listado siguen el mismo criterio: la acción de uso diario a la vista y el resto en un `ActionGroup` de tabla.
- **Una sola definición de «vigente»:** si una acción cierra una vigencia con fecha de fin **inclusiva** (Remover deja `valid_until` = hoy), la lista, el contador, el export y el bloqueo de desactivar usan **el mismo criterio** (`valid_until` nulo o posterior a hoy) y la acción pregunta hasta qué fecha. Dos criterios distintos dejan al registro «removido pero visible» y bloqueos que no se pueden resolver.
- **Historial de cambios:** todo catálogo editable es `Auditable` con `$auditInclude` y tiene la pestaña de solo lectura «Historial de cambios» (`AuditsRelationManager`, con `formatAuditFieldsForPresentation()`). Si el formulario reescribe hijos (días, descansos), se registra **un solo** evento `AuditCustom` (`Event::dispatch(new AuditCustom($model))`) con solo lo que cambió, tomando el resumen antes y después en `beforeSave()`/`afterSave()`.
- **Pestañas estándar del detalle:** uso actual (p. ej. Empleados Asignados, con «Hasta»), historial de asignaciones, «quién lo usa» de solo lectura (p. ej. Cargos con este horario) e historial de cambios; con filtros útiles, **Exportar** a Excel respetando los filtros (por ids) y la columna **Empresa** oculta si hay una sola empresa activa. Un campo vacío muestra «Sin cargo», no queda en blanco.
- **Listado:** pestañas por estado con conteos en una sola consulta (`getTabs()`, que abre en Activos) en lugar de un filtro de estado oculto; los resúmenes calculados (`weeklySummaryLabel()`) se muestran en columnas con las relaciones precargadas (`modifyQueryUsing(...->with())`), y **Exportar** usa `getFilteredTableQuery()`.
- **Pruebas de acciones con estado:** probar el **ciclo completo** (asignar → quitar → volver a usar o desactivar **el mismo día**), no solo el caso nuevo; así apareció el bloqueo de Remover.

### Colores semánticos en Filament

- Usar `'gray'` en lugar de `'secondary'` — `'secondary'` no es un color semántico válido en Filament 3
- Colores válidos: `'primary'`, `'success'`, `'warning'`, `'danger'`, `'info'`, `'gray'`
- También inválidos: `'pink'`, `'blue'`, `'red'`, `'green'` — solo los 6 de arriba

### Estados booleanos en tablas — badge en lugar de IconColumn

No usar `IconColumn::boolean()` para columnas de estado activo/inactivo — el ícono ✅/❌ es ambiguo sin texto. Usar `TextColumn` con badge y label explícito:

```php
// ❌ Ambiguo — ¿qué significa el ícono?
IconColumn::make('is_active')->boolean(),

// ✅ Autoexplicativo
TextColumn::make('is_active')
    ->label('Estado')
    ->formatStateUsing(fn ($state) => $state ? 'Activa' : 'Inactiva')
    ->badge()
    ->color(fn ($state) => $state ? 'success' : 'danger'),
```

Reservar `IconColumn::boolean()` para columnas donde el contexto hace el valor obvio (ej: columna "¿Tiene foto?" en una tabla de documentos).

### Textos de formularios (ayudas, tono y longitud)

Reglas para todo formulario del panel (campos, `helperText`, `hint`, mensajes de validación y notificaciones):

- **Tono impersonal, no voseo:** «Seleccionar la empresa», «Para reactivarlo, usar Reingresar», «Procesar primero una Liquidación». Nada de «Seleccioná», «Podés», «Ingresá» (así está escrita también la guía de usuario).
- **Un texto de ayuda solo si aporta una regla o un ejemplo** (formato, unicidad, límite, qué pasa al cambiarlo). Si repite la etiqueta («Seleccioná el género», «Sucursal donde trabaja el empleado») se quita; el `placeholder` ya cubre «Seleccionar».
- **Una línea, máximo dos:** el detalle largo va a la guía, no al formulario (un helper de cuatro líneas deforma la fila de campos). Los avisos que dependen del valor elegido van en `hint` con `hintColor`/`hintIcon`, no en el `helperText`.
- **Mensajes de validación propios** para unicidad y formato (`->validationMessages(['unique' => 'Ya existe un empleado con esta cédula.'])`): el genérico de Laravel no dice qué dato se repite.
- **Un campo que solo filtra otro** (como Empresa → Sucursal) se oculta con `->visible(fn () => Company::active()->count() > 1)` cuando hay una sola empresa activa, igual que las columnas y los filtros de empresa.
- **Secciones opcionales con datos** (lugar de trabajo propio, protección de maternidad) arrancan colapsadas y se abren solas si el registro ya tiene valores: `->collapsed(fn (?Model $record) => blank($record?->campo))`.
- **Select con muchos registros** (empleados, por ejemplo) busca en servidor con `getSearchResultsUsing()` + `getOptionLabelUsing()` y un tope de resultados, y ofrece solo candidatos válidos.

Aplicado a Empleados (alta y edición). Pendiente: revisar el resto de los formularios del panel con estas reglas, módulo por módulo y en PRs separados.

### Evitar hardcoding de labels, colores y opciones

Los labels, colores y opciones de campos enum/select deben centralizarse en el modelo correspondiente, nunca hardcodearse en Resources, Pages o RelationManagers. Esto facilita el mantenimiento: si se agrega un nuevo valor, se toca un solo lugar.

**Patrón en el modelo:**
```php
public static function getShiftTypeOptions(): array  // para Select en formularios (puede incluir descripción)
{
    return ['diurno' => 'Diurno (06:00 - 20:00)', ...];
}

public static function getShiftTypeLabels(): array   // para badges/columnas (label corto)
{
    return ['diurno' => 'Diurno', 'nocturno' => 'Nocturno', 'mixto' => 'Mixto'];
}

public static function getShiftTypeColors(): array   // para colores de badges
{
    return ['diurno' => 'success', 'nocturno' => 'info', 'mixto' => 'warning'];
}
```

**Uso en Resource/Page:**
```php
->formatStateUsing(fn($state) => Schedule::getShiftTypeLabels()[$state] ?? $state)
->color(fn($state) => Schedule::getShiftTypeColors()[$state] ?? 'gray')
```

**Concordancia de género gramatical:** los labels deben concordar con el género que el resto del proyecto usa para esa entidad, no con el género "por defecto" de la palabra en español. Ej: `Terminal::getStatusOptions()` decía `'active' => 'Activa'` (femenino, como si "la terminal"), pero todo el código y la documentación del proyecto se refieren a "**el** terminal" (masculino, como el dispositivo/kiosko) — el label correcto es `'Activo'`. Revisar cómo se refiere el resto del código/UI a la entidad antes de fijar el género del label, no asumirlo por la palabra sola.

### Nombres de archivo en FileUpload

Los archivos subidos por el usuario deben tener nombres legibles e identificables, no el hash aleatorio que genera Filament por defecto. Usar siempre `->getUploadedFileNameForStorageUsing()` con el patrón:

```
{entidad}_{id}_{YYYY-MM-DD_HH-mm-ss}.{ext}
```

Ejemplos del proyecto:
- Comprobante de adelanto: `comprobante_adelanto_42_2026-05-14_10-30-00.jpg`
- Comprobante de lote bancario: `confirmacion_lote_7_2026-05-14_10-30-00.pdf`

**Implementación:**
```php
->getUploadedFileNameForStorageUsing(function ($file) use ($record): string {
    $ext = $file->getClientOriginalExtension();
    return 'comprobante_adelanto_'.$record->id.'_'.now()->format('Y-m-d_H-i-s').'.'.$ext;
})
```

En `ViewRecord`/`ViewAdvance` donde se accede vía `$this->record`, omitir el `use ($record)` y usar `$this->record->id` directamente.

El timestamp garantiza unicidad si el mismo registro es re-subido múltiples veces (ej. revertir y volver a marcar entregado). No incluir nombre del empleado ni texto libre — pueden tener caracteres especiales.

### Select dependiente (parent → child)

Patrón estándar para campos encadenados (ej. Departamento → Cargo):

```php
// 1. Parent primero, con ->live() y limpiar el hijo al cambiar
Select::make('department_id')
    ->live()
    ->afterStateUpdated(fn(Set $set) => $set('position_id', null))
    ...

// 2. Hijo filtra por el parent; si no hay parent seleccionado, muestra todos
Select::make('position_id')
    ->options(function (Get $get) {
        $deptId = $get('department_id');
        return $deptId
            ? Position::where('department_id', $deptId)->orderBy('name')->pluck('name', 'id')->toArray()
            : Position::getOptionsWithDepartment();
    })
    ...
```

### `createOptionForm` en Select

Permite crear registros inline desde un campo Select usando `->createOptionForm()` + `->createOptionUsing()`.

**Acceso al record padre en RelationManagers:** usar `$this->getOwnerRecord()` directamente en los closures (PHP enlaza `$this` automáticamente en closures de métodos de clase).

```php
->createOptionUsing(function (array $data) {
    return Department::create([
        'name'       => $data['name'],
        'company_id' => $this->getOwnerRecord()->branch?->company_id, // inyectado, no expuesto en el form
    ])->id;
})
```

**Regla `unique` cuando el campo de scope no está en el form** (ej. `company_id` no es un input visible):

```php
->unique(
    table: Department::class,
    column: 'name',
    modifyRuleUsing: fn($rule) => $rule->where('company_id', $this->getOwnerRecord()->branch?->company_id)
)
->validationMessages(['unique' => 'Ya existe un departamento con ese nombre en esta empresa.'])
```

**Mensajes de validación personalizados:** `->validationMessages(['rule' => 'mensaje'])` — la clave es el nombre de la regla Laravel (`unique`, `required`, `max`, `regex`, etc.).

### Campos virtuales en formularios de creación (`->dehydrated(false)`)

Para campos que no mapean a columnas del modelo pero disparan lógica post-creación (ej. contrato inicial, horario inicial), usar `->dehydrated(false)` para que Filament no intente guardarlos en la BD.

**Gotcha crítico:** `$this->form->getState()` **excluye** los campos con `->dehydrated(false)`. Para leerlos en `afterCreate()` o `afterSave()`, usar `$this->data` (propiedad Livewire con el estado raw completo del form):

```php
// ❌ No funciona para campos ->dehydrated(false)
$state = $this->form->getState();

// ✅ Correcto
$state = $this->data;
```

**Patrón completo para lógica post-creación con campos virtuales:**

```php
// En el form: prefijo para evitar colisiones con columnas reales
Select::make('initial_schedule_id')
    ->dehydrated(false)
    ->visibleOn('create')
    ...

// En afterCreate(): usar $this->data
protected function afterCreate(): void
{
    $state = $this->data;

    if (filled($state['initial_schedule_id'] ?? null)) {
        ScheduleAssignmentService::assign($this->record, Schedule::find($state['initial_schedule_id']), Carbon::today());
    }
}
```

**Convención de prefijos para campos virtuales:** usar `ic_` para "initial contract", `initial_` para otros — así es obvio que no son columnas reales y evitan colisiones con campos del modelo.

### Secciones opcionales en `CreateRecord`

Para secciones que solo tienen sentido en creación (ej. contrato inicial, horario inicial):
- `->visibleOn('create')` en la Section — desaparece en edit sin lógica extra
- `->collapsible()->collapsed()` — no abruma al usuario; solo la expande quien quiere usarla
- La lógica de creación va en `afterCreate()` con una condición mínima: si los campos clave están vacíos, no hacer nada (el usuario no expandió la sección)

```php
// Condición mínima — no crear si campos esenciales están vacíos
if (filled($state['ic_salary'] ?? null) && filled($state['ic_position_id'] ?? null)) {
    Contract::create([...]);
}
```

### Filament Forms — convenciones adicionales

**`modalContent()` se evalúa al ABRIR el modal, no al confirmar**
Si `->modalContent()` ejecuta un side-effect (ej. generar y persistir un nuevo token), ese efecto corre **cada vez que el modal se abre** — incluyendo si el usuario lo cierra sin confirmar, o si Livewire vuelve a renderizar el componente. No se puede combinar `->requiresConfirmation()` + `->modalContent()` con side-effects esperando que el efecto ocurra recién al enviar el formulario del modal — eso rompe la semántica de "confirmar antes de ejecutar". Si la acción necesita mostrar el resultado de un side-effect (ej. el QR de un token recién generado) **y** requerir confirmación cuando ya existe un estado previo, separar en dos `Action` distintas con visibilidad mutuamente excluyente: una sin confirmación que genera-y-muestra (caso "no hay nada aún"), otra con `->requiresConfirmation()` que genera en `->action()` (evaluado al confirmar) y notifica en vez de mostrar el contenido inline (caso "ya existe algo, reemplazar"). Ejemplo vigente: `TerminalLinkActions::generateSetupLink()` pide la vigencia en un form y, en `->action()`, genera el token y reemplaza el modal por `show_setup_link` (el token en claro viaja solo como argumento de esa acción).

**`->live()` en lugar de `->reactive()`**
`->reactive()` está deprecado en Filament 3. Siempre usar `->live()`.

**`Section::columns()` no acepta Closure**
El método `->columns()` en `Section` (form e infolist) solo acepta `int|array|null`. Para layouts condicionales por operación (create vs edit), la única alternativa sin duplicar campos es aceptar un layout fijo o usar `Grid` interno.

**Grid en Infolists: namespace diferente al de Forms**
En un `infolist()`, usar `Filament\Infolists\Components\Grid` — no `Filament\Forms\Components\Grid`. Convención: importar como alias para evitar conflictos:
```php
use Filament\Infolists\Components\Grid as InfoGrid;
```

**`modalSubmitActionLabel` obligatorio en acciones con confirmación**
Toda acción con `->requiresConfirmation()` — tanto en filas como en `BulkAction` — debe tener `->modalSubmitActionLabel('Sí, [verbo]')`. El botón genérico "OK" de Filament no es suficiente.

**`->mountUsing()` para inicializar el estado del form antes de abrir un modal**
`->before()` corre **después** de que el formulario del modal es enviado — no sirve para prevenir que el modal abra. Para ejecutar lógica pre-modal (ej: pre-calcular datos disponibles), usar `->mountUsing()`:

```php
Action::make('add_items')
    ->mountUsing(function (\Filament\Forms\Form $form, Action $action) use ($record) {
        if (! Model::query()->where(...)->exists()) {
            Notification::make()->warning()->title('Sin registros disponibles')->send();
            $action->halt();
            return;
        }
        $form->fill(); // obligatorio al override de mountUsing
    })
    ->form([...])
    ->action(function (array $data) { ... })
```

Regla: siempre llamar `$form->fill()` en el path normal — Filament lo necesita para inicializar el formulario. Omitirlo resulta en un form vacío.

**Bug conocido: `$action->halt()` en `mountUsing` no es confiable en clicks repetidos**
En Livewire 3 + Filament 3, al llamar `$action->halt()` dentro de `mountUsing`, el primer click funciona correctamente (el modal no abre). Sin embargo, en el segundo click Livewire reutiliza el estado cacheado de la acción y el modal **abre igual**, ignorando el `mountUsing`.

**Solución**: no usar `halt()` en `mountUsing`. En cambio, siempre abrir el modal y mostrar contenido diferente según el estado. Usar `Hidden` para trasladar el resultado de la query (ejecutada una sola vez en `mountUsing`) a los closures de visibilidad de los campos:

```php
Action::make('justify')
    ->mountUsing(function (Form $form, Model $record) {
        $hasOptions = RelatedModel::where('...')->exists(); // 1 sola query
        $form->fill(['has_options' => $hasOptions]);
    })
    ->form([
        Hidden::make('has_options'),

        Placeholder::make('no_options_notice')
            ->label('Sin opciones disponibles')
            ->content('No hay registros disponibles. Cree uno primero.')
            ->visible(fn (Get $get) => ! $get('has_options')),

        Select::make('related_id')
            ->options(fn (Model $record) => RelatedModel::where('...')->pluck('name', 'id'))
            ->required(fn (Get $get) => (bool) $get('has_options'))
            ->visible(fn (Get $get) => (bool) $get('has_options')),
    ])
    ->action(function (Model $record, array $data, Action $action) {
        // Validación defensiva adicional
        if (empty($data['related_id'])) {
            Notification::make()->warning()->title('Sin selección')->send();
            $action->halt();
            return;
        }
        // ...
    })
```

El `Hidden::make('has_options')` es necesario para que `Get $get` pueda leer el valor establecido por `$form->fill()`. Sin el campo en el schema, el valor no es accesible desde los closures.

**Edición parcial de campos `datetime` en modales — solo hora**
Cuando el modal de edición debe permitir cambiar únicamente la hora (no la fecha completa), usar `Hidden` para pasar la fecha como dato oculto de solo lectura, `Placeholder` para mostrarla, y `TimePicker` para capturar la hora. `mutateRecordDataUsing` descompone el valor original; `mutateFormDataUsing` lo recompone:

```php
EditAction::make()
    ->form([
        Hidden::make('_date'),
        Placeholder::make('fecha')
            ->label('Fecha')
            ->content(fn (Get $get) => $get('_date')
                ? Carbon::parse($get('_date'))->translatedFormat('l d/m/Y')
                : '—'),
        TimePicker::make('time')
            ->label('Hora')
            ->seconds(false)
            ->native(false)
            ->required(),
    ])
    ->mutateRecordDataUsing(fn (array $data) => array_merge($data, [
        'time'  => Carbon::parse($data['recorded_at'])->format('H:i'),
        '_date' => Carbon::parse($data['recorded_at'])->format('Y-m-d'),
    ]))
    ->mutateFormDataUsing(fn (array $data) => [
        'event_type'  => $data['event_type'],
        'recorded_at' => Carbon::parse($data['_date'].' '.$data['time']),
    ])
```

El prefijo `_` en `_date` indica campo virtual (no mapea a columna del modelo). Este patrón evita que el admin mueva un evento a otro día de forma accidental al editar.

**Advertencias no-bloqueantes en modales de confirmación**
`->before()` con `$action->halt()` es para bloqueos hard (el usuario no puede continuar). Para casos donde el usuario *puede* continuar pero conviene informarle (ej. hay empleados sin recibo al cerrar la planilla), agregar la advertencia dentro de `->modalDescription()` con closure — no bloquear:

```php
->modalDescription(function () {
    $base = 'Se cerrará la planilla con X recibos aprobados.';
    $missingCount = /* consulta */;
    if ($missingCount > 0) {
        $base .= " Atención: {$missingCount} empleado(s) activos no tienen recibo.";
    }
    return $base;
})
// ->before() solo para bloqueo real (draft/approved pendientes, etc.)
->before(function (Action $action) {
    if ($this->record->payrolls()->whereIn('status', ['draft', 'approved'])->exists()) {
        Notification::make()->danger()->title('No se puede cerrar')->send();
        $action->halt();
    }
})
```

**`->paginationPageOptions()` — nunca exponer la opción "Todos"**
Tablas con volumen potencialmente alto no deben ofrecer la opción de cargar todos los registros de un golpe — es la forma más fácil de causar un timeout. Definir siempre opciones numéricas explícitas:
```php
->paginationPageOptions([10, 25, 50, 100])
```

**BulkActions de cambio de estado deben filtrar antes de actualizar**
Nunca hacer `$records->each->update([...])` sin verificar el estado esperado. Siempre filtrar:
```php
->action(fn($records) => $records->each(
    fn($record) => $record->status === 'pending' && $record->update(['status' => 'approved'])
))
```
Para lógica más compleja, iterar con `foreach` y contar procesados/omitidos para reportar en la notificación.

### Iconos semánticos por entidad

Usar siempre estos iconos para representar cada entidad en columnas, badges, infolists y acciones:

| Entidad | Icono |
|---------|-------|
| Empresa | `heroicon-o-building-office-2` |
| Sucursal | `heroicon-o-building-storefront` |
| Departamento | `heroicon-o-building-library` |
| Cargo | `heroicon-o-briefcase` |

### RelationManagers de asignación con vigencia por fechas (`EmployeePerception`, `EmployeeDeduction`)

Estas tablas tienen una constraint única compuesta: `(employee_id, entity_id, start_date)`. Esto impone reglas que van más allá de solo verificar si hay una asignación activa.

**Cuatro puntos de entrada que deben validar unicidad de `start_date`:**

```php
// 1. CreateAction — before()
$hasSameStartDate = Model::where('employee_id', ...)
    ->where('entity_id', ...)
    ->where('start_date', $data['start_date'])
    ->exists();

// 2. EditAction — before()
$hasSameStartDate = Model::where('employee_id', $record->employee_id)
    ->where('entity_id', $record->entity_id)
    ->where('id', '!=', $record->id)
    ->where('start_date', $data['start_date'])
    ->exists();

// 3. reactivate (action individual) — antes del update
$hasSameStartDate = Model::where(...)->where('id', '!=', $record->id)
    ->where('start_date', $startDate)->exists();

// 4. BulkAction reactivate — por registro dentro del foreach
if ($hasSameStartDate) { $skipped++; continue; }
```

**Por qué:** El chequeo de "asignación activa" (`start_date <= now AND end_date IS NULL OR >= now`) no detecta registros históricos inactivos que compartan la misma `start_date`. El INSERT/UPDATE falla con `UniqueConstraintViolationException` sin capturar.

**Acción deactivate — validar `end_date >= start_date` en el closure:**
```php
->action(function (Model $record, array $data) {
    $endDate = Carbon::parse($data['end_date']);
    if ($endDate->lt($record->start_date)) {
        Notification::make()->danger()->title('Fecha inválida')
            ->body("La fecha de fin no puede ser anterior a la fecha de inicio ({$record->start_date->format('d/m/Y')}).")
            ->send();
        return;
    }
    // ...
```

### `->searchable()` con columnas de relaciones en tablas Filament

Pasar un array de columnas relacionales a `->searchable()` genera SQL inválido:

```php
// ❌ Genera: WHERE employee.first_name LIKE ...
// MySQL no reconoce 'employee' (singular) como tabla en el subquery
->searchable(['employee.first_name', 'employee.last_name'])

// ✅ Correcto: usar query callback con whereHas
->searchable(query: fn (Builder $query, string $search) => $query->whereHas(
    'employee',
    fn ($q) => $q->where('first_name', 'like', "%{$search}%")
                 ->orWhere('last_name', 'like', "%{$search}%")
))
```

La causa: Filament usa el nombre de la relación (singular) como alias de tabla en el subquery `EXISTS`, pero MySQL espera el nombre real de la tabla (plural). El `->searchable()` sin array en columnas simples de relación (`->searchable()` sobre `TextColumn::make('employee.ci')`) sí funciona porque Filament genera el subquery correcto en ese caso.

### `->searchable()` en Select con `->relationship()` — respeta el titleAttribute, no el label mostrado

Cuando un `Select::make(...)->relationship($rel, $titleAttribute, ...)` usa `->searchable()` **sin un array explícito de columnas**, Filament busca únicamente contra la columna `$titleAttribute` — no contra lo que `->getOptionLabelFromRecordUsing()` muestra en pantalla. Si el label override incluye más columnas (apellido, CI, trade_name, etc.) que el `$titleAttribute` no cubre, el campo se vuelve efectivamente imposible de buscar por esas columnas — visualmente parece normal, pero escribir texto en el buscador no encuentra nada.

```php
// ❌ El label muestra nombre + apellido + CI, pero solo busca por 'id'
Select::make('employee_id')
    ->relationship('employee', 'id', fn ($query) => $query->where('status', 'active'))
    ->searchable()
    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->first_name} {$record->last_name} — CI: {$record->ci}")

// ✅ El array de searchable() debe cubrir todas las columnas que aparecen en el label
Select::make('employee_id')
    ->relationship('employee', 'first_name', fn ($query) => $query->where('status', 'active'))
    ->searchable(['first_name', 'last_name', 'ci'])
    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->first_name} {$record->last_name} — CI: {$record->ci}")
```

**Caso límite más grave: `titleAttribute` omitido por completo** (`->relationship('perception', modifyQueryUsing: ...)` sin segundo argumento) — sin `searchable([...])` explícito, `getSearchColumns()` retorna `null` y el buscador queda **completamente inerte**: no filtra nada, ni siquiera devuelve cero resultados, simplemente ignora lo que el usuario escribe.

**Regla:** todo `Select::make(...)->relationship(...)->searchable()` que también tenga `->getOptionLabelFromRecordUsing()` debe pasarle a `searchable()` un array explícito con **todas** las columnas que aparecen en ese label override — nunca dejarlo sin argumentos cuando el label muestra más de una columna. Aplica igual a `SelectFilter::make(...)` en tablas (mismo mecanismo, ver `vendor/filament/tables/src/Filters/SelectFilter.php:260` `getFormField()`).

### `Select::relationship()` con `modifyQueryUsing` puede vaciar el valor ya seleccionado

`modifyQueryUsing` en `->relationship($name, $titleAttribute, $modifyQueryUsing)` no solo filtra las opciones listadas — también filtra la query que Filament usa internamente para resolver el label del valor **ya seleccionado** (`getSelectedRecordUsing()`, ver `vendor/filament/forms/src/Components/Select.php`). Si el closure excluye registros "inactivos" (ej. sucursales de empresas dadas de baja) y el registro editado tiene justo uno de esos como valor actual, el campo se muestra vacío al entrar a editar — aunque el dato siga guardado correctamente en la base.

**Correcto — OR-ear el id ya asignado del record actual** (Filament inyecta `$record` por utility injection en el closure):
```php
Select::make('branch_id')
    ->relationship('branch', 'name', modifyQueryUsing: fn (Builder $query, ?Terminal $record) => $query
        ->where(function (Builder $query) use ($record) {
            $query->whereHas('company', fn (Builder $query) => $query->active());

            if ($record?->branch_id) {
                $query->orWhere('id', $record->branch_id);
            }
        }))
```

Sin el `orWhere`, la sucursal actual desaparece de las opciones **y** del label mostrado en el edit — el usuario vería el select vacío y, si guarda sin darse cuenta, perdería la asignación.

### Nullsafe en propiedades de relaciones en closures de columnas Filament

Siempre usar `?->` al acceder a relaciones en closures de columnas — el registro relacionado puede ser null si fue eliminado:

```php
// ❌ Crash si employee es null
->defaultImageUrl(fn ($record) => $record->employee->avatar_url)

// ✅
->defaultImageUrl(fn ($record) => $record->employee?->avatar_url)

// ❌ Crash si deduction es null y custom_amount también es null
->getStateUsing(function ($record) {
    if ($record->custom_amount !== null) { return ...; }
    elseif ($record->deduction->isPercentage()) { ... }  // crash
})

// ✅ Guard explícito
->getStateUsing(function ($record) {
    if ($record->custom_amount !== null) { return ...; }
    if ($record->deduction === null) { return '-'; }
    if ($record->deduction->isPercentage()) { ... }
})
```

### Campos opcionales en Infolists y tablas (`TextEntry`, `TextColumn`, etc.)

Los campos opcionales deben mostrar un placeholder descriptivo cuando no tienen valor — no ocultarse. Un layout estable (todos los campos siempre presentes) es más fácil de escanear que uno donde los campos aparecen y desaparecen según los datos.

```php
// ✅ Infolist — campo siempre visible, con placeholder cuando es null
TextEntry::make('phone')
    ->placeholder('Sin teléfono'),

TextEntry::make('nationality')
    ->placeholder('No registrada'),

// ✅ Tabla — mismo principio, evitar ->default('—')
TextColumn::make('trade_name')
    ->placeholder('Sin nombre comercial'),

TextColumn::make('city')
    ->placeholder('Sin ciudad'),
```

> Usar `->placeholder()` en lugar de `->default('—')` — el placeholder muestra texto gris descriptivo; el default inserta un guión negro que parece un valor real.

Reservar `->hidden()` / `->visible()` para **bloques enteros** que son semánticamente irrelevantes en cierto estado — no para campos individuales vacíos:

```php
// ✅ Sección completa que no aplica si no está rechazado
InfoSection::make('Rechazo')
    ->visible(fn($record) => $record->isRejected()),

// ✅ Campo que no aplica si no hay contrato activo
TextEntry::make('activeContract.position.name')
    ->hidden(fn($record) => $record->activeContract === null),
```

### Infolists — convenciones de layout

**No anidar `InfoSection` dentro de `InfoSection`** — produce una sección con indentación visual rara. Para agrupar campos relacionados dentro de una sección, usar `InfoGrid` directamente:

```php
// ❌ Sub-sección anidada
InfoSection::make('Datos Personales')->schema([
    ...
    InfoSection::make('Contacto')->schema([...]),
])

// ✅ Grid plano dentro de la sección
InfoSection::make('Datos Personales')->schema([
    InfoGrid::make(4)->schema([...]),  // identidad
    InfoGrid::make(4)->schema([...]),  // contacto
])
```

**Secciones del infolist: siempre `->collapsible()` sin `->collapsed()`** — el usuario las ve expandidas por defecto y puede colapsarlas. Solo usar `->collapsed()` en secciones de formulario opcionales en creación (ej. "Contrato Inicial").

**Campos virtuales / calculados en infolist** — usar prefijo `_` en el nombre del campo para indicar que no mapea a ninguna columna del modelo. Evita confusión con atributos reales:

```php
TextEntry::make('_contract_notice')
    ->getStateUsing(fn () => 'Este empleado no tiene contrato activo.')
    ->hidden(fn ($record) => $record->activeContract !== null),
```

**Eager loading en `ViewRecord`** — cuando el infolist accede a relaciones anidadas (ej. `branch.company`, `activeContract.position.department`), sobrescribir `resolveRecord()` para cargarlas en una sola query:

```php
protected function resolveRecord(int|string $key): Model
{
    return Employee::with([
        'branch.company',
        'activeContract.position.department',
    ])->findOrFail($key);
}
```

### Acciones de transición de estado en tabla vs ViewRecord

Las transiciones de estado **irreversibles** (rechazar, cancelar) van solo en los header actions del `ViewRecord` — nunca como row actions de la tabla. El `ViewRecord` muestra toda la información del registro y pide confirmación; la tabla no tiene ese contexto.

Las row actions de la tabla se limitan a operaciones rápidas y de bajo riesgo: aprobar, descargar PDF.

```php
// ✅ En tabla: solo aprobar (acción de bajo riesgo)
->actions([
    Action::make('approve')->visible(fn($r) => $r->isPending()),
    Action::make('export_pdf')->visible(fn($r) => $r->isApproved()),
])

// ✅ En ViewRecord: approve + reject + cancel (acciones con contexto completo)
protected function getHeaderActions(): array
{
    return [
        Action::make('approve')->visible(fn() => $this->record->isPending()),
        Action::make('reject')->visible(fn() => $this->record->isPending()),
        Action::make('cancel')->visible(fn() => $this->record->isApproved()),
    ];
}
```

### Valores de configuración en labels de acciones estáticas

Cuando una acción (definida como método `static`) necesita valores de `PayrollSettings` u otro objeto de configuración para construir sus labels o descripciones, resolver el settings una sola vez al inicio del método factory:

```php
// ✅ Resolver settings al inicio del factory estático
public static function getAdjustExtraHoursTableAction(): TableAction
{
    $settings    = app(PayrollSettings::class);
    $pctDiurno   = (int) (($settings->overtime_multiplier_diurno - 1) * 100);
    $pctNocturno = (int) (($settings->overtime_multiplier_nocturno - 1) * 100);

    return TableAction::make('adjust_extra_hours')
        ->form([
            TextInput::make('extra_hours_diurnas')
                ->label("Horas extra diurnas (+{$pctDiurno}%)")
                // ...
        ]);
}
```

Nunca hardcodear multiplicadores, porcentajes o tasas directamente en labels — si cambian en `PayrollSettings`, el label quedaría desactualizado.

### Consolidar row actions en un único `ActionGroup`

Cuando un recurso tiene múltiples row actions que pueden aparecer condicionalmente, consolidarlas en un único `ActionGroup` para evitar una columna de acciones congestionada visualmente:

```php
->actions([
    TableActionGroup::make([
        self::getApproveOvertimeTableAction(),
        self::getApproveTardinessTableAction(),
        self::getAdjustExtraHoursTableAction(),
        self::getExportPdfTableAction(),
        self::getCalculateTableAction(),
    ]),
])
```

**Labels en dropdown:** dentro de un `ActionGroup` expandir labels abreviados a nombres descriptivos completos — el espacio no es limitado como en botones de fila:
- `"PDF"` → `"Exportar PDF"`
- `"Ajustar HE"` → `"Ajustar Horas Extra"`

Agregar `->tooltip()` a cada acción cuando varias tienen propósito similar y el label solo no basta para diferenciarlas.

**Testing:** una vez agrupadas dentro de un `ActionGroup` (tabla o header actions de página), `getCachedTableActions()`/`getCachedHeaderActions()` ya no devuelven esas acciones como items de nivel superior — `assertTableActionHidden()`/`assertActionHidden()` sobre el nombre de la acción puede dejar de encontrarla. Si el test necesita inspeccionar acciones dentro de un grupo, aplanarlas primero:
```php
$actions = collect($livewire->instance()->getCachedHeaderActions())
    ->flatMap(fn ($a) => $a instanceof \Filament\Actions\ActionGroup ? $a->getFlatActions() : [$a]);
```

### Filtrar solo empleados activos en selects de modales

Cualquier `Select` de empleado en formularios de acciones (modales) debe filtrar `where('status', 'active')` — nunca mostrar empleados desvinculados o inactivos como opción seleccionable:

```php
Select::make('employee_id')
    ->label('Empleado')
    ->options(fn () => Employee::where('status', 'active')
        ->orderBy('first_name')->orderBy('last_name')
        ->get()
        ->mapWithKeys(fn ($e) => [$e->id => "{$e->first_name} {$e->last_name} (CI: {$e->ci})"])
        ->toArray()
    )
    ->searchable()
    ->required()
```

Incluir la CI en el label del option para facilitar la identificación cuando hay homónimos.

### Advertencia reactiva de sobreescritura en patrones `firstOrNew`

Cuando una acción usa `firstOrNew()` o `updateOrCreate()` para crear-o-actualizar un registro, agregar un `Placeholder` reactivo que avise al usuario si el registro ya existe, mostrando su estado actual. Requiere `->live()` en los campos identificadores:

```php
Select::make('employee_id')->live(),
DatePicker::make('date')->live(),

Placeholder::make('existing_warning')
    ->label('')
    ->content(function (Get $get): ?string {
        $existing = AttendanceDay::where('employee_id', $get('employee_id'))
            ->where('date', $get('date'))->first();
        if (! $existing) {
            return null;
        }
        $statusLabel = AttendanceDay::getStatusLabel($existing->status);
        $msg = "Ya existe un registro para este empleado en esta fecha (estado: {$statusLabel}";
        if ((float) $existing->extra_hours > 0) {
            $msg .= ", {$existing->extra_hours} hrs registradas";
        }

        return $msg.'). Los valores serán reemplazados.';
    })
    ->visible(fn (Get $get): bool =>
        filled($get('employee_id')) && filled($get('date')) &&
        AttendanceDay::where('employee_id', $get('employee_id'))
            ->where('date', $get('date'))->exists()
    )
    ->columnSpanFull(),
```

El `Placeholder` debe mostrar datos relevantes del registro existente (estado, valores actuales) para que el usuario decida conscientemente si continuar.

### Workflow de borrador en `CreateRecord` (dos botones de guardado)

Cuando el usuario necesita guardar como borrador para previsualizar antes de activar, agregar una propiedad `$savingAsDraft` en la Page y sobreescribir `getFormActions()`:

```php
protected bool $savingAsDraft = false;

protected function getFormActions(): array
{
    return [
        Action::make('create')->label('Crear y activar')->action('create'),
        Action::make('save_draft')
            ->label('Guardar borrador')
            ->action(function () {
                $this->savingAsDraft = true;
                $this->create();
            }),
        Action::make('cancel')->label('Cancelar')->url($this->getResource()::getUrl('index')),
    ];
}

protected function mutateFormDataBeforeCreate(array $data): array
{
    $data['status'] = $this->savingAsDraft ? 'draft' : 'active';
    return $data;
}

protected function getRedirectUrl(): string
{
    return $this->savingAsDraft
        ? $this->getResource()::getUrl('view', ['record' => $this->getRecord()])
        : $this->getResource()::getUrl('index');
}
```

El botón "activar" usa el flow estándar de Filament; el de borrador setea la propiedad antes de llamar a `create()`. `mutateFormDataBeforeCreate()` lee la propiedad para decidir el status.
