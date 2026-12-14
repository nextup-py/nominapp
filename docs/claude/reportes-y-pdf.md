# Reportes, exportaciones, descargas y PDFs

Detalle movido desde `CLAUDE.md` (sin cambios de contenido). `CLAUDE.md` indica cuándo leer este archivo.

### Descargas de archivos desde acciones Filament

Las acciones Filament corren via Livewire (AJAX) y **no pueden retornar respuestas binarias** desde `->action()` — causa `Malformed UTF-8` al serializar a JSON.

**Patrón correcto para PDFs y descargas:**
1. Crear una ruta autenticada en `routes/web.php` dentro del grupo `auth`
2. Crear (o agregar a) un controller en `app/Http/Controllers/`
3. El generator devuelve `response($pdf->output(), 200, ['Content-Type' => 'application/pdf', ...])`
4. La action usa `->url(fn() => route('foo.bar', $record))->openUrlInNewTab()`

**PDFs on-demand vs almacenados:**
- On-demand (ej. legajo): `response()` directo, sin `Storage::put()` — no hay necesidad de persistirlo
- Almacenados (ej. recibo de nómina): `PrivateStorage::put($fileName, $pdf->output())` (disco privado `local`) y se guarda la ruta en BD para re-descargar después por una ruta autenticada; nunca `Storage::disk('public')` (ver «Archivos de nómina y contratos en el disco privado» en `nomina.md`)

**`inline` vs `attachment` en Content-Disposition:**
- Usar `inline` cuando la action tiene `->openUrlInNewTab()` — el navegador renderiza el PDF en la pestaña
- Usar `attachment` solo cuando se quiere forzar la descarga al disco (sin abrir en el navegador)
- Regla general del proyecto: **los PDFs se abren en nueva pestaña** (`inline`)

**`response()->file()` y caché del navegador**
`response()->file()` no agrega headers no-cache por defecto. Si el archivo en disco puede cambiar (PDF regenerado), el navegador puede servir una versión cacheada. Siempre agregar estos headers cuando el archivo es mutable:

```php
return response()->file($path, [
    'Content-Type'  => 'application/pdf',
    'Cache-Control' => 'no-store, no-cache, must-revalidate',
    'Pragma'        => 'no-cache',
]);
```

**`$pdf->stream()` y caché del navegador**
`$pdf->stream()` tampoco agrega headers no-cache por defecto. El mismo principio aplica — capturar el response y agregar los headers antes de retornarlo:

```php
$response = $pdf->stream("nombre_archivo.pdf");
$response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
$response->headers->set('Pragma', 'no-cache');
return $response;
```

Aplica siempre que el PDF se genera en tiempo real a partir de datos que pueden cambiar (plantillas editables, recibos regenerados, etc.).

**`$this->js("window.open(url, '_blank')")` para URLs dinámicas post-modal**
Cuando la URL del PDF depende de datos del formulario del modal (ej. selección de modo), no se puede usar `->url()->openUrlInNewTab()` (que es estático). En su lugar:

```php
->action(function (array $data) {
    $url = route('foo.download', ['record' => $this->record, 'mode' => $data['mode']]);
    $this->js("window.open('{$url}', '_blank')");
})
```

Funciona tanto en Pages (`ViewRecord`) como en RelationManagers — ambos son componentes Livewire.

### Convenciones de PDFs (DomPDF / Blade)

Todos los PDFs en `resources/views/pdf/` siguen estas reglas de estilo base:

```css
@page {
    size: A4;
    margin: 0;          /* SIEMPRE margin: 0 en @page */
}

body {
    font-family: Arial, sans-serif;
    font-size: 11px;
    line-height: 1.5;
    padding: 15mm 20mm; /* El margen real va en body padding */
}
```

**Regla crítica:** `@page { margin: 0 }` + `body { padding: 15mm 20mm }`. Nunca poner margen en `@page` y padding en `body` a la vez — DomPDF los suma y duplica el margen efectivo.

**Encabezado de empresa estándar** (centrado, mismo en todos los PDFs):
```css
.company-header { text-align: center; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 1px solid #000; }
.company-logo   { max-height: 40px; max-width: 120px; margin-bottom: 8px; }
.company-name   { font-size: 14px; font-weight: bold; text-transform: uppercase; margin-bottom: 3px; }
.company-info   { font-size: 9px; }
```

**Título del documento:**
```css
.title    { text-align: center; font-size: 13px; font-weight: bold; text-transform: uppercase; margin: 20px 0 5px 0; }
.subtitle { text-align: center; font-size: 10px; margin-bottom: 20px; }
```

**Sección:**
```css
.section-title { font-weight: bold; font-size: 10px; text-transform: uppercase; padding: 5px 0; margin-bottom: 8px; border-bottom: 1px solid #000; }
```

**Firmas:**
```css
.signature-section { margin-top: 50px; display: table; width: 100%; }
.signature-item    { display: table-cell; width: 50%; text-align: center; padding: 0 25px; }
.signature-line    { border-top: 1px solid #000; margin-bottom: 5px; padding-top: 5px; }
.signature-label   { font-size: 10px; font-weight: bold; }
.signature-sublabel{ font-size: 9px; }
```

**Footer:**
```css
.footer { margin-top: 40px; text-align: center; font-size: 8px; border-top: 1px solid #ccc; padding-top: 10px; }
```

**Otras reglas:**
- Sin colores de acento — documentos en blanco/negro/gris (`#000`, `#ccc`, `#f5f5f5`)
- Labels/opciones de enums (estado, tipo) siempre desde métodos del modelo (`Model::getStatusLabel()`) — nunca arrays hardcodeados en el blade
- Campos casteados como `datetime` ya son instancias Carbon — no usar `Carbon::parse()` sobre ellos
- Relaciones via `activeContract.position` — nunca `employee->position` (campo legacy)
- PDFs compactos (ej. asistencia diaria): pueden usar `padding: 12mm 15mm` y `font-size: 10px` como excepción justificada
- Pseudo-selector `:last-child` no funciona en DomPDF — usar clase explícita (`.metric-last`, etc.)

**Layout multicolumna en DomPDF (ej. 2 copias side-by-side)**
Usar tabla HTML con `width: 50%` en cada `<td>`. La línea de corte vertical va como `border-right: 1px dashed #888` en el primer `<td>`. **No agregar `height` a la tabla** — DomPDF hace overflow de una fracción de punto y genera una página en blanco extra:

```html
<table style="width: 100%; border-collapse: collapse;">
    <tr>
        <td style="width: 50%; vertical-align: top; padding: 7mm 9mm; border-right: 1px dashed #888;">
            {{-- COPIA EMPLEADO --}}
        </td>
        <td style="width: 50%; vertical-align: top; padding: 7mm 9mm;">
            {{-- COPIA EMPRESA --}}
        </td>
    </tr>
</table>
```

**Partials PDF para contenido repetido (`_nombre.blade.php`)**
Cuando el mismo bloque se renderiza N veces en un PDF (ej. 2 copias en landscape), extraerlo a un partial `resources/views/pdf/_nombre.blade.php` e incluirlo con `@include('pdf._nombre')`. Las variables del scope padre están disponibles automáticamente en el partial:

```blade
{{-- payroll.blade.php --}}
@foreach (['COPIA EMPLEADO', 'COPIA EMPRESA'] as $copyLabel)
    <td ...>
        @include('pdf._payroll-copy')   {{-- recibe $copyLabel y todas las vars del padre --}}
    </td>
@endforeach
```

### Páginas de reporte con tabla agregada (custom Page + InteractsWithTable)

Para reportes que necesitan filtros prominentes + tabla con datos agregados (ej. `AttendanceReport`, `EmployeeReport`, `MerchandiseReport`):

**Estructura:**
```php
class AttendanceReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $view = 'filament.pages.attendance-report';

    public function table(Table $table): Table
    {
        return $table
            ->query($this->buildQuery())
            ->columns([...])
            ->filters([...], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(4)
            ->persistFiltersInSession();
    }

    private function buildQuery(): Builder { ... }
}
```

Vista mínima (`resources/views/filament/pages/attendance-report.blade.php`):
```blade
<x-filament-panels::page>
    {{ $this->table }}
</x-filament-panels::page>
```

**`FiltersLayout::AboveContent`** — renderiza los filtros visibles sobre la tabla (sin drawer). Ideal para reportes donde el período/agrupación es el foco principal.

**Acceder a filtros activos desde header actions** (ej. para pasarlos a un export):
```php
private function resolveActiveFilters(): array
{
    $f = $this->tableFilters ?? [];
    return [
        $f['period']['from_date'] ?? null,           // Filter con form
        $f['company_id']['value'] ?? null,            // SelectFilter
    ];
}
```

#### Filtros en cascada en reportes (`Filter::make` + `updated()`)

Cuando las opciones de un filtro dependen del valor de otro (ej. Sucursal filtra por Empresa), **no usar `SelectFilter`** — su callback `->query()` puede omitirse cuando el filtro está inactivo y sus opciones no son reactivas. Usar siempre `Filter::make()` con `FormSelect` + `->live()`:

```php
Filter::make('branch_id')
    ->form([
        FormSelect::make('value')
            ->label('Sucursal')
            ->options(function () {
                $companyId = $this->tableFilters['company_id']['value'] ?? null;
                return Branch::when($companyId, fn ($q) => $q->where('company_id', $companyId))
                    ->orderBy('name')->pluck('name', 'id')->toArray();
            })
            ->searchable()
            ->placeholder('Todas')
            ->live(),   // dispara updated() al cambiar
    ])
    ->query(fn (Builder $query, array $data) => filled($data['value'])
        ? $query->where('employees.branch_id', (int) $data['value'])
        : $query
    )
    ->indicateUsing(fn (array $data): ?string => filled($data['value'])
        ? 'Sucursal: '.Branch::find($data['value'])?->name
        : null
    );
```

**Limpiar filtros hijos con `updated()`** — el hook de Livewire recibe el nombre completo de la propiedad que cambió. Asignar `''` (no `null`) para resetear el valor del filtro:

```php
public function updated(string $name): void
{
    // Empresa → limpia todo lo que depende de ella
    if ($name === 'tableFilters.company_id.value') {
        $this->tableFilters['period_id']['value'] = '';
        $this->tableFilters['branch_id']['value'] = '';
        $this->tableFilters['department_id']['value'] = '';
        $this->tableFilters['employee_id']['value'] = '';
    }
    // Sucursal o Departamento → limpia solo Empleado (son ejes paralelos)
    if ($name === 'tableFilters.branch_id.value' || $name === 'tableFilters.department_id.value') {
        $this->tableFilters['employee_id']['value'] = '';
    }
}
```

**Regla:** solo los filtros que tienen hijos necesitan `->live()`. Los filtros hoja (sin dependientes) no lo necesitan.

**Filtrar por relaciones complejas (ej. Departamento vía contrato activo)** — cuando el modelo intermedio no está en el JOIN base de la query, usar `whereExists` correlacionado:

```php
->query(fn (Builder $query, array $data) => filled($data['value'])
    ? $query->whereExists(fn ($sub) => $sub
        ->select(DB::raw(1))
        ->from('contracts')
        ->join('positions', 'positions.id', '=', 'contracts.position_id')
        ->whereColumn('contracts.employee_id', 'employees.id')  // correlación
        ->where('contracts.status', 'active')
        ->where('positions.department_id', (int) $data['value'])
    )
    : $query
)
```

**Guardia en `buildQuery()` para filtros obligatorios** — si el reporte no tiene sentido sin un filtro clave (ej. Planilla), poner la guardia en `buildQuery()`, **no** en el callback del filtro — `SelectFilter` puede saltarse su callback cuando está inactivo:

```php
private function buildQuery(): Builder
{
    $periodId = isset($this->tableFilters['period_id']['value'])
        && $this->tableFilters['period_id']['value'] !== ''
        ? (int) $this->tableFilters['period_id']['value']
        : null;

    $query = Payroll::query()->select([...])->join(...);

    if (! $periodId) {
        $query->whereRaw('1=0');   // sin planilla → tabla vacía
    }

    return $query;
}
```

#### Columnas seleccionables en PDF y Excel (reportes)

Para reportes con columnas opcionales, centralizar el catálogo en la clase Export:

```php
// En FooReportExport
public static function availableColumns(): array
{
    return ['employee_name' => 'Empleado', 'ci' => 'CI', ...];
}

public static function defaultColumns(): array
{
    return array_keys(static::availableColumns());
}
```

En la action del modal usar `CheckboxList` con las opciones de `availableColumns()`. El `map()` y `headings()` filtran con `array_intersect_key($all, array_flip($this->columns))`.

**Selector de orientación adaptativo (PDF)**

Combinar `CheckboxList` con `Radio` de orientación usando `->live()` + `->afterStateUpdated()`. El Radio se auto-ajusta según la cantidad de columnas seleccionadas vs. un umbral:

```php
$orientationThreshold = 8; // ≤8 cols → portrait, >8 → landscape

CheckboxList::make('columns')
    ->live()
    ->afterStateUpdated(function (Get $get, Set $set) use ($orientationThreshold) {
        $count = count($get('columns') ?? []);
        $set('orientation', $count <= $orientationThreshold ? 'portrait' : 'landscape');
    }),

Radio::make('orientation')
    ->options(['portrait' => 'Vertical', 'landscape' => 'Horizontal'])
    ->default(count($columnDefaults) > $orientationThreshold ? 'landscape' : 'portrait')
    ->inline()
    ->required(),
```

En el controller: `->setPaper('a4', $orientation)`. En el blade PDF: `@page { size: A4 {{ $orientation }}; margin: 0; }`.

#### Columnas y filtros condicionales por empresa/sucursal activa

Ocultar la columna (y el checkbox del export) cuando solo hay una empresa/sucursal activa — el dato es redundante:

```php
// Al construir opciones de export en getHeaderActions()
if (Company::active()->count() <= 1) {
    unset($columnOptions['company_name']);
    $columnDefaults = array_values(array_diff($columnDefaults, ['company_name']));
}
if (Branch::whereHas('company', fn ($q) => $q->active())->count() <= 1) {
    unset($columnOptions['branch_name']);
    $columnDefaults = array_values(array_diff($columnDefaults, ['branch_name']));
}

// En la columna de la tabla
TextColumn::make('branch_name')
    ->visible(fn () => Branch::whereHas('company', fn ($q) => $q->active())->count() > 1),

TextColumn::make('company_name')
    ->visible(fn () => Company::active()->count() > 1),
```

El SelectFilter de empresa también se agrega condicionalmente:
```php
if (Company::active()->count() > 1) {
    $filters[] = SelectFilter::make('company_id')->...;
}
```

#### `SelectFilter` con default + `persistFiltersInSession()`

`->default('active')` en un `SelectFilter` solo aplica cuando no hay sesión almacenada. Si la sesión ya tiene un valor `null` para el filtro (sesión anterior o filtro nunca configurado), el default no se aplica.

**Fix:** agregar `mount()` en la Page para inicializar el valor nulo con el default deseado. En Livewire 3, los `mountX()` de traits se ejecutan **antes** del `mount()` del componente, por lo que `$this->tableFilters` ya está cargado desde sesión cuando `mount()` corre:

```php
public function mount(): void
{
    // ??= asigna solo si es null; preserva 'inactive', 'suspended', etc.
    $this->tableFilters['status']['value'] ??= 'active';
}
```

Esto significa que si el usuario limpia explícitamente el filtro (session guarda null), al recargar la página el filtro vuelve a 'active'. Para reportes con un default intencional, este comportamiento es aceptable.
