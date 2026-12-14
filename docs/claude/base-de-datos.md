# Base de datos, Carbon, observers, comandos y auditoría

Detalle movido desde `CLAUDE.md` (sin cambios de contenido). `CLAUDE.md` indica cuándo leer este archivo.

### Migraciones DDL en Laravel 12 — sin Doctrine DBAL

Laravel 12 eliminó la dependencia de Doctrine DBAL. Métodos como `getDoctrineSchemaManager()`, `listTableIndexes()` y similares ya no existen. Las operaciones DDL idempotentes deben hacerse con `try/catch` y guards de Schema:

**Agregar columna (idempotente):**
```php
if (! Schema::hasColumn('tabla', 'columna')) {
    Schema::table('tabla', function (Blueprint $table) {
        $table->foreignId('columna')->nullable()->constrained('otras_tablas');
    });
}
```

**Eliminar / agregar índice único (idempotente):**
```php
// ❌ No existe en Laravel 12
$sm = Schema::getConnection()->getDoctrineSchemaManager();
$indexes = $sm->listTableIndexes('tabla');

// ✅ Correcto — try/catch para idempotencia
try {
    Schema::table('tabla', function (Blueprint $table) {
        $table->dropUnique(['columna']);
    });
} catch (\Throwable $e) {
    // El índice ya fue eliminado en un deploy anterior parcial — continuar
}

try {
    Schema::table('tabla', function (Blueprint $table) {
        $table->unique(['col1', 'col2']);
    });
} catch (\Throwable $e) {
    // El índice ya existe — continuar
}
```

El `try/catch` es necesario también para idempotencia en caso de deploys parciales (migración que falló a mitad y dejó la BD en estado intermedio).

### Columnas `timestamp` NOT NULL sin default — `ON UPDATE CURRENT_TIMESTAMP` implícito

En MySQL/MariaDB con `explicit_defaults_for_timestamp` apagado (el valor por defecto de los servidores cPanel antiguos, como el de Macro: MariaDB en zona `EST`), una columna `$table->timestamp('x')` **sin `nullable()` ni `useCurrent()`** —la primera de la tabla— recibe `DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`: cada `UPDATE` de la fila la reescribe con el reloj del servidor de base de datos, **en su propia zona horaria** (no la de la app). Caso real: `terminal_devices.linked_at` de los dispositivos cerrados figuraba exactamente 2 horas antes de `unlinked_at`. La migración `remove_on_update_from_timestamp_columns` quitó el `ON UPDATE` de todas las columnas `timestamp` de la base (consulta `information_schema`, conserva nulabilidad y default), pero **los valores ya pisados no se recuperan**. **Regla:** toda columna `timestamp` de fecha de negocio (`linked_at`, `expires_at`, `occurred_at`…) se declara `->nullable()` o `->useCurrent()`; en local (MariaDB con `explicit_defaults_for_timestamp = 1`) el problema no se reproduce, así que `TimestampOnUpdateTest` revisa `information_schema` en vez de depender del comportamiento.

### Diferencias de fechas con Carbon 3 (Laravel 12)

Laravel 12 usa Carbon 3, donde `diffInYears()`, `diffInMonths()` y `diffInDays()` **retornan `float`**, no `int`. Siempre castear explícitamente:

```php
// ❌ En Carbon 3 retorna float: "72.659721891016 meses"
$months = $hire->diffInMonths(now());

// ✅ Correcto
$years  = (int) $hire->diffInYears(now());
$months = (int) $hire->diffInMonths(now());
$days   = (int) $hire->diffInDays(now());
```

**Gotcha con LEFT JOIN a contrato activo:** cuando un empleado no tiene contrato activo, la columna calculada `TIMESTAMPDIFF(YEAR, contracts.start_date, CURDATE()) AS years_of_service` retorna `NULL`. `(int) null === 0`, lo que hace que el branch "años" sea falso y se entre incorrectamente al branch "meses". Calcular siempre desde `hire_date` en PHP, no desde el alias SQL:

```php
// ❌ (int) null = 0 → entra a la rama de meses incorrectamente
$years = (int) $record->years_of_service;

// ✅ Calcular desde hire_date directamente
if (! $record->hire_date || $record->status !== 'active') {
    return '—';
}
$hire  = \Carbon\Carbon::parse($record->hire_date);
$years = (int) $hire->diffInYears(now());
if ($years >= 1) { return $years.' año'.($years !== 1 ? 's' : ''); }
$months = (int) $hire->diffInMonths(now());
if ($months >= 1) { return $months.' mes'.($months !== 1 ? 'es' : ''); }
$days = (int) $hire->diffInDays(now());
return $days.' día'.($days !== 1 ? 's' : '');
```

Aplicar el mismo patrón en la Export class (`map()`) y en el blade PDF.

### `whereDate()` no usa índices — usar `whereBetween` con rango explícito

`DATE(columna) = '...'` aplica una función sobre la columna y obliga a MySQL a hacer full table scan, ignorando cualquier índice en esa columna. Reemplazar siempre con un rango explícito:

```php
// ❌ No usa índice — full table scan
->whereDate('created_at', now()->toDateString())

// ✅ Sargable — puede usar el índice en created_at
->whereBetween('created_at', [Carbon::today(), Carbon::today()->endOfDay()])
```

Aplica a cualquier columna `datetime`/`timestamp` filtrada por fecha exacta. Incluye `getNavigationBadge()` y cualquier scope que filtre "registros de hoy".

### GROUP BY con MySQL ONLY_FULL_GROUP_BY

MySQL en modo estricto exige que **todas las columnas no agregadas del SELECT estén en el GROUP BY**, incluso si son funcionalmente dependientes de la PK.

```php
// ❌ Falla con: 'employees.first_name' isn't in GROUP BY
->groupBy('employees.id');

// ✅ Correcto — incluir todas las columnas no agregadas del SELECT
->groupBy('employees.id', 'employees.first_name', 'employees.last_name', 'employees.ci', 'employees.branch_id');
```

Las columnas calculadas por subquery en el SELECT (`DB::raw('(SELECT ...) AS alias')`) **no** necesitan ir en GROUP BY.

### Tokens de un solo uso — evitar race conditions con `lockForUpdate()`

Cualquier flujo de "reclamar/consumir" un token de un solo uso (setup links, invitaciones, etc.) debe leer y anular el token dentro de la **misma transacción con lock**, no en pasos separados — de lo contrario dos requests casi simultáneos (doble click, reintento de red) pueden pasar ambos la validación antes de que el primero anule el token, emitiendo dos credenciales para un solo enlace.

```php
$terminal = DB::transaction(function () use ($code, $token) {
    $terminal = Terminal::where('code', $code)->lockForUpdate()->first();

    if (! $terminal || ! $terminal->isSetupTokenValid($token)) {
        return null;
    }

    $terminal->forceFill(['setup_token_consumed_at' => now()])->save();

    return $terminal;
});

if (! $terminal) {
    // token inválido, ya usado, o expirado
}
```

El `lockForUpdate()` serializa las transacciones concurrentes sobre esa fila — la segunda espera a que la primera confirme el `forceFill` y entonces ve el enlace como `consumed`. Ver `TerminalSetupController::claim()`.

### Carbon — mutación accidental de atributos de fecha del modelo

Carbon 3 (usado en Laravel 12) es **mutable por defecto**. Al llamar modificadores como `startOfWeek()`, `endOfWeek()`, `startOfMonth()` sobre un atributo Carbon del modelo, se muta el valor almacenado en la instancia — afectando cualquier acceso posterior al atributo en el mismo request.

Siempre usar `.copy()` antes de aplicar modificadores:

```php
// ❌ Muta $record->date — cualquier acceso posterior verá startOfWeek()
$weekStart = $record->date->startOfWeek()->toDateString();

// ✅ Seguro — el original no se toca
$weekStart = $record->date->copy()->startOfWeek()->toDateString();
$weekEnd   = $record->date->copy()->endOfWeek()->toDateString();
```

Aplica a cualquier campo con cast `'date'` o `'datetime'` en el modelo.

### Observer para cascada de estados entre modelos relacionados

Cuando el estado de un modelo debe propagar cambios a su modelo padre/relacionado, hacerlo en el observer con un guard que verifique si el relacionado tiene otro registro activo antes de cambiar su estado:

```php
public function updated(Contract $contract): void
{
    if (! $contract->isDirty('status')) {
        return;
    }

    if (in_array($contract->status, ['expired', 'terminated'])) {
        $hasOtherActive = $contract->employee->contracts()
            ->where('id', '!=', $contract->id)
            ->where('status', 'active')
            ->exists();

        if (! $hasOtherActive) {
            $contract->employee->update(['status' => 'inactive']);
        }
    }
}
```

**Regla:** siempre verificar si el modelo relacionado tiene otro registro que justifique mantener su estado antes de cambiarlo. Sin el guard, un empleado con dos contratos (uno que vence y otro activo) quedaría incorrectamente inactivo.

### Comando de expiración automática de registros por fecha

Para modelos con `end_date` o `expires_at` que deben cambiar de estado automáticamente, crear un comando diario en `app/Console/Commands/` y registrarlo en `routes/console.php` a las 00:05:

```php
// app/Console/Commands/ExpireFoo.php
public function handle(): int
{
    $count = Foo::query()
        ->where('status', 'active')
        ->whereNotNull('end_date')
        ->where('end_date', '<', now()->startOfDay())
        ->update(['status' => 'expired']);

    if ($count > 0) {
        Log::info("foo:expire: {$count} registros marcados como expirados.");
    }

    return self::SUCCESS;
}
```

```php
// routes/console.php
Schedule::command('foo:expire')->dailyAt('00:05')->withoutOverlapping();
```

Usar `now()->startOfDay()` (no `now()`) para evitar que registros que vencen hoy a medianoche se salteen por segundos de diferencia.

### Auditoría selectiva con `auditInclude`

Al implementar `Auditable` en un modelo, siempre definir `$auditInclude` para limitar qué campos se registran. Sin esto, la auditoría captura todos los campos incluyendo timestamps, FKs internas y datos que no aportan valor al historial:

```php
class Contract extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected array $auditInclude = [
        'status',
        'salary',
        'position_id',
        'start_date',
        'end_date',
        'notes',
        // Solo los campos que el usuario ve y que tienen significado de negocio
    ];
}
```

Acompañar siempre con `formatAuditFieldsForPresentation()` en el modelo para mostrar valores legibles (ej. `status: 'active'` → `'Vigente'`, `position_id: 5` → `'Gerente de Ventas'`) y el `RelationManager` correspondiente para mostrarlo en la UI.
