# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

```bash
# Development (server + queue + vite)
composer run dev

# Run all tests
composer run test

# Run a single test
php artisan test --filter=TestName
php artisan pest tests/Feature/SomeTest.php

# Build frontend
npm run build

# Database
php artisan migrate
php artisan db:seed --class=ProductionSeeder   # new client setup (sets admin user)

# Artisan commands (also run via scheduler)
php artisan app:calculate-attendance          # calculate daily attendance totals (runs at 23:00)
php artisan attendance:check-missing          # flag missing clock-ins (every 15min, 6am–8pm Mon–Sat)
php artisan attendance:notify-open-shifts     # avisa a RR.HH. de jornadas con entrada y sin salida (daily 08:52)
php artisan attendance:notify-no-schedule      # avisa a quienes asignan horarios de los empleados activos sin horario (daily 08:55)
php artisan attendance:notify-silent-employees [--days=7 --dry-run]  # avisa a quienes ven asistencias de los empleados activos sin ninguna marcación en N días y sin vacaciones/licencia aprobada (weekly lunes 08:58; SilentEmployeesService, SilentEmployeesNotification, clave attendance.silent_employees)
php artisan attendance:notify-marking-habits [--dry-run]  # avisa a quienes ven asistencias de las personas con un hábito de marcación repetido en 3 de las últimas 4 semanas (salida sin entrada, jornadas abiertas, entrada con 60+ min de atraso, toques equivocados = fallos descartados por MarkFailureNoiseCleaner); solo informa con las fechas (weekly lunes 09:02; MarkingHabitService, MarkingHabitsNotification, clave attendance.marking_habits)
php artisan attendance:notify-mass-lateness [--dry-run]  # avisa a quienes ven asistencias de sucursales con 4+ llegadas tarde hoy (y 40%+ de quienes marcaron) sin día especial cargado (hourly :15 entre 08:00 y 12:00, lun–sáb; MassLatenessService, MassLatenessNotification, clave attendance.mass_lateness; un aviso por usuario y día)
php artisan attendance:backfill --from=2026-09-01 --dry-run   # repara un rango pasado (scheduler apagado): crea ausencias pendientes y calcula jornadas sin calcular; no recalcula las ya calculadas (sin --dry-run guarda)
php artisan attendance:close-open-shifts --before=2026-11-01 --dry-run [--break-as-exit | --at-last-mark]  # cierra en bloque jornadas históricas sin salida con la hora del horario (misma regla que la acción masiva de Asistencias, vía OpenShiftCloser; --before obligatorio, sin --dry-run pide confirmación o usa --force)
php artisan attendance:register-entries --entry=23=06:35 --entry=72=07:30 --exit=72=11:00 --date=2026-11-17 --reason=tech_failure --dry-run  # carga entradas (y salidas) de quienes no pudieron marcar y justifica su ausencia, con lo mismo que «Resolver → Registrar asistencia» (AbsenceAttendanceRegistrar); solo ausencias pending de esa fecha; omite sin ausencia, con nómina generada u hora futura; ids por --entry=ID=HH:MM; el registrador pide el cálculo inicial (`is_calculated = false`, salvo decisiones de RR.HH.) para leer el horario vigente: un día ya calculado como ausente tiene `expected_hours` vacío y sin eso no hay extras ni tardanza
php artisan attendance:recover-sync-conflicts [--terminal=ID --since=AAAA-MM-DD --user=ID --dry-run --force]  # recupera marcaciones que quedaron como sync_conflict solo por llegar desordenadas (cola offline grande, ver «La cola se envía en orden cronológico»): por persona y día junta lo ya registrado con los conflictos, ordena por hora real y, solo si la secuencia completa es válida, carga lo que falta (source terminal, mismo client_event_id) y resuelve el fallo como approved con nota; omite empleados inactivos, nómina generada, decisiones de RR.HH., marcaciones ya cargadas y secuencias inválidas (quedan para Corregir marcaciones). Sin --dry-run pide confirmación (SyncConflictRecovery)
php artisan attendance:dismiss-noise-failures [--since=AAAA-MM-DD --older-than-hours=24 --user=ID --dry-run --force]  # descarta los sync_conflict pendientes que ya no piden acción (empleado inactivo, mismo tipo de marcación ya registrada a ±20 min, otra marcación a ±2 min); nunca toca marcaciones ni descarta una salida sin entrada con el día vacío (diario 05:45 con --force, solo fallos de más de 24 h; MarkFailureNoiseCleaner)
php artisan attendance:repair-last-mark-exits --dry-run  # repara jornadas cerradas con --at-last-mark cuando la salida quedó al minuto y antes de la última marcación (con segundos); el cierre ya lleva la salida al minuto siguiente (OpenShiftCloser::exitAfter)
php artisan attendance:recalculate-overnight --dry-run  # corrige jornadas nocturnas con expected_hours negativas (manual, sin --dry-run guarda)
php artisan terminals:notify-sync-conflicts [--date=AAAA-MM-DD --min=5 --dry-run]  # avisa de los terminales con 5+ marcaciones rechazadas como sync_conflict en el día (cada hora 07:00–21:00; TerminalSyncConflictService, TerminalSyncConflictsNotification, clave terminal.sync_conflicts; una vez por terminal y día, marcado en la bitácora con el evento sync_conflicts)
php artisan terminals:notify-recurrent-outages [--dry-run]  # avisa de los terminales que se cortaron 3+ veces por día en 3 de los últimos 5 días cerrados (diario 08:35; TerminalRecurrentOutageService, TerminalRecurrentOutagesNotification, clave terminal.recurrent_outages; una vez por terminal cada 7 días, marcado en la bitácora con el evento recurrent_outages)
php artisan face:expire-enrollments           # expire stale face enrollments (hourly)
php artisan audits:purge                      # purge audit history older than the configured retention (daily 03:00)
```

## Stack

- **Backend:** Laravel 12, PHP 8.3+ (el «PHP 8.4» del bloque de Boost es el de la PC de desarrollo; `composer.json` fija `config.platform.php` en `8.3.0`: Composer resuelve para 8.3 aunque la PC tenga un PHP más nuevo, así no entra Symfony 8, que pide 8.4; `spatie/laravel-permission` 8.x y `openspout` ya exigían 8.3)
- **Admin panel:** Filament 3.3 (all CRUD at `/admin`)
- **Frontend:** Blade + Vite + Tailwind CSS v4 + Vue (only for attendance/facial pages)
- **Testing:** Pest
- **Queue/Cache/Session:** database driver
- **Locale:** Spanish (`es`), timezone `America/Asuncion`, currency Guaraní (Gs.)
- **Tests y base de datos:** `RefreshDatabase` no está activado globalmente (`tests/Pest.php`): **todo test de Feature que escriba en la base declara `uses(RefreshDatabase::class)`** en su archivo (los de vistas o componentes que no guardan nada no lo necesitan). Sin eso las filas quedan en la base de testing: el test falla en la segunda corrida local (RUC o CI repetidos) y los registros sobrantes alteran a otros tests que cuentan empresas, sucursales o empleados. Si una corrida local falla por datos repetidos, limpiar la base de testing (`php artisan migrate:fresh --env=testing`).

## Architecture

### Hierarchy
Two separate axes that converge in `Contract`:
- **Physical/location:** `Company → Branch → Employee`
- **Organizational:** `Company → Department → Position` (`departments.company_id` FK — each company defines its own departments)

`Employee` has `branch_id` (NOT NULL — company is derived via `employee→branch→company`). Active salary, position, and start date live in the active `Contract` — not on `Employee` directly. `employee.position_id` and `employee.position` are virtual accessors that delegate to `activeContract.position_id` / `activeContract.position` — the column no longer exists on the `employees` table. Employee status flows through the contract lifecycle.

### Modules

| Module | Key classes |
|--------|------------|
| Payroll | `PayrollService`, `PayrollPeriod`, `Payroll`, `PayrollItem` |
| Perceptions | `PerceptionCalculator`, `EmployeePerception` |
| Deductions | `DeductionCalculator`, `EmployeeDeduction` |
| Extra hours | `ExtraHourCalculator` |
| Rest day | `RestDayCalculator` — pago del día de descanso semanal remunerado |
| Tardiness penalty | `AbsencePenaltyCalculator` — descuento por minutos de tardanza aprobados por RR.HH. (**no** procesa ausencias injustificadas — ver nota abajo) |
| Family bonus | `FamilyBonusCalculator` — bonificación familiar IPS. Un hijo (`EmployeeChild::isEligibleAt($finDelPeríodo)`) cobra si es menor de 18 años **al fin del período** y tiene `ci` o certificado adjunto (`hasSupport()`); `Employee::eligibleChildrenAt()` filtra la relación `children` precargada. La columna `employees.children_count` y el comando de relleno de hijos se eliminaron (la migración `remove_children_placeholders_and_count` borra el relleno inequívoco y guarda un CSV de declarados en `storage/app/private`, el disco `local` de Laravel 12) |
| Loans | `Loan`, `LoanInstallment`, `LoanInstallmentCalculator` |
| Advances | `Advance`, `AdvanceCalculator` |
| Merchandise withdrawals | `MerchandiseWithdrawal`, `MerchandiseWithdrawalItem`, `MerchandiseWithdrawalInstallment`, `MerchandiseInstallmentCalculator` |
| Vacations | `VacationService`, `VacationBalance` |
| Aguinaldo (13th) | `AguinaldoService`, `AguinaldoPeriod`, `AguinaldoItem` |
| Liquidación | `LiquidacionService`, `LiquidacionItem` |
| Contracts | `ContractService` — renovación y terminación de contratos |
| Schedules | `ScheduleAssignmentService` — asignación de horarios fijos con vigencia por fechas |
| Rotations | `RotationService` — asignación de patrones rotativos y resolución de turno efectivo por fecha |
| Attendance | `AttendanceDay`, `AttendanceEvent`, observers auto-calculate daily totals |
| Attendance offline (terminal/dispositivo) | `Terminal`, `Employee` (Sanctum), `EmployeeDevice` (historial), `AttendanceMarkFailure` — ver "Módulo de Asistencia — Marcación Offline" más abajo |
| Face Recognition | TensorFlow.js (128-element descriptors), `FaceEnrollment`, `FaceCaptureApp.js` |
| Warnings | `Warning`, `SuspensionService` — amonestaciones laborales; la suspensión disciplinaria opcional genera deducciones `SUS-DIS` por día |

### Pipeline de cálculo de nómina (`PayrollService`)

El orden de ejecución de calculadoras dentro de `generateForPeriod()` / `generateForEmployee()` es fijo y tiene dependencias:

```
1. perceptionCalculator           — percepciones (salario base, bonos configurados)
2. extraHourCalculator            — horas extras del período
3. restDayCalculator              — pago del día de descanso semanal
4. loanInstallmentCalculator      — cuotas de préstamos → genera EmployeeDeductions (PRE001)
5. advanceCalculator              — adelantos aprobados → genera EmployeeDeductions (ADE001)
6. merchandiseInstallmentCalculator — cuotas de retiros de mercadería → genera EmployeeDeductions (MER001)
7. deductionCalculator            — todas las deducciones (incluye las recién creadas por 4, 5 y 6)
8. absencePenaltyCalculator       — descuento por tardanzas aprobadas (minutos de atraso, no ausencias)
9. familyBonusCalculator          — bonificación familiar IPS
```

Los pasos 4, 5 y 6 deben correr **antes** que el paso 7 porque crean los `EmployeeDeduction` puntuales que `DeductionCalculator` luego procesa de forma uniforme.

**Una sola deducción por día en los calculadores de créditos (dic. 2026):** `employee_deductions` es única por (empleado, deducción, `start_date`), y los pasos 4, 5 y 6 creaban una fila por cuota o adelanto con el vencimiento (o la fecha de aprobación) como inicio: un empleado con varias cuotas el mismo día hacía fallar **todo su recibo** con `Duplicate entry ... emp_ded_sta_unique` (caso real en Macro: 26 empleados «omitidos» en la simulación; uno con 9 retiros de una cuota el mismo vencimiento). Ahora el trait `Services\Concerns\ConsolidatesDayDeductions::syncDayDeduction()` hace `updateOrCreate` por esa clave con la **suma** de los montos del día y todas las cuotas o adelantos de ese día quedan enlazados a la misma fila (notas «Mercadería - 3 cuotas»; con una sola se mantiene «Cuota 1/1»). Es idempotente, toma una fila suelta de ese día si existe y el borrado de recibos ya limpiaba por `whereIn` de ids, así que una fila compartida se elimina una sola vez. Un calculador nuevo que cree deducciones puntuales debe usar el mismo trait.

**`AbsencePenaltyCalculator` — nombre engañoso, no penaliza ausencias:** pese al nombre, solo procesa días con `tardiness_deduction_approved = true` (tardanzas aprobadas por RR.HH.), para empleados de tiempo completo. Las **ausencias injustificadas** (día completo) no pasan por este calculator ni por el pipeline de nómina en ese paso — se generan directo como `EmployeeDeduction` (código `AUS-INJ`, sembrado y, si falta, creado on-demand; nunca obligatoria) desde `Absence::markAsUnjustified()` cuando RR.HH. revisa la ausencia en `AbsenceResource`, y de ahí las recoge el `deductionCalculator` del paso 7 como cualquier otra deducción del empleado.

### Service Layer
Business logic lives in `app/Services/`. Each domain has a `*Service` for orchestration and a `*Calculator` for isolated math. PDF generation is handled by dedicated generator classes in the same directory.

### Observers
`app/Observers/` — `AttendanceDayObserver` recalculates daily totals on event changes; `AttendanceEventObserver` validates timestamps; `EmployeeObserver` handles lifecycle hooks.

### Public Routes (no auth)
Kiosk/terminal marking and face enrollment run on public routes, served by their own JS entry points:
- `resources/js/attendances/mark.js` — facial clock-in
- `resources/js/attendances/terminal.js` — shared kiosk terminal
- `resources/js/enrollments/capture-face.js` — employee self-enrollment

### Status Enums
- Employee: `active`, `inactive` (la columna `employees.status` solo admite esos dos: `suspended` se eliminó del enum en `2026_06_08_193136_remove_suspended_from_employee_status`; la suspensión vive en `Contract.status = 'suspended'`)
- Contract: `draft` → `active` → `suspended` / `expired` / `terminated` / `renewed` (distinto del de Employee — no confundir; "por vencer" no es un estado, ver Módulo de Contratos)
- Payroll (recibo): `draft` → `approved` → `disbursed` (acreditado por banco) → `paid`; en efectivo `approved` → `paid`
- PayrollPeriod (planilla): `draft` → `processing` → `closed`
- Loans: `pending` → `approved` → `disbursed` → `paid` / `rejected` / `cancelled`
- Advances: `pending` → `approved` → `disbursed` → `paid` / `rejected` / `cancelled`
- DisbursementBatch: `pending` → `confirmed` / `partially_confirmed` / `cancelled`
- Merchandise withdrawals: `pending` → `approved` → `paid`; `pending` → `rejected`; `approved` → `cancelled` (sin cuotas descontadas)
- EmployeeLeave: `pending` → `approved` / `rejected`; `approved` → `cancelled` («Anulada», `cancel()`)
- Liquidación: `draft` → `calculated` → `closed`
- Aguinaldo (item): `pending` → `paid`
- AguinaldoPeriod: `draft` → `processing` → `closed`
- Warnings: sin columna de estado (registro documental permanente); se **anula** con `cancel()` (`cancelled_at`, `scopeActive()`/`scopeCancelled()`)
- EmployeeDevice: sin columna de estado real — `status` es un accessor virtual (`active`/`unlinked`) derivado de `unlinked_at IS NULL`

### Key Config Files
- `config/payroll.php` — vacation tiers, payroll rules
- `config/attendance.php` — `ABSENCE_THRESHOLD_MINUTES`, face recognition settings
- `app/Settings/` — runtime settings via Filament Settings plugin (`GeneralSettings`, `PayrollSettings`)

### Guía de usuario del panel (`resources/docs/`) — se mantiene al día en cada PR

La guía que ven los usuarios en **Ayuda → Guía de Usuario** (`UserGuide`, `EightyNine\FilamentDocs`) son los `.md` de `resources/docs/`. **Regla (parte de la Definition of Done):** todo cambio visible para el usuario del panel actualiza el capítulo correspondiente **en el mismo PR** — y las capturas si cambia una pantalla. Un PR que cambia la UI sin tocar la guía no está terminado.

**Cuenta como "visible para el usuario":** pantallas, botones, acciones, etiquetas y nombres de menú, estados y badges, filtros, columnas, permisos y quién puede hacer qué, configuración, notificaciones y los flujos de las pantallas públicas (terminal, `/marcar`, `/vincular-dispositivo`). También las **correcciones** que cambian lo que el usuario ve o puede hacer (un renombre de etiqueta incluido: la guía llegó a decir "Regenerar código" cuando el botón se llamaba "Cambiar URL del terminal"). **No cuenta:** refactors internos, tests, cambios sin efecto visible.

**Cómo:**
- Un capítulo por archivo `NN-nombre.md`; el título que se muestra es el primer `# Título` del archivo y el orden del menú es el del prefijo numérico. Para un capítulo nuevo se agrega al final (siguiente número libre) en vez de renumerar los existentes. Si el módulo ya tiene capítulo, se edita ese y se revisan los capítulos que lo mencionan (introducción, configuración, roles y permisos).
- Estilo del resto de la guía: instrucciones impersonales ("Ir a **Asistencias → Terminales**", "Clic en **Aprobar**"), tablas para estados y columnas, citas `>` para advertencias, y nombres de botones/menús **exactamente como están en la UI** — verificarlos contra el código, no de memoria. Para el terminal se usa el género de la UI ("el terminal", "Terminal sin vincular").
- Capturas en `resources/docs/images/NN-nombre.png`, referenciadas como `![Descripción](/docs-images/NN-nombre.png)`. Se toman con viewport **1440×900** (como las existentes), en **español** (`APP_LOCALE=es`, `APP_TIMEZONE=America/Asuncion`; sin eso Filament muestra "Search", "Per page", "2 hours ago") y con datos de demo coherentes (la captura de un modal debe mostrar el mismo registro/código que la fila sobre la que se abrió).
- Si el cambio es una funcionalidad planificada pero todavía no publicada, **no** se documenta como disponible: se documenta en el PR que la entrega.

### Important Notes
- Monetary values use `decimal:2` cast
- Loan installment amount cannot exceed 25% of salary (Art. 245 CLT) — validated in `Loan::activate()`
- Advance salary cap validation (mensual only) is in `Advance::approve()` — compares sum of all active advances against gross monthly salary
- Mobile mode is for remote employees using their own device, **not** a shared kiosk
- Terminal/kiosk mode is a shared device per branch
- Auditoría (`audits` table): retención configurable en `GeneralSettings::$audit_retention_months` (default 24 meses, editable en Configuración General; 0 = conservar siempre). `audits:purge` (diario 03:00) elimina por lotes de 5000 los registros más antiguos que ese corte; admite `--months=N` (reemplaza la configuración) y `--dry-run`. La misma retención aplica a todos los modelos, financieros incluidos. Índice `audits_created_at_index` para que la purga no escanee la tabla.

## Documentación por tema (`docs/claude/`)

El detalle de cada módulo y de las convenciones vive en `docs/claude/`. **No se carga solo**: antes de tocar un área, leer el archivo que corresponde (puede ser más de uno). Todo cambio que modifique una regla, un ciclo de vida o un comportamiento documentado actualiza ese archivo en el mismo PR, igual que la guía de usuario.

| Para trabajar en… | Leer |
|---|---|
| Nómina: generador, simulación, verificación previa, preparación, pago y entrega de recibos, archivos privados, deducciones y percepciones (catálogo, saldos, asignaciones), aguinaldo, liquidación | `docs/claude/nomina.md` |
| Préstamos, adelantos, retiros de mercadería, lotes bancarios, rechazos del banco, pagos en efectivo, eliminaciones en nómina y pagos, ciclo de vida con cuotas | `docs/claude/creditos.md` |
| Contratos, licencias, amonestaciones, vacaciones y feriados, documentos y datos sensibles de la ficha, estado de empleados y alta, superior directo | `docs/claude/personal.md` |
| Empresas, sucursales (país, zona horaria, feriados por sucursal), departamentos y cargos, organigrama | `docs/claude/organizacion.md` |
| Jornadas, segundo turno, tolerancias, horas extra (permiso, pedido previo, motivo), cierre automático, Monitor en vivo, Mi equipo, ficha mensual, marcaciones, fallos de marcación, ausencias, días especiales | `docs/claude/asistencia.md` |
| Horarios, asignación de horarios, turnos, patrones de rotación, planificador | `docs/claude/horarios.md` |
| Terminal: offline, cola y sync, cámara, Wake Lock, carteles, privacidad, JS del terminal | `docs/claude/terminales-app.md` |
| Terminal: vinculación, enlace de setup, ventana, dispositivos, PIN, throttle | `docs/claude/terminales-vinculacion.md` |
| Terminal: latido, alertas, confiabilidad, comandos remotos, batería, equipo móvil | `docs/claude/terminales-monitoreo.md` |
| Marcación desde el celular (`/marcar`): permiso, ubicación, historial de dispositivos | `docs/claude/marcacion-celular.md` |
| Roles y permisos, policies, usuarios, perfil, menú del panel, búsqueda global, salud del sistema y logs, seeders y demo | `docs/claude/panel-y-permisos.md` |
| Notificaciones de campanita, preferencias por usuario, resumen diario, correo configurable, deduplicación | `docs/claude/notificaciones.md` |
| Resources, Pages, RelationManagers, formularios, selects, infolists, acciones, textos de formularios, pantallas de detalle y catálogos | `docs/claude/filament.md` |
| Páginas de reporte, filtros en cascada, columnas seleccionables, exportaciones, descargas de archivos, PDFs con DomPDF | `docs/claude/reportes-y-pdf.md` |
| Migraciones, columnas `timestamp`, Carbon 3, consultas e índices, `lockForUpdate`, observers en cascada, comandos de expiración, auditoría | `docs/claude/base-de-datos.md` |
| Deploy a Macro (cPanel) y a Bar777 (CloudPanel), programador en producción | `docs/claude/deploy.md` |
| Validación de teléfonos, RUC y CI, PHPDoc/JSDoc, coordenadas GPS, favicon e íconos | `docs/claude/convenciones-codigo.md` |
| Plugins de Claude Code (planificación, revisión, seguridad) | `docs/claude/flujo-de-trabajo.md` |

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== laravel/v12 rules ===

# Laravel 12

- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.

## Database

- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.

- Laravel 12 allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models

- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== filament/filament/core rules ===

## Filament

- Filament is used by this application, check how and where to follow existing application conventions.
- Filament is a Server-Driven UI (SDUI) framework for Laravel. It allows developers to define user interfaces in PHP using structured configuration objects. It is built on top of Livewire, Alpine.js, and Tailwind CSS.
- You can use the `search-docs` tool to get information from the official Filament documentation when needed. This is very useful for Artisan command arguments, specific code examples, testing functionality, relationship management, and ensuring you're following idiomatic practices.
- Utilize static `make()` methods for consistent component initialization.

### Artisan

- You must use the Filament specific Artisan commands to create new files or components for Filament. You can find these with the `list-artisan-commands` tool, or with `php artisan` and the `--help` option.
- Inspect the required options, always pass `--no-interaction`, and valid arguments for other options when applicable.

### Filament's Core Features

- Actions: Handle doing something within the application, often with a button or link. Actions encapsulate the UI, the interactive modal window, and the logic that should be executed when the modal window is submitted. They can be used anywhere in the UI and are commonly used to perform one-time actions like deleting a record, sending an email, or updating data in the database based on modal form input.
- Forms: Dynamic forms rendered within other features, such as resources, action modals, table filters, and more.
- Infolists: Read-only lists of data.
- Notifications: Flash notifications displayed to users within the application.
- Panels: The top-level container in Filament that can include all other features like pages, resources, forms, tables, notifications, actions, infolists, and widgets.
- Resources: Static classes that are used to build CRUD interfaces for Eloquent models. Typically live in `app/Filament/Resources`.
- Schemas: Represent components that define the structure and behavior of the UI, such as forms, tables, or lists.
- Tables: Interactive tables with filtering, sorting, pagination, and more.
- Widgets: Small component included within dashboards, often used for displaying data in charts, tables, or as a stat.

### Relationships

- Determine if you can use the `relationship()` method on form components when you need `options` for a select, checkbox, repeater, or when building a `Fieldset`:

<code-snippet name="Relationship example for Form Select" lang="php">
Forms\Components\Select::make('user_id')
    ->label('Author')
    ->relationship('author')
    ->required(),
</code-snippet>

## Testing

- It's important to test Filament functionality for user satisfaction.
- Ensure that you are authenticated to access the application within the test.
- Filament uses Livewire, so start assertions with `livewire()` or `Livewire::test()`.

### Example Tests

<code-snippet name="Filament Table Test" lang="php">
    livewire(ListUsers::class)
        ->assertCanSeeTableRecords($users)
        ->searchTable($users->first()->name)
        ->assertCanSeeTableRecords($users->take(1))
        ->assertCanNotSeeTableRecords($users->skip(1))
        ->searchTable($users->last()->email)
        ->assertCanSeeTableRecords($users->take(-1))
        ->assertCanNotSeeTableRecords($users->take($users->count() - 1));
</code-snippet>

<code-snippet name="Filament Create Resource Test" lang="php">
    livewire(CreateUser::class)
        ->fillForm([
            'name' => 'Howdy',
            'email' => 'howdy@example.com',
        ])
        ->call('create')
        ->assertNotified()
        ->assertRedirect();

    assertDatabaseHas(User::class, [
        'name' => 'Howdy',
        'email' => 'howdy@example.com',
    ]);
</code-snippet>

<code-snippet name="Testing Multiple Panels (setup())" lang="php">
    use Filament\Facades\Filament;

    Filament::setCurrentPanel('app');
</code-snippet>

<code-snippet name="Calling an Action in a Test" lang="php">
    livewire(EditInvoice::class, [
        'invoice' => $invoice,
    ])->callAction('send');

    expect($invoice->refresh())->isSent()->toBeTrue();
</code-snippet>

## Version 3 Changes To Focus On

- Resources are located in `app/Filament/Resources/` directory.
- Resource pages (List, Create, Edit) are auto-generated within the resource's directory - e.g., `app/Filament/Resources/PostResource/Pages/`.
- Forms use the `Forms\Components` namespace for form fields.
- Tables use the `Tables\Columns` namespace for table columns.
- A new `Filament\Forms\Components\RichEditor` component is available.
- Form and table schemas now use fluent method chaining.
- Added `php artisan filament:optimize` command for production optimization.
- Requires implementing `FilamentUser` contract for production access control.

</laravel-boost-guidelines>
