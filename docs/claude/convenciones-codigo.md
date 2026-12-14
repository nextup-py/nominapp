# Convenciones de código: validación de campos, documentación, coordenadas y favicon

Detalle movido desde `CLAUDE.md` (sin cambios de contenido). `CLAUDE.md` indica cuándo leer este archivo.

### Favicon e íconos de marca

- **`public/favicon.ico` (raíz) debe ser idéntico a `public/icons/favicon.ico`.** El navegador pide `/favicon.ico` cuando una página no declara su favicon; la raíz quedó con la "N" anterior al rebrand y la pestaña del Organigrama la mostraba. Al cambiar la marca, reemplazar **ambos** (un test lo exige).
- **Toda vista Blade que sea un documento HTML completo incluye `<x-favicon-links />`** en el `<head>` (el panel Filament lo hace con `->favicon()` en `AdminPanelProvider`). Excepción: los PDF de DomPDF (`views/pdf/`, `org-chart/pdf`), que no se ven en una pestaña. `FaviconConsistencyTest` recorre las vistas y falla si falta.
- **`public/sw.js` sirve `/icons/` network-first** (con la caché como respaldo offline), no cache-first: los íconos no llevan hash en la URL, así que un rebrand quedaba pegado en los dispositivos que ya los habían cacheado (el rebrand del 17/09 no subió `CACHE_VERSION`). **No subir `CACHE_VERSION` solo para refrescar íconos**: borraría también los modelos faciales (`/models/`) que el terminal necesita offline. Los íconos de una PWA ya instalada los toma el navegador del manifest y los refresca por su cuenta; si no, hay que reinstalarla.

### Convenciones de Validación de Campos

**Teléfonos Paraguay**
- Guardar **con `0` inicial**, sin prefijo `+595`, sin espacios ni guiones
- **Una sola definición: `App\Support\PhoneNormalizer`** (`normalize()`, `isValid()`, `PATTERN`, `onBlur()`). Los campos de teléfono usan `->regex(PhoneNormalizer::PATTERN)->live(onBlur: true)->afterStateUpdated(PhoneNormalizer::onBlur())` (normaliza al salir del campo, antes de validar) y los modelos `Employee`, `Company`, `Branch` y `Terminal` (`responsible_phone`) lo aplican en un mutador, así que también cubre la importación y cualquier otra vía. `phones:normalize [--dry-run]` repara lo ya guardado y lista los que siguen inválidos (en Macro había ~137 con otros formatos: 120 de 9 dígitos sin 0, 11 de 10 dígitos, 3 con espacio, 3 de 8 dígitos). No inventa dígitos: un número incompleto queda como está y se valida a mano
- `->maxLength(10)->regex('/^0\d{8,9}$/')` — cubre móviles (`09XXXXXXXX`, 10 dígitos) y fijos (`021XXXXXX` / `0XXXXXXXX`, 9 dígitos)
- `->validationMessages(['regex' => 'Ingrese un número válido de Paraguay: móvil (09XXXXXXXX) o fijo (021XXXXXX / 0XXXXXXXX).'])`
- `->helperText('Número sin espacios ni guiones. Ej: 0981123456')`
- No usar `->prefix('+595')` ni `->minLength()`

**RUC**
- Formato: número base + guion + dígito verificador. Ej: `80012345-6` o `1234567-1`
- `->maxLength(20)->regex('/^\d{1,8}-\d$/')`

**CI (Cédula de Identidad)**
- Solo dígitos, sin puntos ni guiones, 1–8 dígitos
- `->integer()->minValue(1)->maxValue(99999999)`

**Número Patronal IPS**
- Solo dígitos, hasta 8 dígitos
- `->integer()->minValue(1)->maxValue(99999999)`

### Convenciones de Documentación

Todos los archivos del proyecto deben tener sus clases, métodos y propiedades documentados con **PHPDoc** (PHP) o **JSDoc** (JS). Esto aplica a:

- **PHP:** Resources, Pages, RelationManagers, Models, Services, Observers, Exports, Controllers, Rules, Settings, Providers, Commands
- **JS/Vue:** archivos en `resources/js/` (funciones, componentes, props, eventos)
- **Blade:** comentarios `{{-- Descripción de la sección --}}` en bloques relevantes
- **CSS:** comentarios de sección en archivos de estilos

**PHP — PHPDoc mínimo por tipo:**
```php
// Clase
/** Gestiona la exportación de sucursales a Excel. */
class BranchesExport { ... }

// Método (siempre con @param y @return)
/**
 * Retorna los encabezados de columna para el archivo Excel.
 *
 * @return array<int, string>
 */
public function headings(): array { ... }

/**
 * Capitaliza el nombre y limpia el teléfono antes de crear el registro.
 *
 * @param  array<string, mixed> $data
 * @return array<string, mixed>
 */
protected function mutateFormDataBeforeCreate(array $data): array { ... }

// Propiedad
/** @var int|null ID de la empresa para filtrar sucursales. */
protected ?int $companyId;
```

**JS — JSDoc mínimo:**
```js
/**
 * Inicializa el componente de captura facial.
 * @param {HTMLElement} container - Contenedor del video
 */
function initCapture(container) { ... }
```

No agregar comentarios redundantes que repitan lo que el nombre ya dice. El objetivo es explicar el **propósito** o comportamiento no obvio.

### Coordenadas GPS (sucursales)

- Almacenar como JSON `{lat, lng}` en columna `coordinates` con cast `'coordinates' => 'array'` en el modelo
- Usar el campo `Map` de `cheesegrits/filament-google-maps` (v4.0.2, compatible PHP 8.2)
- Configuración estándar del campo:
  ```php
  Map::make('coordinates')
      ->defaultLocation([-25.2867, -57.6478]) // Asunción, Paraguay
      ->draggable()->clickable()
      ->autocomplete('address')->autocompleteReverse(true)
      ->reverseGeocode(['address' => '%n %S', 'city' => '%L'])
      ->geolocate()->height('400px')
  ```
- En las sucursales el `reverseGeocode` solo completa `address`; la ciudad se elige del catálogo `py_cities` (ver "Módulo de Sucursales"). En otros modelos con `Map`, `city` debe ser `->readOnly()` y completarse via `reverseGeocode`
- Para mostrar en Google Maps desde una action: `sprintf('https://www.google.com/maps?q=%s,%s', $record->coordinates['lat'], $record->coordinates['lng'])` con `->visible(fn($r) => isset($r->coordinates['lat'], $r->coordinates['lng']))`
