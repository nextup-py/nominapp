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

- **Backend:** Laravel 12, PHP 8.3+ (`composer.json` fija `config.platform.php` en `8.3.0`: Composer resuelve para 8.3 aunque la PC tenga un PHP más nuevo, así no entra Symfony 8, que pide 8.4; `spatie/laravel-permission` 8.x y `openspout` ya exigían 8.3)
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

**Simulación de nómina (`PayrollSimulationService`, página `PayrollSimulation`, slug `simulacion-nomina`, grupo Nóminas):** `simulate($companyId, $frecuencia, $desde, $hasta)` abre una transacción, usa o crea el `PayrollPeriod` **dentro** de ella (si ya tiene recibos reales lanza `DomainException`), corre `PayrollService::generateForPeriod($period, withPdf: false)` (los PDF son lo único que la base no puede deshacer), lee los recibos y sus ítems y **siempre** hace `rollBack()` en un `finally`: no queda ningún recibo, deducción puntual, estado de cuota/adelanto ni pago de vacaciones. Funciona porque los calculadores no tienen efectos fuera de la base y Laravel anida las transacciones con savepoints (el `beginTransaction/commit` por empleado de `generateForPeriod` queda dentro de la externa). Devuelve filas por empleado, totales (neto por efectivo/transferencia), omitidos y los avisos de `PayrollPreflightService`; usa la asistencia **de hoy** (parcial a mitad de mes) y los `Log::info` de «Nómina generada» quedan en el log aunque se revierta. Acceso: `PayrollPeriodResource::canViewAny()`; el Excel (`PayrollSimulationExport`: hojas Resumen y Detalle) se recalcula en la descarga (`payroll-simulation.excel`, `can:viewAny` de `PayrollPeriod`) porque una acción de Filament no devuelve binarios. Pendiente (no construido): comparar contra el Excel del cliente. **Neto bajo (dic. 2026):** `LowNetService` es la única definición (`level($bruto, $neto)`: `negative` si el neto es menor a cero, `low` si es menor a `PayrollSettings::$low_net_percent` % del bruto = salario base + percepciones, 50 de fábrica, 0 = solo el negativo; `sqlCondition()` es la misma regla en SQL para `Payroll::scopeLowNet()`, **mantener ambas en sincronía**, un test las compara; `topDeductions()` = las 3 deducciones de mayor monto). La simulación suma a cada fila `employee_id`, `low_net` y `top_deductions` y muestra la sección «Neto bajo o negativo» con enlace a la ficha; el Excel agrega «Alerta de neto»; el listado de `PayrollResource` marca el neto (`Payroll::lowNetLevel()`) y tiene el filtro `low_net`. **Solo informa**: no recorta ni bloquea nada y no hay campanita (el neto solo se conoce corriendo el cálculo, así que se detecta en la simulación y en los recibos en borrador, no en el modal de Generar Recibos). Sección «Neto bajo» en Configuración de nómina.

**Reporte «Percepciones y deducciones» (dic. 2026, `ConceptReport` + `ConceptReportService`, en `ReportsIndex`, acceso = `PayrollPeriodResource::canViewAny()`):** compara lo **estimado** (asignaciones de `EmployeePerception`/`EmployeeDeduction` cuya vigencia solapa el rango, monto con `calculateAmount()` sobre el salario mensual del contrato; jornal con porcentaje = 0) con lo **pagado** (`PayrollItem` de recibos de períodos que solapan el rango, agrupado por `description` = nombre del concepto; los conceptos calculados por el sistema aparecen solo en lo pagado). `byConcept()`, `byEmployee()` y `matrix()` comparten `estimatedRows()`/`paidRows()`; filtros desde/hasta, empresa, sucursal, departamento y cargo (contrato vigente), tipo y tipo de deducción. Excel `ConceptReportExport` (hojas Por concepto, Por empleado y Matriz). Solo consulta. Pendiente (PR 3): descuentos con saldo (embargos, seguros, cooperativas).

**Verificación previa a generar (`PayrollPreflightService`):** `check(PayrollPeriod)` cuenta, para la empresa y la frecuencia del período, empleados activos sin contrato, con contrato sin la deducción IPS (`PayrollSettings::ips_deduction_code`) vigente en el período, asignaciones de percepciones `salary`/`other` con `affects_ips = false`, contratos bajo el mínimo legal, pagos por débito sin cuenta principal activa y la **asistencia sin resolver del período** de los empleados que entran en la nómina (jornadas sin salida, horas extra y tardanzas sin decidir —reutilizan `AttendanceDay::missingCheckOutSql()`, `PENDING_OVERTIME_SQL` y `PENDING_TARDINESS_SQL`—, ausencias `pending` y fallos de marcación `pendingToReview` por fecha de creación). Solo informa: el modal de **Generar Recibos** (`ViewPayrollPeriod`) lo muestra como lista; no bloquea. Agregar un aviso = una entrada en `check()` y un método privado.

**Pago de recibos con trazabilidad (dic. 2026):** `payrolls.paid_at`/`paid_by_id` (en `$auditInclude`). **Todo pago pasa por `Payroll::markAsPaid($userId)`** (admite acreditado o aprobado en efectivo; **rechaza con la planilla cerrada**: reabrirla primero) y toda reversión por `Payroll::revertPaid()` (transferencia → acreditado, efectivo → aprobado, limpia `paid_*`); nunca `update(['status' => 'paid'])`. Los siete puntos de entrada (`PayrollResource`, `ViewPayroll`, `PayrollsRelationManager` fila y masiva, `ViewPayrollPeriod::mark_cash_paid`, ahora solo con la planilla En Proceso y por recibo, para que quede auditoría) lo usan. Corregido: `PayrollResource` revertía el efectivo a acreditado.

**Aprobar Todos (dic. 2026):** `ViewPayrollPeriod::approve_all_payrolls` ya no aprueba en bloque con un `update()` masivo: recorre los borradores por modelo (queda auditoría) y **omite los que tienen `lowNetLevel()`** (neto bajo o negativo), que se revisan y aprueban uno por uno; el modal y la notificación cuentan cuántos quedan.

**Planillas que se pisan (dic. 2026):** `PayrollPeriod::findOverlapping($companyId, $frequency, $start, $end, $ignoreId)` devuelve otra planilla de la misma empresa y frecuencia que comparte algún día; la regla de `end_date` de `PayrollPeriodResource` (crear y editar) la usa y falla nombrando la planilla en conflicto. **Solo el formulario**: no hay guarda en el modelo porque la simulación crea períodos dentro de una transacción. Además, cambiar `start_date` ya no vacía `end_date` salvo que quede anterior al inicio.

**Generar recibos por tandas (dic. 2026):** Macro no tiene worker de cola y 130 empleados con PDF no entran en una sola petición. `PayrollService::generateForPeriod($period, $withPdf, ?int $limit, array $exclude)` intenta a lo sumo `$limit` empleados sin recibo (los de `$exclude` no se reintentan) y devuelve además `attempted` y `remaining`; los excluidos por frecuencia o sin salario se informan solo en la primera tanda (`$exclude === []`). `ViewPayrollPeriod` maneja la corrida desde el navegador: `startBatchGeneration()` inicia el estado (propiedades `#[Locked]` `batchRunning/batchTotal/batchGenerated/batchTried/batchSkipped`) y pide la tanda con `$this->js('$wire.generateNextBatch()')`; `generateNextBatch()` (`BATCH_SIZE` = 20) procesa y vuelve a pedirla hasta que `remaining` es 0 y `finishBatchGeneration()` pasa la planilla a En Proceso y avisa. La barra de avance es `getSubheading()`. **Es reanudable por diseño**: cada recibo ya está guardado, así que volver a pulsar «Generar Recibos» continúa. Ambos métodos exigen `generate_payrolls_period`. `EditPayrollPeriod` y la simulación siguen llamando al método completo (sin límite).

**Generador de salarios guiado (dic. 2026, PR 1 de 2):** página `PayrollGenerator` (Nóminas, slug `generador-salarios`, orden 0, acceso = `PayrollPeriodResource::canViewAny()`) que orquesta en cinco pasos —período, verificar, simular, generar, revisar y cerrar— lo que ya existe, **sin cambiar ningún cálculo**. El avance **no se guarda**: `PayrollGeneratorProgress::stage()` lo deduce de la planilla (`draft` sin recibos = verificar, `draft` con recibos = generar, `processing` = revisar, `closed` = hecha) y `?planilla=ID` (`#[Url(as: 'planilla')]`) permite retomar. `PayrollGeneratorService::range()` arma el rango (mes, quincena 1–15 / 16–fin o desde/hasta) y `resolve()` retoma la planilla exacta o la crea en `draft`, y lanza `DomainException` si otra de la misma empresa y frecuencia se pisa (misma regla que `PayrollPeriod::findOverlapping()`) o si no hay permiso para crearla. **Verificar** usa `PayrollPreflightService::grouped()`: `RESOLVE_FIRST` (asistencia sin resolver y pagos sin cuenta, lo que cambia lo que se paga) frente a informativos; **ninguno bloquea**, con avisos «resolver antes» hay que confirmar (`acknowledged`) para simular, y cada aviso enlaza a su pantalla solo si el usuario puede abrirla (`warningUrl()`). **Simular** reutiliza `PayrollSimulationService` y la vista compartida `partials/payroll-simulation-result` (la usa también `PayrollSimulation`; `$showWarnings` oculta los avisos porque el generador ya los mostró). Verificar y simular solo valen con la planilla sin recibos. **Ayudas:** `openPeriods()` (planillas `draft`/`processing`, `openPeriod($id)` las retoma), `unfinishedNotice()` (el período incluye hoy o días futuros: asistencia parcial), `PayrollGeneratorService::coverage()` (empleados activos que entran y los que quedan afuera por sin contrato, otra frecuencia o sin salario), enlaces `warningUrl()` con `tableFilters` de fechas del período (`date`, `absence_date` y `occurred_at`; **si cambia el nombre de un filtro de esas pantallas hay que actualizarlos**), Excel de avisos (`PayrollGeneratorController`, ruta `payroll-generator.verification`, `can:view,period`) y la comparación de la simulación con la última planilla `closed` anterior (`previousSummary()`). Continuar con avisos «resolver antes» deja un evento de auditoría propio en la planilla (`PayrollPeriod::recordWarningsAcknowledged()`, una vez por conjunto de avisos: `loggedWarnings` guarda la huella). **PR 2 (generar y cerrar desde el generador):** la lógica compartida salió de `ViewPayrollPeriod`: el trait `Filament\Concerns\RunsPayrollBatches` (propiedades `#[Locked]` y `startBatchGeneration()`/`generateNextBatch()`/`finishBatchGeneration()`; quien lo usa define `batchPeriod()` y `afterBatchFinished()`; `BATCH_SIZE` = 20 vive en el trait) y `PayrollPeriodWorkflow` (`pendingEmployeesCount()`, `approveDrafts()`/`approveDescription()`, `cashApprovedCount()`/`markCashPaid()`, `closeBlocked()`/`closeBlockers()`/`closeDescription()`/`close()`, `statusSummary()`, `lowNetPayrolls()`, `missingEmployees()`); las dos pantallas lo usan, así que un cambio de regla se hace ahí. El paso 4 genera por tandas y es retomable (planilla `draft` con recibos = «Continuar generando»); el paso 5 muestra resumen por estado, netos bajos y empleados sin recibo, y ofrece Aprobar todos, Marcar efectivo como pagado y Cerrar planilla con `wire:confirm`, cada uno con el permiso de la planilla (`approve_payroll`, `mark_paid_payroll`, `close_payroll_period`; los métodos hacen `abort_unless`). **Banco y regenerar (dic. 2026, PR 2 de la entrega del paso 5):** `PayrollBankBatchService` es la única definición del lote (`eligible()` = recibos `approved` por transferencia sin lote, `companyOptions()`, `missingAccounts()` = sin cuenta principal activa, `summary()`, `create()` en transacción que rechaza con `DomainException` si falta una cuenta o no hay recibos); `ViewPayrollPeriod::create_payroll_batch` y la sección «Pago por banco» del generador la usan. `DisbursementBatchFileService::txt()` arma y guarda el TXT Itaú (lo usan `ViewDisbursementBatch::download_txt` y la ruta `disbursement-batches.txt`, `can:view`, solo lotes pendientes, 422 con el motivo si falta la cuenta principal o el ID Empresa). Solo hay TXT: el Excel de banco existe únicamente para adelantos. El generador regenera **solo borradores**, por tandas de `BATCH_SIZE` (`startRegeneration()`/`regenerateNext()`, cola `#[Locked] regenQueue`, permiso `regenerate_payroll`, `PayrollPeriodWorkflow::regenerableIds()`); a diferencia del botón de la planilla no revierte aprobados a borrador. El recibo individual se regenera desde su pantalla. **Entrega de recibos (dic. 2026, PR de la entrega del paso 5):** `PayrollReceiptDeliveryService` es la única definición: entregables = recibos `approved`/`disbursed`/`paid` (`DELIVERABLE_STATUSES`; el borrador no, su neto puede cambiar), `summary()` (enviados/pendientes/sin correo/fallidos desde `payrolls.email_status`), `sendableIds()` (no reenvía a quien ya tiene `sent` salvo `$resend`), `send()` (nunca lanza: `record()` deja `email_status` = `sent`/`failed`/`no_email`, `email_sent_at`, `email_sent_to` y `email_error`; migración `add_email_delivery_to_payrolls_table`, sin auditoría a propósito), `sendBatch()`, `zip()` (usa `pdf_path` ya generado y solo arma el que falta, en modo `print`) y `mergedPdf()`. El PDF del correo va en modo `employee` (una copia) y, según `PayrollSettings::$receipt_delivery_password_mode` (`none`/`ci`/`ci_birthdate`; sin fecha de nacimiento usa solo la CI), cifrado con `PayrollPDFGenerator::generateContent($payroll, $mode, $password)` (`Cpdf::setEncryption` tras `render()`; solo imprime, clave de propietario aleatoria); el ZIP y el PDF único van **sin clave**. `generateMergedContent()` renderiza `pdf.payroll-batch`: `pdf/payroll.blade.php` se partió en `_payroll-styles` y `_payroll-body` (el cuerpo recibe los datos de empresa por recibo, así que **un cambio de diseño del recibo se hace en esos dos parciales**). Ajustes `receipt_email_subject`/`receipt_email_body` (variables `{empleado}`, `{periodo}`, `{empresa}`), `receipt_email_bcc` y `receipt_email_auto` en la sección «Entrega de recibos» de Configuración de nómina. `App\Mail\PayrollReceiptMail` envía síncrono (no hay cola). El generador envía por tandas de `SEND_BATCH_SIZE` = 8 (`startReceiptSending()`/`sendNextReceipts()`, cola `#[Locked] sendQueue`, permiso `update_payroll`, exige `MailConfigurator::isEnabled()`) y con `receipt_email_auto` empieza solo al cerrar **desde el generador** (cerrar desde la pantalla de la planilla no envía). Rutas `payroll-receipts.zip` y `payroll-receipts.pdf` (`can:view,period`; 422 sin recibos entregables). El PDF único junta todos los recibos en una sola petición: con planillas de cientos de empleados puede ser pesado (se sube el límite de tiempo y memoria).

**Archivos de nómina y contratos en el disco privado (dic. 2026):** los PDF de recibos (`payrolls/`), de aguinaldos (`aguinaldos/`), el TXT y el comprobante de los lotes bancarios (`disbursement_batches/`) y los contratos firmados (`contracts/`) estaban en el disco `public` (`storage/payrolls/recibo_{id}-{nombre}.pdf`: id correlativo y nombre, adivinable y abierto sin sesión con el enlace `storage` activo). Ahora se guardan en el disco privado `local` y se abren solo por rutas autenticadas: `payrolls.download` y `aguinaldos.download` (`can:view`, sin caché), `disbursement-batches.file` y `disbursement-batches.confirmation` (`can:view`, 404 si falta). **`App\Support\PrivateStorage` es el único punto de acceso** (`put()` siempre al privado; `exists()/get()/path()` buscan primero en el privado y caen al público para lo que la migración aún no movió; `delete()` borra de ambos): ningún código debe volver a usar `Storage::disk('public')` ni `asset('storage/...')` para estos archivos. La migración `move_payroll_files_to_private_disk` mueve lo existente con la misma ruta relativa (idempotente; lo que no se pueda mover sigue sirviéndose por la ruta autenticada). Los archivos temporales de las descargas masivas de recibos pasaron de `storage/app/public/temp` a `storage/app/private/temp`, y `PayrollController::downloadTemp()` rechaza nombres con ruta (`basename`): antes aceptaba `..` en `{filename}`. Los temporales de Vacaciones siguen en el público (fuera de este alcance). Test: `PayrollPrivateFilesTest`.

**Preparación de nómina (dic. 2026):** página `PayrollReadiness` (Nóminas, slug `preparacion-nomina`, acceso = `PayrollPeriodResource::canViewAny()`, filtro `?empresa=`) con `PayrollReadinessService::sections($companyId)`: por empleado y **sin depender de un período** —a diferencia de `PayrollPreflightService`—, activos sin contrato, con salario en cero (`salary` es NOT NULL), con salario bajo el mínimo (`Contract::getMinSalaryFor()`, detalle «mínimo y cuánto falta»; los casos se deciden uno por uno, nada se corrige solo), sin descuento de IPS vigente hoy y con pago por débito sin cuenta principal activa. Cada sección trae el total y las primeras `ROW_LIMIT` = 100 filas; el enlace es al contrato (casos de salario) o a la ficha si el usuario puede abrirlos. Solo informa. Agregar una sección = una entrada en `sections()` y su consulta.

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

### Módulo de Deducciones (catálogo)

**Tipos reales (`Deduction.type`):** `legal` (default — IPS, IRP), `judicial` (embargos, alimentaria), `voluntary` (seguros, cooperativas), `loan` (cuotas de préstamo/adelanto/mercadería — `PRE001`, `ADE001`, `MER001`), `other`. Son 5, no 4 — no confundir "loan" con una categoría genérica de "deuda".

**Deducciones de sistema (`Deduction::SYSTEM_CODES`):** `AUS-INJ`, `SUS-DIS`, `PRE001`, `ADE001` y `MER001` las crea y gestiona cada módulo con un `EmployeeDeduction` puntual por evento (monto en `custom_amount`). **Nunca son obligatorias:** `Deduction::booted()` fuerza `is_mandatory = false` al guardarlas, `Deduction::mandatoryAssignable()` (usado por `assignMandatoryDeductions()` y por el checklist "Deducciones Iniciales") las excluye, y el formulario de Deducción deshabilita el toggle. Motivo: `AUS-INJ` se creaba obligatoria y se asignaba a cada empleado nuevo como deducción abierta sin monto, lo que dejaba una línea en Gs. 0 en cada nómina; la migración `fix_system_deductions_mandatory_flag` limpió ese dato. Todas se siembran en `ProductionSeeder` y `DeductionSeeder`.

**`is_mandatory` no asigna retroactivamente:** marcar una deducción como obligatoria **no** la aplica a los empleados que ya existen. Solo se asigna automáticamente a **empleados nuevos** al crearlos (`EmployeeObserver` llama `Employee::assignMandatoryDeductions()`). Para aplicarla a un empleado existente hay que usar la acción manual "Asignar obligatorias" desde su pestaña de Deducciones (`EmployeeDeductionsRelationManager`).

**Catálogos de deducciones y percepciones (dic. 2026):** `Deduction` y `Perception` usan el trait `GuardsCatalogUse` (`assignments()`, `entityLabel()`): `deletionBlockers()` = **cualquier** asignación (vigente o finalizada: el historial de nómina se perdería) más, en deducciones, ser de sistema o la de IPS configurada; `deactivationBlockers()` = asignaciones vigentes o futuras (`end_date` nulo o desde hoy) y, en deducciones, las mismas dos; hooks `updating`/`deleting` (`DomainException`). **Eliminar solo aparece si nunca se asignó** (`EditDeduction`/`EditPerception`); el camino para dejar de usarla es «Remover de Todos» y después **Desactivar**. `isCodeLocked()` fija el código con asignaciones, de sistema o IPS de nómina (`Deduction::isConfiguredIps()` lee `PayrollSettings::ips_deduction_code`). Ambos son `Auditable` (`$auditInclude`, pestaña «Historial de cambios» sobre `CatalogAuditsRelationManager`). `CatalogAssignmentService` (con `CatalogAssignmentActions::assign/remove`) hace «Asignar a Todos»/«Remover de Todos» **por modelo** (queda historial), con vista previa de alcance: cuántos reciben o pierden la asignación, cuántos ya tienen recibo del período generado y las asignaciones futuras, que no se tocan. `CatalogStatusAction` (activar/desactivar y duplicar) y `CatalogValueChangeFields` (aviso y confirmación al cambiar monto, porcentaje o cálculo con asignaciones vigentes: rige desde la próxima nómina, los recibos generados no cambian). La deducción de IPS de nómina debe ser porcentaje y su % se compara con `ips_employee_rate`; Configuración de nómina valida que el código de IPS exista y esté activo. Listados con pestañas Activas/Inactivas/Todas y búsqueda global (categorías Deducciones y Percepciones). Un modelo de catálogo nuevo se agrega al dataset `guarded models` de `DeletionGuardArchitectureTest`. **Asignación flexible y obligatorias:** `CatalogAssignmentService` recibe un alcance (`company_id`, `branch_id`, `department_ids`, `position_ids`, `contract_types`; los tres últimos leen el contrato vigente, `CatalogAssignmentActions::scopeFromData()` lo arma desde el formulario) y `assignToEmployees()` asigna a una selección con fechas y monto propio (acción masiva `assign_catalog_concept` de Empleados). `missingEmployeesCount()`/`applyMissing()` cubren las deducciones obligatorias (la columna «Sin asignar» y la acción «Aplicar a los que faltan» del listado; nunca se asigna sola al guardar) y `PayrollPreflightService::missingMandatory()` suma un aviso por cada una (salvo la de IPS, que tiene el suyo). **Ajuste masivo de montos (dic. 2026):** `CatalogAdjustmentService` (`preview()`/`apply()`; modos `percent`, `add` y `set`; `CatalogAssignmentService::applyScope()` es público para reutilizar el alcance, o `employee_ids` para una selección) cierra la asignación vigente el día anterior a la fecha y abre otra con `custom_amount` = monto resultante (entero, mínimo 0, lo no propio parte de `amount` del catálogo), conservando el fin original; si empieza justo en la fecha solo cambia el monto. **Omite y cuenta aparte** empleados con recibo no borrador cuyo período termina desde esa fecha (`with_payroll`), deducciones con `total_amount` (`with_balance`), asignaciones de conceptos por porcentaje sin monto propio salvo en `set` (`percent_based`), sin cambio de monto y las que chocan con otra asignación que empieza ese día (restricción de fecha de inicio única). Entradas: `CatalogAssignmentActions::adjust()` (fila del catálogo, no para deducciones de sistema) y `bulkAdjust()` (Empleados); permiso `update_employee`.

**Asignaciones consecutivas en un período (dic. 2026):** `forPeriod` incluye una asignación con que solape un día, así que al ajustar un monto a mitad de período (la vieja cierra el día anterior y la nueva abre desde la fecha) las dos se cobraban completas. `SequentialAssignmentProrator::factors()` es la única definición: para un mismo concepto (`deduction_id`/`perception_id`) con 2 o más asignaciones en el período, las que **no coinciden en el tiempo con otra** aportan `días que rigieron / días del período` (calendario) y `DeductionCalculator`/`PerceptionCalculator` las juntan en **una sola línea** con el total redondeado al guaraní entero; las que coinciden entre sí (dos embargos con el mismo concepto), las que llevan saldo, las de **un solo día** (`start_date` = `end_date`: un evento puntual como un día de `SUS-DIS`, `AUS-INJ`, `LIC001` o una cuota; nunca son versiones del mismo concepto), las deducciones de sistema y las asignaciones únicas se cobran completas como antes. Una asignación única que empieza o termina a mitad de período **sigue cobrándose completa** (prorratear todo cambiaría lo pagado hoy; decidido dejarlo a un posible interruptor por concepto, a validar con el asesor). Pendiente sin confirmar: el tope de embargo (25% del excedente sobre el mínimo mensual) usa la base del período, así que en nóminas quincenales probablemente nunca descuenta; en Macro se desconoce si hay quincenales.

**Deducciones con saldo (dic. 2026):** `employee_deductions.total_amount` (nullable) vuelve una asignación «con saldo» (embargo, seguro o cooperativa en cuotas: total = cuota × cantidad). Lo descontado **se deriva** de `employee_deduction_applications` (un renglón por asignación y recibo, `unique`, FK `cascadeOnDelete` a `payrolls`): `EmployeeDeduction::appliedAmount()`/`balance()`/`isSettled()`/`tracksBalance()` (con `withSum('applications', 'amount')` en el listado para evitar N+1). `DeductionCalculator::calculate()` omite las saldadas, recorta el monto al saldo (también en embargos con tope legal: lo no descontado sigue en el saldo) y devuelve `applications`; `PayrollService::recordDeductionApplications()` los registra tras crear el recibo en `generateForPeriod`, `generateForEmployee` y `regenerateForEmployee` (este borra antes los renglones del recibo para recalcular el saldo desde cero). Borrar un recibo devuelve el saldo (`Payroll` es `SoftDeletes`: la cascada de la FK no se dispara, así que `Payroll::booted()` borra los renglones en `deleting`); la simulación de nómina lo deshace con el `rollBack()`. No hay cierre automático de la asignación saldada (conserva su `end_date`). Columna **Saldo** y campo **Monto total a descontar** en `EmployeeDeductionsRelationManager`. **Cierre y avisos (dic. 2026):** `employee_deductions.settled_at` (date, nullable) lo llena `EmployeeDeduction::closeIfSettled($fecha)` desde `PayrollService::recordDeductionApplications()` (fecha = fin del período) y, si la asignación no tenía `end_date`, la cierra con esa fecha; `reopenIfBalance()` la reabre. **Todo borrado o regeneración de recibo pasa por `EmployeeDeductionApplication::releaseForPayroll()`** (devuelve saldo y reabre). `Payroll::balanceLines()` alimenta la sección «Saldo de deducciones» del PDF (saldo = tras ese recibo). `DeductionBalanceService` (`rows()` para el reporte `DeductionBalanceReport`, slug `reporte-saldos-deducciones`, y `noticeRows()`: una cuota por descontar o saldada en `SETTLED_NOTICE_DAYS` = 7) y `deductions:notify-balances` (08:48, `DeductionBalanceNotification`, clave `deduction.balance`, categoría `payroll`, permiso `view_any_payroll_period`, sin repetir mientras haya uno sin leer de cualquier usuario). **Percepciones con saldo (dic. 2026):** mismo diseño en espejo: `employee_perceptions.total_amount`/`settled_at` y `employee_perception_applications` (un renglón por asignación y recibo, FK en cascada), `EmployeePerception::appliedAmount()/balance()/isSettled()/tracksBalance()/closeIfSettled()/reopenIfBalance()` y `EmployeePerceptionApplication::releaseForPayroll()` (usado al borrar o regenerar un recibo, junto al de deducciones). `PerceptionCalculator::calculate()` omite las completadas, recorta el monto al saldo (`min(monto, saldo)`: cubre el bono en cuotas y el tope acumulado de un monto variable) y devuelve `applications`; `PayrollService::recordPerceptionApplications()` las registra en `generateForPeriod`, `generateForEmployee` y `regenerateForEmployee` y cierra las completadas con la fecha de fin del período. La base IPS usa el monto ya recortado. `Payroll::balanceLines()` suma las percepciones (`kind`) y el PDF titula la sección «Saldos pendientes». `CatalogAdjustmentService` omite toda asignación con saldo (`with_balance`). Sin reporte ni aviso propios (los de saldos son solo de deducciones).

**Datos del catálogo y avisos de duplicados (dic. 2026):** `perceptions:sync-ips-flag [--dry-run]` alinea `perceptions.affects_ips` con la regla del tipo (`Perception::getAffectsIpsForType()`: salario sí, viáticos y subsidio no; «otro» es libre y no se toca) guardando **por modelo** (queda historial); es el resto de cargas anteriores a la regla automática —en Macro, percepciones de salario con `affects_ips = 0` dejan la base IPS corta— y `PerceptionCalculator` lee el flag del catálogo, así que los recibos ya generados no cambian. `GuardsCatalogUse::findSimilarName()`/`similarNameHint()` (nombre igual, contenido o a 2 letras sin tildes ni mayúsculas) alimentan el `hint` del campo Nombre de Deducciones y Percepciones: **solo avisa, no bloquea**. En el formulario de Deducción, marcar «Obligatoria» en una deducción que no lo era exige el toggle virtual `confirm_mandatory` (`dehydrated(false)`, `accepted()`; se oculta en las de sistema). El texto del monto de ambos formularios remite a «Ajustar montos» para cambiarlo a quienes ya lo tienen.

### Módulo de Préstamos

**Ciclo de vida:** `pending` → `activate()` → `approved` → `disburse()` → `disbursed` → auto-`paid` (`checkIfPaid()` cuando todas las cuotas están pagadas). Desde `pending`: `reject()` → `rejected`. Desde `pending` / `approved`: `cancel()` → `cancelled`.

**Integración con nómina — pipeline de deducción:**
`LoanInstallmentCalculator.calculate()` se ejecuta **antes** que `DeductionCalculator` en `PayrollService`. Por cada cuota con `due_date` dentro del período y estado `pending`, crea un `EmployeeDeduction` puntual (`start_date = end_date = due_date`) usando el código `PRE001`. `DeductionCalculator` luego las procesa junto al resto de deducciones del empleado de forma uniforme.

**Dependencia crítica:** El registro `PRE001` debe existir en la tabla `deductions`. Sembrado por `ProductionSeeder` y `DeductionSeeder`. Sin él, las cuotas se omiten con un warning en el log.

**Idempotencia:** Llamar a `calculate()` dos veces en el mismo período no duplica `EmployeeDeduction`. Si la cuota ya tiene `employee_deduction_id`, actualiza el registro existente.

**Limpieza al eliminar nómina:** `Payroll::booted()` revierte las cuotas a `pending` y elimina los `EmployeeDeduction` asociados al período.

**UI — acciones disponibles según estado:**
- `pending`: Aprobar, Rechazar, Cancelar, Editar. Sin DeleteAction en ViewRecord.
- `approved`: Marcar como Entregado, Cancelar, Descargar PDF.
- `disbursed` / `paid`: Descargar PDF. Sin acciones de mutación.
- `rejected` / `cancelled`: sin acciones disponibles.

**Reglas de préstamos (dic. 2026):** `LoanInstallmentCalculator` cobra **todas** las cuotas `pending` de préstamos `disbursed` con `due_date` hasta el fin del período, no solo las del período: las vencidas de períodos anteriores (Macro casi no generó nóminas, así que quedaban sin cobrar y el préstamo nunca llegaba a `paid`) se agrupan en la deducción PRE001 fechada con el inicio del período (`max(due_date, start_date)`) para que `DeductionCalculator` las tome, con la nota «N vencida(s) de períodos anteriores». No hay `disbursed_at`: un préstamo entregado después de su primer vencimiento cobra las anteriores en la siguiente nómina. `PayrollPreflightService` suma dos avisos informativos (no están en `RESOLVE_FIRST`): `overdue_loan_installments` y `loan_cap_exceeded` (suma de cuotas a cobrar sobre `loan_installment_cap_percent` de `Loan::deductionBaseFor()`); solo informan, no recortan. `Loan::reject($reason, $rejectedById)` **exige el motivo** y guarda `reject_reason`, `rejected_by_id` y `rejected_at` (migración `add_rejection_to_loans_table`; en `$auditInclude`; los rechazados anteriores conservan el texto en `notes` y muestran «Sin registro» en la sección **Rechazo**). `Loan::cancel()` se bloquea con `disbursement_batch_id` (retirarlo del lote primero). `generateInstallments()` usa `addMonthsNoOverflow($i - 1)` desde la primera cuota (antes `addMonth()` acumulado: 31/1 → 3/3). Se quitó de `CreateLoan` la advertencia de deuda total, inalcanzable porque un préstamo activo ya detiene la creación.

**Pantalla y comprobante de entrega (dic. 2026):** la ficha (`ViewLoan`) deja a la vista Aprobar, Marcar como Entregado y Editar y agrupa en «Más acciones» Descargar PDF, Rechazar y Cancelar (rojo, al final); las filas del listado dejan Aprobar y Marcar Entregado y agrupan Cambiar método de pago, Rechazar y Descargar PDF. `Loan::disburse($userId, ?$receiptPath)` guarda `disbursed_at`, `disbursed_by_id` y `disbursement_receipt_path` (migración `add_disbursement_to_loans_table`; en `$auditInclude`; lo anterior queda en nulo y la sección **Entrega** del detalle muestra «Sin registro»). El comprobante es **opcional** y va al disco privado `local` (`Loan::RECEIPT_DISK`, carpeta `loans/receipts`) servido por `loans.receipt` (`can:view`, sin caché, 404 si falta el archivo). También lo guardan los otros caminos de `disburse()` (lote bancario y planilla de efectivo, sin comprobante). La sección **Aprobación** del detalle ahora también se ve con el préstamo entregado (antes solo Aprobado o Pagado). `disbursed_at` aún **no** lo usa el calculador de cuotas.

**Reporte «Saldo de préstamos» (dic. 2026):** `LoanBalanceService` es la única definición de «saldo» y de cuota vencida (`pending` con `due_date` anterior a hoy; una que vence hoy todavía no lo está): `rows($filters)` agrupa por empleado los préstamos `disbursed` con cuotas pendientes (saldo = suma de `amount` de esas cuotas, no `outstanding_balance`), con préstamos, cuotas vencidas y su monto, próximo vencimiento y el detalle de cada cuota; filtros empresa, sucursal, método de pago, `only_overdue` y búsqueda por nombre o CI. La página `LoanBalanceReport` (slug `reporte-saldo-prestamos`, en `ReportsIndex`, acceso = `LoanResource::canViewAny()`; empresa solo con más de una activa) y su Excel `LoanBalanceExport` (hojas Resumen y Detalle) lo usan. Solo consulta; anticipa lo que `LoanInstallmentCalculator` va a cobrar de una vez.

### Módulo de Adelantos

Retiro anticipado de salario del período en curso. A diferencia de los préstamos, no tiene cuotas — el descuento es único en la próxima nómina.

**Ciclo de vida:**
```
pending → approved → disbursed → paid
                   ↘ cancelled (solo desde approved)
       ↘ rejected (terminal)
pending/approved → cancelled
```

- `disbursed` = dinero entregado al empleado (acreditado en banco o entregado en efectivo), pendiente de descuento en nómina.
- `paid` = descontado de la nómina. Solo `AdvanceCalculator` setea este estado.
- `disbursement_batch_at`: fecha del lote de acreditación bancaria (campo `date nullable`). Se stampa al exportar TXT/Excel banco o al marcar manualmente como entregado.

**Integración con nómina — pipeline de deducción:**
`AdvanceCalculator.calculate()` se ejecuta antes que `DeductionCalculator` en `PayrollService`. Por cada adelanto con `status='disbursed'` y `payroll_id IS NULL`, crea un `EmployeeDeduction` puntual usando el código `ADE001`. Luego `markAdvancesAsPaid()` setea `status='paid'` y registra el `payroll_id`.

**Dependencia crítica:** El registro `ADE001` debe existir en la tabla `deductions`. Sembrado por `ProductionSeeder` y `DeductionSeeder`. Sin él, el adelanto se omite con un warning en el log.

**Idempotencia:** Si el adelanto ya tiene `employee_deduction_id`, actualiza el monto en lugar de crear uno nuevo.

**Limpieza al eliminar nómina:** `Payroll::booted()` revierte los adelantos a `disbursed` (no a `approved`) y elimina los `EmployeeDeduction` asociados.

**Validaciones en `Advance::approve()`** (en orden):
1. Estado debe ser `pending`.
2. Empleado debe tener contrato activo.
3. Nómina del período actual no debe estar generada para ese empleado.
4. Límite por período: si `advance_max_per_period > 0`, la cantidad de adelantos activos (`pending + approved + disbursed`) no puede igualar o superar ese límite.
5. Cap salarial (solo `salary_type = 'mensual'`): la suma de todos los adelantos activos + el monto del adelanto actual no puede superar el salario mensual bruto. Para jornaleros, el mismo tope contra el salario devengado.
6. Tope por solicitud (dic. 2026): el monto no puede superar `Employee::getMaxAdvanceAmount()` (`advance_max_percent` × salario de referencia; sin referencia no aplica). Antes solo se verificaba al crear y en la generación masiva.

**Período vigente y rechazo (dic. 2026):** `Advance::getCurrentPeriod()` compara por fecha (`today()->toDateString()`; antes comparaba la fecha de fin contra una hora y el último día del período no encontraba el período, saltándose la verificación de nómina ya generada) y filtra por la empresa del empleado y su frecuencia de nómina. `Advance::reject($reason, $rejectedById)` **exige el motivo** y guarda `reject_reason`, `rejected_by_id` y `rejected_at` (migración `add_rejection_to_advances_table`; en `$auditInclude`) en vez de agregar «Rechazo: …» a `notes`; los rechazados anteriores conservan ese texto en las notas y las columnas nuevas quedan nulas (sección **Rechazo** del detalle, «Sin registro»).

**Pantalla y comprobante (dic. 2026):** la ficha (`ViewAdvance`) deja a la vista Aprobar, Marcar Entregado y Editar y agrupa en «Más acciones» Descargar PDF, Desaprobar, Revertir, Rechazar y Cancelar (rojo, al final); las filas del listado dejan Aprobar y Marcar Entregado y agrupan el resto. El comprobante de entrega va al disco privado `local` (`Advance::RECEIPT_DISK`, carpeta `advances/receipts`) y se sirve por `advances.receipt` (`can:view`, sin caché, 404 si falta el archivo); la migración `move_advance_receipts_to_private_disk` movió los existentes (idempotente, misma ruta relativa) y `revertToApproved()` borra el archivo del disco privado.

**Reporte «Adelantos sin descontar» (dic. 2026):** `AdvanceBalanceService` es la única definición de «adelanto sin descontar» (estado `disbursed` y `payroll_id` nulo): `rows($filters)` agrupa por empleado con su detalle y los días desde la entrega (`daysSince()`: `disbursed_at`, luego `approved_at`) y filtra por empresa, sucursal, método de pago, `min_days` y búsqueda por nombre o CI. La página `AdvanceBalanceReport` (slug `reporte-adelantos-sin-descontar`, en `ReportsIndex`, acceso = `AdvanceResource::canViewAny()`; empresa solo con más de una activa) y su Excel `AdvanceBalanceExport` (hojas Resumen y Detalle) lo usan. Solo consulta. El listado de Adelantos precarga `employee.branch.company` (antes consultaba sucursal y empresa por fila).

**Configuración en `PayrollSettings`:**
- `advance_max_percent`: % máximo del salario que puede representar cada adelanto individual.
- `advance_max_per_period`: cantidad máxima de adelantos activos simultáneos (0 = sin límite).
- Validación cruzada en el formulario de settings: `advance_max_per_period × advance_max_percent ≤ 100%`.

**Generación de adelantos — solo manual:**
No existe generación automática por scheduler. El usuario genera adelantos de dos formas:
- **Individual:** `CreateAdvance` desde el listado.
- **Masiva:** header action `Generar Adelantos` en `ListAdvances`, con filtros por empresa/sucursal, monto único, y selección de empleados. Valida tope por empleado y límite por período al ejecutar.

**Export banco (TXT / Excel):** header actions en `ListAdvances` → `BankPaymentExportService`. Stampan `disbursement_batch_at = fecha_credito` en los adelantos incluidos. No cambian el estado — el usuario marca manualmente como `disbursed` con la bulk action "Marcar como Entregados".

**UI — acciones disponibles según estado:**
- `pending`: Aprobar (`success`), Rechazar (`warning`), Cancelar (`danger`), Editar. Sin DeleteAction en ViewRecord.
- `approved`: Marcar como Entregado (`primary`), Cancelar (`danger`), Descargar PDF.
- `disbursed`: Revertir a Aprobado (`warning`, solo si `payroll_id IS NULL`), Descargar PDF.
- `paid`: Descargar PDF. Sin acciones de mutación.
- `rejected` / `cancelled`: sin acciones disponibles.

**Acciones en tabla (row actions):** `approve`, `reject`, `mark_disbursed` (approved → disbursed), `revert_to_approved` (disbursed → approved, si `payroll_id IS NULL`).

**Bulk actions:** `approveBulk` (`success`), `rejectBulk` (`warning`), `markDisbursedBulk` (`primary`), `revertBulk` (`warning`) — todas filtran internamente al estado esperado y reportan conteo de procesados/ignorados.

**Export Excel:** header action en `ListAdvances` → `AdvancesExport` (columnas: Empleado, CI, Monto, Estado, Método de pago, Notas, Aprobado el, Aprobado por, Fecha de Entrega, Creado, Editado).

### Módulo de Retiro de Mercaderías

Compra a crédito de productos del catálogo del empleador, con descuento automático en cuotas mensuales. Un empleado puede tener múltiples retiros activos simultáneamente. No tiene interés.

**Modelos:**
- `MerchandiseWithdrawal` — cabecera: empleado, total, cuotas, saldo pendiente, estado
- `MerchandiseWithdrawalItem` — ítems del retiro (código libre, nombre, descripción, precio, cantidad, subtotal)
- `MerchandiseWithdrawalInstallment` — cuotas generadas al aprobar el retiro

**Ciclo de vida:** `pending` → `approve()` → `approved` → auto-`paid` (cuando todas las cuotas están pagadas). Desde `pending`: `reject()` → `rejected`. Desde `approved`: `cancel()` → `cancelled` (solo si `paid_installments_count === 0`).

**Integración con nómina — pipeline de deducción:**
`MerchandiseInstallmentCalculator.calculate()` se ejecuta antes que `DeductionCalculator` en `PayrollService`. Por cada cuota con `due_date` dentro del período y estado `pending`, crea un `EmployeeDeduction` puntual usando el código `MER001`. `DeductionCalculator` luego las procesa de forma uniforme.

**Dependencia crítica:** El registro `MER001` debe existir en la tabla `deductions`. Sembrado por `ProductionSeeder` y `DeductionSeeder`. Sin él, las cuotas se omiten con un warning en el log.

**Idempotencia:** Llamar a `calculate()` dos veces en el mismo período no duplica `EmployeeDeduction`. Si la cuota ya tiene `employee_deduction_id`, actualiza el registro existente.

**Limpieza al eliminar nómina:** `Payroll::booted()` revierte las cuotas a `pending` y elimina los `EmployeeDeduction` asociados al período.

**Generación de cuotas:** Al aprobar (`approve()`), el modelo genera las cuotas con `due_date` desde la primera (fecha exacta o `approved_at` + `first_installment_days`) y la separación elegida del retiro (`installment_interval`, mensual de fábrica; ver «Vencimiento y separación de cuotas elegibles»).

**Configuración en `PayrollSettings`:**
- `merchandise_max_amount`: monto máximo por retiro (Gs.)
- `merchandise_max_installments`: cantidad máxima de cuotas permitidas

**UI — acciones disponibles según estado:**
- `pending`: Aprobar, Rechazar, Editar.
- `approved`: Cancelar (solo si `paid_installments_count === 0`), Descargar PDF.
- `paid`: Descargar PDF. Sin acciones de mutación.
- `rejected` / `cancelled`: sin acciones disponibles.

**RelationManagers:**
- `ItemsRelationManager` — CRUD de productos; editable solo si el retiro está `pending`; recalcula `total_amount` tras cada cambio.
- `InstallmentsRelationManager` — solo lectura; exportable a Excel; filtrable por estado.

**Aprobar y rechazar en bloque y saldo por empleado (dic. 2026):** el listado tiene las acciones masivas `approveBulk` y `rejectBulk` (`->authorize()` con `approve_`/`reject_merchandise_withdrawal`, mismo molde que Adelantos) que delegan en `MerchandiseWithdrawalBulkService::approve()/reject()`: cada retiro pasa por `approve()`/`reject()` del modelo, lo no Pendiente se omite y lo que el modelo rechaza (sin contrato activo, monto 0) vuelve en `failed` como «Empleado: motivo»; `summary()` arma el aviso (máximo 5 motivos). `MerchandiseBalanceService::rows()` es la única definición del saldo por empleado (retiros `approved`, suma de `outstanding_balance`, cuotas `pending` con próximo y último vencimiento; una consulta con `withCount/withMin/withMax` agrupada en PHP) y lo usan la página `MerchandiseBalanceReport` (slug `reporte-saldo-mercaderia`, en `ReportsIndex`, acceso = `MerchandiseWithdrawalResource::canViewAny()`) y su Excel `MerchandiseBalanceExport`; `balanceFor()` alimenta el aviso «ya tiene N retiros aprobados con un saldo de…» del modal de aprobar. Solo informa: no bloquea por saldo. **Importar retiros desde Excel (dic. 2026):** página `ImportMerchandiseWithdrawals` (ruta `importar` del recurso, botón «Importar desde Excel» del listado, acceso = `MerchandiseWithdrawalResource::canCreate()`) con `MerchandiseImportService`: `preview($ruta)` lee la plantilla (`MerchandiseWithdrawalsTemplateExport`, una fila por producto: Nº de retiro, CI, código, producto, precio, cantidad, cuotas, primera cuota opcional, notas; `MerchandiseRowsReader` empieza en la fila 2), agrupa por Nº de retiro + CI y valida (empleado activo con contrato vigente, precio y cantidad, cuotas y total contra `merchandise_max_installments`/`merchandise_max_amount`, cuotas y fecha iguales dentro del retiro, fecha no pasada) sin guardar; un retiro pendiente o aprobado del mismo empleado y total da **aviso** de duplicado que solo se importa si se tilda. `import($ruta, $incluirDuplicados)` **vuelve a leer y validar el archivo** (nunca confía en lo que viajó por el navegador; la página guarda la ruta en una propiedad `#[Locked]`) y crea en transacción solo lo válido, en `pending`. **`merchandise_withdrawals.first_due_date`** (nullable, migración `add_first_due_date_to_merchandise_withdrawals`): si existe, `approve()` usa esa fecha para la primera cuota (llevada a hoy si ya pasó) en vez de `first_installment_days`; además `first_installment_days` **no estaba en `$fillable`**, así que el campo del formulario se ignoraba y siempre quedaba el 30 de la base: ahora se guarda. **Comprobante firmado (dic. 2026):** `merchandise_withdrawals.signed_path`/`signed_uploaded_by_id`/`signed_uploaded_at` (migración `add_signed_voucher_to_merchandise_withdrawals`; los tres en `$auditInclude`). El archivo va al disco privado `local` (`MerchandiseWithdrawal::SIGNED_DISK`, carpeta `merchandise-signed/`) y se sirve por `merchandise-withdrawals.signed` (`can:view`, sin caché; 404 si falta). `MerchandiseWithdrawal::attachSignedVoucher($path, $userId)` es el único punto que lo guarda y borra el archivo anterior al reemplazar; el hook `deleted` borra el archivo al eliminar el retiro. En `ViewMerchandiseWithdrawal`: `upload_signed` (pendiente, aprobado o pagado; `update_merchandise_withdrawal`; PDF/JPG/PNG hasta 5 MB) y `download_signed`; **no es obligatorio para aprobar**. El PDF suma la declaración de conformidad y se puede imprimir como vale con el retiro pendiente (botón **Imprimir vale**). Listado: columna **Firmado** y filtro `signed`. **Catálogo de productos (dic. 2026):** `MerchandiseProduct` (`merchandise_products`: `code` único, `name`, `description`, `price`, `is_active`; `Auditable`; `deletionBlocker()` = figura en ítems de retiros, hook `deleting`, en el dataset `guarded models`) con `MerchandiseProductResource` (Catálogos → «Productos de mercadería», permisos CRUD `merchandise_product`, que Contador/Nómina trae; la migración `seed_merchandise_product_permissions` los crea en producción) y la importación `ImportMerchandiseProducts` + `MerchandiseProductImportService` (`preview()` clasifica create/update/same/error por código sin guardar; `import()` **vuelve a leer** el archivo y aplica en transacción; una descripción vacía no pisa la existente; reutiliza `MerchandiseImportService::number()`, ahora pública). `merchandise_withdrawal_items.merchandise_product_id` (nullable, `nullOnDelete`) vincula el ítem al producto, pero **el ítem guarda su propia copia** de código, nombre y precio: cambiar o desactivar el producto no altera lo ya retirado. El `ItemsRelationManager` suma el selector «Producto del catálogo» (autocompleta y deja editar; sigue permitiendo el ítem libre). **Vencimiento y separación de cuotas elegibles (dic. 2026):** el formulario del retiro tiene `first_due_mode` (campo virtual `dehydrated(false)`: «En X días» o «En una fecha exacta»; `CreateMerchandiseWithdrawal`/`EditMerchandiseWithdrawal` leen `$this->data['first_due_mode']` y dejan `first_due_date` en null con «En X días»), `first_due_date` (hoy a un año; en edición conserva una fecha ya pasada) y `installment_interval` (`merchandise_withdrawals.installment_interval`, default `monthly`; `MerchandiseWithdrawal::INTERVAL_*`, `getIntervalOptions()` y `dueDateFor($primera, $n, $intervalo)`, **la única definición de los vencimientos**: `monthly` = mismo día de cada mes con `addMonthsNoOverflow` desde la primera cuota —el 31 pasa al último día de los meses cortos—, `thirty_days` y `biweekly` = 30 y 15 días corridos). `PayrollSettings::$merchandise_installment_interval` es el valor inicial del formulario. Todo es editable mientras el retiro esté `pending` (las cuotas se generan al aprobar) y entra en el historial. **Corrección:** hasta ahora `generateInstallments()` sumaba `addMonth()` cuota a cuota (overflow: 31/1 → 3/3), no «cada 30 días» como decía esta guía; los retiros existentes y los importados quedan `monthly`, con la única diferencia de que el día 29 a 31 ya no se corre.

**Eliminaciones en nómina y pagos (nov. 2026, entrega 1 del inventario de eliminaciones):** regla de fondo: no se borra lo que ya tuvo efecto, se anula o se desactiva. `Aguinaldo::deletionBlocker()` (pagado o con `disbursement_batch_id`) y `AguinaldoPeriod::deletionBlocker()` (algún aguinaldo pagado o en lote; los aguinaldos se borran por cascada de FK, que no dispara eventos de modelo) alimentan los hooks `deleting` (`DomainException`), el `visible()` de las acciones de fila y la acción masiva `bulk_delete`, que omite lo protegido y cuenta. `DisbursementBatch` **nunca** se elimina (hook `deleting` siempre lanza; se cancela). `Payroll::booted()` suma a la guarda de estado la de `disbursement_batch_id`, y los borrados masivos de recibos (`PayrollResource`, `PayrollsRelationManager`) omiten lo no borrable con aviso en vez de lanzar. Asignaciones de percepciones y deducciones: trait `Models\Concerns\GuardsPayrollHistory` (`wasUsedInPayroll()` = el empleado tiene un recibo **no borrador** cuyo período solapa la vigencia; `isSystemAssignment()` para las deducciones de `SYSTEM_CODES`), `deletionBlocker()` y hook `deleting`; los cuatro RelationManagers usan `App\Filament\Actions\AssignmentDeletion` (`canDelete()` para ocultar **Eliminar**, `bulk()` para la masiva). Los borrados internos con `Model::whereIn()->delete()` (cancelaciones de calculadoras y servicios) no disparan el hook a propósito. **Entrega 2 (créditos):** `Loan`, `Advance` y `MerchandiseWithdrawal` tienen `deletionBlocker()` y hook `deleting` (`DomainException`): solo se eliminan en `pending`/`rejected`/`cancelled` y, además, sin cuotas descontadas (`paid_installments_count`, accesor) en préstamos y retiros, y sin lote, deducción ni recibo asociado en préstamos (lote) y adelantos (`disbursement_batch_id`, `employee_deduction_id`, `payroll_id`). `EditLoan` y `EditMerchandiseWithdrawal` ocultan **Eliminar** con ese criterio; los adelantos no tienen borrado en el panel (la guarda es red de seguridad). **Entrega 3 (asistencia):** `AttendanceDay::isCoveredByPayroll()` (el empleado tiene un recibo, del estado que sea, cuyo período incluye la fecha; consulta propia, distinta de la caché por lote de `OpenShiftCloser::isPayrollLocked()`), `AttendanceDay::deletionBlocker()` (nómina o `hasProtectedDecisions()`), `AttendanceEvent::deletionBlocker()` (día cubierto por nómina) y `Absence::deletionBlocker()` (injustificada o con `employee_deduction_id`), todos con hook `deleting` (`DomainException`). Las acciones de marcación y de jornada usan `before()` + `halt()` con notificación (no `visible()`, para no consultar nómina por fila); las de ausencia usan `visible()` y su masiva omite con aviso. `AttendanceEventCorrectionService::apply()` borra por modelo: si la fecha está en una nómina generada ya lo impide la validación previa de la acción. Los borrados por consulta (`$day->events()->delete()` de `UnscheduledDayDiscarder`) no disparan el hook y ya omiten nómina y decisiones. El inventario quedó completo con la entrega 4 (ver «Eliminaciones de la ficha»). **Test de arquitectura (`DeletionGuardArchitectureTest`):** falla si un modelo de la lista protegida (dinero, asistencia, ficha, catálogos) pierde su hook `deleting`, si un modelo con `deletionBlocker()`/`deletionBlockers()` no lo aplica o si el hook deja de lanzar excepción. **Un modelo nuevo con efecto económico o de historial va en el dataset `guarded models` de ese test** (`Payroll` lanza `\Exception` genérica, el resto `DomainException`).

**Cancelación con motivo (dic. 2026):** `Loan::cancel()`, `Advance::cancel()` y `MerchandiseWithdrawal::cancel()` reciben `($reason, $cancelledById)`, **exigen el motivo** (en blanco devuelve `success => false` sin tocar nada, después de las validaciones de estado) y guardan `cancel_reason`, `cancelled_by_id` y `cancelled_at` (migración `add_cancellation_to_credit_tables`; entran en `$auditInclude` y en el formateador del historial). Ya no se agrega «Cancelación: …» a `notes`; los cancelados anteriores conservan ese texto en las notas y las columnas nuevas quedan nulas («Sin registro» en la sección **Cancelación** del detalle). Mismos estados y permisos de antes (`cancel_loan`, `cancel_advance`, `cancel_merchandise_withdrawal`); lo ya entregado o descontado sigue sin poder cancelarse. `LiquidacionService::cancelPendingLoans()` también llena `cancel_reason` y `cancelled_at`.

**Eliminaciones de la ficha (nov. 2026, entrega 4 del inventario):** `EmployeeLeave::deletionBlocker()` (solo `pending`/`rejected`; la aprobada se anula con `cancel()`, la anulada es historial), `Vacation::deletionBlocker()` (solo pendiente o rechazada: aprobada pide «Desaprobar» y pagada nunca), `EmployeeChild::deletionBlocker()` (nómina no borrador con ítem «Bonificación Familiar%» en un período donde el hijo era elegible, `isEligibleAt()`) y `EmployeeBankAccount::deletionBlocker()` (`payrolls()->exists()`), todos con hook `deleting`. `App\Filament\Actions\GuardedDeletion` es la pieza compartida (`canDelete()`, `warnIfBlocked()` para `before()` + `halt()` y `bulk($noun, $beforeDelete)` que omite lo protegido y corre el efecto previo —liberar saldo de vacaciones, borrar el archivo adjunto— **solo** para lo que sí se elimina: un `before()` que borra el archivo o libera saldo corre antes del hook y dejaría el efecto hecho aunque el borrado se rechace). `Document` pasó a ser `Auditable` (`$auditInclude`: empleado, tipo, nombre, archivo y vencimiento) para dejar quién eliminó cada documento; el borrado sigue libre. Las amonestaciones conservan su guarda propia (`SuspensionService::assertCanRevert`). Con esta entrega queda cerrado el inventario de eliminaciones.

### Módulo de Pagos Bancarios Masivos (DisbursementBatch)

Agrupa adelantos, recibos de nómina, préstamos o aguinaldos para generar un único archivo TXT en formato Itaú y registrar el resultado del banco.

**Tipos (`type`):** `advances`, `payroll`, `loan`, `aguinaldo`

**Ciclo de vida:** `pending` → `confirmed` (todos aceptados) / `partially_confirmed` (algunos rechazados) / `cancelled` (cancelado o todos rechazados)

**Entry points para crear lotes:**
- `advances`: `CreateDisbursementBatch` (formulario con selección de adelantos aprobados por transferencia)
- `payroll`: header action "Enviar al Banco" en `ViewPayrollPeriod`
- `loan`: header action "Crear Lote Bancario" en `ListLoans`
- `aguinaldo`: header action "Enviar al Banco" en `ViewAguinaldoPeriod`

**Acciones principales en el modelo:**
- `cancel()`: solo desde `pending`; limpia `disbursement_batch_id` en todos los registros asociados según el tipo.
- `confirm(confirmedById, bankConfirmationPath, rejectedIds, rejectionReasons)`: según el tipo, marca los aceptados con su transición de estado (`disbursed` para advances/payroll/loans, `paid` para aguinaldos); los rechazados recuperan `disbursement_batch_id = null` y vuelven a su estado previo. Si todos se rechazan → `cancelled`; si algunos → `partially_confirmed`; si ninguno → `confirmed`.

**Integración por tipo:**
- `advances`: `Advance.disbursement_batch_id`. Aceptados → `disbursed`. Rechazados → vuelven a `approved` con `bank_rejection_reason`.
- `payroll`: `Payroll.disbursement_batch_id`. Aceptados → `disbursed`. Rechazados → vuelven a `approved` con `bank_rejection_reason`.
- `loan`: `Loan.disbursement_batch_id`. Aceptados → `disbursed` (vía `Loan::disburse()`). Rechazados → vuelven a `approved`.
- `aguinaldo`: `Aguinaldo.disbursement_batch_id`. Aceptados → `paid` (vía `Aguinaldo::markAsPaid()`). Rechazados → vuelven a `pending`.

**`payment_method` en Loan y Aguinaldo:** campo `string` con default `'cash'`. Solo los registros con `payment_method = 'transfer'` y `disbursement_batch_id IS NULL` son elegibles para incluirse en un lote. Se puede cambiar individualmente o en bulk desde sus respectivos listados mientras el registro esté en estado editable (pendiente/aprobado sin lote asignado).

**Rechazos del banco (`BankRejection`, `BankRejectionService`, página `BankRejections`, slug `rechazos-del-banco`, grupo Nóminas):** cada renglón rechazado al confirmar un lote deja una fila en `bank_rejections` (`DisbursementBatch::recordRejection()` desde los cuatro `confirm*()`: lote de origen, registro polimórfico, empleado, monto, motivo —solo adelantos y recibos lo guardan; préstamos y aguinaldos quedan «Sin motivo informado»—). El registro rechazado sigue volviendo a su estado previo sin lote (nada cambió ahí); la tabla es lo que dice a quién falta pagar. `BankRejectionService::retry()` arma **un lote nuevo solo con lo rechazado** (mismo tipo y empresa, si no lanza `DomainException`; omite sin cuenta principal activa y deja esos pendientes) y `payInCash()` cambia `payment_method` a `cash`; ambos cierran el rechazo (`resolution` = `retried`/`cash`) y, si el registro ya no es elegible (otro lote, pagado, cancelado), lo cierran como `other`. `BankRejection::accountChangedSinceRejection()` compara `updated_at` de la cuenta principal con el rechazo (la página precarga `employee.bankAccounts`). Acceso: `DisbursementBatchResource::canViewAny()`; reintentar exige `create_disbursement_batch` y efectivo `confirm_disbursement_batch`. Los rechazos anteriores a esta entrega no se registraron y no aparecen.

**Pagos en efectivo (`CashPaymentSheet`, `CashPaymentSheetItem`, `CashPaymentSheetService`, página `CashPayments`, slug `pagos-en-efectivo`, grupo Nóminas):** análogo en efectivo del lote bancario, con constancia firmada. `create($type, $companyId, $periodId, ...)` arma una planilla `pending` con todo lo **elegible** (`eligible()`: `payment_method = 'cash'`, estado previo a la entrega —recibo y adelanto `approved`, préstamo `approved`, aguinaldo `pending`—, sin lote bancario y fuera de otra planilla pendiente; en planilla de salarios filtra por `payroll_period_id`; la empresa sale de la sucursal del empleado) y copia concepto y monto a cada renglón. `confirm($sheet, $signedPath, $notDeliveredIds, $userId)` exige la planilla firmada y aplica **la transición de cada módulo** (`Payroll::markAsDisbursed()`, `Advance::markAsDisbursed()`, `Loan::disburse()`, `Aguinaldo::markAsPaid()`); quien no cobró queda con `delivered = false` y vuelve a ser elegible, y un registro que ya no está en el estado esperado se omite y se cuenta. `cancel()` libera los pagos. Una planilla nunca se elimina (hook `deleting`). El botón `mark_cash_paid` de `ViewPayrollPeriod` (recibos directo a `paid`) sigue existiendo aparte. La firmada se guarda en el disco privado `local` (`cash-sheets/`) y se sirve por `cash-sheets.signed`; `cash-sheets.sheet` y `cash-sheets.receipts` (`CashPaymentSheetController`, PDF `pdf.cash-payment-sheet` y `pdf.cash-payment-receipts` con copia empleado y copia empresa) llevan `can:viewAny` de `DisbursementBatch`. Es una Page (sin permisos nuevos): ver = `DisbursementBatchResource::canViewAny()`, generar = `create_disbursement_batch`, registrar entrega = `confirm_disbursement_batch`, cancelar = `cancel_disbursement_batch`.

### Módulo de Permisos y Licencias (EmployeeLeave)

Registro documental de permisos y licencias de empleados. **Sin integración con nómina** — no afecta el cálculo de salarios, pero sí justifica ausencias automáticamente al aprobar.

**Tipos disponibles:** `medical_leave`, `vacation`, `day_off`, `maternity_leave`, `paternity_leave`, `unpaid_leave`, `other`

**Ciclo de vida:** `pending` → `approved` / `rejected`

**Integración bidireccional con Ausencias (`Absence`):**
- `EmployeeLeave::approve(int $approvedById): array` — al aprobar, busca todas las `Absence` del empleado en el período con estado `pending` o `unjustified` y llama a `justify()` en cada una. Retorna `['justified_count' => N]`.
- `Absence::justify(int $reviewedById, ?string $reviewNotes, ?int $employeeLeaveId)` — al justificar una ausencia desde el modal, siempre se requiere vincular un `EmployeeLeave` aprobado que cubra esa fecha. La FK `employee_leave_id` queda almacenada en la ausencia.
- **Aprobación, anulación y descuentos (nov. 2026):** `approve()` guarda `approved_by_id`/`approved_at` y delega los descuentos en `EmployeeLeaveDeductionService`: con `generates_deduction`, un permiso **parcial** genera una `EmployeeDeduction` LIC001 **fechada el día del permiso** (antes: el día de aprobación) y una licencia de **día completo** genera **una por día laborable** (`workingDates()`: sin feriados ni días sin turno; monto = `Employee::getAbsenceDeductionAmount()`), trazadas en `employee_leave_deduction_days` como `warning_suspension_days`; aprobar dos veces no duplica. `Deduction::leaveDeduction()` crea LIC001 a demanda (`Deduction::CODE_LEAVE` entró en `SYSTEM_CODES`: nunca obligatoria; antes sin LIC001 el descuento se omitía con solo un warning en el log). **Con nómina del empleado ya generada para esas fechas no se genera el descuento** (no se cobraría): `approve()` devuelve `deduction_warning` y las notificaciones lo muestran (`EmployeeLeaveResource::approvalBody()` es la única definición del texto; `fullDayDeductionPreview()` el del modal). `EmployeeLeave::cancel($userId, $reason)` anula una **aprobada** (estado `cancelled`, «Anulada»; `cancelled_by_id/at`, `cancel_reason`): elimina los descuentos (`revert()`), devuelve a `pending` las ausencias justificadas por ella (`employee_leave_id` en null; `justified_absence` solo sigue en true si otra licencia aprobada cubre el día) y no genera ningún descuento solo; `cancellationBlocker()` la bloquea si tiene descuentos y hay nómina que solape. Permiso de negocio `cancel_employee_leave` (RRHH lo trae) y acción **Anular** en `ViewEmployeeLeaves`. El formulario muestra el interruptor «Genera descuento» siempre (antes solo en parciales) y `unpaid_leave` lo enciende solo. En Macro (nov. 2026) 56 de 85 licencias son «other» y ninguna «unpaid_leave».
- **Formulario (nov. 2026):** el select de empleado ofrece solo activos (más el ya asignado al editar), con CI en la etiqueta y búsqueda por nombre, apellido o CI; el campo Estado solo aparece al editar; título «Editar licencia: {empleado}».
- **El estado solo cambia con `approve()`/`reject()`:** el campo Estado del formulario de edición de `EmployeeLeaveResource` está deshabilitado y no se guarda al editar (`dehydrated` solo al crear). Antes era editable y aprobar por ahí **no pasaba por `approve()`**: no justificaba ausencias (caso real en Macro: una licencia de maternidad aprobada el 27/05/2026 quedó con 82 ausencias `pending` de feb–may). `EmployeeLeave::justifyAbsences($reviewedById, $statuses)` es la única definición de «justificar las ausencias del período» (solo licencias de día completo; la usa `approve()`), y `leaves:justify-absences [--leave=] [--user=] [--dry-run]` repara licencias ya aprobadas justificando solo ausencias `pending`. Para las ausencias `pending` que caen dentro de **vacaciones aprobadas** (no se pueden vincular a una licencia) está `vacations:justify-absences [--vacation= --user= --dry-run]`: las justifica con la nota «Justificada por vacaciones aprobadas (período)» vía `Absence::justify()` sin `employee_leave_id`; ambos son idempotentes. En Macro (nov. 2026): 82 dentro de la licencia 5 y 19 dentro de vacaciones. Pendiente decidido y no construido: anular una licencia aprobada deshaciendo sus efectos, sin goce de sueldo por día como `SUS-DIS`, re-justificar al editar fechas, aviso si falta `LIC001` (en Macro no existe) y registrar quién aprobó y cuándo.
- **Acciones de resolución compartidas:** `App\Filament\Actions\AbsenceActions` (`registerAttendance()`, `justify()`, `markUnjustified()`) se construye con la clase de acción de tabla o de página (mismo patrón que `TerminalLinkActions`) y usa el `$record` inyectado, no `$this->record`: lo usan el menú **Resolver** de cada fila de `AbsenceResource` y los encabezados de `ViewAbsence`. La insignia del menú y la tarjeta de **Por resolver** cuentan `Absence::scopePendingToReview()` = pendientes cuya jornada cae en `AttendanceDay::ATTENTION_WINDOW_DAYS` (30 días); el listado abre en la pestaña `to_review` y las más viejas quedan en `pending` («Todas las pendientes»). Caso real (Macro, nov. 2026): 6.161 pendientes desde febrero —~650 por mes—, la mitad reciente de ~15 personas que casi nunca marcan (sin terminal o celular a mano) y solo ~100 dentro de vacaciones o permisos ya aprobados; las ausencias no se limpian en bloque: se resuelve primero cómo marca cada persona. **Nunca** usar la acción masiva «Marcar injustificadas» sobre un lote grande (una deducción de sueldo por ausencia).
- **Reglas de aprobación y rechazo (dic. 2026):** `EmployeeLeave::reject($userId, $reason)` **exige el motivo** (solo desde `pending`) y guarda `reject_reason`, `rejected_by_id` y `rejected_at` (migración `add_rejection_to_employee_leaves_table`; en `$auditInclude`; los rechazados anteriores muestran «Sin registro» en la sección **Rechazo**); lo usan la ficha, la fila del listado y la pestaña de Licencias del empleado (individual y masivo, que aplica un solo motivo). `approve()` ya **no cambia nada** si `approvalBlocker()` devuelve un motivo —no está pendiente o se pisa— y lo informa en la clave `blocked` del resultado (`EmployeeLeaveResource::notifyApproval()` es la única notificación de aprobar; el alta rápida desde Ausencias borra la licencia recién creada y avisa). **Superposición:** `EmployeeLeave::overlapMessage()` (única definición; `overlapBlocker()` es su envoltorio) bloquea fechas que chocan con otra licencia `pending`/`approved` del empleado o con vacaciones aprobadas (al aprobar solo cuentan las `approved`); un permiso por horas solo choca con otro si las horas se cruzan y uno de día completo choca con cualquiera de esos días. Se valida en `CreateEmployeeLeaves::beforeCreate()`, `EditEmployeeLeaves::beforeSave()` y en alta y edición de la pestaña de Licencias del empleado (`EmployeeLeaveResource::overlapNotice()`). **Listado (dic. 2026, PR 2):** `ListEmployeeLeaves` abre en **Pendientes** y suma la pestaña **Anuladas** (conteos en una sola consulta); `EmployeeLeaveResource::getEloquentQuery()` precarga `employee`; acciones masivas `approve_selected`/`reject_selected` (`approve_`/`reject_employee_leave`) que delegan en `EmployeeLeaveBulkService::approve()/reject()/summary()` (única definición, la usa también la pestaña de Licencias del empleado: omite lo no pendiente e informa lo que `approve()` bloquea) y **Anular** en el menú de la fila (`cancel_employee_leave`; `cancellationDescription()` y `notifyCancellation()` son compartidos con la ficha). **Documento de soporte (dic. 2026, PR 3):** `employee_leaves.document_path` va al disco privado `local` (`EmployeeLeave::DOCUMENT_DISK`, carpeta `DOCUMENT_DIRECTORY` = `employee-leaves`; antes disco `public` y dos carpetas distintas según la pantalla) y se sirve por `employee-leaves.document` (`EmployeeLeaveController::document()`, `can:view,leave`, sin caché; 404 si falta; si el archivo aún está en el disco público lo sirve igual pero autenticado). La migración `move_leave_documents_to_private_disk` mueve los existentes con la misma ruta relativa (idempotente; lo que no se pueda mover sigue sirviéndose por la ruta). El hook `deleted` del modelo borra el archivo de ambos discos —antes cada pantalla lo borraba en un `before()` que corría aunque el borrado se rechazara—, así que ninguna acción de borrado debe tocar el archivo.
- Una licencia no puede **crear** ausencias — solo justifica las que ya existen en el período.
- No se puede justificar una ausencia sin vincularla a un permiso aprobado. Si no existe ninguno, el modal muestra un aviso y deshabilita el campo.

**UI — acciones disponibles según estado:**
- `pending`: Aprobar (tabla + ViewRecord con descripción dinámica del nº de ausencias afectadas), Rechazar (tabla + ViewRecord), Editar.
- `approved` / `rejected`: sin acciones de mutación.

### Módulo de Amonestaciones

Registro de amonestaciones laborales emitidas a empleados. Salvo la suspensión disciplinaria opcional (ver abajo), es documental: **sin integración con nómina**.

**Modelo:** `Warning` — campos: `employee_id`, `type` (verbal/written/severe), `reason` (categoría predefinida), `description`, `issued_at`, `issued_by_id`, `notes`, `document_path` (PDF firmado subido opcionalmente), más `suspension_start_date`, `suspension_days` (0–8) y `suspension_summary_done`.

**Sin ciclo de vida, salvo la anulación (dic. 2026, PR 1 de la revisión de Amonestaciones):** una amonestación creada existe como registro permanente; se edita si hay error y, si fue incorrecta, se **anula** (`Warning::cancel($reason, $userId)`: exige el motivo, revierte la suspensión con `SuspensionService::revert()` —si hay nómina de esas fechas devuelve `success => false` sin cambiar nada— y guarda `cancel_reason`, `cancelled_by_id` y `cancelled_at`; migración `add_cancellation_to_warnings_table`, en `$auditInclude`; `isCancelled()` y `scopeActive()`). **Eliminar solo si nunca tuvo efecto:** `Warning::deletionBlocker()` bloquea las anuladas, las con suspensión y las con documento firmado, con hook `deleting` en el modelo (`DomainException`; el modelo está en el dataset `guarded models`); `EditWarning` oculta **Eliminar** y el borrado masivo (`GuardedDeletion::bulk`) omite lo protegido. Una anulada no se edita (`WarningResource::canEdit()`). Permiso de negocio `cancel_warning` (pseudo-acción de `warning` en `BusinessActionPermissionSeeder`; RR.HH. lo trae; la migración `seed_cancel_warning_permission` lo crea en producción) y acción `WarningActions::cancel()` (ficha, fila del listado y pestaña del empleado; se construye con la clase de acción de tabla o de página). **Fecha de emisión al crear** (hoy por defecto, sin fechas futuras) y **antecedentes** en el formulario (`Warning::recentSummaryFor()`/`describeRecentSummary()`: vigentes de los últimos `HISTORY_MONTHS` = 12 meses por tipo, ignorando la que se edita). El PDF muestra «Documento anulado» con la fecha y el motivo. **Pantalla y documento firmado (dic. 2026, PR 2):** `warnings.document_path` va al disco privado (`Warning::SIGNED_DISK` = `local`, carpeta `SIGNED_DIRECTORY` = `warnings`, misma ruta relativa; la migración `move_warning_documents_to_private_disk` mueve los existentes, idempotente) y se sirve por `warnings.signed` (`WarningController::signed()`, `can:view,warning`, sin caché; si el archivo aún está en el disco público lo sirve igual pero autenticado; 404 si falta): las acciones ya no descargan por Livewire sino con `->url()->openUrlInNewTab()`, y el detalle tiene la sección «Documento firmado». El listado abre en **Vigentes** (`scopeActive()`) con las pestañas «Con suspensión» (`scopeWithSuspension()`), «Sin documento firmado» (`scopeMissingSignedDocument()`: vigentes de `SIGNATURE_REQUIRED_TYPES` = escrita y grave, sin archivo), «Anuladas» (`scopeCancelled()`) y «Todas», con los cinco conteos en una sola consulta (`getWarningCounts()`); el tipo pasó a ser solo un filtro de la tabla. Las anuladas solo se ven en su pestaña y en Todas. Ficha: **Editar** a la vista y, en «Más acciones», PDF, Documento firmado y Anular (rojo, al final); filas: menú de tres puntos con Documento firmado y Anular, y PDF a la vista en la pestaña del empleado. **Reporte (dic. 2026, PR 3):** `WarningReportService` es la única definición (`rows($filters)` una fila por amonestación, `summaryByType()`, `summaryByReason()`, `byEmployee()` con el detalle, `totals()`; filtros `from`/`to` de emisión, `type`, `reason`, empresa, sucursal, búsqueda, `only_repeat`, `only_suspension` e `include_cancelled`; **las anuladas se excluyen salvo `include_cancelled`, y nunca cuentan en totales ni resúmenes ni para la reincidencia**). **Reincidente** = `repeatEmployeeIds()`: `REPEAT_MIN` = 2 o más vigentes en los `Warning::HISTORY_MONTHS` = 12 meses que terminan en `to` (hoy si no hay), **sin aplicar los demás filtros** (misma ventana que los antecedentes del formulario). La página `WarningReport` (slug `reporte-amonestaciones`, en `ReportsIndex` → Personal, acceso = `WarningResource::canViewAny()`, abre en el año en curso) y su Excel `WarningReportExport` (hojas Por empleado, Amonestaciones, Por tipo y Por motivo) lo usan. Solo consulta. Con esto queda cerrada la revisión de Amonestaciones.

**Suspensión disciplinaria (sin goce de sueldo):** `SuspensionService` traduce los campos de suspensión en **una deducción `SUS-DIS` por cada día laborable suspendido**. No usa `Absence` ni `AUS-INJ`: así la sanción no se mezcla con faltas arbitrarias ni con las ausencias de `LiquidacionService`. El pipeline de nómina no cambia: `DeductionCalculator` (paso 7) recoge los `EmployeeDeduction` puntuales (`start_date = end_date`) como cualquier otra deducción.
- **Días laborables:** `resolveDates()` cuenta desde `suspension_start_date` saltando francos de rotación, días inactivos del horario fijo (vía `AttendanceCalculator::resolveShiftDataFor()`) y feriados.
- **Reglas (`validate()`):** máximo 8 días (`Warning::MAX_SUSPENSION_DAYS`); con 4 a 8 días es obligatorio `suspension_summary_done` (sumario administrativo previo, `Warning::SUMMARY_REQUIRED_FROM_DAYS`); el empleado debe estar activo y con salario/jornal definido; se bloquea si el empleado ya tiene nómina cuyo período solapa las fechas, si hay marcaciones reales de asistencia en esas fechas, si alguna fecha ya tiene una `Absence` con descuento (doble descuento con `AUS-INJ`) o si ya está cubierta por otra suspensión.
- **Monto por día:** `Employee::getAbsenceDeductionAmount()` (jornal, o salario base / 30), misma convención que `AUS-INJ`.
- **Trazabilidad:** tabla `warning_suspension_days` (una fila por día, con FK a la `EmployeeDeduction`). `WarningObserver` valida en `saving` y aplica en `saved`; al eliminar la amonestación o llevar `suspension_days` a 0 revierte deducciones y días (siempre que no haya nómina de esas fechas; si la hay, bloquea con aviso). Editar campos no relacionados con la suspensión (notas, documento) no la recalcula.
- **Turnos que cruzan medianoche (`AttendanceCalculator`):** `expected_hours`, tardanza, salida anticipada y el reparto diurnas/nocturnas se calculan con instantes reales (`expectedBoundaries()`: la salida esperada pasa al día siguiente si es <= entrada); `nightMinutesBetween()` cuenta la franja 20:00–06:00 de `payroll.shift_boundaries`. Antes, un 23:00–07:00 daba `expected_hours = -16` (Carbon 3: `diffInMinutes` tiene signo). `attendance:recalculate-overnight` repara el histórico y omite días con extras aprobadas o ajuste manual.
- **Asistencia:** `AttendanceCalculator::isSuspended()` deja el día en `on_leave` (como vacaciones o permiso), por lo que `attendance:check-missing` no genera ausencia y `LiquidacionService` no lo cuenta como `absent`. Antigüedad, vacaciones e IPS no se tocan.
- **Dependencia:** el código `SUS-DIS` se crea on-demand con `firstOrCreate` (`type = other`, `is_mandatory = false`) y también lo siembran `ProductionSeeder` y `DeductionSeeder`.
- **Pendiente fuera de alcance:** el reporte de la suspensión en el REOP (MTESS) es manual; el sistema solo deja el registro y el sumario.

**Textos (nov. 2026):** el select de empleado conserva al ya asignado aunque esté inactivo, título «Editar amonestación: {empleado}», placeholders «Sin cargo»/«Sin empresa» en la ficha.

**Formulario de creación:** `issued_at` e `issued_by_id` se inyectan automáticamente en `CreateWarning::mutateFormDataBeforeCreate()` — no aparecen en el form de create, sí en edit. La sección "Documento Firmado" también es `->visibleOn('edit')`. La sección "Suspensión disciplinaria" (colapsada salvo que ya tenga suspensión) está en create y edit; `CreateWarning`/`EditWarning` usan el trait `HaltsOnSuspensionErrors` para convertir los errores del servicio en una notificación y detener el guardado.

**UI:**
- Resource: `WarningResource` en grupo `Empleados` — listado con tabs por tipo (Verbal/Escrita/Grave), filtros por tipo, motivo, empleado y rango de fechas
- RelationManager: `WarningsRelationManager` en `EmployeeResource`
- PDF: `WarningController@show` → `pdf.warning` → ruta `warnings.pdf` (incluye los días suspendidos si los hay)
- Export Excel: `WarningsExport` — header action en `ListWarnings`

**Helpers en el modelo:**
- `Warning::getTypeOptions/Label/Color/Icon()` — tipo de amonestación
- `Warning::getReasonOptions/Label()` — motivo predefinido
- `Warning::hasSuspension()`, `suspensionDays()`, `suspension_end_date` (accessor)

### Módulo de Liquidación

Liquidación de haberes por desvinculación del empleado. Se calcula manualmente desde `LiquidacionResource` (`LiquidacionService`).

**Ciclo de vida:** `draft` → `calculate()` → `calculated` → `close()` → `closed`. Crear la liquidación **no** calcula los montos — quedan en `draft` hasta ejecutar `calculate()` como acción separada. `calculate()` también puede volver a correrse sobre una liquidación ya `calculated` (acción "Recalcular"): borra los `LiquidacionItem` existentes (incluidas ediciones manuales) y recalcula todo desde cero.

- `calculate()`: calcula todos los ítems aplicables y persiste en `LiquidacionItem`. El empleado sigue activo.
- `close()`: marca la liquidación como cerrada, el contrato como `terminated` y el empleado como `inactive`. También cancela todos los préstamos pendientes.

**Período de prueba y preaviso ya otorgado — exclusiones:** si la antigüedad es menor o igual a `trial_days` del contrato (default 30), **no** corresponden Preaviso, Indemnización ni Vacaciones proporcionales (solo salario pendiente y aguinaldo proporcional). El campo `preaviso_otorgado` (toggle en el form) anula el pago de Preaviso aunque el tipo de terminación sea Despido Injustificado, si el empleador ya avisó con anticipación.

**Cálculos incluidos:**
- Preaviso (días según años de servicio, Art. CLT) — solo Despido Injustificado, fuera de período de prueba, sin preaviso ya otorgado
- Indemnización (proporcional a años y salario promedio de los últimos 6 meses, no el salario actual) — solo Despido Injustificado, fuera de período de prueba
- **Indemnización adicional por Estabilidad Laboral Propia (Art. 95 CLT):** si el empleado tiene 10+ años de antigüedad en un Despido Injustificado, se agrega una segunda línea por el mismo monto de la indemnización (indemnización doble)
- Vacaciones proporcionales al período trabajado (sobre el salario promedio de 6 meses)
- Aguinaldo proporcional al año en curso
- Salario pendiente: solo el **tramo no cubierto por nómina**. La ventana arranca el día siguiente a la última nómina generada del mes de terminación (o el inicio del mes / fecha de ingreso si no hay ninguna) y termina en la fecha de terminación; si una nómina ya cubre hasta la terminación, no hay salario pendiente (`pendingWindowStart()`). Un quincenal con la primera mitad pagada deja pendiente solo la segunda: nunca se vuelven a pagar días ya liquidados. Mensuales: días calendario del tramo × salario/30. **Jornaleros:** solo los días `present` del tramo × jornal, más un ítem `descanso_semanal` calculado con `RestDayCalculator::calculateForRange()` (misma regla que la nómina; entra en la base IPS y en la base del aguinaldo sin nóminas previas).
- Descuentos: ausencias injustificadas (solo `Absence` con status `unjustified` del tramo pendiente; las justificadas y las pendientes no restan, y las de períodos con nómina ya se descontaron allí como `AUS-INJ`), suspensión disciplinaria (ítem `suspension`: días de `warning_suspension_days` del tramo pendiente × salario/30, solo mensuales), IPS 9% (**solo si el empleado tiene la deducción de IPS activa en su perfil** — si no, se omite y se advierte al crear la liquidación), saldo de préstamos/adelantos activos (se cancelan al cerrar)

**Validaciones al crear (bloquean):** empleado ya con liquidación activa (`draft`/`calculated`), sin contrato activo, salario del contrato en Gs. 0. **Avisos no bloqueantes:** empleada bajo protección de maternidad (Ley 5508/15), empleado sin deducción IPS activa. Al calcular o recalcular, si el tramo pendiente tiene ausencias en `pending` (sin revisar), `getPendingAbsencesWarning()` muestra un aviso: no se descuentan hasta que RR.HH. las resuelva y se recalcule.

**Editar una liquidación calculada:** si se cambia `termination_type` o `preaviso_otorgado`, revierte automáticamente a `draft` (borra ítems y PDF) — debe recalcularse.

**Ítems editables manualmente:** desde `ItemsRelationManager` se pueden editar/eliminar ítems individuales (no crear nuevos) mientras no esté `closed`. Cualquier edición recalcula los totales pero invalida el PDF (`pdf_path = null`) — requiere regenerarlo.

**Cierre y saldos (dic. 2026, PR 1 de la revisión de Liquidaciones):** `close($liquidacion, ?$closedById)` termina el contrato con `ContractService::terminate()` (fecha, tipo y motivo de la liquidación; antes guardaba la fecha de hoy y sin tipo ni motivo) y guarda `liquidaciones.closed_by_id` (migración `add_closed_by_to_liquidaciones_table`; en `$auditInclude`; las cerradas antes quedan sin dato). **Bug corregido:** el cálculo descontaba el saldo de los préstamos `approved` y `disbursed`, pero el cierre solo cancelaba `pending` y `approved`: un préstamo entregado seguía con cuotas pendientes de un empleado inactivo. Ahora se cancelan `pending`, `approved` y `disbursed` (saldo en 0, con `cancelled_by_id`). **Nuevos descuentos:** `advance` (adelantos `disbursed` sin `payroll_id`, que al cerrar pasan a `paid` con la nota «Descontado en la liquidación #N») y `merchandise` (cuotas `pending` de retiros `approved`, que al cerrar se cancelan junto con el retiro); la suma va en `other_deductions` y aparecen en el desglose, el detalle y el PDF. `Liquidacion::deletionBlocker()` (una cerrada nunca se elimina) con hook `deleting` (en el dataset `guarded models`) y hook `deleted` que borra el PDF; la acción **Regenerar PDF** exige `calculate_liquidacion`. **Pantalla, PDF privado y finiquito firmado (dic. 2026, PR 2):** la ficha (`ViewLiquidacion`) deja a la vista Calcular, Cerrar y Editar y agrupa en «Más acciones» Recalcular, Descargar/Regenerar PDF y el finiquito firmado; las filas del listado dejan Calcular y Cerrar y agrupan el resto (`TableActionGroup`). El PDF pasa al disco privado (`Liquidacion::PDF_DISK` = `local`, misma ruta relativa `liquidaciones/…`; la migración `move_liquidacion_pdfs_to_private_disk` mueve los existentes, idempotente) y `LiquidacionController::download()` busca primero en el privado y cae al público **autenticado** si aún no se movió; sin archivo da 404 (antes redirigía con un mensaje) y sin caché. **Finiquito firmado:** `liquidaciones.signed_path`/`signed_uploaded_by_id`/`signed_uploaded_at` (migración `add_signed_voucher_to_liquidaciones_table`; los dos primeros en `$auditInclude`), `Liquidacion::attachSignedVoucher($path, $userId)` es el único punto que lo guarda y borra el archivo anterior al reemplazar, disco privado `SIGNED_DISK` carpeta `SIGNED_DIRECTORY` (`liquidaciones-firmadas`), ruta `liquidaciones.signed` (`can:view,liquidacion`, sin caché, 404 si falta). Las acciones `upload_signed` (Calculada o Cerrada, `update_liquidacion`; **permite subirlo con la liquidación ya cerrada**, que es su uso normal) y `download_signed` viven en `App\Filament\Actions\LiquidacionFiniquitoActions` (se construye con la clase de acción de tabla o de página). El hook `deleted` borra el PDF de ambos discos y el finiquito. **No es obligatorio para cerrar.** **Aviso y reporte (dic. 2026, PR 3):** `LiquidacionUnclosedService` es la única definición de «sin cerrar» (`find($days)`: estado `calculated` con `calculated_at` de hace `$days` o más; `thresholdDays()` lee `PayrollSettings::$liquidacion_unclosed_alert_days`, 7 de fábrica, 0 = apagado; `daysWaiting()`) y la usan el aviso y el reporte. `liquidaciones:notify-unclosed [--days= --dry-run]` (lunes 08:30, `LiquidacionesUnclosedNotification`, clave `liquidacion.unclosed`, permiso `close_liquidacion`, `digestable: false`, un resumen por usuario sin repetir mientras haya uno sin leer); el ajuste está en «Liquidación / Finiquito» de Configuración de nómina. `LiquidacionReportService` (`rows()`, `summaryByType()`, `totals()`, `items()`; filtros desde/hasta de la fecha de baja, estado, tipo, empresa, sucursal y búsqueda) alimenta la página `LiquidacionReport` (slug `reporte-liquidaciones`, en `ReportsIndex` → Personal, acceso = `LiquidacionResource::canViewAny()`) con resumen por tipo y detalle por liquidación, y su Excel `LiquidacionReportExport` (hojas Liquidaciones, Por tipo de baja y Conceptos). Solo consulta. Con esto queda cerrada la revisión de Liquidaciones.

### Módulo de Aguinaldo

Salario del mes 13, pagadero en diciembre. Se gestiona por `AguinaldoPeriod` (un período por año/empresa).

**Ciclo de vida del período:** `draft` → `processing` → `closed`

**Ciclo de vida de cada `Aguinaldo`:** `pending` → `paid` (vía `markAsPaid()`)

**Generación:** `AguinaldoService::generateForPeriod()` recorre los empleados activos o suspendidos de la empresa, suma los salarios de las nóminas pagadas en el año del período (`paid`) y calcula el proporcional. Se puede regenerar para un empleado individual con `regenerateForEmployee()`.

**Provisión mensual:** `AguinaldoService::provisionQuery()` retorna una query agregada para mostrar el monto acumulado hasta el mes indicado — útil para reportes contables.

### Aguinaldo: meses sin nómina en el sistema (dic. 2026)

`aguinaldo_manual_earnings` (empleado, año, mes, monto; único por los tres; `Auditable`) guarda lo devengado de los meses que no tienen nómina en el sistema (Macro casi no generó nóminas antes del generador). `AguinaldoEarningsService` es la única definición de qué cuenta: `forEmployee()` devuelve las nóminas del año y **solo** los montos cargados de meses sin ninguna nómina (el sistema manda), `employeeIdsWithEarnings()` y `withoutEarnings()` (activos sin nómina ni monto: el modal de Generar los avisa). `AguinaldoService` usa `calculateItems()` (nóminas + cargados ordenados por mes; `months_worked` = meses calendario distintos, no cantidad de nóminas) y toma a los activos **y** a quienes tienen devengado aunque ya estén inactivos. La base sigue siendo `base_salary + ips_perceptions` por nómina; el monto cargado se espera ya como lo devengado del mes (Art. 243 CLT: salario, horas extra, comisiones y bonos habituales; sin subsidios ni viáticos). `AguinaldoEarningsImportService` (`preview()`/`import()`, vuelve a leer el archivo; celda vacía o 0 no borra) con `AguinaldoEarningsTemplateExport` y la página `ImportAguinaldoEarnings` (ruta `cargar-devengado`, permiso `generate_aguinaldos_period`). Generar ya no exige borrador (solo no cerrado) y no repite a quienes ya tienen aguinaldo. Pendiente: planillas oficiales de IPS y MTESS (a la espera del formato de Macro).

### Módulo de Vacaciones

**Pago con nómina (`payment_method = 'with_payroll'`):** `PayrollService::resolveVacationPays()` paga la remuneración vacacional **completa como pago único** en el período de nómina que contiene el `start_date` de la vacación — **no se prorratea** aunque el `end_date` caiga en el período de nómina siguiente. Es una convención intencional (lump sum al inicio de la vacación), no un bug. `Vacation.payment_status` es un enum simple `unpaid`/`paid` — no rastrea montos parciales, así que implementar prorrateo real requeriría un cambio de modelo de datos, no solo de lógica.

**Reporte «Trabajo en feriado y domingo» (`HolidayWorkReport` + `HolidayWorkReportService`, en `ReportsIndex`, acceso = `AttendanceDayResource::canViewAny()` y `ContractResource::canViewAny()` porque muestra salarios):** filas de `attendance_days` con `check_in_time` y `is_holiday` o `is_weekend` (domingo), con horas trabajadas, extra (y si está aprobada) y **turno = trabajadas − extra**; valor hora = salario del contrato que regía ese día (`contractOn()`) ÷ horas mensuales del horario (`getMonthlyHours()` o `monthly_hours`), solo mensuales; recargo estimado = turno × valor hora × (`overtime_multiplier_holiday` − 1). **No cambia ningún pago**: el turno normal en feriado y domingo no lleva recargo en `ExtraHourCalculator` (solo las horas extra aprobadas). Excel con `HolidayWorkExport`. Pendiente: que el asesor confirme si corresponde recargar el turno y, si sí, un ajuste configurable apagado por defecto.

**Feriados:** `holidays.type` (`Holiday::TYPE_FIXED|MOVING|NON_WORKING`, con `getTypeOptions/Labels/Colors()`; la migración marca como móviles los que dicen «Santo»). `HolidayCatalog` (`app/Support`) es la lista única de feriados fijos (`fixed()`: 1/1, 1/3, 1/5, 14 y 15/5, 12/6, 15/8, 29/9, 8/12, 25/12; verificar contra el calendario oficial), con `load($year)`, `copyFixed($year)` (**solo copia los fijos**: antes «Copiar al Próximo Año» copiaba también Semana Santa con la fecha del año anterior + 1 año) e `isMissing($year)` (menos de `MIN_LOADED` = 3). `holidays:notify-missing` (08:40) avisa con `HolidaysMissingNotification` (`holidays.missing`, permiso `create_holiday`, no repite mientras haya uno sin leer del año) cuando falta el año en curso o, desde noviembre, el siguiente; `VacationService::validateRequest()` advierte si el año de la solicitud no tiene feriados. `HolidayWorkforce::forDate()` (acción «Quién trabaja» y columna «Trabajaron»): marcaciones si la fecha ya pasó, turno según `resolveShiftDataFor()` si es futura. Calendario en `filament.holidays.calendar`. `User::permission()` lanza si el permiso no existe: para avisar a quien «puede» algo usar `User::all()->filter(fn ($u) => $u->can('permiso'))`.

**Conteo de días de vacaciones (`VacationService::breakdown()`):** una sola definición por fecha (`classifyDay()`): feriado (nunca cuenta) → con `PayrollSettings::$vacation_count_by_schedule` encendido y el empleado con algún horario, rotación o turno puntual ese día (`hasScheduleOn()`), cuenta si `AttendanceCalculator::resolveShiftDataFor()` trae `check_in` (si no, `day_off`) → si no, el ajuste global `vacation_business_days` (`not_working_day`). `calculateBusinessDays()` y `calculateReturnDate()` lo reutilizan y el resumen del formulario de Vacaciones muestra el desglose por motivo y el saldo posterior. Apagado por defecto (no cambia lo cargado); antes `calculateBusinessDays()` ignoraba el horario del empleado (un lunes-a-viernes gastaba los sábados). Pendiente de Feriados: tipo (fijo, móvil, no laborable), fecha única, precarga de los fijos, aviso de año sin cargar, calendario y «quién trabaja ese día», y el reporte «Trabajo en feriado y domingo» (en Macro, 1.994 h trabajadas en feriados 2026 y solo 31 h con el recargo del 100%: el turno normal en feriado no se recarga; el pago se hace por fuera y la exigencia legal la confirma el asesor).

**Avisos de vacaciones (`VacationAlertService` + `vacations:notify`, diario 08:45):** cuatro avisos para quien tiene `update_vacation` (claves `vacation.pending|unpaid|unused|anniversary` del catálogo, categoría «Vacaciones»; todos `digestable: false` porque se deduplican contra el aviso sin leer **de cada destinatario**). `VacationAlertNotification($kind, $data)` arma el texto; `preferenceKey()` es `"vacation.{$this->kind}"` y `NotificationPreferencesTest` lo expande como hace con `terminal.*`: **un tipo nuevo = `KINDS`, método del servicio, entrada del catálogo y la lista de ese test**. Se dimensionan en `PayrollSettings` (`vacation_alert_pending_days` = 3, 0 apaga; `vacation_alert_unpaid_enabled`; `vacation_alert_unused_enabled`, solo los lunes o con `--force-weekly`; `vacation_alert_anniversary_days` = 30, 0 apaga) desde la sección «Avisos de vacaciones» de Configuración de nómina. `employees.hire_date` **no es columna** sino un accesor del contrato (`getHireDateAttribute()`): no usarlo en `where()` y precargar `activeContract`. «Derecho anual sin tomar» = saldo total (`getTotalAvailableDays()`) ≥ derecho del tramo de hoy (`getEntitledDays()`); en Macro (nov. 2026) nadie acumula más de un año (19 de 124 con 12 días, 98 con 0, y los 23 sin balance 2026 son ingresos de junio a noviembre sin derecho aún). Decidido y **no** construido: balance por aniversario (hoy el balance se crea el año completo en enero con la antigüedad al 31/12, o al cargar la vacación); queda pendiente de validar con el asesor.

**Formulario de Vacaciones (nov. 2026):** el select de empleado ofrece activos (más el ya asignado al editar); resúmenes y avisos sin emojis (texto con el color de estado), helpers de forma de pago de una línea y título «Editar vacación: {empleado}».

**Pago de vacaciones por fuera (Macro, nov. 2026):** de 79 vacaciones aprobadas, 76 son de pago `immediate` y ninguna figura pagada (6 más `with_payroll` sin pagar, de marzo a julio: Macro casi no genera nóminas en el sistema). `VacationResource` tiene la acción masiva `markPaidBulk` («Marcar como pagadas», permiso `update_vacation`; fecha de inicio de cada vacación o una elegida; omite lo que no esté aprobado y sin pagar) y `mark_paid` ahora también aparece en las `with_payroll` (marcarla pagada hace que `PayrollService::resolveVacationPays()` no la pague de nuevo). Cálculo: el balance (`getOrCreateBalance()`) usa la antigüedad al 31 de diciembre del año, pero `validateRequest()` exige la antigüedad mínima **hoy**; el saldo disponible es acumulado entre años (`getTotalAvailableDays()`), por eso un balance anual puede quedar sobreconsumido (Macro: 1 caso, 13 usados de 12). Pendiente decidido: balances automáticos en el aniversario, avisos (pendientes sin aprobar, saldo acumulado alto, cumple 1 año, aprobadas sin pago) y arrastre del saldo al año siguiente.

### Módulo de Contratos

**Estados reales (`Contract.status`):** `draft` → `active` → `suspended` / `expired` / `terminated` / `renewed`. **"Por vencer" no es un estado almacenado** — es un filtro/vista sobre contratos `active` cuya `end_date` cae dentro de los días configurados en `GeneralSettings.contract_alert_days`; el contrato sigue en `active` hasta que vence de verdad (`contracts:expire`, corre a las 00:05).

**Tipos:** `indefinido`, `plazo_fijo` ("Por Plazo Determinado"), `obra_determinada`, `aprendizaje`, `pasantia`. `Contract::requiresEndDate()` exige `end_date` para todos salvo `indefinido`.

**Art. 53 CLT — duración máxima:** los contratos `plazo_fijo` y `aprendizaje` no pueden exceder 1 año entre `start_date` y `end_date` — validado y bloqueado en `CreateContract::mutateFormDataBeforeCreate()`.

**Art. 53 CLT — renovación forzada a indefinido:** `Contract::renew()` cuenta las renovaciones previas (`status = 'renewed'`) del mismo empleado y tipo `plazo_fijo`; en la **segunda renovación**, el nuevo contrato se crea como `indefinido` automáticamente (sin `end_date`). `wouldBecomeIndefiniteOnRenewal()` predice esto para mostrar el aviso en el modal antes de confirmar. **Excepción a la conversión a indefinido:** `GeneralSettings::$contract_force_indefinite_on_second_renewal` (true por defecto; Configuración General → Contratos) apaga la conversión para todos, y `wouldBecomeIndefiniteOnRenewal()` ya la considera. Con la conversión encendida, `ContractRenewalForm` ofrece `keep_fixed_term` + `keep_fixed_term_reason` (obligatorio): `renew()` consume esas claves (no se guardan como columnas), mantiene el plazo fijo y agrega el motivo a las notas del contrato nuevo; sin motivo lanza `InvalidArgumentException` antes de tocar el contrato. Cualquiera con `renew_contract` puede usarla. **Renovaciones previas:** `Contract::effectiveRenewals()` = el mayor entre `contracts.renewals_count` (campo editable en el formulario del contrato a plazo fijo, para contratos anteriores cargados a mano; la renovación lo deja en `previas + 1`) y los contratos `renewed` de plazo fijo del empleado (excluyendo el propio). **Formulario de renovación único:** `App\Filament\Actions\ContractRenewalForm` (listado, detalle y edición): inicio sugerido = día siguiente al fin del anterior (`defaultStartDate()`), duración máxima de 1 año en plazo fijo y aprendizaje (`endDateError()`, misma regla que `CreateContract`; antes no se validaba al renovar) y salario: se permite repetir un salario por debajo del mínimo legal pero no fijar uno nuevo por debajo (`salaryError()`/`salaryHint()`; antes solo el listado exigía el mínimo).

**Formulario (nov. 2026):** secciones Información, Período, «Cargo y modalidad» (departamento, cargo, modalidad), «Remuneración» (tipo, nómina, salario, pago), Cuenta Bancaria, Documento Firmado y Cláusulas Adicionales (colapsada si está vacía); textos impersonales, sin emojis ni voseo, y título «Editar contrato: {empleado}». El PDF firmado va al disco privado (ver «Archivos de nómina y contratos en el disco privado»).

**Validación al crear:** no se puede crear un contrato si el empleado ya tiene uno `active` (el Select de empleados ya los excluye, más una validación de backend que bloquea igual).

**Terminar contrato → Liquidación:** `ContractService::terminate()` solo actualiza el contrato; la notificación posterior a terminar incluye un botón "Crear Liquidación" con link directo al formulario de `LiquidacionResource` para ese empleado (no se crea automáticamente).

**Cascada de estado del empleado:** al pasar a `expired` o `terminated`, `ContractObserver` marca al empleado `inactive` — salvo que tenga otro contrato `active` (ver convención "Observer para cascada de estados" más abajo). **Ojo:** `contracts:expire` usa un `update()` masivo, que no dispara el observer, así que el vencimiento automático de las 00:05 solo cambia el estado del contrato y **no** desactiva al empleado (sí lo hace `ContractService::terminate()`). **Es intencional y no se debe "arreglar":** desactivar al empleado (`EmployeeObserver`) cierra su horario y da de baja percepciones y deducciones, una renovación posterior no lo restauraría, y quien sigue trabajando tras un plazo fijo pasa a indefinido. En su lugar se hace visible: `Employee::scopeWithExpiredContract()` (contrato vencido y ningún `active`/`suspended`) alimenta el filtro **Contrato vencido sin renovar** de Empleados y la tarjeta `expired_contract` de `AttendanceInboxService`; un test (`ExpiredContractVisibilityTest`) fija que `contracts:expire` deja activo al empleado.

**Contratos de bajas sin cerrar:** `ContractConsistencyService::staleContracts()` lista contratos `active`/`suspended` de empleados inactivos o inexistentes y los clasifica (`no_liquidation`, `pending_liquidation` = liquidación `draft`/`calculated` abierta, `orphan`); `contracts:close-stale [--dry-run]` termina los primeros con `terminated_at` = última asistencia (nota incluida), informa los segundos (se cierran con `LiquidacionService::close()`) y deja los huérfanos a mano. Bug corregido: `terminated_at` no estaba en `Contract::$fillable`, así que `terminate()` nunca guardaba la fecha. En Macro (nov. 2026): 33 casos, 22 sin liquidación en el sistema y 9 calculadas sin cerrar. Pendiente: pantalla «Inconsistencias» y baja guiada.

**Baja guiada (`EmployeeTerminationAction` + `EmployeeTerminationService`):** acción **Dar de baja** (detalle y fila de Empleados; permiso `terminate_contract`; fecha ≤ hoy y ≥ inicio del contrato, tipo de `Liquidacion::getTerminationTypeOptions()`, motivo) que termina el contrato vía `ContractService::terminate($contract, $reason, $date, $type)` (guarda `terminated_at`, `end_date` si no tenía una anterior, `contracts.termination_type`/`termination_reason`) y deja inactivo al empleado; avisa de préstamos aprobados y adelantos sin descontar (`pendingObligations()`) sin cancelarlos. **La liquidación se crea ANTES de terminar el contrato** (`CreateLiquidacion` exige un contrato activo): el toggle «Calcular la liquidación en el sistema» no da de baja, redirige al formulario con `employee_id`, `termination_date`, `termination_type` y `termination_reason` por URL (`CreateLiquidacion::fillForm()` los lee) y `LiquidacionService::close()` termina el contrato. Antes, el botón «Crear Liquidación» de los avisos de **Terminar contrato** no podía funcionar (contrato ya terminado) y no prellenaba nada: se quitó. El campo **Estado** del formulario de Empleados se deshabilita con contrato vigente (la fuga que dejó 31 bajas sin cerrar en Macro); **no** hay guarda a nivel de modelo porque `LiquidacionService::close()` deja inactivo al empleado antes de terminar el contrato. En Macro (nov. 2026) se liquida por fuera: 10 liquidaciones calculadas, ninguna cerrada y 206 empleados inactivos, por eso no hay aviso de «baja sin liquidar». Pendiente: reingreso, bajas programadas a futuro, avisos de fin de período de prueba (con tope por empresa), tarjeta «Por vencer», alta con checklist, línea de tiempo y documentos con vencimiento.

**Reingreso (`EmployeeRehireService` + `EmployeeRehireAction`, acción «Reingresar» en ficha y fila de Empleados, permiso `create_contract`):** para un empleado inactivo con contratos previos, crea un contrato `active` prellenado con el último (cargo, departamento, modalidad, pago, tipo de salario) y reactiva al empleado; no restaura percepciones ni deducciones. `contracts.seniority_from` (nullable) lo fija **solo** si RR.HH. activa «Acumular la antigüedad anterior» (= inicio del primer contrato) y `Employee::getHireDateAttribute()` lo prefiere sobre `start_date`; si corresponde acumular es criterio del asesor, no del sistema. Mismas reglas Art. 53 que `CreateContract`. **Fin del período de prueba:** `Contract::trialEndingWithin($days)` (PHP, `start_date + trial_days`, contratos vigentes con inicio de los últimos 400 días), `GeneralSettings::$contract_trial_alert_days` (7, 0 apaga) y `contracts:notify-trial-ending` (08:05; un `TrialEndingNotification` por usuario con `view_any_contract`, clave `contract.trial_ending`, `digestable: false`, deduplicado contra el aviso sin leer de **cualquier** usuario por `trial_contract_ids`). El widget del Escritorio `ExpiringContracts` («Contratos por vencer y fines de prueba») lista ambos motivos con **Renovar** (`ContractRenewalForm`) y **Dar de baja** (`EmployeeTerminationAction` acepta Employee o Contract). Pendiente: bajas programadas, alta con checklist, línea de tiempo.

**Reparación de datos (Macro, nov. 2026):** `contracts:reactivate-misexpired [--dry-run]` vuelve a «Vigente» los contratos en estado «Vencido» cuya fecha de fin todavía no llegó (resto del error de la edición de fecha; 3 casos en Macro), salvo que el empleado ya tenga otro contrato vigente o suspendido. En Macro nadie usó nunca **Renovar** (0 contratos `renewed`, 30 a plazo fijo vigentes): la cuenta del Art. 53 no se está llevando.

**Contrato vencido:** `Contract::canBeRenewed()` (vigente o vencido, y no indefinido) decide la visibilidad de **Renovar** en el listado, la edición y el detalle: antes solo aparecía en vigentes y, como el cron vence el contrato apenas pasa la fecha, RR.HH. no tenía cómo renovarlo y editaba la fecha, dejando un «Vencido» con fecha futura (reporte real de Macro). Además, `EditContract::mutateFormDataBeforeSave()` devuelve a `active` un contrato `expired` cuando la nueva fecha de fin no pasó (`shouldReactivateOnEdit()`), y `ContractObserver` reactiva al empleado inactivo en esa transición `expired → active`. Editar la fecha **no** cuenta como renovación del Art. 53 (solo `renew()` marca el contrato como `renewed`).

**Ficha completa (`EmployeeProfileCompleteness`):** catálogo único de requisitos (`items()`: teléfono, nacimiento, domicilio, foto, rostro, cuenta bancaria si cobra por transferencia —de fábrica— y correo, contrato firmado —apagados—); cada empresa elige los suyos en `companies.profile_requirements` (json, null = los de fábrica; sección «Ficha del empleado» de `CompanyResource`). `missing()`/`percent()` alimentan la columna **Ficha**, la sección «Ficha incompleta» del detalle y el filtro **Ficha: falta** de Empleados, que usa `Employee::scopeMissingProfileItem()` (misma condición en SQL: **mantener ambas en sincronía**, un test las compara). El listado precarga `addresses`/`bankAccounts` con `withExists` y `activeContract` para evitar N+1. En Macro (nov. 2026) el domicilio falta en 111 de 117 empleados con contrato, por eso es un porcentaje y no un sí/no. Pendiente: tarjeta en «Por resolver», resumen semanal, contacto de emergencia, número de IPS y documentos con vencimiento.

### Módulo de Empresas (`CompanyResource`)

- **Campos obligatorios:** razón social, RUC, nº patronal, tipo societario, representante legal (nombre y CI), dirección, ciudad, teléfono y correo (`nombre comercial`, fecha de constitución y logo son opcionales). Las empresas anteriores con datos nulos tendrán que completarlos la próxima vez que se editen.
- **Ciudad (`Company::citiesOptions()`):** se guarda **el nombre** en `companies.city` (texto, sin FK: lo leen PDFs y exports tal cual). El formulario ofrece un select virtual de Departamento (`->dehydrated(false)`, precargado con `Company::departmentIdForCity()`) que acota las ciudades del catálogo oficial `py_cities` (`ParaguayRegionsSeeder`, datos en `database/data/paraguay/`). El catálogo llega solo: instalaciones nuevas por `ProductionSeeder`/`DemoSeeder` y las ya desplegadas por la migración de datos idempotente `seed_paraguay_regions` (el deploy solo corre migraciones; respeta los ids del JSON, `insertOrIgnore`, autocontenida — mantenerla en sincronía con `ParaguayRegionsSeeder`; en tests la base ya viene sembrada). Si aun así `py_cities` estuviera vacía, cae a la lista fija `Company::$cities`; una ciudad ya guardada que no figura en el catálogo se agrega a las opciones para que el select no la muestre vacía.
- **Eliminación protegida:** `Company::deletionBlockers()` cuenta lo que impide eliminar (sucursales, departamentos, cuentas bancarias, períodos de nómina/aguinaldo, lotes de pago, plantillas de contrato/turno, patrones de rotación — varias de esas FK son `cascadeOnDelete`, así que sin el guard se perderían en silencio). Lo usa la acción `delete` de `EditCompany` (`before()` + `halt()` con notificación que sugiere desactivar) y además `Company::booted()` lanza `DomainException` en `deleting`, para cubrir cualquier otra ruta.
- **Auditoría:** `Company` es `Auditable` con `$auditInclude` (excluye `logo_thumbnail`, base64 que regenera `CompanyObserver`); historial en `CompanyResource\RelationManagers\AuditsRelationManager`. Los tests corren en consola, donde la auditoría viene apagada: usar `config(['audit.console' => true])`.
- **Detalle:** alerta "Datos pendientes" (`Company::missingDataWarnings()`), tarjetas (incluye `activeEmployeesWithoutContractCount()`, `activeTerminalsCount()`, `payrollPeriodsCount()`) y sección de cuenta bancaria principal (`primaryBankAccount()`). El logo se muestra con su proporción (`object-contain`), nunca circular.
- **`CompanyFactory`** (`complete()`, `inactive()`): usarla en tests nuevos en vez de `Company::create([...])` a mano.
- **Listado:** pestañas Todas/Activas/Inactivas/Con datos pendientes (conteos en una sola query en `ListCompanies::getCompanyCounts()`). Los "datos pendientes" son cuatro condiciones SQL definidas **una sola vez** en `Company::pendingDataExpressions()` (sin logo, sin sucursales, sin cuenta bancaria principal activa, empleados activos sin contrato vigente); `scopeWithPendingData()` agrega las columnas `missing_*` y `pending_data_count` al listado y al export, `scopeHavingPendingData()` filtra la pestaña. **Agregar un dato pendiente = tocar solo ese array y `pendingDataLabels()`.** Ojo: esas consultas traen columnas extra, así que para obtener ids usar `->select('companies.id')->pluck('id')` (un `pluck()` directo respeta el `SELECT` existente).
- **Desactivar:** `Company::deactivationBlockers()` bloquea con empleados activos; lo aplican la acción compartida `CompanyStatusAction` (listado y vista), `EditCompany::beforeSave()` y, como red de seguridad, el hook `updating` del modelo (`DomainException`). Los terminales no se tocan (solo se informan en el modal). El toggle `is_active` del formulario se deshabilita (con helper text) mientras haya empleados activos.
- **Export (`CompaniesExport`):** columnas elegibles (`availableColumns()`/`defaultColumns()`) y alcance limitado al listado filtrado (`getFilteredTableQuery()` incluye la pestaña activa). En tests, `setActionData()` **mezcla por índice** con los valores por defecto del `CheckboxList`: para probar la selección de columnas hay que construir el export directamente.
- **Logo:** el `FileUpload` lo guarda como `logo_empresa_{fecha}.{ext}`; el SVG no genera thumbnail, así que no aparece en terminal/celular (el helper text lo avisa).
- **Relation Managers (orden de pestañas):** Sucursales, Departamentos, Empleados, Terminales, Períodos de nómina, Aguinaldos, Cuentas bancarias, Historial. Los nuevos (`Departments`, `Terminals`, `PayrollPeriods`, `AguinaldoPeriods`) son de solo lectura con `recordUrl` al recurso propio; el de Terminales usa `withSyncTokenFlag()` (sin N+1) sobre `Company::terminals()` (hasManyThrough branches); el de Departamentos cuenta empleados con una subconsulta `COUNT(DISTINCT)` sobre el contrato vigente (contar por `hasManyThrough` duplicaría empleados con contratos históricos). `SelectFilter` **no** tiene `->icon()` en Filament 3.3.
- **Eliminar sucursal / cuenta bancaria:** `Branch::deletionBlockers()` (empleados, terminales —FK `restrict`— y fallas de marcación) lo usan `EditBranch`, el RM de Sucursales y el hook `deleting` del modelo. `CompanyBankAccount::deletionBlocker()` impide borrar la principal si hay otras activas (misma regla que `deactivate()`); si es la única se permite con aviso en el modal.
- **Organigrama (`OrgChartService`):** el controlador es delgado; todo el armado vive en el servicio (una consulta de empleados y otra de cargos, ancestros en memoria **con protección contra ciclos de `parent_id`** —antes un ciclo colgaba la petición—, y los cargos atrapados en un ciclo o con padre en otro departamento salen como raíces en vez de perderse). Filtros por URL validados en `OrgChartRequest` (`branch`, `department`, `q`, `vacancies`; sucursal y departamento deben ser de la empresa) y compartidos por la vista y el PDF (`queryParams()` arma el enlace al PDF). **Vacante = cargo sin ningún empleado activo en la empresa** (no depende del filtro de sucursal). **Suspendido = `activeContract.status = 'suspended'`**, no el estado del empleado (`employees.status` solo admite `active`/`inactive`). La búsqueda no lista vacantes salvo que el nombre del cargo coincida. **Estilos:** la vista web usa `resources/css/org-chart/org-chart.css` + `resources/js/org-chart/org-chart.js` (entradas de Vite) sobre los tokens compartidos (`tokens.css`: fuente Poppins, color primario, modo claro/oscuro con `initThemeToggle('org-chart-theme')`) — nada de colores hex a mano ni `<style>` inline; el PDF sigue las reglas de DomPDF (`@page` margen 0, blanco y negro, headers no-cache).
- **Título del registro:** `CompanyResource::getRecordTitle()` devuelve `display_name` (el nombre comercial es opcional).

### Módulo de Sucursales (`BranchResource`)

- **Auditoría:** `Branch` es `Auditable` con `$auditInclude` (empresa, nombre, contacto, dirección, ciudad, coordenadas; sin timestamps). Historial en `BranchResource\RelationManagers\AuditsRelationManager`; `formatAuditFieldsForPresentation()` muestra la empresa por nombre y las coordenadas como "lat, lng". Los tests corren en consola: usar `config(['audit.console' => true])`.
- **Eliminación masiva:** `BranchResource::deleteBulkAction()` no usa el borrado por defecto (el hook `deleting` lanza `DomainException` con `Branch::deletionBlockers()`): borra las vacías, omite las bloqueadas o sin permiso `delete_branch` y lo informa en la notificación.
- **Export:** `BranchesExport($companyId, $ids)`; el listado le pasa los ids de `getFilteredTableQuery()` (pestaña, filtros y búsqueda), igual que `CompaniesExport`.
- **Correo único:** se mantiene la regla `unique` del formulario (decisión explícita: no se permite repetir el correo entre sucursales).
- **Estado activa/inactiva (`branches.is_active`, default `true`):** `Branch::scopeActive()` se usa donde se **asigna** una sucursal (select de `EmployeeResource` y de `TerminalResource`, siempre con el OR del valor ya asignado para que el select no quede vacío al editar —ver "`Select::relationship()` con `modifyQueryUsing`"—) y en el widget `BranchAttendanceToday`; los reportes y filtros históricos siguen mostrándolas. `Branch::deactivationBlockers()` (empleados activos) lo aplican `BranchStatusAction` (listado y detalle, exige `update_branch` porque las acciones personalizadas no consultan la policy), el toggle del formulario (deshabilitado con helper text) y, como red de seguridad, el hook `updating` del modelo (`DomainException`). Los terminales no se tocan al desactivar.
- **Datos pendientes:** definidos **una sola vez** en `Branch::pendingDataExpressions()`/`pendingDataLabels()` (sin ubicación, sin ciudad, sin teléfono, con empleados activos sin terminal activo, empleados activos sin contrato); solo cuentan en sucursales activas. `scopeWithPendingData()` agrega `missing_*` y `pending_data_count`, `scopeHavingPendingData()` filtra la pestaña, `missingDataWarnings()` alimenta la alerta del detalle. Mismo patrón y misma advertencia que `Company`: para obtener ids con esos scopes usar `->select('branches.id')->pluck('id')`. Los conteos de las pestañas salen de una sola query (`ListBranches::getBranchCounts()`).
- **Ciudad:** `Select` del catálogo `py_cities` con departamento virtual (`Company::citiesOptions()`/`departmentIdForCity()`), igual que Empresas; el `Map` ya no mapea `city` en `reverseGeocode` (solo `address`), así que la regla "city readOnly + reverseGeocode" de "Coordenadas GPS (sucursales)" ya no aplica a las sucursales.
- **País (dic. 2026):** `branches.country` (string, default `Paraguay`, `Branch::DEFAULT_COUNTRY`; en `$attributes`, `$fillable` y `$auditInclude`; `saving` lo deja siempre lleno). Caso Macro: RR.HH. cargó 3 personas que están físicamente en Chile y el catálogo `py_cities` solo existe para Paraguay. `Branch::isForeign()` (comparación sin mayúsculas) decide: con otro país el formulario oculta **Departamento**, **Ciudad** pasa a ser un `Select` de un solo valor con `createOptionForm` (botón +, texto libre; **nunca dos campos con el mismo nombre `city`**: `getFlatFields()` los pisa) y el teléfono usa `PhoneNormalizer::INTERNATIONAL_PATTERN` (prefijo `+`, hasta 25 caracteres) en vez del formato local. El selector de país ofrece `Branch::COUNTRIES` (`countryOptions()` agrega el valor actual) y **Otro país** con el mismo patrón `createOptionUsing`. **El teléfono se limpia en `saving`, no en el mutador** (`Branch::cleanPhone($phone, $foreign)`: el mutador solo guarda lo escrito): así no depende del orden en que se asignan `phone` y `country`. `phones:normalize` omite las sucursales extranjeras. Columna y filtro **País** del listado y columna de `BranchesExport` solo con `Branch::anyForeign()`. Los PDFs usan la ciudad de la **empresa**, no la de la sucursal. Pendiente (parte 2, a decidir con RR.HH. según cómo marcan): zona horaria por sucursal (hoy todo se calcula con `America/Asuncion`) y feriados por sucursal.
- **Zona horaria y feriados por sucursal (dic. 2026):** `branches.timezone` (nullable: null = la zona de la app, Asunción; `saving` guarda null si coincide con `app.timezone`, para que sin zona propia nada cambie ni en tests que fijan otra zona; en `$fillable`, `$auditInclude` y el historial; `saving` lo reemplaza por el default si no es una zona IANA válida; selector `Branch::timezoneOptions()` con Asunción, Santiago, Buenos Aires, Montevideo, São Paulo y La Paz, y `suggestedTimezoneFor($country)` al cambiar el país). **Diseño: `attendance_events.recorded_at` se guarda como la hora de pared de la sucursal del empleado** (expresada en `app.timezone`): `Branch::toLocal($instante)` en `AttendanceEventSyncService` y `MobileEventSyncService` (la sucursal es la del empleado aunque marque en un terminal de otra), de modo que horarios, tardanza, ausencias y extras se calculan sin cambios. `Branch::now()`/`localNow($tz)` devuelven la hora de pared actual de la sucursal (también en `app.timezone`, para compararla con lo guardado). Lo usan `LiveAttendanceMonitor::snapshot()` (cada empleado con la hora de su sucursal salvo que se pase `$now` explícito; incluye Mi equipo y los avisos de sin salida y sucursal sin marcaciones), `attendance:check-missing` (umbral contra la hora local) y `Terminal::isWithinWatchWindow()` (sin `$at` explícito, hora de la sucursal). Chile (UTC-3 en verano, UTC-4 en invierno) coincide hoy con Asunción (UTC-3 fijo) pero se separa una hora en invierno. **No cambia** lo ya guardado ni se recalcula al cambiar la zona (el formulario lo avisa), y el cambio de horario usa la conversión estándar de Carbon (la hora ambigua la corrige RR.HH. con Corregir marcaciones). Límites conocidos: el «hoy» del monitor y de las jornadas se arma con la fecha de Asunción (puede diferir una hora por la noche en invierno), y los avisos programados a hora fija siguen en hora de Asunción. Columna y filtro **Zona horaria** del listado solo con `Branch::anyOwnTimezone()`. **Feriados:** `holidays.branch_ids` (json, null = todas; `setBranchIdsAttribute` normaliza ids y `[]` a null) con `Holiday::isHoliday($fecha, $branchId)`, `forDate()`, `datesBetween()` y `scopeAppliesToBranch()`; sin sucursal no filtra. Aplican por la sucursal del empleado `AttendanceCalculator::checkHolidayAndWeekend()`, `SuspensionService`, `EmployeeLeaveDeductionService`, `VacationService` y el resumen de `VacationResource`; el aviso de sucursal sin marcaciones omite las sucursales en feriado (`branch_id` en cada fila del monitor), `HolidayWorkforce::forDate($fecha, $branchIds)` y `HolidayCatalog::copyFixed()` conservan las sucursales. **La fecha ya no es única** (migración `allow_several_holidays_per_date`: índice común): `Holiday::conflictFor($fecha, $sucursales, $ignorarId)` es la única regla —cada sucursal tiene a lo sumo un feriado por día: chocan si alguno rige en todas (`branch_ids` null) o comparten alguna— y la usan la validación del formulario, `HolidayCatalog::load()` y `copyFixed()` (que omiten lo que choca). **Recálculo y vista previa (dic. 2026):** `HolidayService` (como `SpecialDayService`): `plan($fecha, $sucursales)` separa las jornadas que se rehacen de las que se omiten (`isCoveredByPayroll()`/`hasProtectedDecisions()`; fechas futuras nada, hoy solo con marcaciones), `recalculate()`/`recalculateHoliday($feriado, $anterior)` las rehacen con `is_calculated = false` + `AttendanceCalculator::apply()` (el observer quita o crea la ausencia pendiente al cambiar el estado; incluye lo anterior si cambió fecha o sucursales), `impact()`/`describeImpact()` arman la vista previa. Lo llaman las acciones crear, editar, eliminar y eliminar en bloque de `HolidayResource`, y `HolidayCatalog::load()`/`copyFixed()`; **`delete_past` no recalcula a propósito**. El formulario (`changesAttendance()`: crear, o editar con cambio de fecha o sucursales) muestra el `Placeholder` de impacto y exige el `Toggle` `confirm_recalculation` (`accepted()`) si `recalculable > 0`; el conteo de empleados con turno (`resolveShiftDataFor()` por empleado) se cachea 60 s. `Holiday` es `Auditable` (`$auditInclude`: fecha, nombre, tipo y sucursales; `describeAuditValues()` arma el texto de la acción **Historial** de la tabla, vista `filament/holidays/history`); el listado abre en el año en curso con pestañas siguiente/anterior/Todos (conteo en una sola consulta, `ManageHolidays::getYearCounts()`) y exporta con `HolidaysExport` (por ids del listado filtrado); las acciones de encabezado llevan `->authorize()` (`view_any_holiday`/`create_holiday`/`delete_holiday`). Los feriados existentes siguen aplicando a todas (sin migración de datos). **Móviles, alta masiva y calendario (dic. 2026):** `HolidayCatalog::easter()`/`holyWeek()` calculan Jueves y Viernes Santo; `MovingHolidayService::missing($year)` lista los que faltan (Semana Santa con hasta `NOTICE_DAYS` = 60 de anticipación y, desde noviembre, el año siguiente sin móviles ni no laborables) y `holidays:notify-moving` (08:42) avisa con `MovingHolidaysMissingNotification` (`holidays.moving_missing`, `create_holiday`, sin repetir mientras haya uno sin leer del año). `HolidayBulkImport` (acción «Cargar varios» de `ManageHolidays`) interpreta `fecha;nombre;tipo;sucursales`, valida con `Holiday::conflictFor()` en la base y dentro de la lista, y aplica con recálculo (`HolidayService`); el calendario filtra por sucursal en el cliente (Alpine) y marca con borde los feriados de solo algunas sucursales.
- **Empresa en el listado:** la columna y el filtro de empresa solo se muestran con más de una empresa activa (`Company::active()->count() > 1`).
- **Horario de atención (`branches.watch_days/watch_from/watch_to`, mismos campos y semántica que los del terminal):** es el **horario de vigilancia por defecto** de sus terminales. `Terminal::watchConfig()` resuelve el efectivo —el propio si tiene alguno (`hasOwnWatchSchedule()`), si no el de la sucursal (`Branch::hasWatchSchedule()`), si no 24/7— y lo usan `isWithinWatchWindow()`, `watchScheduleLabel()` (agrega "(de la sucursal)" si lo hereda) e `idsOutsideWatchWindow()`; la lógica de días/rango que cruza medianoche vive una sola vez en `Terminal::windowContains()`/`windowLabel()`, compartida con la sucursal. Todo listado que muestre `connectivity_status` debe cargar `with('branch')` (como ya se hace con `withSyncTokenFlag()`), o la herencia agrega una consulta por terminal. Los campos del formulario son `TerminalResource::watchWindowFields($forBranch)`. `Branch::booted()` normaliza el horario al guardar (días únicos y ordenados, horas vacías a `null`). La migración `add_watch_schedule_to_branches_table` copia a la sucursal el horario de sus terminales **solo si todos comparten exactamente el mismo**; no toca los terminales, así que no cambia el comportamiento de ninguno. **Alcance:** solo alimenta el monitoreo de terminales; `attendance:check-missing` y el cálculo de asistencia no lo usan (siguen dependiendo del horario de cada empleado).

### Módulos de Departamentos y Cargos (`DepartmentResource`, `PositionResource`)

- **Estado activo/inactivo (`departments.is_active`, `positions.is_active`, default `true`):** `scopeActive()` y `scopeAssignable($keepId)` (activos, y en cargos también con departamento activo, **más** el valor ya asignado para que el select de edición no quede vacío —misma razón que en «`Select::relationship()` con `modifyQueryUsing`»—) se usan donde se **asigna**: departamento y cargo del formulario de contrato (`ContractResource` y `ContractsRelationManager`), el paso «Contrato» del alta de empleado, «Reporta a» y «Sucursales adicionales» del cargo y el destino de **Fusionar**. El organigrama oculta los cargos inactivos sin empleados (`OrgChartService`); filtros y reportes históricos los siguen mostrando.
- **Desactivar** se bloquea con contratos vigentes (`active` o `suspended`): `activeContractsCount()`/`deactivationBlockers()`, la acción compartida `OrgUnitStatusAction` (listado y detalle; se construye con la clase de acción de tabla o de página, exige `update` del modelo), el interruptor «Activo» del formulario (solo al editar, deshabilitado con la explicación) y, como red de seguridad, el hook `updating` del modelo (`DomainException`).
- **Datos del departamento y del cargo (nov. 2026):** `departments.manager_id` (responsable: empleado activo **de la misma empresa**, se busca en servidor y `Department::vacanciesCount()` suma las vacantes de los cargos activos **con plazas definidas**) y, en `positions`, `description`, `salary_min`/`salary_max` (mensual), `headcount` (plazas; null = sin límite), `is_managerial`, `overtime_allowed` (null = heredar) y `default_schedule_id`. **Rango salarial y plazas solo avisan:** `Position::salaryHint()`/`headcountHint()` (hint del salario mensual y del cargo en `ContractResource`, `ContractsRelationManager` y el paso «Contrato» del alta; el jornal no se compara) delegan en `salaryRangeWarning()`/`headcountWarning()`; **vacantes** = `headcount` − contratos vigentes (`vacanciesCount()`, null sin plazas). `overtime_allowed` alimenta el permiso de horas extra (ver «Permiso de horas extra»; `Position::overtimeAllowed()` es solo la lectura del propio cargo). `default_schedule_id` solo preselecciona en **Asignar horario** cuando no hay sugerencia por marcaciones; el alta no lo usa porque el horario se pide antes del cargo. Pendiente: mostrar las plazas libres en el organigrama, usar `is_managerial` para sugerir superior y el flujo del jefe.
- **Eliminar y cambiar de padre:** `deletionBlockers()` (cargos y contratos del departamento; contratos del cargo) bloquea eliminar —fila, edición, pestaña de Cargos del departamento y masivo— y deshabilita Empresa (departamento) o Departamento (cargo) al editar; el hook `deleting` es la red de seguridad. Para dejar de usarlos sin perder historial, **desactivar** es el camino; con contratos que mover, **Fusionar** (cargos).

**Búsqueda global (`PanelGlobalSearchProvider`, `AdminPanelProvider::globalSearch()`, atajos `ctrl+k`/`command+k`, debounce 300 ms):** reemplaza al proveedor por defecto (que recorre todos los recursos con `getGloballySearchableAttributes()`; ya no hay recursos que lo definan salvo `EmployeeResource`). Dos categorías: **Pantallas** (listados de recursos con `shouldRegisterNavigation()` y `canViewAny()`, y páginas con `canAccess()` que están en el menú o en el catálogo de reportes —`ReportsIndex::reportPages()`—; coincide si el nombre contiene todas las palabras escritas, sin tildes ni mayúsculas; tope `SCREEN_LIMIT` = 6) y **Empleados** (`EmployeeResource`: nombre, apellido y CI; desde `MIN_EMPLOYEE_LENGTH` = 2 caracteres, tope 8, activos primero y los inactivos al final con «(Inactivo)»; detalle CI, sucursal y estado; abre la ficha). Todo resultado respeta el permiso de su módulo. Agregar una categoría = un bloque en `getResults()`. Pendiente decidido: contratos, licencias, terminales y sucursales quedan fuera por ahora.

**Documentos del empleado (`Document`, `DocumentType`, `DocumentsRelationManager`):** `document_types` (por empresa: `name` único por empresa, `requires_expiry`, `is_active`; CRUD en `DocumentTypeResource`, grupo Catálogos, página `Manage`) y `documents` con `document_type_id` (nullOnDelete), `expires_at`, `disk`, `uploaded_by_id` y `expiring_notified_at`/`expired_notified_at`. **Los documentos nuevos van al disco privado** (`Document::PRIVATE_DISK` = `local`, `storage/app/private`) y se descargan por `documents.download` (`can:view,document`, `DocumentController`); los anteriores quedaron con `disk = 'public'` (columna con ese default) y siguen sirviéndose igual: nunca asumir el disco, usar `$document->disk`. `Document::expiryStatus()` (`none`/`valid`/`expiring`/`expired`) es la definición en PHP y `scopeExpired()`/`scopeExpiringWithin()` la de SQL: **mantener ambos en sincronía**. `GeneralSettings::$document_alert_days` (30, 0 apaga) y `documents:notify-expiring` (08:10): un `DocumentsExpiringNotification` (`document.expiring`) con los documentos de **empleados activos** que vencieron o vencen en la ventana, **una vez por documento y estado** (`expiring_notified_at`/`expired_notified_at`, que `Document::booted()` reinicia al cambiar `expires_at`; no se marcan si nadie tenía permiso). Permisos CRUD `document` y `document_type` (`PermissionSeeder`, RR.HH. en `RoleSeeder`); como el deploy no siembra permisos, la migración `seed_document_permissions` los crea y se los da a RR.HH. (en `testing` no hace nada: los tests los siembran). La pestaña la ve solo quien tiene `view_any_document`. En Macro (nov. 2026) había 1 documento, por eso no se hizo clasificación masiva de los existentes («Sin tipo»). Pendiente: documentos obligatorios por cargo («falta la cédula»), versionado de reemplazos y mover los públicos antiguos al disco privado.

**Datos sensibles de la ficha (`EmployeeOwnedPolicy`):** los modelos que cuelgan del empleado y **no tienen permisos propios** —`EmployeeAddress`, `EmployeeBankAccount`, `EmployeeChild`, `EmployeeDeduction`, `EmployeePerception`— tenían **cero policy** y, como el panel no usa `strictAuthorization`, sus pestañas quedaban abiertas a cualquiera que abriera la ficha. Ahora cada uno tiene una policy vacía que extiende `EmployeeOwnedPolicy` (`viewAny` = `view_any_employee`, `view` = `view_employee`, `create/update/delete` = `update_employee`; **un modelo nuevo bajo la ficha necesita su policy**, o queda abierto). Las acciones propias de las pestañas llevan `->authorize()`: Licencias `approve/reject_employee_leave` (también masivas), Vacaciones `update_vacation`, Contratos `create_contract`/`update_contract`/`suspend_contract`/`reactivate_contract`, Cuentas y «Asignar obligatorias» `update_employee`. **El salario exige `view_any_contract`** en la sección «Contrato», en el Reporte de Empleados (`EmployeeReportExport::canSeeSalary()`/`visibleColumns()`, que filtran columna de tabla, opciones del modal, Excel y PDF —**antes de encolar la exportación**, porque en el job no hay usuario—) y en el legajo (`LegajoPDFGenerator` pasa `showSalary`, que oculta tarifa y montos de percepciones/deducciones). La sección «Contrato Inicial» del alta y su `afterCreate()` exigen `create_contract`. `EmployeeSensitiveAccessTest`. Pendiente: documento no numérico para extranjeros (va con el rediseño del alta).

**Estado de empleados desde el listado (`EmployeeResource`):** activar exige contrato vigente (`Employee::activationBlocker()`, activo o suspendido; lo usan **Cambiar estado**, **Activar seleccionados** y la regla del campo Estado del formulario de edición; para quien ya tuvo contratos el camino es **Reingresar**). Las acciones masivas de estado **recorren los registros con `update()` por empleado** —un `Employee::whereIn()->update()` salta `EmployeeObserver` y dejaba abiertos horario, percepciones y deducciones de quien se desactivaba—. Las acciones personalizadas del recurso llevan `->authorize()` (`update_employee`; **Revocar sesión móvil** `update_employee_device`; adelanto automático masivo `update_contract`; importar y plantilla `create_employee`): `EmployeeStatusActionsTest`. **Listado (1.er corte del rediseño):** por defecto se ven Foto, Nombre (CI), Cargo (con la sucursal como descripción, sin badge), Ficha, Estado, Contacto y Celular; **Sucursal** aparte y **Marca desde el celular** quedan ocultas (siguen en el selector de columnas y en los filtros). **Ficha (2.º corte):** el encabezado de `ViewEmployee` deja **Reingresar** y **Editar** a la vista y agrupa **Crear usuario**, **Descargar Legajo**, **Habilitar celular** y, en rojo y al final, **Dar de baja** en el menú **Más acciones** (`ActionGroup`: una baja es poco frecuente y no debe quedar a un clic al lado de Editar); las secciones «Reconocimiento Facial» y «Marcación desde el celular» se unieron en **Marcación: rostro y celular** (se quitó el ícono duplicado de rostro; la fecha de vinculación va como `hint` del estado del celular, ya que `TextEntry` de infolist no tiene `description()`) y las fechas del sistema pasaron a la sección **Registro**; la **Protección de maternidad** solo se muestra si tiene valor (antes decía «No aplica» a todos). El título de la ficha es el nombre del empleado (`ViewEmployee::getTitle()`) y `Employee::getAvatarUrlAttribute()` genera el avatar con iniciales como SVG en un data URI (antes `ui-avatars.com`: no cargaba sin internet y enviaba los nombres a un tercero). **3.er corte:** «Contrato Activo» se separó en **Ubicación en la organización** (empresa, sucursal, cargo, departamento, reporta a, subordinados) y **Contrato** (antigüedad, tipo, salario, nómina, pago; ahí va también el aviso de «sin contrato activo»), en el orden Personales, Organización, Contrato, Marcación, Registro. **`EmployeeResource` partido (sin cambios visibles):** el recurso (~145 líneas) delega en `EmployeeResource\Schemas\EmployeeForm::configure()` (alta y edición, con los helpers `companyIdFromBranch()` y `ciDuplicateWarning()`), `EmployeeResource\Schemas\EmployeeInfolist::configure()` (ficha) y `EmployeeResource\Tables\EmployeeTable::configure()` (listado, filtros y acciones): **un cambio de formulario, ficha o listado se hace en esas clases, no en el recurso**. **Alta como asistente (`CreateEmployee` con `HasWizard`, `EmployeeForm::wizardSteps()`):** tres pasos —Datos básicos (CI, nombre, apellido, nacimiento y género obligatorios; estado civil y nacionalidad opcionales), Ubicación y horario (empresa y sucursal obligatorias, horario inicial opcional) y Contrato (opcional, solo con `create_contract`; sin él, aviso persistente al terminar)—. Foto, teléfono, correo, superior, maternidad y deducciones iniciales ya no se piden en el alta (`getSteps()` no los incluye): se completan editando, y `EmployeeObserver::created()` asigna todas las deducciones obligatorias (ya no hay selección ni se usa `$skipMandatoryDeductions` en el alta). **Los campos se definen una sola vez** en los métodos privados de `EmployeeForm` y los comparten `configure()` (edición completa) y `wizardSteps()`; el género sigue siendo obligatorio (decisión explícita). Si el contrato inicial no trae departamento se toma el del cargo (antes fallaba con `department_id` nulo). Pendiente: documento no numérico para extranjeros. **Edición:** el lugar de trabajo propio (lat/lng/radio) vive en su propia sección colapsada («Lugar de trabajo propio (opcional)», abierta si ya tiene datos), teléfono y correo comparten fila con igual ancho, y el encabezado de `EditEmployee` agrupa Enrolar y «Generar enlace de enrolamiento» en **Más acciones**; se quitó **Inactivar** (el estado se cambia con **Dar de baja** / **Reingresar** desde la ficha). El título es «Editar: {nombre}», **Protección de Maternidad** se abre sola con fecha cargada, la nacionalidad es un `Select` del catálogo `App\Support\Nationalities` (`optionsWith()` conserva un valor ajeno al catálogo), el campo **Empresa** se oculta con una sola empresa activa (sigue hidratándose: `$get('company_id')` funciona y las sucursales sin empresa elegida se limitan a empresas activas), «Reporta a» busca en servidor (`getSearchResultsUsing`, 50 resultados) y excluye al propio empleado y a sus subordinados (`ReportingLineService::descendantIds()`; `validate()` sigue siendo la red de seguridad), cambiar la sucursal con contrato vigente muestra un aviso (`hint`) y CI/correo duplicados tienen mensaje propio.

**Gestión de usuarios (`UserResource`, `UserAccountService`, `UserAccountActions`, `UserInviteAction`):** `users.is_active` (default true, también en `User::$attributes`; `canAccessPanel()` exige activo **y** con rol) y `User::lockoutBlocker($actor)` (no a uno mismo ni al último Super Admin activo: lo usan Desactivar y Eliminar). El listado tiene pestañas Todos/Activos/Inactivos/Sin rol (conteos en una sola consulta, `ManageUsers::getUserCounts()`), `getEloquentQuery()` precarga roles/ficha y trae `last_login_at` con `withMax('loginHistories', 'logged_in_at')`, y sin acciones masivas. `UserAccountService`: `deactivate()` cierra las sesiones (`UserSessionService::closeOthers($user, null)`), `sendPasswordLink()` usa el broker de Filament (`->passwordReset()` en `AdminPanelProvider`; requiere correo, devuelve false si falla y nunca lanza) e `invite()` crea el usuario con contraseña aleatoria y manda el enlace (si el correo falla el usuario queda creado). **Los roles solo los asigna un Super Admin** (también al invitar). Las acciones propias exigen `update_user`/`create_user` (no consultan la policy). Pendiente: 2FA con filament-breezy (segundo PR; obligatorio para Super Admin) y retención del historial de accesos.

**Perfil del usuario (`App\Filament\Pages\Auth\EditProfile`):** foto (`users.avatar_path`, `HasAvatar`), nombre y correo **solo lectura** (los cambia el Super Admin en `UserResource`: son la identidad de acceso y de auditoría), contraseña con `PasswordPolicy` (10 caracteres, mayúsculas, minúsculas y números; también en `UserResource`), `users.employee_id` opcional (ficha vinculada: cargo, sucursal, superior), roles y permisos en lectura, sesiones abiertas (`UserSessionService`, driver `database`: listar y cerrar las demás) e historial de accesos (`login_histories`, `RecordLogin` por el evento `Login`; una IP nueva avisa con `NewLoginLocationNotification`, clave `system.new_login_location`, obligatoria para todos). **Los listeners de `app/Listeners` se descubren solos: no registrarlos a mano con `Event::listen` (corren dos veces; `ReportMailFailure` tiene ese doble registro heredado).** Pendiente: 2FA (hay que decidir un paquete; obligatorio para Super Admin), retención del historial de accesos y búsqueda global.

**Aviso de sucursal sin marcaciones (dic. 2026):** `SilentBranchService::find()` reutiliza `LiveAttendanceMonitor::snapshot(['only_scheduled' => true])` y agrupa por sucursal: cuenta como «debía haber marcado» quien está en `missing`/`absent`/`working`/`on_break`/`finished`/`no_exit` (turno iniciado, sin permiso ni día libre) y como «marcó» quien está en `working`/`on_break`/`finished`/`no_exit`; una sucursal está en silencio con al menos `MIN_STARTED` = 3 personas con turno iniciado y `MAX_MARKED_RATIO` = 0,2 o menos que marcaron (un feriado no avisa). `attendance:notify-silent-branches [--dry-run]` (lunes a sábado 10:30, `SilentBranchesNotification`, clave `attendance.silent_branches`, `digestable: false`, permiso `view_any_attendance_day` **o** `update_terminal`, un aviso por usuario sin repetir mientras haya uno sin leer) lista las sucursales con cuántos marcaron y el estado de sus terminales. Caso real (Macro, dic. 2026): la sucursal Daniela pasó de 45–60 marcaciones por día a 2–6 desde el 24/11 porque una PC y un celular se sacaban el vínculo de un mismo terminal y nadie lo notó hasta el 1/12. Este aviso es la primera de cuatro capas de prevención; quedan por construir el cartel rojo en el propio terminal cuando no puede enviar, la alerta de cola atascada por solicitudes repetidas de otro equipo y el freno al mover un equipo entre terminales de la misma sucursal.

**Días especiales: temporal y lluvia (dic. 2026):** pedido de Macro para no contar como atraso las llegadas tarde de un día de temporal. `SpecialDay` (`special_days`: empresa, fecha, motivo, notas, `branch_ids` json —null = toda la empresa, un `setBranchIdsAttribute` normaliza `[]` a null—, `Auditable`) se carga en **Catálogos → Días especiales** (`SpecialDayResource`, `ManageSpecialDays`, permiso CRUD `special_day`, RR.HH. lo trae; la migración `seed_special_day_permissions` lo crea en producción). `SpecialDayService::forEmployee()` (`SpecialDay::scopeCoveringEmployee()`: empresa derivada de la sucursal del empleado, sin sucursales = toda la empresa) es la **única** consulta: `AttendanceCalculator::apply()` guarda `attendance_days.special_day_id` y `calculateAttendanceDetails()` deja `late_minutes` en 0 (**solo la llegada tarde**: la salida anticipada y las extras no cambian; la hora real de entrada se conserva). `SpecialDayService::recalculate()` rehace las jornadas ya calculadas de esa fecha (`is_calculated = false`, como «Recalcular → releer el horario») **omitiendo** las con `hasProtectedDecisions()` o dentro de una nómina (`isCoveredByPayroll()`) y la usan crear, editar (también la fecha anterior) y eliminar —el FK `special_day_id` es `nullOnDelete`—. La jornada muestra el motivo en la columna **Tardanza** y en el detalle. **Aviso `attendance.mass_lateness`:** `MassLatenessService::find()` agrupa por sucursal las jornadas de hoy con entrada y sin `special_day_id` (`MIN_LATE` = 4 personas tarde y `MIN_RATIO` = 0,4 de quienes marcaron) y descarta las sucursales con día especial cargado; `attendance:notify-mass-lateness` (cada hora a los :15 entre 08:00 y 12:00, lun–sáb) avisa a quienes ven asistencias, un aviso por usuario y por día (`data.date`), con acción para cargar el día especial. Pendiente decidido y no construido: cubrir también la salida anticipada, personas sueltas y un descarte masivo de llegadas tarde ya aprobadas.

**Cartel de marcaciones sin enviar (dic. 2026, capa 2 del caso Daniela):** `terminal/unsent-alert.js` (`describeUnsentAlert()` pura y `createUnsentAlert()` con dependencias inyectadas) muestra `#unsentAlert` (rojo, clases `battery-alert is-critical`) en cualquier pantalla cuando `countPendingEvents()` > 0 y el último latido exitoso (`terminal_meta.last_heartbeat_at`) es de hace `STALE_AFTER_MINUTES` = 15 o más, o nunca hubo uno; se revisa cada minuto, no se puede ocultar y nunca impide marcar. Pide avisar a soporte y no apagar ni limpiar el equipo. Este cambio toca JS: requiere build.

**Pendientes al pedir vínculo (dic. 2026, capa 3 del caso Daniela):** un equipo que perdió el vínculo recibe 401 en el latido y por eso el panel no se entera de sus marcaciones sin enviar. Al pedir un código, `terminal.js::showUnlinked()` suma `context.pending_events` (`countPendingEvents()`); `TerminalPairingController` lo valida, `terminal_pairing_requests.pending_events` lo guarda y aparece en la bitácora (`pairing_requested`, `link_lost`) y en el modal de aprobar (`TerminalPairingActions::describe()`), que avisa de no usar «Usar este equipo en este terminal» ni borrar datos antes. Este cambio toca JS: requiere build.

**La cola se envía en orden cronológico (dic. 2026):** `offline-shared/generic-db.js::getPendingEvents()` ordena por `recorded_at` (`created_at` desempata) porque el almacén `outbound_events` usa el UUID `client_event_id` como clave y `getAll()` lo devolvía mezclado; `submitInChunks` parte la cola en lotes de 200 y el servidor solo ordena dentro de cada lote, así que con una cola grande un descanso o una salida llegaba antes que su entrada y se rechazaba como `sync_conflict` (caso real Macro, sucursal Daniela: 131 de 330 marcaciones, todas en días con entrada). **Todo consumidor de la cola debe pasar por `getPendingEvents()`** (terminal y celular lo comparten). Cubierto por `terminal-offline/db.test.js`.

**Menú del panel (orden y agrupación):** grupos en `AdminPanelProvider::navigationGroups()` —Asistencias, Horarios y turnos, Terminales y dispositivos, Empleados, Licencias y vacaciones, Nóminas, Créditos, Organización, Catálogos, Configuración, Sistema, Ayuda— con todos colapsados salvo Asistencias y Empleados; el hook `filament.hooks.open-active-nav-group` abre el grupo de la página actual (Filament solo recuerda lo que el usuario cerró). Planificador, Horarios, Turnos y Patrones de rotación viven en el grupo **Horarios y turnos** (colapsado; nov. 2026: Asistencias tenía 9 entradas mezclando lo diario con la configuración de turnos); **Marcaciones** (`AttendanceEventResource`) no está en el menú (`$shouldRegisterNavigation = false`, se corrige desde la jornada) pero la búsqueda global la sigue ofreciendo (`PanelGlobalSearchProvider::HIDDEN_SEARCHABLE`: un recurso fuera del menú que deba encontrarse se agrega ahí); los catálogos (Percepciones, Deducciones, Plantillas de contratos, Feriados) en Catálogos; Licencias, Vacaciones y Balances de Vacaciones en **Licencias y vacaciones**, Empleados deja Empleados, Contratos y Amonestaciones, Aguinaldo y Liquidaciones se quedan en **Nóminas** (un grupo propio dependía del módulo opcional de aguinaldo y con el módulo apagado quedaba con un solo ítem de nombre equivocado), y **Sistema** (Salud del sistema y Visor de Logs, de Configuración) es el rincón de Soporte TI. En Terminales y dispositivos lo diario va primero (Terminales, Solicitudes, Fallos de marcación) y Modos de Marcación al final. **Los reportes ya no aparecen en el sidebar** (`$shouldRegisterNavigation = false`): los reúne `ReportsIndex` (slug `reportes`, sin grupo), con tarjetas que solo muestran los reportes que cada rol puede abrir (`canAccess()`); un reporte nuevo = agregarlo a `ReportsIndex::catalog()`. Un test (`NavigationLayoutTest`) exige un orden único por entrada dentro de su grupo. Insignias: rojo para lo que pide acción (Por resolver, Solicitudes de vinculación, Terminales), amarillo para lo que espera aprobación. **Menú superior opcional (nov. 2026):** cada usuario elige en **Mi perfil → Preferencias** entre barra lateral y menú superior (`users.navigation_layout`, `sidebar` de fábrica; el panel usa `->topNavigation(fn () => NavigationLayout::isTop())` y el perfil recarga al guardar). **Cada pantalla sigue declarando su grupo y orden de la barra lateral** (`$navigationGroup`/`$navigationSort`) y el trait `UsesNavigationLayout` (en todos los Resources y Pages con grupo: una pantalla nueva con grupo necesita el trait) los traduce con `App\Support\NavigationLayout::TOP_GROUPS` (grupo lateral → grupo superior + desplazamiento del orden), la **única** definición del formato superior: Asistencias (con Horarios y turnos), Terminales, Personal (Empleados y Licencias y vacaciones), Nómina (Nóminas y Créditos), Organización (con Catálogos), Administración (Configuración y Sistema) y Ayuda, 7 grupos (`MAX_TOP_GROUPS`) porque con Escritorio, Reportes y Mi equipo es lo que entra en 1280 px. Los grupos superiores se registran en `navigationGroups()` **intercalados** en el orden en que deben salir (Filament ordena por registro) y `filament/hooks/top-navigation-styles` compacta el menú (sin íconos, texto de 13 px) solo en ese formato. Un grupo lateral nuevo exige su fila en `TOP_GROUPS` (lo comprueba `NavigationLayoutTest`). Pendiente: valor por defecto que defina el Super Admin, barra compacta y favoritos.

**Salud del sistema y logs (Super Admin):** `SystemHealth` (Configuración, slug `salud-del-sistema`) usa `SystemHealthService::checks()` —programador (latido `Schedule::call` cada minuto en la caché `system:scheduler_last_run`, crítico a los 5 min), cola (`failed_jobs`/`jobs`), correo (`MailConfigurator::isEnabled()` + `MailFailedNotification` sin leer), disco (85 %/95 %) y logs (50 MB)—; **agregar un chequeo = un método privado y una línea en `checks()`**; cada uno pasa por `guard()` (una excepción se vuelve `danger`). `LogErrorAnalyzer` lee solo los últimos 5 MB de cada `laravel*.log`, agrupa errores por firma (`signature()`: sin números, uuids, rutas ni texto entre comillas) y explica los conocidos (`hints()`: agregar un patrón = una línea). `logs:notify-new-errors` (cada hora) avisa de firmas nuevas a los Super Admin (`NewErrorNotification`, `system.new_error`) y la primera corrida solo toma nota; `logs:rotate [--days=30 --max-mb=20 --dry-run]` (03:50) borra `laravel-*.log` viejos y recorta el resto. Carbon 3: `diffInMinutes` lleva signo (usar `$pasado->diffInMinutes(now())`). En Macro (nov. 2026) solo hay 2 Super Admin y un único acceso a `/logs` en el registro del servidor: el visor lo usa soporte, no los usuarios.

### Módulo de Roles y Permisos

Control de acceso vía `spatie/laravel-permission`. Cubre permisos CRUD por modelo (`PermissionSeeder`) y permisos de acciones de negocio — aprobar, rechazar, cerrar, desembolsar, exportar, etc. (`BusinessActionPermissionSeeder`) — para los 12 módulos con workflow real: Loan, Advance, MerchandiseWithdrawal, DisbursementBatch, Payroll, PayrollPeriod, Liquidación, Aguinaldo, AguinaldoPeriod, EmployeeLeave, Absence, Contract. Warning queda fuera (sin lifecycle). **No** cubre auditoría completa, que queda para un plan posterior (Plan 3).

**Patrón `BasePolicy`:** cada uno de los 33 modelos con Resource en Filament tiene una Policy real (`app/Policies/{Modelo}Policy.php`) que solo extiende `App\Policies\BasePolicy` — sin lógica propia. `BasePolicy` resuelve el nombre del permiso por convención a partir del nombre de la clase (`EmployeePolicy` → abilities `view_any_employee`, `view_employee`, `create_employee`, `update_employee`, `delete_employee`) y delega en `$user->can(...)`. Laravel descubre las Policies automáticamente por convención de nombres — no requieren registro manual.

**Catálogo de permisos (`PermissionSeeder`):** siembra `{ability}_{modelo}` para los 33 modelos × 5 abilities (`view_any`, `view`, `create`, `update`, `delete`). Las constantes `MODELS`, `ABILITIES`, `ABILITY_LABELS`, `MODEL_LABELS` y `GROUPS` (agrupación por módulo: Organización, Empleados, Asistencia, Nómina y Créditos, Configuración) son consumidas también por `RoleResource` para armar el formulario de permisos agrupados.

**4 roles iniciales (`RoleSeeder`):**
- **Super Admin** — bypassa cualquier chequeo de permiso vía `Gate::before` en `AppServiceProvider` (no se le sincronizan los ~165 permisos explícitamente).
- **RRHH** — CRUD sobre empleados, contratos, asistencia, permisos/licencias, amonestaciones, vacaciones, horarios, dispositivos, terminales y sucursales.
- **Contador/Nómina** — CRUD sobre nómina, préstamos, adelantos, retiros de mercadería, liquidación, aguinaldo, deducciones/percepciones y lotes bancarios; solo lectura sobre empleados y contratos.
- **Solo Lectura** — `view_any`/`view` sobre todos los 33 modelos, sin permisos de mutación.

`RoleSeeder` también asigna Super Admin a cualquier usuario existente sin rol (`User::doesntHave('roles')`), tanto en la primera siembra como en reejecuciones — útil para instalaciones que migran a este sistema.

**Permisos de acciones de negocio (`BusinessActionPermissionSeeder`):** convención `{accion}_{modelo}` (ej. `approve_loan`, `close_payroll_period`), un permiso por recurso+verbo — no por cada ocurrencia del botón en fila/header/bulk, que comparten el mismo permiso. Se agrega como `&& auth()->user()->can('{permiso}')` a la condición de estado ya existente en cada `->visible()`. Acciones puramente administrativas (cambiar método de pago, editar borrador, descargar un archivo ya generado) quedan cubiertas por los permisos CRUD de Plan 1 (`update_{modelo}`/`view_{modelo}`), sin permiso de negocio propio. `RoleResource` muestra los permisos de negocio junto a los CRUD de cada modelo, dentro del mismo `CheckboxList` agrupado por módulo — no en una sección aparte.

**Páginas, widgets y descargas piden permiso (no solo los Resources):** una `Page` de Filament **no** consulta la policy sola (`canAccess()` es `true` por defecto), y las rutas de `routes/web.php` solo tenían `auth`. Ahora cada página de reporte define `canAccess()` con `XResource::canViewAny()` del módulo que lee; Configuración de nómina, Configuración general y el visor de logs son solo Super Admin (`hasRole('Super Admin')`); los widgets del Escritorio definen `canView()` con el mismo criterio; y las rutas de PDF/Excel llevan `->middleware('can:view,{modelo}')` o `can:viewAny,App\\Models\\{Modelo}` (el middleware `can` resuelve la policy con el parámetro enlazado). `Gate::define('super-admin')` (en `AppServiceProvider`) sirve para `->middleware('can:super-admin')`. **Toda página, widget o ruta nueva que muestre datos debe llevar su guarda**; `PagePermissionsTest` cubre los casos principales.

**Mejoras del recurso de roles (nov. 2026):** `roles.description` (migración), `RoleResource::permissionOptions()` (permisos por módulo, lo usan el formulario con `searchable()->bulkToggleable()` y el detalle `ViewRole`), columnas **Usuarios** y **Descripción**, `RoleActions` (`duplicate`, `compare`, `createSuggested`), `SuggestedRoles` (catálogo de roles que se crean solo si faltan: Jefe de equipo, Supervisor de sucursal y Encargado de asistencia; `RoleSeeder` los incluye) y protecciones: `RoleResource::canEdit/canDelete` (Super Admin intocable, rol con usuarios no se borra) más los hooks `Role::updating/deleting` de `AppServiceProvider` (lanzan `DomainException`; en `deleting` se mira también el nombre original). Pseudo-modelo `team` (como `period`, sin CRUD) con los permisos `view_team` y `view_branch_team` de la futura página «Mi equipo».

**Rol sugerido «Soporte TI» y permiso `view_system_health` (nov. 2026):** pedido de Macro para una persona de soporte. `SuggestedRoles` suma **Soporte TI** (terminales con crear y editar, sucursales y dispositivos de empleados, enrolamiento facial, fallos de marcación, marcaciones y el **listado** de empleados —`view_any_employee`, sin `view_employee`—, y `view_system_health`; **no** `update_employee`: «Habilitar celular» sigue siendo de RR.HH.). `view_system_health` es un pseudo-modelo como `team` (`BusinessActionPermissionSeeder::ACTIONS['system_health']`, etiqueta y grupo «Configuración» en `PermissionSeeder`) y reemplaza al `hasRole('Super Admin')` de `SystemHealth::canAccess()` y `LogViewer::canAccess()`; el Super Admin lo tiene vía `Gate::before`. Configuración general y de nómina siguen solo para Super Admin. `RoleSeeder` incluye el rol (8 roles).

**Bloqueo de panel sin rol:** `User::canAccessPanel()` requiere al menos un rol asignado — un usuario recién creado sin rol no puede entrar a `/admin` hasta que se le asigne uno.

**UI de administración:** `RoleResource` (grupo Configuración, solo visible/editable para Super Admin) permite crear/editar roles marcando permisos agrupados por módulo en checkboxes; `UserResource` incorpora un selector de roles (`Select` múltiple sobre la relación `roles`) visible únicamente para Super Admin.

**Seeders:** `ProductionSeeder` y `DemoSeeder` siembran `PermissionSeeder` + `RoleSeeder` justo después de crear el usuario admin — así el admin queda con Super Admin automáticamente vía el mecanismo de "usuarios sin rol" de arriba. `DemoSeeder` trunca todo (usuarios incluidos) **menos `settings`**, que crean las migraciones de `database/settings`: truncarla dejaba la app sin `ModuleSettings` y caía con `MissingSettings`. **Demo con asistencia en vivo (nov. 2026):** `DemoSeeder` suma `DemoStaffSeeder` (completa hasta `TARGET_ACTIVE` = 40 empleados activos, con rostro —uno de cada 14 sin enrolar—, superior directo por sucursal y contratos por vencer / recién ingresados; corre justo después de `EmployeeSeeder` para que lo demás lo cubra), `DemoTerminalSeeder` (5 terminales marcados con `device_notes` = `DEMO:<estado>`: en línea, en pestaña, dormido con batería baja, sin cargador y sin vincular con una solicitud pendiente; responsable, horario de la sucursal con el sábado más corto, bitácora y `terminal_daily_stats` de 14 días; `refresh()` los pone al día), `DemoLiveAttendanceSeeder` (rehace el día de HOY respecto de la hora: a tiempo, tarde, en descanso, ya salieron, sin marcar, fallos de marcación y tres jornadas sin salida del último día laboral —ayer, o el viernes si hoy es lunes: el fin de semana no tiene jornadas presentes y antes el lunes quedaba «Por resolver» vacío—; determinista e idempotente: el perfil de cada empleado sale de su posición en la lista y **no** de su id, porque con el autoincremental corrido —como en una suite larga— el reparto cambiaba y el test «arma el día de hoy» fallaba en CI sin ningún «sin marcar») y `DemoUsersSeeder` (un usuario por rol `*@demo.nextup.com.py`: RRHH, Contador/Nómina, Jefe de equipo —vinculado al empleado con más personas a cargo—, Soporte TI y Solo Lectura, con la contraseña `DEMO_USERS_PASSWORD`, por defecto `DemoNominapp2026`). **Escenarios de lo construido (dic. 2026, PR 1 de 2):** `DemoScenariosSeeder` (se corre solo con `php artisan db:seed --class=DemoScenariosSeeder` sobre una demo ya desplegada o al final de `DemoSeeder`) **no trunca nada** y es idempotente (cada registro lleva `DemoScenariosSeeder::MARK` en notas o motivo y se salta si ya existe): `DemoCreditsSeeder` (préstamo entregado con 2 cuotas vencidas, préstamo y adelanto rechazados con motivo, 2 adelantos entregados sin descontar, catálogo de productos y retiros pendiente y aprobado), `DemoLeavesAndWarningsSeeder` (licencias pendiente, aprobada, rechazada y anulada; amonestaciones vigentes, con suspensión, sin firmar, un reincidente y una anulada), `DemoSettlementsSeeder` (liquidación calculada con 12 días sin cerrar y devengado de aguinaldo de enero a junio para 3 empleados) y `DemoPayrollReadinessSeeder` (cinco empleados «Caso» con CI 95000xx, uno por sección de Preparación de nómina). Toman empleados por posición (`DemoScenariosSeeder::employees()`) para no pisar a los de los seeders originales. Un caso nuevo = un método en el seeder del tema y su aserción en `DemoScenariosSeederTest`. **PR 2:** `DemoCalendarSeeder` (día especial de ayer en la primera sucursal, feriado «Aniversario de la sucursal (demo)» a 10 días solo para dos sucursales, pedidos de horas extra `pending_boss`, `pending_hr` y `approved`, y motivo de horas extra en hasta 6 jornadas con extras), `DemoPaymentsSeeder` (lote de adelantos `partially_confirmed` con 2 `BankRejection` sin resolver y una planilla de efectivo pendiente vía `CashPaymentSheetService::create()`) y `DemoBalancesSeeder` (embargo `EMB-DEMO` de 3.000.000 en cuotas de 500.000 y bono `BONO-DEMO` de 1.200.000 en cuotas de 400.000; las aplicaciones se enlazan a recibos ya existentes del empleado, sin recibos queda sin descontar). Todo con registros directos, sin generar nómina. Recorrido para presentar la demo: `docs/guia-demo.md`.

`demo:refresh [--force]` corre los dos de «hoy» y solo funciona con `APP_DEMO=true` (`config('app.demo')`); en ese caso el programador lo corre cada 10 minutos. **`DemoSeeder` completo trunca tablas (commit implícito en MySQL): las pruebas siembran las piezas por separado** (`DemoSeedingTest`).

### Módulo de Asistencia — Marcación Offline (Terminal y Dispositivo Personal)

Documento completo con arquitectura, decisiones y deuda técnica: **`docs/marcacion-offline.md`**. Resumen:

Dos dispositivos marcan asistencia por reconocimiento facial (face-api.js, 100% client-side), ambos con soporte offline vía PWA:
- **Terminal** (`Terminal`) — compartido por sucursal, cachea el descriptor de *todos* los empleados activos de esa sucursal. Provisión por enlace de un solo uso generado por un admin.
- **Dispositivo personal** (`Employee`) — individual, cachea *únicamente* el propio descriptor. Vinculación self-service en `/vincular-dispositivo` con CI + fecha de nacimiento (no es un factor de auth completo — el match facial sigue siendo el control real). Un dispositivo vinculado a la vez: vincular uno nuevo revoca el anterior y notifica a los admins.

**Auth:** un único guard `auth:sanctum` sirve tokens de `Terminal` (`ability: terminal:sync`) y `Employee` (`ability: mobile:sync`) — Sanctum resuelve el `tokenable` de forma polimórfica sin config adicional en `config/auth.php`. Ambos modelos usan `HasApiTokens` + `Illuminate\Auth\Authenticatable` (este último solo necesario para que `Sanctum::actingAs()` funcione en tests).

**Cliente offline:** IndexedDB (`resources/js/attendances/terminal-offline/` y `mobile-offline/`) + cola de eventos con `client_event_id` idempotente + service worker (`public/sw.js`) cacheando modelos/assets/shell. Las piezas mecánicamente idénticas entre terminal y mobile viven extraídas en `resources/js/attendances/offline-shared/`: `matcher.js` (matching facial completo, idéntico en ambos modos), `generic-db.js` (CRUD genérico de IndexedDB — metadata, cola de eventos, caché de estado, sync log; recibe el handle `db` ya abierto, no conoce `DB_NAME`), y `submit-in-chunks.js` (loop de batching de `flushQueue()`, 200 eventos por lote). El modelo de dominio (N empleados cacheados en terminal vs. 1 empleado implícito en mobile) **no** está unificado — cada `db.js`/`queue.js` mantiene su propio schema/`getDb()` y delega solo lo genérico. `sync.js` tampoco está unificado (endpoints, `TerminalAuthError`/`MobileAuthError` y forma de datos son genuinamente distintos entre los dos modos).

**Gotcha de orden de carga — `faceapi` es un global, no un import:** `face-api.js` se carga vía `<script defer src="js/face-api.min.js">` en `terminal.blade.php`/`mark.blade.php`, **separado** del entrypoint de Vite (`@vite(...)`, que Laravel emite como `<script type="module">`). Ambos tipos de script son "deferred" y HTML los ejecuta **en el orden en que aparecen en el documento** — si el `<script>` de face-api.min.js queda DESPUÉS del `@vite(...)` del JS de la vista (como estaba en `terminal.blade.php`), cualquier código que use `faceapi` **a nivel de módulo** (fuera de una función, evaluado al importar) revienta con `ReferenceError: faceapi is not defined` apenas carga la página — y como eso pasa antes de que se registre el listener de `DOMContentLoaded`, toda la inicialización queda muerta sin ningún error visible en pantalla (bug real en producción, detectado recién con humo manual en un terminal real — Vitest no lo detecta porque `resources/js/test-setup.js` stubea `faceapi` globalmente antes de cualquier import). **Regla:** construir cualquier `new faceapi.X(...)` de forma perezosa (dentro de una función, en el primer uso real), nunca en una `const` a nivel de módulo — ver el patrón en `resources/js/attendances/terminal/camera.js`/`idle-detection.js` (`getTinyOptions()`/`getLightOptions()`).

**Salida en pleno descanso (nov. 2026):** `allowedNextEventTypes('break_start')` devuelve `['break_end', 'check_out']` (antes solo `break_end`). Con la confirmación del terminal, quien había marcado «Inicio descanso» y se iba sin marcar el fin veía únicamente «Fin descanso» (antes se registraba sola y el siguiente toque ofrecía «Salida») y no podía salir: jornadas abiertas en `break_start` desde que se activó la confirmación (caso real en Macro). Un descanso sin cierre no se descuenta (`calculateBreakMinutes()` solo empareja inicio y fin). Mantener en sincronía `terminal-offline/queue.js` y `mobile-offline/queue.js`. Las jornadas ya abiertas se cierran con `attendance:close-open-shifts --break-as-exit`.

**Segundo turno el mismo día (varias entradas/salidas):** `AttendanceEvent::allowedNextEventTypes('check_out')` devuelve `['check_in']` (antes `[]`: la jornada quedaba cerrada y la segunda entrada se rechazaba como `sync_conflict`, por ejemplo con turnos consecutivos 07-15 y 15-23). Las **mismas máquinas de estado en JS** (`terminal-offline/queue.js`, `mobile-offline/queue.js`) deben mantenerse en sincronía. `AttendanceCalculator::resolveSegments()` empareja cada entrada con la salida siguiente: `total_hours` suma los tramos (la pausa entre turnos no cuenta), `check_in_time` es la primera entrada y `check_out_time` la última salida; con un tramo abierto (entrada tras una salida) el día queda incompleto (`check_out_time` y horas en `null`). Con una sola entrada y una sola salida se mantiene el cálculo anterior. `AttendanceEventObserver` recalcula al registrar un `check_in` sobre un día que ya tenía salida. **El terminal nunca registra sola la reentrada** (`identification-flow.js`: con `last_event === 'check_out'` muestra la selección de tipo en vez de auto-registrar el único evento permitido). Las horas del segundo turno cuentan como horas extra si superan `expected_hours` del horario, salvo que RR.HH. use la acción **Aceptar doble turno como jornada normal** (`AttendanceDayResource::getRegularShiftTableAction()`/`getRegularShiftAction()`): setea `attendance_days.second_shift_regular`, el calculador deja `extra_hours = 0` solo en días con más de un tramo (`$isReopened`), revoca `overtime_approved` y se puede deshacer; el cambio queda en la auditoría. El tope diario de horas extra sigue aplicando (el día queda con `overtime_limit_exceeded` para revisión). **Mínimo entre salida y nueva entrada:** `GeneralSettings::$attendance_min_reentry_minutes` (5 por defecto, 0 = sin mínimo); `AttendanceDay::filterAllowedByReentryGap()` quita `check_in` de lo permitido mientras no pase, tanto en `resolveForEvent()` (marcación en línea y sincronización offline) como en `currentStateFor()` (lo que ve el terminal); `AttendanceMarkFailure::approve()` lo omite (`enforceReentryGap: false`) porque es una decisión manual de un administrador. **Jornadas sin salida:** `AttendanceDay::scopeMissingCheckOut()` = jornadas anteriores a hoy cuyo último evento (por `recorded_at`, `id`) es `check_in`/`break_start`/`break_end` — desde el día siguiente al turno, para no confundir un turno nocturno de hoy en curso; la usan el filtro **Sin salida registrada** de `AttendanceDayResource` y `attendance:notify-open-shifts` (campanita diaria 08:52 a quienes tienen `view_any_attendance_day`; un resumen por usuario, no se repite mientras el anterior esté sin leer; ventana de 30 días; incluye `closable_count`, las jornadas que `OpenShiftCloser::evaluate()` podría cerrar —propuesta diaria que RR.HH. aprueba en bloque, nunca se cierra sola—; `OpenShiftsPendingNotification` con enlace al listado filtrado). **Cierre en bloque (`OpenShiftCloser`, acción masiva `close_open_shifts` de `AttendanceDayResource`, permiso `update_attendance_event`):** agrega a cada jornada seleccionada como salida la hora de `expected_check_out` (del día siguiente si el turno cruza medianoche, o sea `expected_check_out <= expected_check_in`) usando `AttendanceEventCorrectionService::apply()` —queda `source = manual` y se recalcula—; omite y cuenta por motivo (`getSkipLabels()`) las jornadas en `break_start` (hay que decidir cómo cerrarlas), sin `expected_check_out`, con salida esperada anterior a la última marcación, con la primera entrada a más de `OpenShiftCloser::MAX_ENTRY_DEVIATION_MINUTES` = 180 min del inicio del horario (`SKIP_ENTRY_FAR_FROM_SHIFT`: suele ser la salida del turno anterior marcada como entrada; se compara también contra el día anterior y el siguiente por los turnos nocturnos), dentro de una nómina generada del empleado, o con extras/tardanza aprobadas, `manual_adjustment` o `second_shift_regular` (las mismas protecciones que `ScheduleAssignmentService::recalculateDays()`). La hora propuesta es la del horario, no la real. **Descartar marcaciones de prueba (`UnscheduledDayDiscarder`, acción masiva `discard_unscheduled_days`, permiso `delete_attendance_day`):** elimina jornadas que siguen cumpliendo `NO_EXPECTED_SHIFT_SQL` junto con sus marcaciones; omite las de nómina generada o con aprobaciones/ajustes (`getSkipLabels()`); reutiliza `OpenShiftCloser::isPayrollLocked()`. **Mínimo entrada→salida y límite nocturno:** `GeneralSettings::$attendance_min_exit_minutes` (2, 0 = sin mínimo; `filterAllowedByExitGap()` quita `check_out` mientras no pase desde un `check_in`) y `$attendance_overnight_max_hours` (16, 0 = sin límite; `isWithinOvernightLimit()`: la jornada abierta de AYER solo recibe/ofrece la salida si su última marcación es de hace menos horas). Ambos se saltan con `enforceReentryGap: false` (aprobación manual de conflictos) y se editan en Configuración General → Configuración Laboral. Sin el límite, una jornada abierta de hace ~24 h seguía aceptando una segunda salida (caso real: dos salidas seguidas y 23,79 h). **Mínimo de reentrada y turno nocturno:** `resolveForEvent()`/`currentStateFor()` aplican `filterAllowedByReentryGap()` con la última salida de AYER cuando hoy no tiene eventos (una salida nocturna se cuelga de la jornada anterior; sin esto una entrada en el mismo minuto abría una jornada fantasma). Una **salida huérfana** (jornada abierta a 2+ días: `resolveForEvent()` solo mira 1 día atrás, a propósito) sigue siendo un `sync_conflict`, pero `AttendanceDay::staleOpenDayConflictInfo()` anota en su `metadata` (`open_day_id`, `open_day_date`) y en el mensaje la jornada vieja abierta (búsqueda de hasta `STALE_OPEN_LOOKBACK_DAYS` = 7 días); `AttendanceMarkFailureResource` la muestra en la sección **Jornada abierta anterior**. RR.HH. corrige a mano la jornada vieja (agrega la salida) y después resuelve el conflicto: no hay auto-corrección. **Listado de Asistencias (`ListAttendanceDays`):** abre en la pestaña `attention` (**Requieren atención** = `AttendanceDay::scopeNeedsAttention()`: sin salida OR tardanza por aprobar OR extras por aprobar, **solo de los últimos `ATTENTION_WINDOW_DAYS` = 30 días** para que el historial sin resolver no tape lo urgente (lo más viejo queda en Todos/Incompletos); un doble turno aceptado como jornada normal no cuenta como extra pendiente) y tiene `yesterday`/`today` además de las anteriores. **Las condiciones viven una sola vez en el modelo** (`missingCheckOutSql()`, `PENDING_TARDINESS_SQL`, `PENDING_OVERTIME_SQL`, `lastEventTypeSql()`) y las reutilizan scopes, contadores de pestañas (una sola consulta `getTabs()`) y la columna **Pendiente** (`attentionReasons()`, que lee `last_event_type` si el listado lo trajo con `selectRaw` para evitar N+1). Agregar un motivo de atención = tocar solo esas piezas. **Jornada sin horario esperado:** `AttendanceDay::NO_EXPECTED_SHIFT_SQL` (calculada, con `check_in_time` y `expected_check_in` nulo) cubre tanto al empleado sin horario como al que trabaja un día libre de su horario; entra en `scopeNeedsAttention()`, en el contador de la pestaña, en `attentionReasons()` ("Sin horario ese día"), en la tarjeta `no_expected_shift` de la bandeja y en el aviso del modal de **Cerrar Planilla** (`ViewPayrollPeriod`, sin bloquear). Marcar entrada y salida **no depende del horario**: sin horario solo desaparece el inicio de descanso (`filterAllowedByBreakSchedule()`), no se calculan tardanza ni extras y `attendance:check-missing` no genera ausencias; `attendance:notify-no-schedule` (campanita diaria 08:55 a quienes tienen `update_schedule`, resumen por usuario sin repetir mientras esté sin leer, `EmployeesWithoutScheduleNotification`) cubre ese hueco reutilizando `Employee::scopeWithoutSchedule()`. Una jornada resuelta sale de la pestaña: para deshacer una aprobación se abre **Todos** (los tests de acciones usan `->set('activeTab', 'all')`). **Bandeja "Por resolver" (`AttendanceInbox`, Page en el grupo Asistencias, slug `por-resolver`):** tarjetas con contador y fecha más antigua por tipo de pendiente (sin salida, tardanzas, extras, ausencias `pending`, fallos de marcación `pending`) que enlazan a la lista ya filtrada (`activeTab` y `tableFilters` viajan por URL); no resuelve nada por sí misma. `AttendanceInboxService::sections()` arma todo y reutiliza las condiciones de `AttendanceDay` (`missingCheckOutSql()`, `PENDING_*_SQL`, ventana `attentionWindowStart()`); cada sección solo aparece si `Resource::canViewAny()` del módulo es verdadero, y la insignia del menú suma los visibles. Agregar un tipo de pendiente = una entrada más en `sections()`. Acciones de fila: botón de solo ícono **Corregir marcaciones** (`AttendanceDayResource::getFixEventsTableAction()`; `->iconButton()` con tooltip (junto a las columnas visibles por defecto —**Sucursal**, **Estado** y **Horas trabajadas** van ocultas— hace que las acciones entren sin scroll horizontal a 1280–1440 px), requiere `update_attendance_event`; un `Repeater` con las marcaciones del día que `AttendanceEventCorrectionService::apply()` concilia en una transacción —elimina las quitadas, actualiza las cambiadas y crea las nuevas con `source = manual`— y recalcula la jornada una sola vez; valida no-futuro, ventana de la fecha del día + `MAX_DAYS_AFTER` = 1 día y secuencia con `AttendanceEvent::allowedNextEventTypes()`, y ante un error no toca nada) y dos menús: **Aprobar** (extras, doble turno, tardanza) y **Más** (ajustar, recalcular, exportar). En tests de esa acción, `setTableActionData()` mezcla por índice con el `fill` del `mountUsing`: usar las claves uuid del Repeater (`mountedTableActionsData.0.events`).

**Tolerancias (`GeneralSettings`):** `attendance_late_tolerance_minutes` (5) y `attendance_overtime_tolerance_minutes` (15), en Configuración General → Configuración Laboral. `AttendanceCalculator::calculateLateMinutes()` devuelve 0 si el atraso no supera la tolerancia y, pasada, **todos** los minutos; `calculateExtraHours()` devuelve 0 si el tiempo sobre `expected_hours` no supera la suya y, pasada, todo. Solo afectan lo que se calcule desde entonces (las jornadas ya calculadas conservan sus valores hasta recalcular). 0 = comportamiento anterior. Plan de horas extra (decidido, por etapas): B permiso Heredar/Sí/No por empleado, cargo, sucursal y empresa con extra «no autorizada» (se registra igual); C confirmación al salir con motivo de una lista (terminal y celular); D pedido previo con campo «Jefe directo» (sugerido del organigrama), rol de Jefe en el panel y aprobación del jefe y luego de RR.HH. **Jornadas viejas con extras o tardanza dentro de la tolerancia:** una jornada ya calculada conserva sus valores, así que quedan «extras» de 5–15 min por aprobar (caso Macro, nov. 2026: 810 de 1.640 extras pendientes eran ≤15 min con tolerancia de 15). `attendance:reapply-tolerance [--days=N] [--dry-run]` las recalcula con las horas esperadas guardadas (no relee el horario) y omite jornadas con `hasProtectedDecisions()` o con nómina generada; informa cuántas extras y tardanzas quedan en 0 y cuántas cambian de estado. **Atrasos de horas:** `attendance:review-long-lates [--min=60] [--days=N]` (solo lectura) lista a quienes tienen atrasos pendientes mayores a `--min` con su horario fijo vigente (`getScheduleForDate()`), la entrada esperada guardada y a qué hora entran de verdad: un atraso de 6 u 8 horas es casi siempre un horario mal asignado, no una tardanza (en Macro, 55 personas con más de 60 min en nov. 2026). **Sucursal que nunca marcó en el sistema:** `attendance:discard-branch-backlog --branch= --reason= [--until= --user= --dry-run]` deja en limpio sus pendientes —excluye del cálculo (`excluded_from_calculation`) las jornadas con tardanza, extras, sin salida o sin horario por revisar, y justifica con el motivo las ausencias `pending`— solo dentro de la ventana de «Requieren atención» y hasta `--until` (por defecto ayer); omite períodos con nómina y jornadas con aprobaciones o ajustes manuales. Sin descuentos ni pagos; las marcaciones se conservan y la exclusión se deshace por jornada. **Descartar extras y tardanza (sin pago ni descuento):** `attendance_days.overtime_dismissed_at` y `tardiness_dismissed_at` (timestamps; `PENDING_OVERTIME_SQL`/`PENDING_TARDINESS_SQL` y `attentionReasons()` los excluyen, así que salen de «Por resolver», «Requieren atención» y los contadores; **ni `ExtraHourCalculator` ni `AbsencePenaltyCalculator` los miran**: solo pagan/descuentan lo aprobado). Acciones masivas `dismiss_overtime`/`dismiss_tardiness` de `AttendanceDayResource` (`AttendanceDayActions`, `canManageDays()`, omiten nómina) y comandos `attendance:dismiss-pending --overtime --tardiness --before=AAAA-MM-DD [--dry-run]` (anteriores a la fecha, sin aprobar ni borrar) y `absences:justify-pending --until= --reason= [--dry-run]` (justifica con nota, jamás marca injustificadas). **Aprobar** una jornada descartada sigue siendo posible. Caso Macro (nov. 2026): Laboratorio (24 mensuales) casi no usó el sistema —marcaban solo al irse, la «entrada» quedaba a las 17:30— y se limpió antes de instalar su terminal.

**Permiso de horas extra (nov. 2026, etapa B del plan):** `overtime_allowed` nullable (null = hereda) en `employees`, `positions`, `branches` y `companies` más `GeneralSettings::$attendance_overtime_allowed_default` (true: no cambia lo que había). `Employee::overtimeAllowedSource()`/`canWorkOvertime()` resuelven empleado → **cargo** (contrato vigente) → sucursal → empresa → general, con la misma cadena que `mobileMarkingSource()` (sin scope SQL: solo se evalúa por jornada). `AttendanceCalculator` marca `attendance_days.overtime_unauthorized` cuando hay extra y el empleado no está autorizado: las horas **se registran igual**, pero `PENDING_OVERTIME_SQL`/`attentionReasons()` las excluyen (salen de «Por resolver» y «Requieren atención»), `overtimeRangeCandidates()` las cuenta como `unauthorized` y la aprobación masiva las omite; la aprobación individual sigue disponible y su modal advierte. Filtro «Horas extra no autorizadas» y descripción en la columna **Hrs Extra** de Asistencias; selector compartido `OvertimeAllowedFields` (empleado, sucursal, empresa y cargo). Solo rige para lo que se calcule desde entonces (como las tolerancias). Pendiente de las etapas siguientes: D (pedido previo y aprobación del jefe); la C (motivo al salir) ya está construida, ver «Motivo de las horas extra».

**Pedido previo de horas extra (nov. 2026, etapa D2):** `OvertimeRequest` (tabla `overtime_requests`, `Auditable`): empleado, rango `date_from`–`date_to`, `max_hours` por día, ventana opcional `time_from`/`time_to`, motivo del catálogo, estado `pending_boss` → `pending_hr` → `approved` / `rejected` / `cancelled` / `expired`. **Toda la regla vive en `OvertimeRequestService`** (`create`, `bossApprove`, `hrApprove`, `reject`, `cancel`, `cancellationBlocker`, `expireStale`): RR.HH. (permiso `approve_overtime_request`) crea el pedido ya `approved` y puede cargar fechas pasadas; un jefe (empleado dentro de `TeamScopeService::employeeIds()`) lo deja `pending_hr` (su pedido es su aprobación); el paso `pending_boss` existe para el pedido del empleado (D3). Validaciones: activo, `max_hours` entre 0,25 y `overtime_max_daily_hours`, ventana completa, hasta 32 días, anticipación mínima `GeneralSettings::$attendance_overtime_request_min_notice_hours` solo para no-RR.HH., sin superposición con otro pedido vivo. **Efecto en `AttendanceCalculator::applyOvertimeAuthorization()`:** con un pedido aprobado que cubre la fecha (`OvertimeRequest::scopeCovering`) la jornada guarda `attendance_days.overtime_request_id`, queda autorizada y, **solo la primera vez que se vincula** (para que un recálculo no re-apruebe lo que RR.HH. revocó), se aprueba sola si `extra_hours` ≤ `max_hours`, sin `overtime_limit_exceeded` y dentro de la ventana (`time_to` + tolerancia de horas extra; solo ventanas que no cruzan medianoche); sin pedido, `overtime_unauthorized` = sin permiso **o** `Employee::overtimeRequestRequired()`. «Exigir pedido previo» (`overtime_request_required`, nullable) sigue la misma cadena empleado → cargo → sucursal → empresa → `attendance_overtime_request_required_default` (`overtimeRequestRequiredSource()`; selector `OvertimeAllowedFields::requestSelect()` en los cuatro formularios y en «Horas extra»). Pantallas: `OvertimeRequestResource` (Asistencias, slug `pedidos-horas-extra`, solo lectura salvo la acción «Pedir horas extra»; pestañas por estado en una consulta, insignia con los `pending_hr`) y la tabla de pedidos del equipo en «Mi equipo» (ahora `HasTable`); las acciones son `OvertimeRequestActions` (pedir/aprobar/rechazar/cancelar, con la clase de acción de tabla o de página). Avisos: `OvertimeRequestNotification` (`hr`/`result`, claves `overtime.request_hr|result`; **un tipo nuevo = entrada en el catálogo y en la lista de ese test**) y el resumen diario `approvals.pending` suma los `pending_hr`. `overtime:expire-requests` (00:10) vence los pendientes con fecha pasada. Permisos: modelo `overtime_request` (CRUD) y `approve|reject|cancel_overtime_request` (RR.HH. los trae; la migración `seed_overtime_request_permissions` los crea en producción). **Gotcha:** en `Tab::modifyQueryUsing()` y similares el parámetro de tipo `Builder` se inyecta **por nombre**: llamarlo `$query` (con otro nombre Filament resuelve un `Builder` vacío del contenedor y `getModel()` queda en null). **D3 (nov. 2026):** el empleado pide desde `/marcar` (`MobileOvertimeRequestController`: `GET/POST api/v1/mobile/overtime-requests`; modal `mark/overtime-request-modal.js`, requiere red) con `OvertimeRequestService::createForEmployee()`: `pending_boss` si `Employee::bossUsers()` no está vacío (usuarios con `employee_id` = `reports_to_id`), si no `pending_hr`; `overtime_requests.requested_by_employee_id` (el empleado no tiene usuario: `requesterName()` arma «Nombre (empleado)») y `regularization` (pedido de las horas extra **de hoy** ya hechas, sin anticipación; `validate()` recibe un modo `hr|boss|employee`). Tras una salida con horas extra (`state.offerRegularization`, se arma en `askOvertimeReason()`), `returnToSplash()` llama a `offerOvertimeRegularization()` si `covered_today` es false. **Ajustes nuevos en «Horas extra»:** `attendance_overtime_request_auto_approve_hours` (`qualifiesForAutoApproval()`: la aprobación del jefe —o el pedido del jefe— de hasta X h/día queda `approved` con `auto_approved`, sin RR.HH.), `attendance_overtime_request_boss_escalation_hours` (`overtime:escalate-requests`, cada hora: `pending_boss` viejos → `pending_hr` con `escalated_at` y aviso a RR.HH.) y `attendance_overtime_weekly_alert_hours`/`monthly_alert_hours` (`OvertimeAccumulationService::exceeding()` suma `extra_hours` de la semana/mes en curso sin descartadas ni doble turno aceptado; `overtime:notify-accumulation`, 08:20, avisa con `OvertimeAccumulationNotification`, clave `overtime.accumulation`, `digestable: false`, a RR.HH. —todas las filas— y a cada jefe —su equipo, `rowsFor()`— sin repetir mientras haya uno sin leer). Avisos nuevos: `overtime.request_boss` (kind `boss` de `OvertimeRequestNotification`) y el resumen `approvals.pending` suma `overtime_boss` por usuario (pedidos `pending_boss` de su equipo; un `view_team` sin permiso de aprobar también lo recibe). Sin pedido, `Employee::overtimeRequestRequired()` sigue marcando la jornada como no autorizada. Pendiente: pedido del empleado desde el terminal (no se hizo a propósito: el terminal es compartido).

**Página «Horas extra» (nov. 2026, etapa D1):** `App\Filament\Pages\OvertimeSettings` (Configuración → Horas extra, slug `configuracion-horas-extra`, solo Super Admin) es un único formulario que guarda **dos** ajustes: de `PayrollSettings` los multiplicadores y los topes diario/semanal, y de `GeneralSettings` la tolerancia de horas extra, el permiso por defecto, el motivo obligatorio, la espera del selector y el catálogo de motivos (Repeater sin borrar, solo desactivar). `normalizeReasons()` asigna la clave estable (slug del nombre, sin colisiones) a los motivos nuevos y rechaza un catálogo sin motivos activos o con nombres repetidos. Esos campos se **quitaron** de Configuración de Nómina y Configuración General (que ya no los muestran). **Gotcha:** el parser de PHPDoc de Spatie Settings falla con tipos de forma (`array{key: string}`) en el `@var` de una propiedad: documentar la forma en prosa. Pendiente de la entrega siguiente: D3 (ver «Pedido previo de horas extra»).

**Motivo de las horas extra (nov. 2026, etapa C del plan):** al marcar una **salida** pasada la hora de salida del horario más `attendance_overtime_tolerance_minutes`, el terminal y el celular piden un motivo del **catálogo editable** `GeneralSettings::$attendance_overtime_reasons` (lista de `{key, label, active}`; se edita en «Horas extra» y la migración de ajustes lo siembra con `AttendanceEvent::DEFAULT_OVERTIME_REASONS`; `AttendanceEvent::overtimeReasonCatalog()` lo normaliza, `getOvertimeReasonOptions()` devuelve solo los activos, `sanitizeOvertimeReason()` y `overtimeReasonLabel()` aceptan también los desactivados —un motivo **no se elimina**, se desactiva, para que el historial lo siga mostrando; «Sin motivo» si falta). **No bloquea salvo que `attendance_overtime_reason_required` esté encendido:** sin elección en `attendance_overtime_reason_timeout_seconds` (20 s de fábrica, 5–120) la salida se registra igual con motivo null; con el motivo obligatorio el selector no vence (`ask(reasons, {required, seconds})`) y la salida espera. El latido manda `config.overtime_reason_required` y `config.overtime_reason_timeout_seconds` y `sync.js` los guarda en el meta (`getOvertimeContext()`/`getOvertimeConfig()` los devuelven como `reasonRequired`/`reasonTimeoutSeconds`). Cliente: `offline-shared/overtime-reason.js` (`shouldAskOvertimeReason()`, pura: solo `check_out`, con horario y lista, pasada la tolerancia y hasta 12 h —`MAX_OVERTIME_WINDOW_MINUTES`—, turnos que cruzan medianoche por el camino corto) y `overtime-reason-prompt.js` (selector con botones y cuenta regresiva, DOM inyectable para probar sin navegador; etiquetas con `textContent`). Terminal: `mark-registration.js::registerMark()` es el **único** punto que pregunta (`setOvertimeReasonAsker()`, lo registra `terminal.js`; usa `queue.js::getOvertimeContext()`), pantalla `#overtimeReasonScreen` (`components/attendance/terminal-overtime-reason.blade.php`); celular: modal `#overtimeReasonModal` en `mark.blade.php` y `askOvertimeReason()` de `mark.js` (`state.expectedCheckOut`, `mobile-offline/queue.js::getOvertimeConfig()`). La lista y la tolerancia **viajan en el latido** (`config.overtime_reasons` y `config.overtime_tolerance_minutes`, terminal y celular) y se guardan en el meta del dispositivo, así funciona offline; sin ellas no se pregunta. La cola lleva `overtime_reason` por evento y ambos servicios de sincronización (`AttendanceEventSyncService`, `MobileEventSyncService`) lo **sanean** con `AttendanceEvent::sanitizeOvertimeReason()` (uno inválido nunca descarta la marcación) y lo guardan en `attendance_events.overtime_reason` y, con `AttendanceDay::rememberOvertimeReason()` (`saveQuietly`, no pisa con null), en `attendance_days.overtime_reason`. Panel: motivo en el modal de **Aprobar** (`buildOvertimeModalDescription()`), detalle del día, columna oculta y filtro **Motivo de horas extra** (incluye «Sin motivo») en Asistencias, y columna «Motivo HE» en el Excel de detalle (`OvertimeReportDetailExport`) y el PDF de horas extra. Solo informa: no cambia la aprobación ni el pago. Este cambio toca JS y CSS: requiere build. Pendiente de la etapa D: pedido previo y aprobación del jefe.

**Cierre automático y aviso del mismo día (`GeneralSettings`, hora configurable):** `attendance_auto_close_enabled` (apagado por defecto) + `attendance_auto_close_time` (05:30) y `attendance_no_exit_notice_enabled` (encendido) + `attendance_no_exit_notice_time` (21:30), en Configuración General → Configuración Laboral. `routes/console.php` los programa con `everyMinute()->when(ConfiguredTime::isDue(...))` (se evalúa en el programador, sin lanzar un proceso por minuto; sin ajustes devuelve false). `attendance:auto-close-open-shifts` (`--dry-run`, `--force`) cierra con `OpenShiftCloser::closeBest()` las jornadas abiertas de los últimos `AutoCloseOpenShifts::LOOKBACK_DAYS` = 7 días —la hora del horario, o el inicio de descanso/fin de descanso cercano a la salida (`STRATEGY_BREAK_AS_EXIT`/`STRATEGY_LAST_MARK`)—, respeta nómina y decisiones de RR.HH. y avisa con `OpenShiftsAutoClosedNotification` (`attendance.auto_closed`). `attendance:notify-no-exit-today` toma del Monitor en vivo a quienes están en `no_exit` y avisa con `NoExitTodayNotification` (`attendance.no_exit_today`, no se repite mientras haya uno sin leer). Ambos avisos son `digestable: false` en el catálogo.

**Monitor en vivo (`AttendanceLiveMonitor`, Page slug `monitor-en-vivo`, grupo Asistencias, primera del grupo):** foto de hoy con polling `wire:poll.20s.visible`; solo consulta. Todo el armado vive en `LiveAttendanceMonitor::snapshot($filters)` (empresa, sucursal, departamento, `only_scheduled`, búsqueda y `state`): 5 consultas fijas (empleados, jornadas de hoy, eventos de esas jornadas, jornadas y eventos de ayer, ausencias de hoy) más el horario esperado **solo de quien no tiene jornada hoy** (`AttendanceCalculator::resolveShiftDataFor()` con `Cache::remember` de `SHIFT_CACHE_SECONDS` = 300 s, clave `live-monitor:shift:{id}:{fecha}` —los tests la fijan a mano—). Estados en `LiveAttendanceMonitor::states()` (orden = prioridad de la lista): `missing` (turno ya empezado y sin marcación), `absent` (`Absence` pending/unjustified o día `absent`), `no_exit` («Sin salida»: la última marcación de hoy sigue abierta y pasó `NO_EXIT_GRACE_MINUTES` = 60 de la hora de salida del horario —`shiftEnd()`, del día siguiente si cruza medianoche—; no aplica a un turno de ayer abierto, ese sigue «en turno» hasta el límite nocturno; genera una alerta `no_exit`), `on_break`, `working`, `upcoming`, `finished`, `on_leave` (ausencia justificada, `on_leave`, vacaciones o excluido) y `no_shift`. Un turno nocturno de ayer sigue «en turno» mientras su último evento esté abierto y dentro de `attendance_overnight_max_hours`. «Con retraso» (`late`) y «Presentes» (`present`) son condiciones, no estados (`matchesStateFilter()`). Alertas: `missing`, descanso largo (`LONG_BREAK_MINUTES` = 60) y `outside_radius`, más terminales `stale`. Modo pantalla grande por URL (`?pantalla=1`, oculta `.fi-sidebar`/`.fi-topbar`). Acceso: `AttendanceDayResource::canViewAny()`. Agregar un estado = una entrada en `states()` y su rama en `buildRow()`. **Diseño (nov. 2026):** la vista usa estilos propios (clases `lm-*` con las variables de color de Filament, tema claro y oscuro) y no utilidades de Tailwind de grilla, que el panel no compila (por eso las tarjetas salían apiladas); en una vista con bloques `@php … @endphp` no usar `@php(...)` en línea **antes** de ellos (Blade empareja el primero con el `@endphp` siguiente y rompe la compilación). `snapshot()` devuelve además `terminals` (activos del alcance con su conectividad: la franja roja avisa de los caídos, porque un equipo caído hace que lo «sin marcar» de esa sucursal no sea real) y `branches` (presentes, sin marcar, ausentes, última marcación y terminales por sucursal, calculado con las filas antes del filtro de estado y ordenado con lo que pide acción primero); `offline_terminals` cuenta los `stale` del alcance. La lista puede agruparse por sucursal (`?agrupar=1`, propiedad `$grouped`) y el modo pantalla grande oculta los filtros.

**Mi equipo (`MyTeam`, Page slug `mi-equipo`, sin grupo, orden 0):** foto de hoy de las personas a cargo del usuario, solo consulta (polling 30 s). `TeamScopeService::employeeIds($user)` define el alcance a partir de `users.employee_id`: `view_team` = subordinados directos e indirectos por `employees.reports_to_id` (BFS con tope `MAX_DEPTH` = 20, a prueba de ciclos) y `view_branch_team` = además el personal **activo** de su sucursal; nunca incluye al propio usuario y sin ficha vinculada no hay equipo (la página lo explica). Reutiliza `LiveAttendanceMonitor::snapshot()` con el filtro nuevo `employee_ids` (`whereIn`; **un array vacío no trae a nadie**, no «todos»); no enlaza a la ficha mensual porque el jefe no tiene `view_any_attendance_day`. `canAccess()` = alguno de los dos permisos (Super Admin por `Gate::before`). Pendiente decidido: aprobar licencias/extras desde ahí (flujo del jefe), licencias próximas, pendientes y alertas de contrato/documentos del equipo.

**Ficha mensual del empleado (`EmployeeMonthSheet`, Page slug `ficha-mensual`, `?employee=&month=Y-m`, fuera del menú):** solo consulta; se abre con el botón de solo ícono `view_month` de cada fila de Asistencias (`AttendanceDayResource::getMonthSheetTableAction()`, en el mes de la jornada) y cada día con jornada enlaza a su `ViewAttendanceDay`. `EmployeeMonthSheetService::build()` arma el mes con **una sola consulta** (`selectRaw(lastEventTypeSql())` para que `attentionReasons()` no consulte por día) y calcula las celdas y los totales; el estado de cada día sale de `AttendanceDay::sheetState()` y sus etiquetas/colores de `getSheetStateLabels()/getSheetStateColors()` (agregar un estado = tocar solo ahí). Días futuros = `upcoming` (vacíos) y pasados sin jornada = `no_record`. Acceso con `AttendanceDayResource::canViewAny()`; mes inválido cae al mes en curso y un empleado inexistente da 404. **La vista usa estilos inline y variables de Filament (`rgba(var(--success-500), .1)`), no clases Tailwind propias:** el panel solo trae las clases ya compiladas en su CSS (p. ej. `xl:grid-cols-3` no existía) — ver `employee-month-sheet.blade.php`.

**Asignación de horarios (`ScheduleAssignmentActions`):** "sin horario" se define una sola vez en `Employee::scopeWithoutSchedule()` (sin asignación vigente en `employee_schedule_assignments`, sin `employees.schedule_id` legacy, sin patrón rotativo vigente y sin turnos puntuales del Planificador —`shift_overrides`— en los últimos `Employee::PLANNED_SHIFT_LOOKBACK_DAYS` = 14 días o a futuro: `AttendanceCalculator` los resuelve antes que el horario fijo, así que quien se planifica turno por turno no está "sin horario"); lo usan el filtro **Sin horario asignado** de `EmployeeResource`, la tarjeta `no_schedule` de `AttendanceInboxService` (sección sin fecha: `section()` acepta `null` como columna de fecha) y el aviso `getSubheading()` de `ListAttendanceDays`. Asignar desde Empleados (fila `assign_schedule` y masiva `assign_schedule_bulk`) y desde el horario comparten `periodFields()` (**Rige desde**, **Hasta**, notas) y la vigencia de `ScheduleAssignmentService::assign()`: una fecha futura cierra el horario actual el día anterior; `apply()` omite inactivos y a quien ya tiene ese horario en esa fecha. Permiso: `update_schedule` (sin permiso de negocio nuevo). **Recalcular hacia atrás:** el cálculo normal de `AttendanceCalculator::apply()` conserva las horas esperadas guardadas (`calculateAttendanceDetails()` solo las resuelve con `is_calculated = false`), así que ni "Recalcular" tomaba el horario nuevo; la opción `recalculate` de `periodFields()` llama a `ScheduleAssignmentService::recalculateDays()`, que pone `is_calculated = false` antes de aplicar y omite jornadas con extras/tardanza aprobadas, `manual_adjustment`, `second_shift_regular` o dentro de un período con nómina del empleado; `ScheduleAssignmentActions::recalculateAssigned()` avisa los conteos.

**Horario sugerido (`ScheduleSuggestionService`):** la acción de fila `assign_schedule` de `ScheduleAssignmentActions` preselecciona (`fillForm`) y explica en el `modalDescription` el horario cuyos días activos mejor coinciden con la entrada y salida reales de las últimas `LOOKBACK_DAYS` = 30 jornadas completas del empleado (mínimo `MIN_DAYS` = 3, desvío promedio máximo `MAX_AVG_DEVIATION_MINUTES` = 60; un día trabajado que el horario tiene libre penaliza `DAY_OFF_PENALTY_MINUTES`). Nunca asigna por sí solo.

**Textos del formulario de horarios (nov. 2026):** sin voseo ni ayudas que repiten la etiqueta (nombre, descripción), el tipo de jornada sugiere según las horas y el título de edición es «Editar: {nombre}». **Crear y editar (nov. 2026):** el formulario pone Nombre y Tipo en una fila, Descripción debajo y el interruptor «Activo» al final; muestra el resumen semanal y las horas netas de cada día (`Schedule::netHoursFromState()`, que parsea con Carbon porque el estado del `TimePicker` llega como fecha y hora completas; `formatHours()`), el aviso «Empleados afectados» al editar (`currentAssignmentsCount()`) y la acción por día **Copiar a otros días** (`ScheduleResource::copyDayAction()`, `extraItemActions` del repeater; solo cambia el estado del formulario y reemplaza los descansos de los días destino). El nombre solo pone en mayúscula la primera letra (`ScheduleResource::capitalizeName()`; antes cada palabra: «Turno De La Mañana»). «Crear y crear otro» y «Cancelar» ya vienen en `CreateRecord`. En tests el componente de la acción se llama `days` (no `data.days`).

**Turnos (`ShiftTemplateResource`, slug `turnos`, nov. 2026; antes «Plantillas de turno»):** mismo molde que Horarios. `ShiftTemplate` es `Auditable` (`$auditInclude` con empresa, nombre, jornada, color, franco, horas, descanso, notas y estado) y su pestaña «Historial de cambios» usa `formatAuditFieldsForPresentation()`. **Uso:** `patternIdsUsing()` filtra en PHP los `rotation_patterns.sequence` de la empresa (el JSON puede guardar ids como número o texto) y alimenta la relación `rotationPatterns()`; los turnos puntuales son `overrides()` (`shift_overrides`, FK `restrictOnDelete`). `deactivationBlockers()` = patrones **activos** + turnos puntuales de hoy en adelante; `deletionBlockers()` = cualquier patrón o turno puntual (el historial no se pierde): **Eliminar solo aparece en Editar si nunca se usó**, y los hooks `updating`/`deleting` del modelo lanzan `DomainException`. Acción compartida `ShiftTemplateStatusAction` (listado y detalle, `update` por policy), masivas `deactivate_bulk`/`activate_bulk` (`ShiftTemplateResource::changeStatusBulk()`), `duplicateAction()` (`ShiftTemplate::duplicate()`, no copia el uso) y `ViewShiftTemplate` con «Más acciones»; pestañas del detalle `RotationPatternsRelationManager`, `OverridesRelationManager` y `AuditsRelationManager`. **Formulario:** `Empresa` solo con más de una empresa activa (con una, `CreateShiftTemplate` la asigna), no editable con el turno en uso; nombre único **por empresa** (sin índice en la base) con mensaje propio y solo la primera letra en mayúscula; resumen de horas netas en vivo y `scheduleSummary()` («07:00–15:00 · 7 h netas», «Franco») en el listado, que abre en Activos. La búsqueda global suma la categoría **Turnos** y `ShiftTemplateResource::canManage()` (`update_shift_template`) protege lo que la policy no consulta. El selector de turnos de los patrones y el Planificador ya filtran `is_active`.

**Patrones de rotación y Planificador (nov. 2026, mismo molde que Turnos):** `RotationPattern` es `Auditable` (`$auditInclude` con empresa, nombre, descripción, secuencia y estado; el formateador muestra la secuencia con los nombres de los turnos), con `deactivationBlockers()` = asignaciones vigentes o futuras (`currentAssignmentsCount()`: sin fin o con fin posterior a hoy), `deletionBlockers()` = cualquier asignación y hooks `updating`/`deleting` (`DomainException`). **Una sola definición de «vigente»:** `currentEmployees()` y la columna «Empleados vigentes» usan `valid_until` nulo o posterior a hoy, y `RotationService::closeActive()` adelanta también una asignación con fin posterior (antes solo cerraba las abiertas); **Remover** (fila y masivo del RM de empleados) pregunta «Tiene este patrón hasta» (inclusivo, hoy por defecto). `RotationPattern::cycleSummary()`/`cycleDays()` arman el resumen («5 Mañana, 2 Franco · 7 días») y la vista `filament/rotation-patterns/cycle-table` con una consulta de turnos (`shiftsFor()`; el listado la cachea en `shiftMap()`). Acción compartida `RotationPatternStatusAction`, masivas `changeStatusBulk()`, `ViewRotationPattern` con «Más acciones», pestañas `EmployeesRelationManager` (columna «Hasta», `->authorize()` con `RotationPatternResource::canManage()` = `update_rotation_pattern`), `AssignmentsRelationManager` (historial, `RotationAssignment::status()`) y `AuditsRelationManager`; empresa solo con más de una activa, nombre único por empresa y búsqueda global «Patrones de rotación». **Turnos:** el listado suma «Usado en» (`ShiftTemplate::usageMap()`, dos consultas) y el filtro «Sin uso»; el franco no exige tipo de jornada y el formulario sugiere la jornada según las horas (`suggestShiftTypeFor()`, solo ayuda). **Planificador:** `ShiftPlannerPage` pasa `canEdit` (`update_schedule`) a la app Vue (sin permiso: sin «+», sin arrastrar y modal de consulta); `ShiftPlannerController::storeOverride()` rechaza con 422 un empleado inactivo, un turno inactivo o de otra empresa (antes el selector ofrecía turnos de todas las empresas porque el endpoint no devolvía `company_id`); la app Vue ya no escribe en la celda la respuesta de un error (`postOverride()` revisa `res.ok` y muestra el mensaje); `data()` admite `employee_id` (lo usa «Restaurar ciclo»), devuelve `net_minutes` e `is_active` (columna «Horas» por empleado en el rango visible y marca «inactivo»). **`ShiftOverride` es `Auditable`** (`RotationService::removeOverride()` borra modelo por modelo para que quede el evento): el historial se ve con la acción «Historial» de la pestaña «Turnos puntuales» del turno (`filament/shift-overrides/history`; un turno puntual restaurado ya no figura en esa lista, pero su evento queda en `audits`). El drag & drop **copia** el turno al destino (no intercambia). **Ampliaciones (nov. 2026):** la lógica del Planificador vive en `ShiftPlanService` (`employees()` con filtros empresa/sucursal/cargo/patrón/alcance con o sin patrón, `plan()` con `conflicts()` —vacaciones y licencias aprobadas, solo avisan— y `coverage`, `copyWeek()` con vista previa que omite pasado, turnos inactivos, otra empresa y empleados inactivos); endpoints `shift-planner.export` (`ShiftPlanExport`, máx. 62 días) y `shift-planner.copy-week`. Turnos suma `ShiftTemplatesExport`, `SUGGESTED_COLORS` y vista previa del color; patrones suman `duplicate()`, `RotationAssignmentsExport` y «Rige desde/Hasta» al asignar (una fecha futura cierra la anterior el día previo). **El modal del Planificador se teletransporta a `body`: las variables `--sp-*` se definen también en `.sp-modal-overlay`** (si no, queda transparente). Este cambio toca JS y CSS: requiere build.

**Permisos, acciones masivas y búsqueda de Horarios (nov. 2026):** las acciones propias —**Asignar a Empleados** del listado, **Asignar**, **Remover** (fila y masivo) de la pestaña de empleados— no consultaban la policy y las veía cualquier usuario con acceso de lectura: ahora llevan `->authorize()` con `ScheduleResource::canManageAssignments()` (`update_schedule`, sin permiso de negocio nuevo) y los **Exportar** con `view_any_schedule`; `ScheduleDeactivationTest` fija el caso con un rol de solo lectura. El listado suma las acciones masivas **Desactivar/Activar seleccionados** (`ScheduleResource::changeStatusBulk()`: omite los ya en ese estado y, al desactivar, los de `deactivationBlockers()`, e informa conteos) y `PanelGlobalSearchProvider` ofrece la categoría **Horarios** (`ScheduleResource::getGlobalSearchResults()`, detalle con jornada y «Inactivo»). Las rotaciones recibieron la misma corrección (ver «Patrones de rotación y Planificador»).

**Eliminar solo si no tiene uso y plural de los avisos (catálogos, nov. 2026):** Empresas, Sucursales, Departamentos, Cargos y Horarios ocultan **Eliminar** (`->visible(fn () => $record->deletionBlockers() === [])`, en las páginas de edición y en las filas de Cargos y de la pestaña Sucursales de Empresa) cuando tienen algo asociado; queda **Desactivar**. El `before()` con `halt()`, las acciones masivas y el hook `deleting` del modelo siguen como red de seguridad. Las claves de `deletionBlockers()` son `"singular|plural"` y `App\Support\BlockerSummary::format()` arma la frase con la concordancia correcta («1 terminal», «2 terminales»): un motivo nuevo = una clave con ambas formas. Pendiente decidido: inventario de los registros operativos que hoy permiten eliminar (marcaciones, ausencias, vacaciones, préstamos, nómina…) para decidir cuáles deben bloquear según el estado.

**Catálogo de horarios (`ScheduleResource`):** el nombre es único (`unique(ignoreRecord: true)` en el formulario; **sin índice en la base** porque bar777 ya tenía nombres repetidos que RR.HH. debe depurar). `Schedule::suggestShiftType()` sugiere el tipo de jornada según los días activos y la franja de `payroll.shift_boundaries` (sin horas nocturnas = diurno; algún día con `NIGHT_SHIFT_THRESHOLD_MINUTES` = 210 nocturnos = nocturno; resto mixto) y se muestra como texto de ayuda, no se aplica sola; el formulario avisa con `FEW_ACTIVE_DAYS` = 2 o menos días activos (señal de un turno partido en varios horarios por día). `Schedule::duplicate()` copia días y descansos construyendo la copia solo con los campos propios (un `replicate()` arrastraba los `*_count` que agrega el listado); la acción `ScheduleResource::duplicateAction()` se construye con la clase de acción de tabla o de página (permiso `create_schedule`). `Schedule::deletionBlockers()` impide eliminar horarios con asignaciones —vigentes o históricas— o usados como `employees.schedule_id`: el hook `deleting` lanza `DomainException` y `EditSchedule` avisa con `halt()`. **Desactivar en vez de eliminar (`schedules.is_active`, default true; caso Bar777, nov. 2026):** quitar a un empleado solo cierra su asignación (`valid_until` = hoy), y `deletionBlockers()` cuenta también las finalizadas (la FK es `cascadeOnDelete`: borrar el horario se llevaría el historial), así que un horario que alguna vez tuvo a alguien no se podía eliminar y la pestaña «Empleados» (solo vigentes) decía que no había nadie. Ahora `Schedule::scopeActive()`/`scopeAssignable($keepId)` se usan donde se **asigna** (acción Asignar horario, horario inicial del alta, horario sugerido del cargo, `ScheduleSuggestionService`), `deactivationBlockers()` bloquea con asignaciones que siguen rigiendo después de hoy (`currentAssignmentsCount()`: sin fin o con fin posterior a hoy; **Remover** deja `valid_until` = hoy y por eso ya no bloquea; `Schedule::currentEmployees()` usa el mismo criterio —`valid_until` nulo o posterior a hoy—, así que quien termina hoy sale de «Empleados Asignados», del contador y del export, y queda en el historial. **Remover** (fila y masivo) pide «Tiene este horario hasta» —hoy por defecto, inclusive, o una fecha futura que programa el cambio— y `ScheduleAssignmentService::closeActive()` también adelanta una asignación con fin posterior) o empleados con `employees.schedule_id`, **no** con las finalizadas, la acción compartida `ScheduleStatusAction` (listado y detalle) y el interruptor del formulario lo aplican y el hook `updating` es la red de seguridad (`DomainException`). **Detalle del horario (`ViewSchedule`, nov. 2026):** `resolveRecord()` precarga `days.breaks` y `currentEmployees` (`withCount`); el encabezado deja **Editar** a la vista y agrupa **Duplicar** y **Desactivar** (rojo, al final) en «Más acciones», igual que la ficha del empleado. Resumen en «Información General» con `Schedule::weeklySummary()`/`weeklySummaryLabel()` (días con turno y horas netas por semana, descansos descontados), `crossesMidnight()` (también `ScheduleDay::crossesMidnight()`: salida igual o anterior a la entrada) y el conteo de empleados vigentes; «Configuración de Días» es la vista `filament/schedules/days-table` (una fila por día, **Libre** si no tiene turno), con estilos inline y colores neutros porque el panel no compila clases Tailwind propias y debe verse igual en claro y oscuro. **Pestañas del detalle (nov. 2026):** `EmployeesRelationManager` suma la columna **Hasta** (`assignment_end_date`, el fin programado de **Remover**), filtros por cargo y departamento (vía el contrato vigente) y oculta **Empresa** con una sola empresa activa; `PositionsRelationManager` (solo lectura, `Schedule::positions()` = `positions.default_schedule_id`); `AuditsRelationManager` («Historial de cambios»). **`Schedule` es `Auditable`** (`$auditInclude`: nombre, descripción, tipo y estado); los días y descansos los reescribe el repeater del formulario, así que `EditSchedule::beforeSave()/afterSave()` toman `daysSummary()` antes y después y `recordDaysAudit()` registra **un solo evento personalizado** (`AuditCustom`) con solo los días que cambiaron (sin cambios no registra nada). Los tests corren en consola: `config(['audit.console' => true])`. `AssignmentsRelationManager` suma filtros por empleado y por período (`period`: tuvo el horario en algún momento entre dos fechas), notas visibles y **Exportar** (`ScheduleAssignmentsExport`, respeta filtros por ids). El listado abre en la pestaña **Activos** (pestañas Activos/Inactivos/Todos con conteo en una sola consulta; antes un filtro **Estado**), muestra el **Resumen semanal** (`weeklySummaryLabel()`, con «Cruza la medianoche»; precarga `days.breaks`), deja **Asignar a Empleados** a la vista y agrupa Duplicar y Desactivar, **Exportar** respeta pestaña, filtros y búsqueda (`SchedulesExport($ids)`) y el modal de asignar usa `ScheduleResource::assignableEmployees()` (etiqueta «— hoy: {horario}», sin emoji, sucursales activas y conteo de disponibles) y `AssignmentsRelationManager` (solo lectura, «Historial de asignaciones», `EmployeeScheduleAssignment::status()` = `active`/`upcoming`/`ended`) muestra todo lo que cuenta `deletionBlockers()`; `deletionBlockersSummary()` sugiere desactivar cuando solo queda historial.

**Listado de Fallos de marcación (`ListAttendanceMarkFailures`):** abre en la pestaña `review` = `AttendanceMarkFailure::scopePendingToReview()` (pendientes que no son rostro no reconocido); `faces` = `scopePendingUnrecognizedFaces()` (`UNRECOGNIZED_FACE_TYPES`: `face_no_match`/`face_ambiguous`, sin empleado, no aprobables) con la acción de encabezado `dismiss_unrecognized_faces` (descarta en bloque solo esos, `update_attendance_mark_failure`); contadores de `review`/`faces`/`all`/`terminal`/`mobile` en una sola consulta agregada, `getFailureCounts()`; por defecto muestra Fecha/hora, Tipo, Empleado, Evento intentado, **Qué hacer** (`AttendanceMarkFailure::getNextStepHint()`) y Revisión, y deja ocultas Modo, Sucursal, Mensaje e IP. Acciones masivas `approve_bulk` (aprueba solo los `canBeResolved()` con el tipo/hora originales, sin ajustes) y `dismiss_bulk` (solo los pendientes), ambas con permiso `update_attendance_mark_failure` y con conteo de procesados/omitidos; **Aprobar** y **Descartar** individuales también exigen `update_attendance_mark_failure` (`AttendanceMarkFailureResource::canResolve()`, un solo punto para fila, detalle y masivas; `getApproveAction()`/`getDismissAction()` reciben la clase de acción de tabla o de página: el detalle usa `Filament\Actions\Action`, antes lanzaba error 500 por usar la de tabla). Misma regla, sin permiso de negocio propio, para **Revocar** dispositivo de empleado (`update_employee_device`) y **Desvincular dispositivo** de terminal (`update_terminal`, tabla y detalle); RR.HH. ya tiene CRUD sobre los tres módulos. La tarjeta de **Por resolver** cuenta solo los de `review` y enlaza a `?activeTab=review`.

**Marcaciones (`AttendanceEventResource`):** la edición de una marcación (esta pantalla y `EventsRelationManager`) pasa por `AttendanceEventCorrectionService::applySingle()`: valida la secuencia y el no-futuro del día completo, marca `source = manual` y recalcula (antes dejaba cambiar tipo y hora sin validar, p. ej. un `break_end` sin `break_start`; guardar sin cambios es un no-op). Sigue siendo el historial global de todas las marcaciones (filtros, edición y eliminación por fila); cada fila tiene **Ver jornada** (`view_day`, enlace a `AttendanceDayResource` `view`, visible solo con `AttendanceDayResource::canViewAny()` y si la marcación tiene `attendance_day_id`) para pasar al día y corregirlo con **Corregir marcaciones**. No se agregó edición masiva aquí: la corrección conjunta vive en el listado de Asistencias.

**Marcaciones repetidas y exclusión de jornadas:** `AttendanceEvent::isRepeatOf()` (ventana `REPEAT_WINDOW_SECONDS` = 60) hace que `AttendanceEventSyncService` y `MobileEventSyncService` devuelvan `duplicate` —sin `AttendanceMarkFailure`— cuando llega un evento del mismo tipo que el último y casi a la misma hora. `attendance:check-missing` omite (`branchCannotMark()`) empleados cuya sucursal tiene terminales activos pero ninguno vinculado (día de instalación) y que no tienen celular vinculado; sin terminales registrados se mantiene el comportamiento anterior. **Excluir del cálculo:** `attendance_days.excluded_from_calculation` + `exclusion_reason` (acción de fila `exclude_from_calculation` en el menú **Más**, permiso `update_attendance_day`, bloqueada si hay nómina): `AttendanceCalculator::apply()` deja el día en `on_leave` sin tardanza/extras, `missingCheckOutSql()` y `NO_EXPECTED_SHIFT_SQL` lo ignoran, y `OpenShiftCloser`/`UnscheduledDayDiscarder`/`ScheduleAssignmentService` lo tratan como protegido. El listado incluye estos días (`status = present OR excluded`) y tiene la pestaña **Excluidos del cálculo**.

**Permisos y nómina en `AttendanceDayResource`:** las acciones personalizadas de Filament **no consultan la policy**: aprobar/revocar HE y tardanza, doble turno, ajustar y registrar HE, calcular, aprobar HE del período y las masivas llevan `->authorize(fn () => self::canManageDays())` (`update_attendance_day`). Todo cambio sobre una jornada pasa por `blockedByPayroll()` (reutiliza `OpenShiftCloser::isPayrollLocked()`; en masivas se resuelve un solo `OpenShiftCloser` y se cuentan las omitidas con `lockedSuffix()`), incluida `EditAttendanceDay` (`beforeSave()` y borrar). **Aprobar HE del período** ya no hace `update()` masivo (salteaba la auditoría): `overtimeRangeCandidates()` separa lo aprobable de lo que exige revisión individual (tope legal, doble turno sin decidir, nómina generada) y aprueba con `save()`. Una acción nueva que modifique asistencia debe llevar ambas protecciones. **Las acciones de jornada viven en `App\Filament\Actions\AttendanceDayActions`** (se construye con `forTable()` o `forPage()`, mismo patrón que `AbsenceActions`; las masivas son estáticas): los `getXxxTableAction()`/`getXxxAction()` del Resource son envoltorios finos, así que cambiar una acción es tocar un solo lugar. **"Recalcular" no relee el horario** (una jornada calculada conserva sus horas esperadas): el interruptor **Volver a leer el horario vigente** (fila, encabezado y masiva) pone `is_calculated = false` antes de aplicar, salvo que `AttendanceDay::hasProtectedDecisions()` (aprobaciones, ajuste manual, doble turno aceptado o exclusión; lo reutilizan `OpenShiftCloser`, `UnscheduledDayDiscarder` y `ScheduleAssignmentService`). El buscador del listado busca por nombre, apellido, nombre completo y CI; el filtro de fechas usa `where('date', ...)` (sargable, no `whereDate`); `status` entró en `$auditInclude` para que un cambio de estado quede en el historial.

**Conflictos de sync:** si un evento offline ya no es válido al sincronizar (otro origen registró algo mientras el dispositivo estaba desconectado), se rechaza puntualmente y se registra en `AttendanceMarkFailure` (`failure_type: sync_conflict`) — nunca se descarta silenciosamente. Un admin lo revisa en `AttendanceMarkFailureResource`: **aprobar** (reconstruye el evento, revalidando la secuencia contra el estado *actual*) o **descartar**. **El terminal no conserva esos conflictos:** cuando el servidor responde `status: conflict` (secuencia inválida), `terminal-offline/queue.js::onQueuedEventConflict()` quita el evento de la cola local (`submitInChunks` pasa el resultado completo como tercer argumento de `onConflict`); antes quedaba marcado `conflict` para siempre y el cartel «N marcaciones requieren revisión» no se iba nunca, sin que nadie en el terminal pudiera resolverlo (RR.HH. ya lo tiene en `AttendanceMarkFailure`). Solo los `rejected` (payload inválido, empleado no encontrado) siguen contando como conflicto local. `purgeLegacyConflicts()` limpia **una sola vez** por dispositivo (`terminal_meta.legacy_conflicts_purged`) los conflictos viejos ya guardados. El modo móvil no cambió (tiene su propio descarte manual).

**Una salida de otro día no cuenta sin conexión (`offline-shared/stale-state.js`):** sin conexión el terminal y el celular resuelven el estado con el último que el servidor confirmó, y una jornada cerrada (`check_out`) **solo bloquea la entrada de ese mismo día**: `isClosedStateFromAnotherDay(cached, today)` la descarta si su fecha local (`last_event_at`, o `shift_date` en cachés viejos; sin ninguna fecha también se descarta) no es hoy, y el empleado queda con «Entrada» disponible. Sin esto, un equipo sin conexión por la mañana mostraba «¡Hasta mañana!» (`dayComplete`) a todos los que se habían ido ayer (caso real en Macro, nov. 2026: el terminal se apagó sin cargador, los equipos de reemplazo no se vincularon y todos veían esa pantalla). `terminal-offline/queue.js::resolveEmployeeStatus()` la aplica junto al descarte de jornada abierta vieja (`isOpenStateStale`) y `mobile-offline/queue.js::resolveOwnStatus()` ahora también: el celular guarda `shift_date` y `last_event_at` en su caché (el servidor informa `last_event_at` en `MobileStatusController`) pero **todavía no descarta jornadas abiertas viejas** como el terminal (no tiene `overnight_max_hours` en su meta). La pantalla `dayComplete` sigue saliendo para quien ya marcó su salida hoy y no tiene entrada disponible por la regla de reentrada.

**Gotcha al probar con empleados de test — fallback de "jornada nocturna abierta" (`AttendanceDay::resolveForEvent()`):** cuando la jornada de HOY de un empleado ya está completa (sin eventos permitidos), el resolver cae a revisar si la jornada de AYER quedó abierta (sin `check_out`) y, si la transición pedida es válida ahí, le cuelga el evento a ESA jornada vieja en vez de rechazarlo — pensado para turnos nocturnos reales que cruzan medianoche, funciona por diseño. **Efecto secundario al hacer pruebas repetidas con el mismo empleado de test:** si ese empleado tiene una jornada vieja sin cerrar de una prueba anterior (ej. un `check_in` de `/marcar` de hace días, nunca cerrado), una marcación de "Salida" que ya no aplica a hoy puede terminar attachada a esa jornada vieja — en el listado de `AttendanceEventResource` da la impresión de "dos Salidas el mismo día" cuando en realidad son de dos `attendance_day_id` distintos. No es un bug — hay que revisar `attendance_day_id` de cada evento (o el campo `date` de su `AttendanceDay`) para diagnosticar, no asumir duplicado. Cerrar/limpiar las jornadas de prueba viejas del empleado evita la confusión.

**Reconocimiento facial:** `face_threshold` (0.50) y `face_min_confidence_gap` (0.05) en `GeneralSettings`, ajustados con datos reales de `AttendanceMarkFailure`. Lógica de captura común en `resources/js/shared/face-capture-core.js`.

**Runbooks:** `docs/runbook-terminal-revocacion-reprovision.md`, `docs/runbook-dispositivo-vinculacion-revocacion.md`. **Guía de usuario del panel:** capítulo `resources/docs/23-terminales.md` (vinculación, estados, solicitudes, solución de problemas) — ver la regla de mantenimiento en "Guía de usuario del panel" más abajo.

**Historial de dispositivos (`EmployeeDevice`):** cada vinculación/re-vinculación del celular personal crea un registro nuevo (no se sobrescribe el anterior) — `Employee::claimMobileToken()` cierra el `activeDevice` previo (`unlinked_at`) y crea uno nuevo vía `$this->devices()->create(...)`. Recurso Filament standalone (`EmployeeDeviceResource`, solo `index`/`view`/`edit`, sin `create` — es append-only) más un `DevicesRelationManager` de solo lectura en `EmployeeResource`. Acción **Revocar** disponible en ambos lados. Gotcha real ya corregido: `$employee->activeDevice` (relación `hasOne`) queda cacheado (stale) si se lee después de mutar vía `devices()->create()`/`update()` en la misma instancia — `claimMobileToken()`/`revokeMobileToken()` llaman `$this->setRelation('activeDevice', ...)` explícitamente para evitarlo.

**Detección best-effort de marca/modelo (`DeviceHintsParser`):** al vincular un celular o provisionar un terminal, se intenta prellenar `device_brand`/`device_model` (siempre editables) a partir de Client Hints del navegador (`navigator.userAgentData.getHighEntropyValues(['model'])` — solo Chromium + Android, manda `device_model_hint` en el POST de claim) con fallback a parseo del `User-Agent` en el servidor. **MAC address y número de serie nunca son detectables desde ningún navegador** — quedan 100% manuales por diseño, no es una limitación de esta implementación. `Terminal::claimSanctumToken()` nunca pisa una corrección manual previa (mismo registro se reutiliza entre reprovisiones); `Employee::claimMobileToken()` siempre aplica el guess (cada vinculación crea un `EmployeeDevice` nuevo).

**Migración de terminales de `/terminal` (legacy, sin código) a `/terminal/{code}`:** no requiere reprovisión — el token Sanctum vive en el IndexedDB del dispositivo, no depende de la URL que lo cargó. `terminal.js` (`checkLegacyTerminalMigration()`) detecta en `/terminal` si ya hay un `terminal_code` guardado localmente (provisión anterior) y muestra un banner con el link directo a `/terminal/{code}`, sin necesidad de ir a buscar el código a Filament. Ver sección "Migración..." en `docs/runbook-terminal-revocacion-reprovision.md`.

**Logo de empresa (`CompanyLogoThumbnailService`):** mismo patrón offline-safe que `EmployeePhotoThumbnailService` (thumbnail pre-generado en `Company.logo_thumbnail` vía `CompanyObserver`, viaja como data URI embebido — en `window.terminalData` para el terminal, en el payload de heartbeat para el celular) pero con dos diferencias por tratarse de un logo y no una foto de rostro: **ajusta preservando la proporción** (bounding box 240×80px, nunca recorta a cuadrado) y **exporta en PNG** (no JPEG, para conservar transparencia). SVG no se procesa — GD no puede rasterizarlo, degrada a sin logo.

**UI del modo móvil (`resources/js/attendances/mark.js`):**
- Header persistente con sucursal/empresa/logo (`#headerLocation`, `#headerLogo`), poblado por `refreshOwnEmployeeUi()` desde el empleado cacheado (heartbeat). Mismo patrón en `terminal.js` (`#terminalHeaderLocation`/`#terminalHeaderLogo`, poblado server-side vía `window.terminalData` ya que el terminal es fijo por sucursal).
- Splash personalizado: saludo con nombre + tarjeta de estado ("Hoy: Entrada · HH:MM"). **Gotcha corregido:** `returnToSplash()` (se ejecuta al cerrar el modal de éxito tras marcar) debe volver a llamar `refreshOwnEmployeeUi()` explícitamente — sin eso la tarjeta de estado queda con el valor de antes de marcar hasta recargar la página, porque `refreshOwnEmployeeUi` solo se disparaba en la carga inicial.
- Botón "Pausar cámara" junto a Sincronizar/Desvincular — permite usar la interfaz (ver "Mis marcaciones", sincronizar) sin activar la identificación facial por accidente. Auto-resume a los 2 minutos por seguridad.
- Modal "Mis marcaciones" — lista de eventos de hoy del propio empleado, consulta `getOwnStatus()` en el momento (no cachea una lista desactualizada offline; sin red muestra aviso en vez de una lista parcial).
- Toggle de tema oscuro/claro (`#btnThemeToggle`, `localStorage` key `mark-theme` en el celular vs. su propia key en el terminal — ambos mismo patrón, no comparten estado entre sí a propósito).
- Título de pestaña dinámico: `{empresa} — Marcación Facial` (celular) / `{sucursal} — {empresa}` (terminal) — se resuelve client-side en el celular porque la identidad del empleado recién se conoce vía IndexedDB/Sanctum, no server-side.

**Permiso de marcación desde el celular (`mobile_marking_allowed`):** el modo móvil es opt-in. Columna nullable (`null` = heredar) en `employees`, `branches` y `companies` más `GeneralSettings::$attendance_mobile_marking_default` (false). `Employee::mobileMarkingSource()`/`canMarkFromMobile()` resuelven empleado → **cargo** (`positions.mobile_marking_allowed`, el del contrato vigente: activo o suspendido, el más reciente por `start_date`) → sucursal → empresa → global (el primero no nulo gana; `Position::booted()` `updated` revoca los celulares de quienes dejan de estar habilitados) y `Employee::scopeMobileMarking()` hace lo mismo en SQL (filtro del listado y revocación masiva): **mantener ambos en sincronía**. Se aplica en tres puntos: `MobileLinkController::claim()` (403 `mobile_not_allowed` con mensaje claro + `MobileLinkBlockedNotification` a quienes tienen `update_employee`, sin repetir mientras haya uno sin leer de ese empleado), el middleware `mobile.allowed` (`EnsureMobileMarkingAllowed`, en heartbeat/status/events de `api/v1/mobile`: revoca el vínculo y responde 403, que el cliente trata como token revocado) y la revocación inmediata al cambiar el permiso (`EmployeeObserver::updated()`, y `Branch`/`Company` `updated` vía `MobileMarkingService::revokeDisallowed()`; un cambio en Configuración General se aplica de forma perezosa en el siguiente latido). La migración deja en «Sí» explícito a quienes ya tenían un celular vinculado (nadie pierde el acceso al desplegar). Piezas de UI compartidas en `App\Filament\Actions\MobileMarkingFields` (selector Heredar/Sí/No —también en el formulario del cargo—, acción masiva y `rowActions()` de Empleados: `toggle_mobile_marking` alterna el permiso propio y `whatsapp_mobile_link` aparece si puede marcar y no tiene celular vinculado). **Canal con el que marca (nov. 2026):** `Employee::markChannel()` (`terminal`/`mobile`/`both`/`none`, y `new` si no marcó nada y su contrato vigente empezó hace menos de `MARK_CHANNEL_DAYS` = 30) cuenta solo marcaciones `terminal` y `mobile` de esa ventana (las `manual` no cuentan); `scopeMarkChannel()` es la misma definición en SQL (**mantener ambas en sincronía**, un test las compara) y `scopeWithMarkChannelCounts()` trae los conteos en el listado sin consulta por fila. Reemplazó a la columna **Celular** de Empleados por **Marca con** (con el estado del celular como descripción) y suma el filtro **Marca con** y, en la ficha, canal, conteos, última marcación por canal y el aviso `hasMobileMarkMismatch()` (marcó con celular y hoy no lo tiene habilitado). Caso Macro (nov. 2026): 18 personas con marcaciones `mobile` y sin ningún dispositivo ni `mobile_linked_at` eran del modo celular anterior al opt-in, que no pasaron por la migración que habilitó a los vinculados. **Estado del celular:** `Employee::mobileStatus()` (`not_enabled`/`pending_link`/`never_connected`/`active`/`inactive`; activo = conexión en los últimos `MOBILE_INACTIVE_DAYS` = 7) con `getMobileStatusLabels()/getMobileStatusColors()` y `scopeMobileStatus()` (misma definición en SQL; **mantener ambos en sincronía**, un test lo compara) alimentan la columna **Celular**, el filtro **Estado del celular** y la ficha de Empleados, y la tarjeta `mobile_pending_link` de `AttendanceInboxService`. **Sin alertas a propósito:** un celular duerme y solo informa con la app abierta, así que «sin uso reciente» no es una falla (a diferencia del terminal). **Los tests del modo móvil parten de `enableMobileMarking()` (`tests/Pest.php`)**, porque en una base nueva el valor global es false.

**Control de ubicación del celular (`LocationRadiusService`):** el celular ya manda `location` (lat/lng, obligatorio en el cliente: sin GPS no marca). `LocationRadiusService::resolve()` arma punto y radio: el del empleado (`employees.work_location` json + `location_radius_m`) o, si no tiene, el de su sucursal **solo si** `branches.location_control` y tiene `coordinates` (radio `branches.location_radius_m`); radio final = propio → sucursal → `GeneralSettings::$attendance_location_default_radius` (150; límites `MIN_RADIUS` 25 / `MAX_RADIUS` 2000). Sin punto = «de campo»: solo se guarda la ubicación. `MobileEventSyncService::syncOne()` mezcla `evaluate()` al crear el evento (control **en el servidor**, así vale también offline): `location_distance_m`, y si está fuera o falta la ubicación `location_flag` (`outside_radius`/`no_location`) + `location_review = pending`. **Nunca rechaza**: la marcación se acepta y RR.HH. decide con `AttendanceEventResource::reviewLocation()` (acciones `approve_location`/`discard_location`, permiso `update_attendance_event`, guardan `location_reviewed_by_id/at`; descartar no borra el evento). La tarjeta `location_review` de `AttendanceInboxService` cuenta las pendientes. Distancia por Haversine (`distanceMeters()`). El Monitor en vivo suma la alerta `outside_radius` (`LiveAttendanceMonitor::locationAlerts()`, marcaciones de hoy con `location_review = pending`). El detalle de la marcación (`location-map.blade.php`) muestra, bajo el mapa del punto de marcación, la distancia, el radio vigente, el enlace al punto de trabajo y quién revisó y cuándo (el radio y el punto son los **actuales**, no los del momento de marcar).

**Marcar en terminales de otras sucursales (por cargo):** `positions.terminal_access` (`own` de fábrica / `selected` / `all`, constantes `Position::TERMINAL_*`) y la pivote `position_terminal_branch` (sucursales extra, la propia siempre entra). `Employee::scopeMarkableAtBranch($branchId)` (SQL) y `canMarkAtBranch($branchId)` (PHP) deciden quién puede marcar en el terminal de una sucursal —el cargo del contrato vigente, activo o suspendido—: **mantener ambos en sincronía** (un test los compara). Lo usan `EmployeeDescriptorSyncService` (empleados, tombstones y `break_flags`), `TerminalEmployeeSyncController::status()`, `Terminal::enrolledEmployeesCount()/activeEmployeesCount()` y el cálculo de `branch_mismatch` en `AttendanceEventSyncService` (solo se señala si **no** tiene permiso). Como el sync es incremental por `employees.updated_at`, cambiar el acceso del cargo (`Position::touchEmployees()`: hook `updated` y `EditPosition::afterSave()` por la pivote) o crear/cambiar el cargo o estado de un contrato (`ContractObserver::saved()`) **toca al empleado**; los tombstones incluyen a quien dejó de calificar (y, tras un cambio masivo, a otros empleados actualizados que no son de esa sucursal: inofensivo, el cliente ignora ids que no tiene). No hay excepción individual en la ficha (decisión explícita). El rostro se copia a esos terminales: el formulario del cargo lo avisa.

**Notificaciones por email:** `MobileDeviceRelinkedNotification` y `TerminalProvisionedNotification` llegan por `mail` además de la campanita **por defecto** (cualquier aviso puede enviarse por correo si el usuario lo elige en «Mis notificaciones»; ver «Preferencias de notificaciones por usuario»), y solo a quienes tienen el permiso del módulo.

**`notify()` nunca debe invalidar una operación ya persistida:** `Terminal::claimSanctumToken()` y `Employee::claimMobileToken()` envuelven la llamada a `User::all()->each->notify(...)` en `try/catch` con `Log::warning()` en el catch. Un fallo del mailer (SMTP caído, credenciales vencidas, etc.) no debe hacer que el endpoint responda 500 y deje sin token a un dispositivo que ya fue provisionado en la base de datos — el dato crítico (token, vínculo) ya está guardado antes de notificar; la notificación es best-effort.

**Terminal sin vincular (sin token Sanctum):** si el navegador que abre `/terminal/{code}` no tiene `terminal_meta.api_token` (otro navegador/perfil, datos borrados, incógnito, se usó el QR de acceso en vez del enlace de setup, o el token fue revocado), el terminal **no arranca cámara ni identificación**. `initializeOfflineSync()` (`bootstrap.js`) retorna `{ linked: false, reason: 'no_token' | 'other_terminal' }` y `initializeSystem()` llama a `onUnlinked` en vez de `onReady`; `terminal.js` (`showUnlinked()`) detiene cámara/timers/countdowns y muestra la pantalla bloqueante `#unlinkedScreen` (`components/attendance/terminal-unlinked.blade.php`: "Terminal sin vincular — pedí un nuevo enlace de configuración al administrador"). El bloqueo es un latch en `identification-flow.js` (`blockIdentification()`): una vez activo, `startIdentificationFlow()` — único punto de re-entrada, incluidos los countdowns de éxito — muestra `unlinked` en vez de reactivar la cámara; solo se sale recargando. También se dispara ante una revocación en caliente (`TerminalAuthError` en el sync de fondo, en los botones de sync o al identificar). `identifyEmployeeFromDescriptor()` distingue "sin umbrales + sin token" (`needsProvisioning`, no vinculado) de "sin umbrales + con token" ("sincronizando por primera vez" — heartbeat todavía no completó). La búsqueda manual por CI distingue caché vacía ("Este terminal todavía no tiene empleados sincronizados") de "sin coincidencias".

**Vinculación por código de emparejamiento + aprobación (`TerminalPairingService`):** mecanismo principal para vincular un terminal; el enlace de setup de un solo uso se mantiene como alternativa. Sin token (o con 401), el terminal NO queda mudo: `pairing-flow.js` pide un código de 6 caracteres (`POST /api/v1/terminal-pairing`, alfabeto sin 0/O/1/I/L), lo muestra en la pantalla `#unlinkedScreen` y consulta el estado cada 3 s (`POST /api/v1/terminal-pairing/status`). Un usuario con `update_terminal` (el mismo permiso que ya protege la gestión de terminales — no hay permiso nuevo; Super Admin pasa por `Gate::before`) lo aprueba **tipeando el código que ve en la pantalla** desde `TerminalPairingInbox` (Page "Solicitudes de vinculación", no un Resource, justamente para no exigir permisos nuevos por la convención de `BasePolicy`) o desde el `PairingRequestsRelationManager` de la vista del terminal; acciones compartidas en `App\Filament\Actions\TerminalPairingActions`. Al aprobarse, el siguiente poll emite el token con `Terminal::claimSanctumToken()` (revoca el anterior; un solo dispositivo por terminal) y marca la solicitud `claimed`: todo bajo `lockForUpdate`, así dos polls simultáneos nunca emiten dos tokens (el segundo ve `claimed` sin token). Reglas de seguridad: el `poll_secret` viaja en el header `Authorization` (nunca en URL ni query, que quedarían en el access log), se guarda solo como sha256 (`poll_secret_hash`); la solicitud vive 10 min (`TerminalPairingRequest::TTL_MINUTES`, lo vence el comando `terminals:expire-pairing` cada minuto y también el propio poll); máximo 3 pendientes por terminal; throttle por IP y por terminal/secreto con `RateLimiter::for('terminal-pairing-create' | 'terminal-pairing-poll')` (limiters con nombre, no comparten bucket con otras rutas públicas); la notificación de campanita (`TerminalPairingRequestedNotification`) va solo a quienes tienen `update_terminal` y **no incluye el código** (el admin debe leerlo del dispositivo); una solicitud con un token vigente ya emitido queda marcada `replaces_active_device` y el modal de aprobación avisa que revocará al dispositivo actual. El cliente solo escribe `api_token`/`terminal_id`/`terminal_code` al vincularse y **nunca** llama a `clearTerminalState()`: la cola offline y la caché sobreviven a la revinculación; solo se pide un código automáticamente una vez por carga de página (renovarlo es manual) para no spamear notificaciones cuando el sync de fondo sigue disparando el estado "sin vincular". Si el terminal está desactivado, crear la solicitud responde 403 `terminal_inactive` y el cliente lo muestra sin ofrecer vincular.

**Pérdida de vínculo en el dispositivo (`link_lost`) y prueba de almacenamiento:** el servidor no puede saber que el navegador perdió su token, solo que un terminal con acceso vigente (`replaces_active_device`) pide vincularse. `TerminalPairingService::request()` recibe un `context` opcional (`reason`, `had_marker`, `storage_available`, `storage_persisted`, `storage_quota_mb`; validado en `TerminalPairingController`) y, si el terminal **lleva callado `LINK_LOST_MIN_SILENCE_SECONDS` = 180 s o más** (si sigue latiendo, quien pide es otro dispositivo y no es pérdida), registra `link_lost` en la bitácora y avisa con `TerminalLinkLostNotification` (`terminal.link_lost` del catálogo, solo `Terminal::managers()`, best-effort), **una vez cada `LINK_LOST_DEDUPE_MINUTES` = 30** por terminal para que un equipo en bucle no llene la bitácora ni la campanita. El cliente (`terminal/storage-probe.js`) hace una escritura y lectura de prueba en IndexedDB (`probeStorage()`, nunca lanza) y recuerda en `localStorage` que se vinculó (`rememberLinked()`/`hasLinkMarker()`, aparte del token): `showUnlinked()` manda ambos en el `context` y los avisos `#storageNotice` (reposo) y `#unlinkedStorageNotice` (sin vincular) explican «este navegador no conserva los datos»; es solo una advertencia, **no bloquea** vincular ni marcar. No hay botón de desvincular en la pantalla del terminal: la única limpieza local es la de `clearTerminalState()` al cambiar de terminal (con confirmación). El caso real (Macro, nov. 2026): equipos que se vinculan y a los 1 a 3 minutos vuelven a pedir vínculo sin ningún `revoked` en la bitácora. **Respaldo del vínculo (`terminal-offline/session-mirror.js`):** segundo caso real (Macro, nov. 2026, Luque): `link_lost` cada mañana con `same_device = true`, `lost_reason = no_token`, `had_marker = true` y `storage_persisted = true`, o sea el equipo conserva `localStorage` (y su `device_id`) pero pierde la base de IndexedDB —lo más probable un apagado brusco—, y el servidor no tuvo nada que ver (`sanctum.expiration` es `null`, ningún `revoked`). `db.js::setMeta()` refleja `api_token`, `terminal_id`, `terminal_code` y `terminal_name` en `localStorage` (`nominapp_terminal_session`, un JSON) y `getMeta()` de esas claves restaura el vínculo desde ahí **solo si la base no tiene token**; `clearTerminalState()` borra también el respaldo. No respalda empleados, descriptores ni la cola de marcaciones (esas se siguen perdiendo con IndexedDB, y se reconstruyen o ya quedaron en el servidor). No amplía la exposición: cualquier script del mismo origen ya leía el token. Un test (`db.test.js`) fija la restauración y que no pise un vínculo existente.

**Dispositivo reemplazado (`device_replaced`):** `claimSanctumToken()` borra los tokens previos (un solo dispositivo por terminal) y **antes no dejaba rastro** de que había sacado a otro: en Macro (nov. 2026) dos equipos abiertos en la misma URL —una PC y un celular en el terminal 3, un celular y una PC en el 1— se dejaban sin acceso cada vez que se aprobaba un código, y parecía que el terminal «se desvinculaba solo». Ahora, si existía un token `kiosk:%` vigente, registra `device_replaced` en la bitácora (IP del nuevo y del anterior, si el anterior estaba en línea y su último latido) y, **solo si el anterior estaba en línea** (`isReportingNow()`: latido de menos de `Terminal::HEARTBEAT_ACTIVE_SECONDS` = 180 s), avisa con `TerminalDeviceReplacedNotification` (`terminal.device_replaced`, a `Terminal::managers()` menos `linkPreparedById()`, best-effort). El modal de aprobar (`TerminalPairingActions::describe()`) muestra `Terminal::currentDeviceSummary()` y, con el dispositivo en línea, una advertencia fuerte; sin emojis. `Terminal::isReportingNow()` es la definición única de «en línea ahora» y la reutiliza `TerminalPairingService::recordLinkLost()`.

**Identidad e historial de dispositivos del terminal (`terminal_devices`):** hasta entonces el terminal solo guardaba el **último** dispositivo (`user_agent`, `linked_ip`, marca/modelo, que además no se pisan si hay una corrección manual: en Macro un terminal figuraba «Samsung A22» siendo una PC). `TerminalDevice` guarda **un registro por vinculación**: `device_id`, IP, User-Agent, marca/modelo, `os` y `browser` (`DeviceHintsParser::describe()`), `linked_via`, `linked_at`, `last_seen_at` (el último latido al salir), `unlinked_at`, `unlink_reason` (`replaced`/`revoked`/`deactivated`), `unlinked_by_id` y `replaced_by_id` (encadena el reemplazo). **`Terminal::claimSanctumToken()` es el único lugar que crea el registro activo** (`registerDevice()`, que cierra el anterior como `replaced`); `revokeSyncTokens()` y `TerminalObserver` (al desactivar) lo cierran con `closeActiveDevice()`. Nunca debe haber dos activos a la vez (`activeDevice()` = `unlinked_at` null). La migración rellena un registro activo para cada terminal con token `kiosk:%` vigente (idempotente). **`device_id`** es un UUID aleatorio que genera el cliente (`terminal-offline/device-identity.js`: IndexedDB `terminal_meta` + `localStorage`, se recupera de uno si falta el otro, nunca lanza); identifica al **equipo**, no a una persona, y no deriva de la huella del navegador ni de nada que el navegador no entregue solo. Viaja en `context.device_id` de la solicitud de vinculación, en `device_id` del claim del enlace de configuración (la pantalla de setup usa solo localStorage, `terminal.js` lo copia a IndexedDB) y en `device.device_id` del latido, donde el servidor lo **aprende** si el registro activo no lo tenía (equipos vinculados antes). La solicitud guarda `device_id` y `same_device` (true/false/null si no se puede comparar): `true` es una pérdida de vínculo segura aunque el terminal siga latiendo, `false` nunca lo es (otro dispositivo) y `null` cae al criterio del latido; el modal de aprobar lo muestra. El reporte del dispositivo suma `device_memory_gb`, `cpu_cores`, `connection_type`, `screen`, `language`, `timezone` y `platform` (`readDeviceInfo()`, todo lo que el navegador entrega solo; validados en `TerminalHeartbeatController`). Panel: pestaña de solo lectura `DevicesRelationManager` («Dispositivos») y cuatro entradas más en «Estado del dispositivo». **MAC y número de serie siguen siendo manuales** (ningún navegador los expone). **Responsable y garantía (datos de gestión, todo manual):** `terminals.responsible_name`/`responsible_phone` (teléfono Paraguay `^0\d{8,9}$`), `purchased_at` y `warranty_until` (`afterOrEqual('purchased_at')`), en la sección «Responsable y garantía» del formulario y el detalle (solo visible con algún dato). `Terminal::warrantyStatus()` (`active`/`expiring`/`expired`/`unknown`; «por vencer» = `WARRANTY_EXPIRING_DAYS` = 60) y `scopeWithWarrantyStatus()` son la misma definición en PHP y SQL: **mantener ambos en sincronía** (un test los compara); el filtro **Garantía** y la columna del listado los usan. `responsibleContact()` («Nombre (teléfono)») se agrega al final del aviso `offline` de `TerminalHealthNotification` y al de `TerminalOfflineGroupNotification`, para que quien recibe la alerta sepa a quién llamar. Número de serie, MAC y notas ya existían (`device_serial`, `device_mac`, `device_notes`).

**Códigos de error estables de la API del terminal:** 401 `token_revoked` (token inexistente/revocado/expirado — handler en `bootstrap/app.php` solo para `api/v1/terminal/*`) y 403 `terminal_inactive` (`EnsureTerminalIsActive`); ambas en JSON con `ok: false`. Ojo: desactivar un terminal borra sus tokens (`TerminalObserver`), así que un terminal ya vinculado ve 401 `token_revoked`, no 403; el 403 aparece al intentar crear una solicitud de vinculación.

**Enlace de setup (Fase 1b):** el token viaja en el **fragmento** de la URL (`/terminal/{code}/setup#TOKEN`, que el navegador nunca manda al servidor en el GET → no queda en access logs) y `terminal-setup.js` lo envía por `POST /terminal/{code}/setup/claim` (body `token`); luego borra el fragmento con `history.replaceState`. En la base se guarda **solo el sha256** en `setup_token` (`Terminal::hashSetupToken()`), con `setup_token_expires_at` y `setup_token_consumed_at`; **el enlace no se puede volver a mostrar** (no hay "Ver enlace": solo "Generar", que invalida el anterior). `Terminal::setupTokenState()` devuelve `valid|expired|consumed|invalid` y el 422 de `claim()` lo expone como `reason` para que la pantalla distinga "venció" de "ya se usó". Vigencia elegible al generar (`Terminal::SETUP_LINK_EXPIRY_OPTIONS`: 30 min / 4 h / 24 h). Un claim por `setup` conserva el hash con `consumed_at` (por eso el estado "ya se usó"); vincular por `pairing` limpia el enlace pendiente. La ruta con el token en el path (formato anterior) solo muestra "formato anterior" (`TerminalSetupController::legacy()`); la migración `2026_10_07_100000` invalida los enlaces que estaban guardados en claro. Las acciones (`generate_setup_link` → `show_setup_link`, ventana, hoja) viven en `App\Filament\Actions\TerminalLinkActions`, que se construye con la clase de acción de tabla o de página; `show_setup_link` se monta con `replaceMountedTableAction`/`replaceMountedAction` pasando la URL como argumento y solo es visible con esos argumentos (`->visible(fn (array $arguments) => ...)`), así el token en claro nunca se persiste ni se recalcula al abrir el modal (ver la regla de `modalContent()` más abajo).

**Ventana de vinculación (Fase 1b):** `Terminal::openLinkWindow($user)` setea `link_window_until` (+`LINK_WINDOW_MINUTES`=15) y `link_window_opened_by_id`; mientras `hasOpenLinkWindow()`, `TerminalPairingService::request()` aprueba la solicitud **sola** (`auto_approved = true`, `approved_by_id` = quien abrió la ventana, sin notificar a los admins) y **cierra la ventana en ese mismo momento** (no recién al claim: un solo dispositivo la aprovecha, dos solicitudes casi simultáneas no quedan ambas aprobadas). Mismo permiso que el resto (`update_terminal`). Una ventana con fecha pasada que sigue en la base venció sin usarse (la aprovechada o cerrada a mano queda en null): `terminals:expire-link-windows` (cada minuto, `Terminal::expireLinkWindows()`) la cierra con `reason: expired` y avisa por campanita solo a quien la abrió (`TerminalLinkWindowExpiredNotification`). El listado muestra la columna/badge `link_window` y el filtro `link_window_open` (`scopeWithOpenLinkWindow()`). Acción individual (`open_link_window`/`close_link_window`, solo con el terminal activo) y masiva (`open_link_window_bulk`, omite inactivos y los que ya tienen ventana). La **hoja de instalación** (`TerminalInstallSheetController`, ruta `terminals.install-sheet`, PDF inline con `Gate::authorize('view', ...)`) contiene el QR/URL del terminal y los pasos, **sin ningún secreto**.

**Bitácora `terminal_events`:** solo transiciones, nunca un evento por heartbeat — `pairing_requested`, `pairing_approved`, `pairing_auto_approved`, `pairing_denied`, `pairing_claimed`, `link_window_opened`, `link_window_closed` (con `reason`: `manual|auto_approved|claimed|expired`), `setup_link_generated` (con la vigencia y quién lo generó), `linked` (con `via: setup|pairing` e IP) y `revoked` (con el usuario que lo hizo; en la UI la acción se llama **Desvincular dispositivo**, el nombre interno sigue siendo `revoke_token`). `Terminal::linked_at`/`linked_ip` guardan la última vinculación. Registrar con `TerminalEvent::record()`. La bitácora se ve en la pestaña de solo lectura `EventsRelationManager` ("Bitácora") del detalle; etiquetas/colores/detalle en `TerminalEvent::getTypeLabels()/getTypeColors()/getDetailAttribute()` — **todo tipo de evento nuevo debe agregarse ahí** (un test lo exige).

**Monitoreo de terminales (Fase 2):**
- **Umbral y horario por terminal (todo opcional):** `stale_after_minutes` (mín. `Terminal::MIN_STALE_MINUTES` = 5; null = umbral global `terminal_stale_threshold_minutes`, en minutos desde nov. 2026 —antes `terminal_stale_threshold_hours`, en horas, que no permitía bajar de 60 min—, ver `effectiveStaleMinutes()`), `watch_days` (ISO 1–7), `watch_from`/`watch_to` (hora de `app.timezone`). Sin nada se vigila 24/7. `isWithinWatchWindow()` admite rangos que cruzan medianoche, que pertenecen al **día en que empiezan**. Un heartbeat vencido fuera del horario es el estado `off_hours` ("Fuera de horario", gris), no `stale`. El filtro SQL de conectividad usa `scopeHeartbeatStale()`/`scopeHeartbeatFresh()` (`TIMESTAMPDIFF(SECOND…) vs COALESCE(stale_after_minutes, global×60)×60`) y `Terminal::idsOutsideWatchWindow()` (se evalúa en PHP: pocos terminales) — **nunca** comparar contra el umbral global a mano. **Horas distintas por día (nov. 2026):** `watch_day_hours` (json en `branches` y `terminals`, lista de `{day, from, to}` normalizada por `Terminal::normalizeDayHours()` en el `saving` de ambos modelos: días únicos y ordenados, sin filas incompletas) cambia las horas de ciertos días (p. ej. el sábado hasta el mediodía) y los demás usan `watch_from`/`watch_to`; los días que se vigilan siguen siendo `watch_days`. `Terminal::windowContains()` recibe `$dayHours` (`dayHoursMap()`) y resuelve el rango de cada día con `dayRange()` (el tramo que cruza medianoche se evalúa con las horas del día en que empezó); `windowLabel()` agrega las horas propias al texto; `hasOwnWatchSchedule()`/`hasWatchSchedule()` e `idsOutsideWatchWindow()` ya lo consideran. Campo `Repeater` compartido en `TerminalResource::watchWindowFields()` (terminal, sucursal y acción masiva **Configurar monitoreo**, que también lo restablece).
- **Heartbeat extendido (contrato aditivo):** `POST /api/v1/terminal/heartbeat` acepta `device` opcional (`app_version`, `standalone`, `sw_active`, `battery_level`, `battery_charging`, `camera`, `cached_employees`, `clock_skew_seconds`, `storage_used_mb`, `storage_quota_mb`; validado, solo se guardan esos campos en `device_report` + `device_report_at`). Un cliente viejo sin `device` no pisa el último reporte. El cliente lo arma en `terminal-offline/device-report.js` (`collectDeviceReport()`: best-effort, nunca lanza, omite lo que el navegador no informa — la Battery API no existe en iOS/Firefox). `Terminal::recordHeartbeat()` también mantiene `queue_backlog_since` (desde cuándo hay `pendientes > 0`; **los conflictos no cuentan**: el dispositivo los conserva para siempre sin reintentarlos —ya quedaron en `AttendanceMarkFailure`—, así que contarlos dejaba la cola "atascada" de forma permanente). La versión de la app es la huella del manifest de Vite (`Terminal::currentAppVersion()`, inyectada en `window.terminalData.app_version`); `isAppOutdated()` la compara con lo reportado.
- **Alertas solo en transiciones (`TerminalHealthService`, `terminals:evaluate-health` cada minuto):** compara contra `health_snapshot` (`linked`, `connectivity`, `offline_alerted`, `queue_stuck`, `low_battery`). La primera evaluación solo fija la línea de base; los terminales inactivos no se evalúan (y su snapshot se reinicia). Avisa por campanita (`TerminalHealthNotification`, solo a `Terminal::managers()`, best-effort con `try/catch`) `offline` (solo con `stale`, o sea dentro del horario), `recovered` (solo si antes se avisó `offline`), `unlinked` (solo si estaba vinculado), `queue_stuck` (solo con el terminal `online`; umbral `terminal_queue_stuck_minutes`) y `battery_low` (`terminal_low_battery_percent`, sin cargador, reporte fresco, histéresis +5 puntos). **Desconexión con diagnóstico y resumen:** `Terminal::offlineHints()` deriva del `device_report` las causas probables (sin wake lock, pestaña sin instalar, sin cargador, reloj desfasado, app vieja; si todo luce normal sugiere suspensión o red) y las usan el aviso `offline` y el payload de `health_offline` (`hints`). Dentro de `evaluateAll()` las desconexiones se acumulan (`pendingOffline`) y se avisan al final: una sola si fue un terminal, un único `TerminalOfflineGroupNotification` si fueron varios; `evaluate()` suelto sigue avisando al instante. **Cliente:** `startBackgroundSync()` también dispara latido y vaciado de cola con `visibilitychange`/`pageshow`/`focus` (separación mínima 15 s), porque un equipo suspendido congela los `setInterval`; instalar la PWA no impide la suspensión. **Recarga confiable:** el service worker sirve el shell (`/terminal/{code}`, `/marcar`) con `networkFirstWithTimeout` (red primero, 4 s, caché de respaldo) —antes era stale-while-revalidate y una recarga mostraba la versión vieja hasta la siguiente—; el comando `reload` ya no confirma antes de recargar: `markPendingReload()` guarda el id en `terminal_meta` (`pending_reload_command`) y el primer heartbeat tras la recarga lo confirma con `settlePendingReload()` (`done` si la versión de la página coincide con la del servidor, `failed` si sigue desactualizada; descarta pendientes de más de 30 min). `clear_cache` y el resto siguen confirmando antes. La normalización de cola/batería se registra en la bitácora (`health_queue_recovered`, `health_battery_ok`) sin notificar. **Todo evento nuevo va también en `TerminalEvent::getTypeLabels()/getTypeColors()`.**
- **Avisos de dispositivo (caché, enrolamiento, reloj):** `evaluateEnrollment()` y `evaluateClock()` de `TerminalHealthService` (claves nuevas del `health_snapshot`: `no_enrolled`, `cache_empty`, `clock_skew`, `clock_hits`, `clock_report_at`). `no_enrolled` = `Terminal::enrolledEmployeesCount()` (empleados activos de la sucursal con `face_descriptor`, el mismo criterio que decide qué cachea el terminal) en 0 con el terminal vinculado; `cache_empty` = terminal `online`, reporte fresco (`hasFreshDeviceReport()`), `cached_employees` en 0 y enrolados > 0 (si no se puede determinar, se conserva el estado); `clock_skew` = desfase mayor a `GeneralSettings::$terminal_clock_skew_max_seconds` (120) en `CLOCK_SKEW_CONSECUTIVE_REPORTS` = 3 **reportes nuevos** seguidos (compara `device_report_at` para no contar el mismo reporte cada minuto). **App desactualizada (`evaluateAppVersion()`):** terminal `online` con reporte fresco y `isAppOutdated()` durante más de `TerminalHealthService::APP_OUTDATED_ALERT_MINUTES` = 120 (claves `app_outdated`/`app_outdated_since` del snapshot; eventos `health_app_outdated`/`health_app_ok`; aviso `app_outdated`). El reloj no corrompe las marcaciones (`queue.js` corrige la hora con el offset del último heartbeat): el aviso es solo para que alguien revise el dispositivo. **Terminal (cliente):** el heartbeat devuelve `app_version` (huella del build) y `config.overnight_max_hours`; `terminal-offline/auto-reload.js` (`reloadIfOutdated()`) recarga el terminal en reposo cuando difiere de `window.terminalData.app_version` (una sola vez por versión y pestaña, `sessionStorage`, para no entrar en bucle; ignora `dev`). `queue.js::isOpenStateStale()` ignora un estado cacheado de jornada abierta cuyo `last_event_at` supera `overnight_max_hours` (mismo criterio que `AttendanceDay::isWithinOvernightLimit()`; sin `last_event_at` o con límite 0 se conserva) y `enqueueMark()` guarda `last_event_at`. El endpoint de estado del empleado agrega `last_event_at` y `expected_check_out` (`HH:MM`, de `AttendanceCalculator::resolveShiftDataFor()`) que alimentan el recordatorio de salida de la pantalla de éxito tras una entrada (`#successExitReminder`). El reporte del dispositivo incluye `wake_lock` (`idle-detection.js::hasWakeLock()` vía `setWakeLockProbe()`); el detalle lo muestra como **Pantalla encendida**. Eventos nuevos en `TerminalEvent`: `health_no_enrolled|enrolled_ok|cache_empty|cache_ok|clock_skew|clock_ok` y `monitoring_configured`. La acción masiva **Configurar monitoreo** (`TerminalMonitoringActions::bulk()`) reutiliza `TerminalResource::monitoringFields()` (los mismos campos del formulario) y exige `update_terminal`; la tarjeta del Escritorio pasó a **Con alertas del dispositivo**.
- **UI:** sección "Monitoreo" en el formulario; sección "Estado del dispositivo" en el detalle (solo con `device_report`); `TerminalHealthWidget` en el dashboard (visible con `TerminalResource::canViewAny()`, solo terminales activos). `TerminalHealthBoardWidget` (vista `filament/widgets/terminal-health-board`, estilos inline) muestra la tabla con semáforo: `TerminalHealthBoard::rows()` arma todo con consultas agregadas (disponibilidad y conflictos de los últimos `WINDOW_DAYS` = 7, sin consulta por terminal) y `evaluate()` es la única definición del semáforo (peor señal gana: rojo = sin vincular, desconectado o disponibilidad bajo `terminal_min_availability_percent` con al menos `MIN_MEASURED_MINUTES` = 120 medidos; ámbar = el resto de alertas; **agregar una alerta = una línea en `evaluate()`**). `terminals:purge-events` (diario 03:30) purga `terminal_events` según `terminal_events_retention_days` (0 = conservar; admite `--days` y `--dry-run`).

**Confiabilidad por terminal (`terminal_daily_stats`, `TerminalReliabilityService`):** un registro por terminal y día con `expected_minutes`, `online_minutes`, `outages_count`, `outage_minutes`, `longest_outage_minutes` e identificaciones (`identification_attempts/failures/successes/ms_total`). **`TerminalHealthService::evaluate()` llama a `sample()` cada minuto** (`terminals:evaluate-health`): solo cuentan `online` y `stale` —los mismos estados de `connectivity_status`, así que el horario de vigilancia y el umbral propio ya están aplicados—; sin vincular, fuera de horario y nunca conectado no miden. Un corte es una racha de minutos `stale` que se mantiene en `health_snapshot['outage_run']` y se cuenta (con su duración) al terminar, también si el terminal pasa a fuera de horario. Si el programador deja de correr, esos minutos simplemente no se miden: el porcentaje sale de los minutos efectivamente observados. **Identificaciones:** el dispositivo manda contadores **acumulados desde que se cargó la página** (`identification-stats.js::getIdentificationTotals()`; cuentan los aciertos con su tiempo y los fallos `no_match`/`ambiguous`, no `no_candidates` ni `invalid_descriptor`) en `device.identification_*` del latido, y `TerminalHeartbeatController` suma a la fila de hoy **la diferencia con el reporte anterior** (`recordIdentification()`; si el contador bajó, la página se recargó y todo es nuevo). **Marcaciones y conflictos no se guardan:** `summary()` los cuenta al consultar desde `attendance_events.terminal_id` y `attendance_mark_failures` (`sync_conflict` con `metadata.terminal_id`); los rostros no reconocidos que hay en `attendance_mark_failures` son historial de una versión anterior y **no** se atribuyen a un terminal. Panel: pestaña `ReliabilityRelationManager` (rango libre, por defecto 30 días, resumen sobre la tabla), acción **Exportar confiabilidad** en el listado (`TerminalReliabilityExport`, respeta los filtros) y el aviso semanal `terminal.low_availability` (`terminals:evaluate-availability`, lunes 08:20, `TerminalLowAvailabilityNotification`: terminales activos con al menos 120 minutos medidos y por debajo de `GeneralSettings::$terminal_min_availability_percent`; 0 = apagado). Retención: `terminals:purge-stats` (03:40, `terminal_stats_retention_days`, 0 = conservar).

**Comandos remotos (Fase 3):** tabla `terminal_commands` (`TerminalCommand`: `force_sync`, `reload`, `clear_cache`, `report`). Ciclo `pending` → `delivered` → `done`/`failed`; `expired` si no se entrega en `TerminalCommand::TTL_MINUTES` (15; los **diferibles** —`TerminalCommand::DEFERRABLE`, hoy solo `reload`— esperan `DEFERRED_TTL_HOURS` = 24 h la entrega, y al entregarse `deliverPendingCommands()` les da otros 15 min para confirmarse; si vencen sin entregarse `expireStale()` avisa por campanita a quien los envió con `TerminalCommandExpiredNotification`, best-effort) y `failed` ("no confirmó") si se entregó y nunca se confirmó (`terminals:expire-commands`, cada minuto; `TerminalCommand::expireStale()`). Se envían con `Terminal::sendCommand($command, $user)` (solo terminal activo + vinculado, lanza `DomainException` si no; no duplica un comando igual sin resolver) y viajan en el **heartbeat** (contrato aditivo): el cliente manda `command_acks` (`[{id, status: done|failed, message}]`, aunque vaya vacío — es la señal de que entiende comandos, así un cliente viejo nunca recibe uno) y recibe `commands` (`[{id, command}]`, vía `deliverPendingCommands()`); `acknowledgeCommands()` ignora ids de otro terminal o que no estén `delivered`. Cada paso va a la bitácora (`command_sent|done|failed|expired`). Mismo permiso `update_terminal`; acciones en `App\Filament\Actions\TerminalCommandActions` (tabla, detalle y masiva) y pestaña de solo lectura `CommandsRelationManager`. Cliente: `terminal-offline/remote-commands.js` (`runRemoteCommands()`, lista blanca de comandos; `reload`/`clear_cache` esperan a que nadie esté marcando —`#idleScreen` visible, o `#identificationScreen` visible sin `identificationFlow.isIdentificationBusy()` ni empleado pendiente de elegir tipo (`bootstrap.setBusyProbe()`, lo registra `terminal.js`), hasta 6 min; la misma regla usa la recarga automática por versión— y la confirmación de `clear_cache` viaja **antes** de recargar (la de `reload` es diferida, ver arriba)), `sync.js` (`setCommandHandler()`, `queueCommandAck()`, `rebuildEmployeeCache()`). **`clear_cache` NUNCA borra `outbound_events` ni el token:** usa `clearRebuildableCaches()` (solo `employees_cache` + `employee_status_cache` + cursor de sync) después de bajar el set completo (si falla, la caché actual queda intacta); `clearTerminalState()` queda reservada al cambio de identidad del dispositivo. `terminals:purge-events` también purga comandos viejos.

**Terminal sin empleados para identificar:** si el terminal no tiene a nadie en su caché local, `terminal/empty-state.js` (`describeEmptyState()`, función pura, y `createEmptyStateController()`, con dependencias inyectadas) apaga la cámara y muestra la pantalla `#emptyScreen` (`components/attendance/terminal-empty.blade.php`): mensaje simple para el empleado y causa técnica en `<details>` (**Ver detalle**), con código/sucursal del terminal, aviso de que RR.HH. ya se entera por el panel (solo en las causas que alertan: `no_face`, `out_of_sync`, `unknown`), botón **Sincronizar ahora** y reintento automático cada `RETRY_SECONDS` = 30 s; al llegar empleados llama a `startIdentificationFlow()` y la cámara vuelve sola. Las causas (`syncing`, `offline_no_data`, `no_active`, `no_face`, `out_of_sync`, `unknown`) salen de lo que sabe el navegador (empleados en caché, `employees_synced_at`, conexión) y del conteo que el servidor informa en cada heartbeat (`roster`: `active_employees` y `enrolled_employees`, de `Terminal::activeEmployeesCount()`/`enrolledEmployeesCount()`; se guarda en `terminal_meta.branch_roster`). `identification-flow.js::setStartGuard()` impide arrancar la identificación mientras el controlador esté bloqueado (la pantalla `unlinked` tiene prioridad: `isSuspended`), y la pantalla `empty` cuenta como momento seguro para recargar (`bootstrap.js::isTerminalIdle()`). Agregar una causa = tocar solo `describeEmptyState()`.

**Instalación de una PC con Windows (`scripts/windows/Configurar-Terminal.ps1`):** script de PowerShell que soporte entrega a mano (no sale por el panel): crea el acceso directo en modo kiosko (`--kiosk`, o `--app=` con `-NoKiosk`) con un **perfil de navegador exclusivo** (`--user-data-dir`, evita mezclar el estado offline de dos terminales), lo pone en el Escritorio y en la carpeta de Inicio, y —solo como administrador— deja la energía en nunca suspender/hibernar (`powercfg`, incluida la tapa de las laptops). **Va escrito en ASCII, sin tildes, a propósito**: Windows PowerShell 5.1 lee mal los acentos de un `.ps1` sin BOM; `TerminalWindowsScriptTest` lo exige. Dentro de `Invoke-PowerCfg` el `$ErrorActionPreference` baja a `Continue` porque en PS 5.1 `2>&1` sobre un programa nativo convierte su stderr en error terminante. No se pudo ejecutar en un Windows real al escribirlo: probarlo en un equipo antes de repartirlo. Guía: sección **Modo kiosko en Windows** del capítulo `23-terminales.md`.

**Modo de ejecución y estado real del Wake Lock (informe del dispositivo):** el reporte suma `display_mode` (`browser`, `standalone`, `fullscreen`, `minimal-ui`, `window-controls-overlay`; `device-report.js::detectDisplayMode()`, que devuelve null si `matchMedia` falla) y `visible` (`document.visibilityState`). **`standalone` pasó a significar «no es una pestaña»** (`display_mode !== 'browser'`): un terminal en modo kiosko (`--kiosk` → `fullscreen`) cuenta como ventana propia; `Terminal::displayKind()` lo resume en `app`/`browser` (cae a `standalone` en reportes viejos sin `display_mode`) y `reportedHidden()` dice si la pestaña estaba oculta. `idle-detection.js::getWakeLockReport()` distingue `active: true`, `false` + `hidden` (pestaña oculta: el navegador suelta el bloqueo), `false` + motivo y **`null` (solicitud en curso o aún sin pedir: no se informa)** —antes el primer latido tras cargar decía «Inactiva» sin motivo porque `Boolean(null)` era `false`—; `sync.js::readWakeLock()` pasa el `null` tal cual. Panel: columna **Modo** y filtro **Modo de ejecución** del listado (`Terminal::idsByDisplayKind()` filtra en PHP, no con JSON de SQL), `describeInstallMode()` en el detalle y `hidden` en `getWakeLockErrorLabels()`/`offlineHints()`. **Alertas** `terminal.not_installed` y `terminal.tab_hidden` (`TerminalHealthService::evaluateDisplay()`): terminal en línea, reporte fresco y dentro de su horario de vigilancia, más de `DISPLAY_ALERT_MINUTES` = 120 seguidos; lo que el reporte no informa (null) no cambia el estado; eventos `health_not_installed|installed_ok|tab_hidden|tab_ok`. **Pantalla del terminal:** `terminal/install-notice.js` (dependencias inyectadas) muestra en reposo un aviso discreto solo en una pestaña (`display_mode === 'browser'`), con **Instalar app** (reutiliza `shared/install-prompt.js::captureInstallPrompt()`/`triggerInstallPrompt()`, que ya usa `/marcar`) cuando el navegador ofrece `beforeinstallprompt`, y **Ocultar** por sesión (`sessionStorage`, no para siempre: quien lo toca suele ser un empleado); el menú ⋮ tiene el mismo botón. Nunca impide marcar.

**Aviso de privacidad del terminal (por empresa):** `companies.privacy_notice` (texto, hasta 3000 caracteres), `privacy_policy_url` y `privacy_notice_version` (sube sola en `Company::booted()` `updating` cuando cambia el texto o el enlace; ambos en `$auditInclude`). **El sistema nunca redacta contenido legal**: lo carga la empresa en la sección «Aviso de privacidad» de `CompanyResource`. `Company::privacyNoticePayload()` arma `{text, url, version, qr}` (QR SVG del enlace en data URI, `simple-qrcode`) o `null` si no hay texto ni enlace; viaja en `window.terminalData.privacy` y en el latido (`config.privacy`, `null` = quitarlo) y `sync.js` lo guarda en `terminal_meta.privacy_notice`, así funciona offline. `terminal/privacy-notice.js` (`createPrivacyNotice()`, dependencias inyectadas; `loadNotice` prefiere el caché y cae al dato de la página) muestra: enlace al pie de reposo (`#privacyFooter`), línea breve bajo la cámara (`#privacyIdentLine`, texto fijo que solo apunta al aviso) e ícono ⓘ del encabezado (`#btnPrivacyInfo`) que abre `#privacyModal` (`components/attendance/terminal-privacy.blade.php`); el hook de refresco de sync lo vuelve a leer tras cada latido. Es solo informativo (no bloquea marcar). **Consentimiento registrado (`privacy_consents`, `PrivacyConsent`):** si la empresa tiene aviso (`Company::hasPrivacyNotice()`), el empleado debe aceptarlo con una casilla obligatoria en dos puntos: el **autoenrolamiento facial** (vista compartida `shared/capture-face.blade.php` solo en modo `enrollment`; `EnrollmentCaptureApp.handleStartCamera()` no arranca la cámara sin tildar, `FaceCaptureApp.saveDescriptorAjax()` envía `privacy_consent_version` y `FaceEnrollmentController::store()` responde 422 si no coincide con la versión vigente) y la **primera vinculación del celular** (`MobileLinkController::claim()` responde 422 `privacy_consent_required` con el aviso —después de validar CI + fecha y el permiso móvil— y el cliente reenvía `accept_privacy_version`; `device-link.js` muestra el bloque `#privacyConsent`). Cada aceptación guarda empleado, empresa, contexto (`face_enrollment`/`mobile_link`), versión, **copia del texto y del enlace** (la empresa solo conserva el vigente), IP, user agent y fecha. **No se vuelve a pedir** al subir la versión ni a quien ya aceptó en ese contexto: `Employee::privacyConsentStatus()` (`current`/`outdated`/`none`/`no_notice`) alimenta la columna y el filtro **Aviso de privacidad** de Empleados (`scopePrivacyConsentStatus()`, `scopeWithLatestConsentVersion()` para no consultar por fila; el listado carga `branch.company`). Sin aviso cargado el flujo no cambia. Quedan fuera: la captura hecha por un administrador (Opción A) y `/marcar` en sí (se cubre al vincular).

**Olvidó marcar la entrada (pregunta «¿Entrada o salida?» y salida sin entrada):** con el día vacío solo se ofrecía «Entrada» y el terminal la registraba sola, así que quien olvidó marcar al llegar dejaba su salida como «entrada» a la hora de salida y la jornada abierta (caso real bar777: 13 de las 27 jornadas que `OpenShiftCloser` no cierra solas). `terminal/missing-entry.js::shouldAskEntryOrExit()` (función pura) pregunta cuando el día está vacío (`last_event` null y solo `check_in` permitido) y la hora actual está **más cerca del fin que del inicio del turno** (distancia circular, así un turno nocturno cuenta bien; en el punto medio no pregunta); sin horario ese día no pregunta. Las horas vienen de `TerminalEmployeeSyncController::status()` (`expected_check_in` y `expected_check_out`, `expectedShiftTime()`), `queue.js::getExpectedShift()` las lee del caché de estado y `enqueueMark()` conserva ambas, así funciona offline (el caché las guarda con `shift_date` —la fecha local de la consulta— y `getExpectedShift()` las ignora si no son de hoy, así un horario viejo sin conexión no hace preguntar: se registra la entrada como siempre). `identification-flow.js` muestra entonces `showTypeSelectionForEmployee(..., { entryOrExit: true })` (solo Entrada y Salida) y, si elige **Salida**, `mark-registration.js::registerExitWithoutEntry()` encola la salida con `enqueueMark(..., { optimistic: false, reviewOnly: true })` (no toca el estado local y queda marcada `review_only`: al sincronizar `onQueuedEventConflict()` la **quita de la cola** en vez de dejarla como `conflict`, porque el terminal no tiene cómo descartar conflictos y quedaría un aviso rojo permanente de «requieren revisión» en el encabezado), sincroniza y muestra siempre la pantalla de éxito con `pendingReview` (`#successReviewNotice`, título «Salida enviada a revisión» y clase `is-review` en `#successScreen`, en naranja para que no parezca una marcación normal), nunca error. El servidor no puede registrar una salida sin entrada: `AttendanceEventSyncService::insertEvent()` la rechaza como `sync_conflict` y, si el día no tenía eventos, la anota con `AttendanceMarkFailure::META_MISSING_ENTRY` y `expected_check_in` en `metadata`. `AttendanceMarkFailure::isMissingEntry()`/`suggestedEntryAt()` (hora del horario; un día antes si quedaría después de la salida, turno nocturno) alimentan el modal de **Aprobar** (campo **Entrada a agregar**, obligatorio en estos fallos) y `approve(..., ?Carbon $entryAt)` crea la entrada (`source = manual`, `enforceReentryGap: false`) y luego la salida en la misma transacción; `approve_bulk` las omite (cada una necesita su hora de entrada). `SyncConflictPendingNotification` avisa a los administradores con el título «Salida sin entrada para revisar» (un `sync_conflict` cualquiera mantiene el suyo). Solo el terminal: `/marcar` queda igual.

**Cargos que no marcan descanso (`positions.marks_breaks`, default true):** con false, `Employee::marksBreaks()` (cargo del contrato vigente) hace que `AttendanceCalculator::hasScheduledBreak()` y `hasScheduledBreakBatch()` (vía `Employee::scopeCargoWithoutBreaks()`; **mantener ambos en sincronía**, un test los compara) devuelvan false, así que ni el servidor (`filterAllowedByBreakSchedule()`) ni el terminal/celular (`has_scheduled_break`) ofrecen «Inicio descanso» aunque el horario tenga descanso. Además `deductUnmarkedBreak()` resta `expected_break_minutes` de `net_hours` cuando no hubo descanso real: **solo `net_hours`**; `total_hours`, `extra_hours` y la nómina usan tiempo corrido y no cambian. Toggle **Marca descanso** en `PositionResource`; ningún cargo se desactiva por migración (lo activa RR.HH.). Un descanso real ya marcado siempre se respeta (`break_end` nunca se filtra).

**Descanso sin horario:** `AttendanceCalculator::hasScheduledBreak()`/`hasScheduledBreakBatch()` (que alimentan `AttendanceDay::filterAllowedByBreakSchedule()`, el flag `has_scheduled_break` del terminal y del celular) devuelven true también **sin turno esperado ese día** (sin horario ni rotación, día libre o inactivo): solo se oculta «Inicio descanso» con un turno que no incluye descanso (`break_minutes` 0/null). El descanso real descuenta de las horas trabajadas (`calculateBreakMinutes()`), por lo que no necesita horario. El nombre `has_scheduled_break` quedó por compatibilidad de los clientes: significa «puede marcar descanso».

**Sin «Inicio descanso» cerca de la salida (`terminal/end-of-shift.js`):** `withoutBreakStartNearShiftEnd()` (función pura) quita `break_start` de lo que ofrece el terminal desde `NEAR_SHIFT_END_MINUTES` = 60 antes de `expectedCheckOut` hasta `AFTER_SHIFT_END_MINUTES` = 240 después (camino corto alrededor de la medianoche), solo si `check_out` también es una opción y hay horario; `identification-flow.js` la aplica tras `getExpectedShift()`, así queda solo «Salida» (con su confirmación) y funciona sin conexión. Caso real (Macro, nov. 2026): de 59 jornadas abiertas cuyo último evento fue un inicio de descanso, 38 eran a las 18 h, o sea quien se iba tocaba el botón equivocado. También el celular: el servidor le informa `expected_check_out` (estado en línea) y `expected_check_out`+`expected_shift_date` (latido, para sin conexión; se ignora si no es de hoy) y `mark.js` aplica `expectedCheckOutFor()` + `withoutBreakStartNearShiftEnd()`; la lógica vive en `offline-shared/end-of-shift.js`. La limpieza del histórico es `attendance:close-open-shifts` con `--break-as-exit` (convierte en salida un inicio de descanso marcado a 60 min o menos de la salida del horario, con su hora real) o `--at-last-mark` (cierra en el fin de descanso marcado hasta 60 min después de la salida del horario): `OpenShiftCloser::evaluateRealMark()`/`closeWithRealMark()` con `STRATEGY_BREAK_AS_EXIT`/`STRATEGY_LAST_MARK` y `REAL_MARK_WINDOW_MINUTES`; mismas protecciones que `evaluate()` (nómina, decisiones de RR.HH., entrada lejana).

**Confirmación de salida/descansos y espera de la selección (`terminal/selection-guard.js`):** `GeneralSettings::$terminal_confirm_exit` (true) y `$terminal_selection_timeout_seconds` (15; 0 = sin límite) viajan en `config.confirm_exit`/`config.selection_timeout_seconds` del heartbeat y `sync.js` los guarda en `terminal_meta`. `identification-flow.js` ya no auto-registra un evento único si `shouldConfirmEvent()` (salida, inicio/fin de descanso; la entrada sigue automática): muestra la selección con cuenta regresiva (`#typeSelectionCountdown`) y botón **Cancelar** (`#btnTypeCancel`); al vencer o cancelar llama `cancelSelection()`, vuelve a la cámara sin registrar y `dismissEmployee()` ignora a ese empleado 30 s (vencimiento) o 5 s (cancelar) para que no reabra la pantalla al seguir frente a la cámara. Sin valores en meta (terminal que aún no hizo heartbeat) rige el comportamiento nuevo con 15 s.

**Controles de cámara del terminal (menú ⋮):** `terminal/camera-control.js` (`createCameraControl()`, dependencias inyectadas) apaga la cámara a mano y la reenciende sola tras `GeneralSettings::$terminal_camera_resume_minutes` (2 por defecto, 0 = nunca; viaja en `config.camera_resume_minutes` del heartbeat y `sync.js` lo guarda en `terminal_meta.camera_resume_minutes`). Con la cámara apagada `identification-flow.js::startAutoIdentification()` (vía `setCameraPausedProbe()`) deja el aviso `#cameraOffNotice` en vez de encenderla, y `enterIdle()` no arranca la detección de presencia; al reencender se retoma según la pantalla (reposo → presencia, identificación → `startAutoIdentification`). `terminal/camera-prefs.js` guarda en `localStorage` (`terminal-camera-prefs`) la cámara elegida y el espejo (`.video-wrapper--mirror`, solo CSS: no toca el reconocimiento); `openCameraStream()` es el **único** lugar que abre la cámara (lo usan `camera.js` e `idle-detection.js`) y ante `OverconstrainedError`/`NotFoundError` olvida la elección y vuelve a la frontal. El selector se llena al abrir el menú y se oculta con una sola cámara. No se apaga la cámara en reposo a propósito: la detección de presencia la necesita. **Cámara cortada (suspensión del equipo, driver reiniciado):** `camera.js::isStreamLive()` considera vivo un stream si alguna pista de video está en `live`; `hasStream()` descarta (y suelta) uno muerto, así `startCamera()` ya no devuelve `ok` con una imagen congelada, y `ensureLiveStream()` lo reabre —con una espera de `CAMERA_RECOVERY_RETRY_MS` = 5 s entre intentos fallidos— tanto desde el loop de detección (`drawLoopTick`, que no analiza cuadros congelados) como desde la detección de presencia de `idle-detection.js`, que ya no abre su propio stream (`adoptStream()` quedó solo para tests).

**Control de sincronización del terminal:** `terminal/sync-control.js` (`createSyncControl()`, dependencias inyectadas) es el **único** punto que sincroniza a mano: lo usan el ícono del encabezado (`#btnHeaderSync`, con punto ámbar = pendientes / rojo = error o conflictos), `#btnMenuSync` del menú ⋮ y `#btnForceSync` de reposo (los tres hacen `heartbeat → syncEmployees → flushQueue → emptyState.refresh()`; antes había copias sueltas sin resultado). Ignora toques mientras hay una en curso y deja un resultado (`summarizeSync()`: *Sincronizando…* / *Al día · hace N min* / *N pendientes de enviar* / *N marcaciones requieren revisión* / *No se pudo sincronizar: motivo*, con `classifySyncError()`: sin conexión, servidor, o desvinculado → `showUnlinked('revoked')`); un error solo vale hasta el siguiente latido exitoso (`last_heartbeat_at`). `sync-status-ui.js::setSyncRefreshHook()` hace que `refreshIdleSyncStatus()`/`refreshLastSyncLabel()` (los llama el sync de fondo) solo pidan recalcular al control, así todos los lugares muestran el mismo texto. El latido guarda `server_app_version` en `terminal_meta`; `isAppOutdated()` (mismo criterio que `auto-reload.js`: ignora `dev`) muestra **Actualizar app** (`#btnMenuUpdateApp`, `#btnIdleUpdateApp`), que recarga a pedido (la cola vive en IndexedDB). Plural de "marcación": usar `plural()`, no sufijos.

**Arranque sin toque (`bootstrap.startOfflineSyncEarly()`):** la pantalla "Toque para comenzar" solo existe para el gesto que exige el navegador (sonido/cámara). El heartbeat, el sync de empleados, el vaciado de cola, el sync de fondo y los comandos remotos arrancan **al cargar la página** (`terminal.js`, antes de cablear el botón; una sola vez por carga). Sin esto un terminal recargado (comando "Recargar app", corte de luz) no hablaba con el servidor hasta que alguien lo tocaba: el panel lo veía desconectado y la confirmación del comando llegaba tarde, ya como "no confirmó". El arranque temprano usa `initializeOfflineSync({ confirmSwitch: false })`: un navegador que pertenecía a otro terminal **no** pregunta ni limpia nada sin toque (devuelve `other_terminal`) y sin token no hace nada; eso lo resuelve el arranque normal tras el toque, que además no repite el sync si el temprano ya dejó el terminal vinculado. `isTerminalIdle()` cuenta `#startGateScreen` como momento seguro para recargar. En el servidor, `Terminal::acknowledgeCommands()` acepta un "hecho" **tardío** de un comando ya marcado `TerminalCommand::MESSAGE_NOT_CONFIRMED` (un teléfono suspendido puede confirmar tras el plazo de 15 min): lo corrige a `done` y la bitácora lo marca (`payload.late`, "Confirmado con retraso"); un "falló" tardío o un comando cerrado por otro motivo no se reabre.

**Bloqueo de suspensión (Wake Lock) del terminal:** `idle-detection.js::acquireWakeLock()` es idempotente (no pide dos veces ni mientras hay una solicitud en curso), devuelve `true/false` y guarda el motivo del fallo (`getWakeLockError()`: `unsupported` o el `name` del error, saneado a `[A-Za-z0-9_.-]`, máx. 40). `startWakeLockKeeper()` (la llama `terminal.js` **al cargar la página**, sin esperar «Comenzar»; antes solo se pedía una vez tras el toque y un terminal recargado o despertado de una suspensión quedaba sin bloqueo y volvía a dormirse) lo pide ya, reintenta cada `WAKE_LOCK_RETRY_MS` = 60 s mientras no lo tenga y la pestaña no esté oculta, y también al volver a ser visible y en `pointerdown`/`keydown` (algunos navegadores exigen interacción); es idempotente y devuelve la función que lo detiene. El reporte del dispositivo suma `wake_lock_error` (solo viaja con `wake_lock = false`; `setWakeLockProbe(hasWakeLock, getWakeLockError)`), validado en el heartbeat (`regex:/^[A-Za-z0-9_.-]+$/`, máx. 40) y guardado en `device_report`; `Terminal::getWakeLockErrorLabels()`/`wakeLockErrorLabel()` lo traducen y se muestra en **Pantalla encendida** del detalle y en las causas de `offlineHints()`. Caso real (bar777, oct. 2026): las PCs sin Wake Lock activo se suspendían estando inactivas y solo reportaban cuando alguien las tocaba (horas sin latido en plena jornada), lo que generaba casi todas las alertas de «sin conexión»; las dos con Wake Lock activo se mantenían en línea todo el día. El Wake Lock no reemplaza la configuración del equipo (plan de energía «Nunca suspender», ver la guía).

**Pantalla grande del terminal (etapa 4):** el bloque final de `terminal.css` ("PANTALLA GRANDE") va **al final a propósito** y pisa las reglas fijas de 540 px/320 px de arriba: la identificación usa casi toda la pantalla (`.identification-frame` flexible, `.video-wrapper` sin `aspect-ratio`, estado superpuesto abajo con `position: absolute`; los selectores de color de estado por hermano `.video-wrapper--x ~ .identification-status` siguen valiendo porque el DOM no cambió). El óvalo guía, el difuminado y las esquinas ya **no** dependen de un 4:3: usan `container-type: size` en `.video-wrapper` y `--oval-h: min(66cqh, 106cqw)` dentro de `@supports (width: 1cqw)` (sin soporte queda el óvalo fijo de antes). La detección corre sobre el `<video>`, no sobre lo recortado, así que cambiar el tamaño visible no afecta el reconocimiento. El `<video>` usa `object-fit: contain` (no `cover`): el marco es flexible y en un monitor ancho y bajo `cover` recortaba la imagen, así que la persona veía menos de lo que la detección analiza, se alejaba para encajar su rostro y perdía luz (queja real de bar777, oct. 2026); un test (`terminal-css.test.js`) lo fija. Tamaños de reloj, botones de tipo y confirmación usan `clamp()` con `vw`/`vh` para leerse desde lejos; las pantallas de éxito/error/jornada completa tiñen todo el fondo. Al tocar este bloque verificar 800×1280, 1280×800, 390×844 y 1440×900 (un `margin-inline: auto` heredado dejó la cámara en 0 px de ancho en celular).

**Estado `Sin vincular` en Filament (`Terminal::connectivity_status`):** valor `unlinked` con prioridad máxima — sin token vigente con ability `terminal:sync` (nunca provisionado, revocado, o expirado), aunque tenga heartbeats previos. Luego `never_connected` (vinculado, sin heartbeat), `online` y `stale` (umbral `GeneralSettings::terminal_stale_threshold_minutes`, ya configurable en Configuración General — no hay umbral hardcodeado). La definición de "token vigente" vive en un único lugar, `Terminal::activeSyncTokenConstraint()`, reutilizado por `hasActiveSyncToken()`, `scopeWithSyncTokenFlag()` (precarga `has_sync_token` con un `EXISTS`), `scopeSyncLinked()` y `scopeSyncUnlinked()` (filtro de la tabla). **Todo listado que muestre `connectivity_status` o decida visibilidad por token debe usar `withSyncTokenFlag()`** (ver `TerminalResource::getEloquentQuery()` y `TerminalsRelationManager`) y `hasActiveSyncToken()` en vez de `tokens()->exists()` por fila, o se vuelve un N+1.

**Estado offline cruzado entre dispositivos (IndexedDB):** antes de confiar en el token cacheado localmente, `terminal.js`/`mark.js` comparan el `terminal_id`/`terminal_code` (o el id del empleado, en el celular) guardado en IndexedDB contra el actual (`window.terminalData` / dato server-side). Si no coinciden, se asume que el navegador tiene el estado de OTRO terminal/dispositivo (mismo navegador reutilizado para abrir dos enlaces de configuración distintos) y **no se sincroniza nada**: `initializeOfflineSync()` devuelve `{ linked: false, reason: 'other_terminal', storedCode, storedName }` (`terminal_name` se guarda al vincular por código) **sin preguntar ni borrar**. La pantalla `unlinked` muestra el bloque `#wrongTerminalBlock` («Este equipo es el terminal X», botón **Ir a mi terminal** al `/terminal/{code}` guardado) y solo el botón **Usar este equipo en este terminal**, con `confirm()`, llama a `bootstrap.switchToCurrentTerminal()` (`clearTerminalState()` + nueva inicialización → queda sin token y pide código). Antes un `window.confirm()` nativo se aceptaba de reflejo, vaciaba el vínculo del otro terminal y pedía un código para este (caso real en Macro, nov. 2026: un celular vinculado como «Celular» abrió el ícono del terminal principal y pasó a pelearle el terminal a la PC; 19 solicitudes vencieron sin atender). **Servidor:** `TerminalPairingRequest::linkedElsewhere()` (mismo `device_id` con vínculo vigente en otro terminal) alimenta el modal de aprobar (`TerminalPairingActions::describe()`) y el payload `linked_elsewhere` de `pairing_requested`. Los tests de `queue.test.js` (salida de otro día) dependen de la zona horaria: correr `TZ=America/Asuncion npx vitest run`.

**Gotcha de throttle compartido (recurrente — revisar en cualquier ruta pública nueva):** `Illuminate\Routing\Middleware\ThrottleRequests::resolveRequestSignature()` genera la clave del rate limit solo con dominio+IP, **sin distinguir ruta ni parámetros del middleware** (`maxAttempts`/`decayMinutes`). Dos rutas públicas distintas con `throttle:X,Y` sin prefijo comparten el mismo bucket por IP — agotar el límite de una bloquea también a la otra. **Siempre** usar un tercer parámetro de prefijo único: `throttle:10,1,mi-prefijo-unico`. Ya corregido en `terminal.setup` (`terminal-setup`), `registro-facial` (`face-enrollment`) y `vincular-dispositivo` (`device-link-show`/`device-link-minute`/`device-link-day`) — todas las rutas públicas actuales del proyecto ya tienen prefijo explícito.

**Superior directo (`employees.reports_to_id`, «Reporta a»):** `ReportingLineService` valida (`validate()`: no uno mismo, activo, misma empresa, sin ciclos —`createsCycle()` sube por la cadena con tope `MAX_DEPTH`—), asigna (`assign()`/`assignMany()`) y arma reglas con vista previa (`preview()`/`apply()`: `branch_id`, `position_ids`, `manager_id` fijo o `manager_position_id` = el único activo con ese cargo en la sucursal de cada empleado, y `only_without_manager`). `ReportingLineActions` (acción masiva `assign_manager`, botón de encabezado `assign_managers_by_rule` en `ListEmployees` y la regla `managerRule()` del campo del formulario) los expone; permiso `update_employee`. En Macro (nov. 2026) los 28 cargos eran todos raíz (organigrama de cargos plano): el superior se carga por persona. **Fusión de cargos:** `PositionMergeService::preview()/merge()` (misma empresa; mueve `contracts.position_id` y `department_id`, los hijos —si el conservado reportaba al sobrante pasa al padre de este—, une `position_terminal_branch`, elimina el sobrante y toca a los empleados) expuesto en `PositionMergeAction` (fila de `PositionResource`, `update_position` + `delete_position`). **Organigrama por personas:** `OrgChartService::buildPeople()` arma el árbol desde `reports_to_id` (raíces con subordinados; sin superior ni subordinados → «Sin superior asignado»; los filtros conservan la cadena de superiores; protección contra ciclos), `OrgChartRequest::view()` (`positions`/`people`) y la parcial `org-chart/partials/person-node`; sin PDF.

**Avisos para que un terminal caído no pase desapercibido (nov. 2026):** caso real en Macro: un terminal se apagó sin cargador, dos equipos de reemplazo pidieron vincularse 8 veces y nadie aprobó ningún código (las solicitudes vencen a los 10 min); no hubo marcaciones por tres días. Cuatro piezas. (1) **Vinculación sin atender:** `TerminalPairingService::flagUnattended()` (en `expireStale()` y en el vencimiento dentro de `poll()`) ya **no marca como leído** el aviso de solicitud: lo reescribe con `TerminalPairingRequestedNotification::unattendedData()` («Vinculación sin atender», `unattended: true`) y sigue sin leer; `settleNotifications()` (aprobar, rechazar, vincular) es lo único que lo marca leído. (2) **Dos equipos en un terminal:** `noticeMultipleDevices()` cuenta `device_id` distintos en las solicitudes de las últimas `MULTIPLE_DEVICES_WINDOW_HOURS` = 24 h; con 2 o más registra `multiple_devices` en la bitácora y avisa con `TerminalMultipleDevicesNotification` (`terminal.multiple_devices`), una vez por terminal por ventana (la deduplicación es el propio evento). (3) **Recordatorio de caída:** el `health_snapshot` guarda `offline_alerted_at` y `offline_reminded`; `TerminalHealthService::offlineReminderDue()` dispara **una sola vez** a las `OFFLINE_REMINDER_HOURS` = 4 h un `TerminalHealthNotification(..., reminder: true)` con la misma clave `terminal.offline` y el evento `health_offline_reminder`; se reinicia al reconectar o desvincular. (4) **Cartel del panel:** `TerminalAttentionBanner::items()` (un terminal `stale` solo entra con `MIN_OFFLINE_MINUTES` = 30 sin latido; la vista resume con `countsByStatus()` y deja el detalle en un `<details>` agrupado por responsable (`groupedByResponsible()`: el contacto de `responsibleContact()`, los sin responsable al final)) y solo aparece en las pantallas de `PAGE_ROUTES` (`showsOnCurrentPage()`, filtrado en el hook de `AdminPanelProvider`, no en la vista, para que los tests rendericen la vista directo); se cierra con la X guardando en `localStorage` (`terminal-banner-dismissed`) la huella `signature()` de lo mostrado y 24 h, así vuelve solo si cambia el problema (caché de 60 s; terminales activos `unlinked` o `stale`, o sea **dentro de su horario de vigilancia**) y la vista `filament.hooks.terminal-alert-banner`, enganchada con `PanelsRenderHook::PAGE_START` en `AdminPanelProvider`, solo para quien tiene `update_terminal` y `TerminalResource::canViewAny()`. Todo evento nuevo va en `TerminalEvent::getTypeLabels()/getTypeColors()` y en la lista de `TerminalLinkWindowTest`.

**Frenos antes de descontar ausencias (dic. 2026):** marcar injustificada genera una deducción de sueldo por ausencia. `UnjustifiedAbsenceGuard::preview()` (la definición única) calcula para un lote cuántas son elegibles, de cuántas personas y el monto aproximado (`Employee::getAbsenceDeductionAmount()`, sin sumar las que ya tienen deducción) y deja afuera las ya injustificadas y las de **días con marcaciones** (`attendance_events`; normalmente el recálculo del día elimina la ausencia al llegar una marcación, así que esto cubre datos inconsistentes). La acción masiva `bulk_unjustify` de `AbsenceResource` muestra ese resumen en el modal (`unjustifiedPreviewText()`), exige escribir la cantidad desde `CONFIRM_FROM` = 5 y procesa solo lo elegible; la individual avisa si el día tiene marcaciones. `PayrollPreflightService` suma `absences_with_marks` y `long_absence_runs` (`LONG_ABSENCE_RUN` = 5 ausencias pendientes de una persona en el período: típico de una licencia o vacaciones sin cargar; caso real Macro, 6 días seguidos). **Gotcha de tests:** crear un `AttendanceDay` en `absent` (con `Absence::create`) puede duplicar o eliminar la ausencia por el observer y el cálculo (un domingo no genera ausencia): usar `updateOrCreate` por `attendance_day_id` y días hábiles.

**Descarte automático del ruido de Fallos de marcación (dic. 2026):** caso real (Macro, dic. 2026): de 43 `sync_conflict` pendientes de otros terminales, ~30 eran ruido (entrada tocada al irse con la salida a un minuto, doble toque de salida, descansos duplicados, empleados inactivos y salidas ya cargadas a mano). `MarkFailureNoiseCleaner::classify()` es la definición única: `inactive`, `repeat` (mismo tipo de marcación en la jornada a ±`REPEAT_WINDOW_MINUTES` = 20 de la hora **original** del fallo, `metadata.recorded_at` pasada a `app.timezone`) o `shadowed` (cualquier marcación a ±`SHADOW_WINDOW_MINUTES` = 2); las marcaciones se buscan por jornada de ayer y hoy del empleado (una salida nocturna cuelga del día anterior). Una salida sin entrada con el día vacío no cumple ninguna regla y queda para RR.HH. El descarte pone `resolution_status = dismissed`, `resolved_by_id` null y una nota con el motivo. `attendance:dismiss-noise-failures` corre solo a las 05:45 sobre fallos de más de `DEFAULT_GRACE_HOURS` = 24 h. **Gotcha de tests:** las marcaciones de un test se guardan en la zona de la app (UTC en testing); construir `metadata.recorded_at` con `Carbon::parse(..., config('app.timezone'))`.

**Limpieza desde el panel (dic. 2026):** Macro no tiene consola, así que `App\Filament\Actions\MarkFailureCleanupActions` expone en `ListAttendanceMarkFailures` los botones **Recuperar conflictos** (`SyncConflictRecovery`) y **Descartar ruido** (`MarkFailureNoiseCleaner::candidates(graceHours: 0)`: sin la espera de 24 h del programador, quien aprieta ya vio la lista). Solo aparecen con `canResolve()` y con algún `sync_conflict` pendiente con empleado (`hasCandidates()`, consulta barata); la clasificación completa se calcula únicamente al abrir el modal, cuya vista previa (`recoverPreview()`/`noisePreview()`) muestra conteos por motivo y hasta `PREVIEW_ROWS` = 10 filas. La lógica sigue en los servicios: un cambio de regla se hace ahí y vale para el comando y el botón.

**Sugerir Salida en el modal Aprobar (dic. 2026):** caso real (Macro, dic. 2026): quien se va y toca «Entrada» deja un `sync_conflict` de `check_in` con el día abierto, que no se puede aprobar tal cual. `AttendanceMarkFailure::suggestedEventType()` (único punto de la regla, memoizado por instancia) devuelve `check_out` cuando el fallo es una **Entrada pendiente**, la jornada de esa fecha ya tiene entrada y sigue abierta (último evento `check_in` o `break_end`), **todas** sus marcaciones son anteriores a la hora original del fallo y esa hora queda más cerca de la salida del horario (`AttendanceCalculator::resolveShiftDataFor()`, distancia circular como `missing-entry.js`) que de la entrada; sin horario ese día no sugiere nada. `suggestionNotice()` arma el aviso del modal, que además abre con el tipo preseleccionado, y `getNextStepHint()` lo dice en **Qué hacer**. Nunca se aplica solo ni entra en `approve_bulk`.

**Terminal que se corta todos los días (dic. 2026):** caso real (Macro, dic. 2026): los dos equipos de Casa Central se cortaban casi 4 veces por día durante semanas (sin cargador, en una pestaña, sin mantener la pantalla encendida) y cada corte avisaba por separado, así que el patrón se perdía. `TerminalRecurrentOutageService::find()` lee `terminal_daily_stats.outages_count` de los últimos `WINDOW_DAYS` = 5 días **cerrados** (termina ayer) y devuelve los terminales activos con `MIN_BAD_DAYS` = 3 días de `MIN_OUTAGES_PER_DAY` = 3 o más cortes; no depende del porcentaje en línea (el resumen semanal `terminal.low_availability` mide otra cosa). `terminals:notify-recurrent-outages` (08:35) avisa a `Terminal::managers()` con `TerminalRecurrentOutagesNotification` (`terminal.recurrent_outages`, `digestable: false`), que arma el texto con los títulos de `Terminal::recommendations()` (o una pista de energía si no hay) y `responsibleContact()`, **una vez por terminal cada `REMINDER_DAYS` = 7** (la marca es el evento `recurrent_outages` de la bitácora). Los umbrales son constantes del servicio, no ajustes. Se suma a los avisos por corte, no los reemplaza.

**Aviso de conflictos de sincronización por terminal (dic. 2026):** caso real (Macro, sucursal Daniela): la cola desordenada dejó 10 a 35 `sync_conflict` por día desde el 24/11 y nadie lo notó hasta el 1/12. `TerminalSyncConflictService::exceeding($fecha, $min)` cuenta por terminal los `AttendanceMarkFailure` `sync_conflict` del día (terminal en `metadata.terminal_id`, solo terminales activos; `MIN_PER_DAY` = 5) y `terminals:notify-sync-conflicts` avisa a `Terminal::managers()` con `TerminalSyncConflictsNotification` (`terminal.sync_conflicts`, `digestable: false`), **una vez por terminal y por día** (la marca es el evento `sync_conflicts` de la bitácora, con `payload.date`). Con 1 a 8 por día en terminales sanos (datos de Macro) el umbral de 5 casi no avisa de ellos. El freno al aprobar un código de un equipo ya vinculado a otro terminal ya existía (`requiresReplacementConfirmation()`).

**Recomendar enchufar el equipo (nov. 2026):** caso real en Macro: el celular de una sucursal, que se usa también para ventas, quedó sin cargador y se suspendió. Tres piezas, todas con `GeneralSettings::$terminal_no_charger_minutes` (30; 0 apaga; viaja en `config.no_charger_minutes` del latido y `sync.js` lo guarda en `terminal_meta`). (1) **Aviso en la pantalla del terminal:** `terminal/charger-notice.js` (`describeChargerNotice()` pura y `createChargerNotice()` con dependencias inyectadas) lee `navigator.getBattery()` cada minuto y, pasado el tiempo sin cargador, muestra en reposo «Este equipo no está enchufado…» (`#chargerNotice`, estilos de `.idle-install-notice`); «Ocultar» lo esconde `DISMISS_MINUTES` = 30; nunca impide marcar y un navegador sin Battery API no muestra nada. (2) **Alerta al panel:** `TerminalHealthService::evaluateCharger()` (snapshot `no_charger`/`no_charger_since`; solo en línea, con reporte fresco y dentro del horario; `reportedCharging() === null` no cambia nada), alerta `no_charger` (`terminal.no_charger` del catálogo) y eventos `health_no_charger`/`health_charger_ok`. (3) **Recomendaciones en el detalle:** `Terminal::recommendations()` resume qué corregir según `device_report` (sin cargador, pantalla que no se mantiene encendida, app oculta, pestaña, reloj, app vieja) y `TerminalResource` la muestra en la sección «Recomendaciones». Un equipo compartido (celular de ventas) **puede ser terminal**: no hay un campo «compartido», solo estas recomendaciones. Este cambio toca JS: requiere build. **Cartel de batería baja (nov. 2026):** `terminal/low-battery-alert.js` (`describeLowBattery()` pura y `createLowBatteryAlert()` con dependencias inyectadas) muestra `#batteryAlert` bajo el encabezado, en cualquier pantalla (no solo en reposo), cuando `charging === false` y el nivel está por debajo de `GeneralSettings::$terminal_low_battery_percent` (llega en el latido como `config.low_battery_percent`, `sync.js` lo guarda en `terminal_meta`; el mismo nivel que usa `TerminalHealthService::lowBattery()`): «Avise a la encargada para enchufar el equipo»; **Entendido** lo oculta `DISMISS_MINUTES` = 5 y reaparece, y con `CRITICAL_PERCENT` = 10 o menos queda rojo y sin botón. Mientras se ve, `createChargerNotice()` se suprime (`isSuppressed`) para no duplicar avisos. **Recordatorio al panel:** `TerminalHealthService::evaluateBattery()` avisa `terminal.battery_low` al bajar del nivel y, si sigue baja y sin cargador pasadas `BATTERY_REMINDER_HOURS` = 2 (claves `low_battery_since`/`low_battery_reminded` del `health_snapshot`), **una sola vez más** (`TerminalHealthNotification(..., reminder: true)`, evento `health_battery_low_reminder`, con el responsable del equipo); se reinicia al enchufarse. Ambos avisos agregan la línea del **Responsable del equipo**.

**Equipo móvil y ubicación (nov. 2026):** el terminal **no usa GPS por defecto**: las marcaciones de terminal sin ubicación toman las coordenadas de la sucursal (`resolveFallbackLocation()`), y lo que ata un terminal a una sucursal es la vinculación hecha por un administrador. El hueco es un **celular usado como terminal** (caso real: el celular de ventas de una sucursal de Macro) que sale de la sucursal. `terminals.is_mobile` (formulario «Equipo móvil») activa la verificación solo para esos equipos. **Cliente:** el latido devuelve `config.location_check` (= `is_mobile`, `sync.js` lo guarda en `terminal_meta`) y `terminal-offline/location-reader.js` (`createLocationReader()`, dependencias inyectadas) lee `navigator.geolocation` en segundo plano cada `LOCATION_INTERVAL_MS` = 10 min sin bloquear el latido y manda `device.location` (`lat`, `lng`, `accuracy_m`, `read_at`) o `device.location_error` (`denied|unavailable|timeout`; los fallos distintos de permisos se reintentan al minuto). **Servidor:** `TerminalHeartbeatController` solo guarda la ubicación de los equipos móviles y solo la última lectura (nunca historial; `Arr::only` de los cuatro campos); `Terminal::locationStatus()` calcula la distancia (Haversine de `LocationRadiusService`) contra `branch.coordinates`, con radio = `branch.location_radius_m` o `attendance_location_default_radius`, y marca la lectura como no confiable si su precisión es peor que el radio. `TerminalHealthService::evaluateLocation()` cuenta **lecturas** (no latidos: `read_at` distinto del último contado), ignora las no confiables (ni suman ni reinician) y con `OUTSIDE_CONSECUTIVE_READINGS` = 2 seguidas avisa una vez `terminal.outside_branch` (solo en línea y dentro del horario de vigilancia); al volver registra `health_back_in_branch`. Solo avisa: **no** deja marcaciones para revisión ni bloquea. `TerminalAttentionBanner` suma el estado `outside` (según `health_snapshot['outside']`), el detalle muestra «Ubicación» y `Terminal::recommendations()` suma «Volver a la sucursal» y «Permitir la ubicación». Este cambio toca JS: requiere build.

**Reposo de bajo consumo (dic. 2026):** caso Macro: RR.HH. preguntó si los celulares terminal enchufados 24 h se recalientan (la encargada de una sucursal dijo que sí). Entre los 9 modelos reportados solo 3 son AMOLED (A22, A25, S20 FE), así que el negro ayuda poco en el resto: lo que baja carga real es la cámara apagada fuera de horario y el protocolo de RR.HH. (cargar de día y **desconectar al cerrar**). `terminal/rest-mode.js` (`createRestMode()`, dependencias inyectadas): `enter()`/`leave()` desde `enterIdle()`/`exitIdle()`; a los `DARK_AFTER_MS` = 2 min de reposo pone la clase `terminal--dark` en el `body` (negro con solo el reloj, ver el bloque final de `terminal.css`) y espacia la detección de presencia a `PRESENCE_SLOW_MS` = 5 s (`startPresenceCheck(video, cb, intervalMs)`); fuera del horario de vigilancia oscurece de inmediato y apaga cámara (`stopCamera`) y detección, pero **mantiene el Wake Lock** (un celular suspendido no se despierta solo al abrir la sucursal). El servidor informa `config.watch_active` en cada latido (`Terminal::isWithinWatchWindow()`: sucursal o terminal, sin horario = siempre true) y `sync.js` lo guarda en `terminal_meta.watch_active`; el cliente lo lee en el hook de refresco de sync, así que la reanudación al abrir tarda hasta un latido (90 s) y un terminal sin conexión conserva el último valor (tocar la pantalla siempre lo despierta). `resumePresence()` es el único lugar que arranca la presencia en reposo (respeta horario y cámara apagada a mano). Este cambio toca JS y CSS: requiere build. Pendiente: sucursales fuera del país (Departamento y Ciudad solo existen para Paraguay; RR.HH. de Macro cargó 3 personas físicamente en Chile y se les recomendó completar solo la dirección).

**Aprobar un código sin cortar un equipo que marca (nov. 2026):** la bitácora de Macro mostró ~60 solicitudes en 5 días, casi todas de otro dispositivo (`same_device = false`) con `replaces_active_device`, y ninguna desvinculación manual (`revoked`): lo que corta terminales son las aprobaciones de códigos de otros equipos (p. ej. el 16/11 se reemplazó un equipo que latía hacía 51 s). `TerminalPairingRequest::requiresReplacementConfirmation()` (equipo actual en línea y solicitante distinto, o el solicitante ya es otro terminal) hace que `TerminalPairingActions::approve()` pida escribir el nombre del terminal (`nameMatches()` ignora tildes, mayúsculas y espacios; la validación está en la acción, no en el servicio). **Cartel:** `TerminalAttentionBanner::items()` suma `pending` (códigos pendientes) y la vista agrega «Esperan aprobación… Aprobar ahora». **Arranque trabado:** `bootstrap.js::initializeSystem()` lleva un vigía (`INIT_STALL_TIMEOUT_MS` = 20 s sin avanzar → `onError` con el porcentaje); no puede rescatar un hilo principal bloqueado (en el video de Macro el reloj estaba congelado), solo un paso que nunca resuelve. Pendiente decidido y no construido: PIN de administrador en el menú del terminal (el menú no tiene hoy un botón que desvincule), correo para las alertas (en Macro el correo no está configurado).

**Cartel «Cómo dejar el equipo» (nov. 2026):** en reposo el terminal tenía tres carteles sueltos que se apilaban (almacenamiento, cargador, pestaña sin instalar); ahora los junta un solo cartel (`#deviceChecklist` en `components/attendance/terminal-idle.blade.php`, `terminal/device-checklist.js`). `buildChecklist(state)` (pura) devuelve las filas —`connection`, `app`, `power`, `screen`, `camera` con visto si están bien y falla si no; `storage`, `pending` (`PENDING_THRESHOLD` = 20) y `outdated` solo si fallan— y `needsAttention`; **el cartel aparece solo si alguna falla** y se oculta solo al corregirlo. Una fila sin dato (el navegador no informa; wake lock `active: null`; pestaña oculta `error: 'hidden'`) no aparece ni cuenta como falla. **Reutiliza, no duplica:** `install-notice.js` y `charger-notice.js` siguen siendo la fuente de sus textos y reglas y exponen un `onChange` opcional (`createInstallNotice`/`createChargerNotice`; sin elementos propios, `notice: null`); `terminal.js` arma `collect()` con ese estado más `navigator.onLine`, `idleDetection.getWakeLockReport()`, `navigator.permissions.query({name:'camera'})`, `countPendingEvents()`, `isAppOutdated()` y el sondeo de almacenamiento, y reevalúa cada `REFRESH_INTERVAL_MS` = 30 s y en `online`/`offline`. **Ocultar** lo esconde `DISMISS_MINUTES` = 30 (en memoria; el «Ocultar» por sesión de la instalación se quitó). El botón `#btnInstallNoticeInstall` vive dentro del cartel y su visibilidad la sigue manejando `install-notice.js`. Los textos se pintan con `textContent` (nunca HTML). **El cartel de batería baja (`#batteryAlert`) sigue aparte** porque se ve en cualquier pantalla, no solo en reposo. Agregar una condición = una fila en `buildChecklist()` + su dato en `collect()`. Este cambio toca JS y CSS: requiere build.

**PIN de administrador del terminal (nov. 2026):** `terminals.admin_pin_salt`/`admin_pin_hash` (opcional; null = sin PIN). El PIN se define en el formulario con los campos virtuales `admin_pin` (4–8 dígitos) y `clear_admin_pin`, que el mutador `setAdminPinAttribute()`/`setClearAdminPinAttribute()` convierte en sal aleatoria + PBKDF2-SHA256 (`Terminal::deriveAdminPin()`, `ADMIN_PIN_ITERATIONS` = 100000, hex de 64 caracteres, la sal se usa como texto); **nunca se guarda ni se loguea el PIN** y los dos campos van en `$hidden`. Cada cambio queda en la bitácora (`admin_pin_changed`/`admin_pin_removed`, sin payload; el actor solo cuenta si es un `User`, porque con Sanctum `auth()->id()` es el id del terminal y rompía la FK). El latido manda `config.admin_pin` (`{salt, hash, iterations}` o null) y `sync.js` lo guarda en `terminal_meta.admin_pin`; `terminal/admin-pin.js` deriva con WebCrypto (mismo vector que PHP en `admin-pin.test.js`: **mantener ambos en sincronía**) y `createAdminPinGate()` pide el PIN con `terminal/admin-pin-prompt.js` (diálogo `#adminPinModal`) con bloqueo de 1 minuto tras 3 fallos. **Alcance real, decidido:** solo protege «Usar este equipo en este terminal» (`#btnSwitchTerminal`), que es el cambio de identidad que cortó terminales en Macro; el PIN que se pide es el del terminal **anterior** (el guardado en el equipo). No puede proteger «Pedir código nuevo» ni el primer emparejamiento (un equipo sin vincular no conoce ningún PIN) ni es seguridad física (el derivado está en IndexedDB). Opt-in: sin PIN nada cambia. Si se cambia el PIN en el panel, un equipo que ya pasó a `other_terminal` no sincroniza y conserva el anterior hasta abrir el enlace de su terminal.

**Notificaciones de terminales (campanita):** `TerminalPairingService::notifyManagers()` no crea otro aviso mientras el gestor tenga uno sin leer del mismo terminal: actualiza `requests_count` y `created_at`; `settleNotifications()` marca como leídos esos avisos cuando el terminal ya no tiene solicitudes pendientes (al aprobar, rechazar, vencer o vincular). `terminal.provisioned` y `device.mobile_linked` salen por defecto en el resumen diario (`NotificationCatalog` acepta `frequency` en las opciones de cada aviso). Caso real (Macro, nov. 2026): 521 avisos en 2 días, 90% sin leer, 62 solicitudes de vinculación de 3 terminales que perdían el vínculo.

### Service Layer
Business logic lives in `app/Services/`. Each domain has a `*Service` for orchestration and a `*Calculator` for isolated math. PDF generation is handled by dedicated generator classes in the same directory.

### Observers
`app/Observers/` — `AttendanceDayObserver` recalculates daily totals on event changes; `AttendanceEventObserver` validates timestamps; `EmployeeObserver` handles lifecycle hooks.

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

### Public Routes (no auth)
Kiosk/terminal marking and face enrollment run on public routes, served by their own JS entry points:
- `resources/js/attendances/mark.js` — facial clock-in
- `resources/js/attendances/terminal.js` — shared kiosk terminal
- `resources/js/enrollments/capture-face.js` — employee self-enrollment

### Favicon e íconos de marca

- **`public/favicon.ico` (raíz) debe ser idéntico a `public/icons/favicon.ico`.** El navegador pide `/favicon.ico` cuando una página no declara su favicon; la raíz quedó con la "N" anterior al rebrand y la pestaña del Organigrama la mostraba. Al cambiar la marca, reemplazar **ambos** (un test lo exige).
- **Toda vista Blade que sea un documento HTML completo incluye `<x-favicon-links />`** en el `<head>` (el panel Filament lo hace con `->favicon()` en `AdminPanelProvider`). Excepción: los PDF de DomPDF (`views/pdf/`, `org-chart/pdf`), que no se ven en una pestaña. `FaviconConsistencyTest` recorre las vistas y falla si falta.
- **`public/sw.js` sirve `/icons/` network-first** (con la caché como respaldo offline), no cache-first: los íconos no llevan hash en la URL, así que un rebrand quedaba pegado en los dispositivos que ya los habían cacheado (el rebrand del 17/09 no subió `CACHE_VERSION`). **No subir `CACHE_VERSION` solo para refrescar íconos**: borraría también los modelos faciales (`/models/`) que el terminal necesita offline. Los íconos de una PWA ya instalada los toma el navegador del manifest y los refresca por su cuenta; si no, hay que reinstalarla.

### Status Enums
- Employee: `active`, `inactive` (la columna `employees.status` solo admite esos dos: `suspended` se eliminó del enum en `2026_06_08_193136_remove_suspended_from_employee_status`; la suspensión vive en `Contract.status = 'suspended'`)
- Contract: `draft` → `active` → `suspended` / `expired` / `terminated` / `renewed` (distinto del de Employee — no confundir; "por vencer" no es un estado, ver Módulo de Contratos)
- Payroll: `draft` → `processing` → `approved` → `paid`
- Loans: `pending` → `approved` → `disbursed` → `paid` / `rejected` / `cancelled`
- Advances: `pending` → `approved` → `disbursed` → `paid` / `rejected` / `cancelled`
- DisbursementBatch: `pending` → `confirmed` / `partially_confirmed` / `cancelled`
- Merchandise withdrawals: `pending` → `approved` → `paid` / `cancelled`
- EmployeeLeave: `pending` → `approved` / `rejected`
- Liquidación: `draft` → `calculated` → `closed`
- Aguinaldo (item): `pending` → `paid`
- AguinaldoPeriod: `draft` → `processing` → `closed`
- Warnings: sin ciclo de vida (registro documental permanente)
- EmployeeDevice: sin columna de estado real — `status` es un accessor virtual (`active`/`unlinked`) derivado de `unlinked_at IS NULL`

### Key Config Files
- `config/payroll.php` — vacation tiers, payroll rules
- `config/attendance.php` — `ABSENCE_THRESHOLD_MINUTES`, face recognition settings
- `app/Settings/` — runtime settings via Filament Settings plugin (`GeneralSettings`, `PayrollSettings`)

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

### Guía de usuario del panel (`resources/docs/`) — se mantiene al día en cada PR

La guía que ven los usuarios en **Ayuda → Guía de Usuario** (`UserGuide`, `EightyNine\FilamentDocs`) son los `.md` de `resources/docs/`. **Regla (parte de la Definition of Done):** todo cambio visible para el usuario del panel actualiza el capítulo correspondiente **en el mismo PR** — y las capturas si cambia una pantalla. Un PR que cambia la UI sin tocar la guía no está terminado.

**Cuenta como "visible para el usuario":** pantallas, botones, acciones, etiquetas y nombres de menú, estados y badges, filtros, columnas, permisos y quién puede hacer qué, configuración, notificaciones y los flujos de las pantallas públicas (terminal, `/marcar`, `/vincular-dispositivo`). También las **correcciones** que cambian lo que el usuario ve o puede hacer (un renombre de etiqueta incluido: la guía llegó a decir "Regenerar código" cuando el botón se llamaba "Cambiar URL del terminal"). **No cuenta:** refactors internos, tests, cambios sin efecto visible.

**Cómo:**
- Un capítulo por archivo `NN-nombre.md`; el título que se muestra es el primer `# Título` del archivo y el orden del menú es el del prefijo numérico. Para un capítulo nuevo se agrega al final (siguiente número libre) en vez de renumerar los existentes. Si el módulo ya tiene capítulo, se edita ese y se revisan los capítulos que lo mencionan (introducción, configuración, roles y permisos).
- Estilo del resto de la guía: instrucciones impersonales ("Ir a **Asistencias → Terminales**", "Clic en **Aprobar**"), tablas para estados y columnas, citas `>` para advertencias, y nombres de botones/menús **exactamente como están en la UI** — verificarlos contra el código, no de memoria. Para el terminal se usa el género de la UI ("el terminal", "Terminal sin vincular").
- Capturas en `resources/docs/images/NN-nombre.png`, referenciadas como `![Descripción](/docs-images/NN-nombre.png)`. Se toman con viewport **1440×900** (como las existentes), en **español** (`APP_LOCALE=es`, `APP_TIMEZONE=America/Asuncion`; sin eso Filament muestra "Search", "Per page", "2 hours ago") y con datos de demo coherentes (la captura de un modal debe mostrar el mismo registro/código que la fila sobre la que se abrió).
- Si el cambio es una funcionalidad planificada pero todavía no publicada, **no** se documenta como disponible: se documenta en el PR que la entrega.

### Convenciones de pantallas de detalle y catálogos

Reglas surgidas de Horarios (nov. 2026), válidas para todo catálogo con listado, detalle y pestañas:

- **Acciones del encabezado en `ViewRecord`:** **Editar** queda a la vista; lo poco frecuente y lo destructivo (Duplicar, Desactivar, Dar de baja…) va en un `ActionGroup` «Más acciones» (`->label('Más acciones')->icon('heroicon-m-ellipsis-vertical')->color('gray')->button()`), con la acción destructiva en rojo y **al final**, siempre habilitada (si no procede, avisa al pulsarla). Las filas del listado siguen el mismo criterio: la acción de uso diario a la vista y el resto en un `ActionGroup` de tabla.
- **Una sola definición de «vigente»:** si una acción cierra una vigencia con fecha de fin **inclusiva** (Remover deja `valid_until` = hoy), la lista, el contador, el export y el bloqueo de desactivar usan **el mismo criterio** (`valid_until` nulo o posterior a hoy) y la acción pregunta hasta qué fecha. Dos criterios distintos dejan al registro «removido pero visible» y bloqueos que no se pueden resolver.
- **Historial de cambios:** todo catálogo editable es `Auditable` con `$auditInclude` y tiene la pestaña de solo lectura «Historial de cambios» (`AuditsRelationManager`, con `formatAuditFieldsForPresentation()`). Si el formulario reescribe hijos (días, descansos), se registra **un solo** evento `AuditCustom` (`Event::dispatch(new AuditCustom($model))`) con solo lo que cambió, tomando el resumen antes y después en `beforeSave()`/`afterSave()`.
- **Pestañas estándar del detalle:** uso actual (p. ej. Empleados Asignados, con «Hasta»), historial de asignaciones, «quién lo usa» de solo lectura (p. ej. Cargos con este horario) e historial de cambios; con filtros útiles, **Exportar** a Excel respetando los filtros (por ids) y la columna **Empresa** oculta si hay una sola empresa activa. Un campo vacío muestra «Sin cargo», no queda en blanco.
- **Listado:** pestañas por estado con conteos en una sola consulta (`getTabs()`, que abre en Activos) en lugar de un filtro de estado oculto; los resúmenes calculados (`weeklySummaryLabel()`) se muestran en columnas con las relaciones precargadas (`modifyQueryUsing(...->with())`), y **Exportar** usa `getFilteredTableQuery()`.
- **Pruebas de acciones con estado:** probar el **ciclo completo** (asignar → quitar → volver a usar o desactivar **el mismo día**), no solo el caso nuevo; así apareció el bloqueo de Remover.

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

### Descargas de archivos desde acciones Filament

Las acciones Filament corren via Livewire (AJAX) y **no pueden retornar respuestas binarias** desde `->action()` — causa `Malformed UTF-8` al serializar a JSON.

**Patrón correcto para PDFs y descargas:**
1. Crear una ruta autenticada en `routes/web.php` dentro del grupo `auth`
2. Crear (o agregar a) un controller en `app/Http/Controllers/`
3. El generator devuelve `response($pdf->output(), 200, ['Content-Type' => 'application/pdf', ...])`
4. La action usa `->url(fn() => route('foo.bar', $record))->openUrlInNewTab()`

**PDFs on-demand vs almacenados:**
- On-demand (ej. legajo): `response()` directo, sin `Storage::put()` — no hay necesidad de persistirlo
- Almacenados (ej. recibo de nómina): `Storage::disk('public')->put($fileName, $pdf->output())` y se guarda la ruta en BD para re-descargar después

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

### Deployment a producción — Cliente Macro (Sedacosmetica)

**Servidor propio del cliente Macro (Sedacosmetica):** `sedvouco@bh7104` — CentOS, cPanel, **requiere PHP 8.3 o superior** (`/opt/cpanel/ea-php83/root/usr/bin/php`; el `ea-php82` anterior ya no alcanza: `PHP_BIN` de `~/deploy-nominapp.conf` y el cron deben apuntar al mismo binario 8.3, y `deploy.sh verificar` lo comprueba), Node 16 (sin RAM suficiente para Vite build). Esta sección aplica únicamente a la instalación de Macro; ver la sección siguiente para Bar777 (infraestructura de TechForge, mecanismo distinto).

**Limitación Node 16:** Vite 6 + Rollup requieren Node ≥18 y ~512MB RAM para compilar. El servidor falla con `RangeError: WebAssembly.instantiate(): Out of memory`. **Solución permanente: buildear en local y subir assets via rsync.**

**Deploy manual (sin automatización posible):** el hosting de Macro (cPanel, recursos limitados) no permite disparar el deploy automáticamente. El antiguo mecanismo vía webhook (`public/deploy.php`, disparado por GitHub Actions en push a `main`) fue removido del repo (commit `0b1cd93`). **En Macro no hay acceso SSH desde fuera del hosting (confirmado dic. 2026): todo se hace desde la terminal web y el Administrador de archivos de cPanel.** Eso significa que el build se arma en la PC con `Preparar-Build.ps1 -Servidor <usuario@dominio> -SinSubir` (el `-Servidor` es obligatorio aunque no se use), se sube `build.tar.gz` a mano a la carpeta personal del usuario y se corre `~/deploy-nominapp.sh verificar` y `actualizar` en la terminal de cPanel; nunca indicar `scp` ni `rsync` para Macro. Hoy el deploy se hace a mano, ejecutando en orden los mismos pasos que antes corría el webhook:
1. `artisan down`
2. `git pull origin main`
3. `composer install --no-dev --optimize-autoloader`
4. `artisan migrate --force`
5. `artisan optimize:clear && optimize && filament:optimize`
6. `artisan queue:restart`
7. `artisan up`

Al ser manual, no hay log ni rollback automático — si un paso falla, hay que diagnosticarlo y ejecutar `artisan up` a mano para restaurar el sitio antes de reintentar.

**Antes de deployar manualmente a Macro verificar:**
- El motor por defecto del servidor es **MyISAM**: poner `DB_ENGINE=InnoDB` en el `.env` **antes** de migrar (`config/database.php` lo lee; vacío o sin definir deja el del servidor). Sin eso la primera migración falla con «Specified key was too long» y deja la tabla a medias. No hace falta cron de cola (nada usa `ShouldQueue`): solo el del programador
- Si hay nuevas variables de entorno (`.env`), agregarlas al servidor antes de correr el deploy
- Si hay cambios en assets frontend (Blade, JS, CSS), buildear en local y subir via rsync antes del deploy:
```bash
npm run build
rsync -avz --delete public/build/ sedvouco@bh7104:/ruta/nominapp/public/build/
```

**Script de deploy para servidores cPanel (`scripts/cpanel/`):** `deploy.sh` (servidor; modos `verificar`, `actualizar`, `restaurar [--db]`, `logs` (rota `storage/logs/cron.log` por encima de `LOG_MAX_MB`; `actualizar` también lo hace y `verificar` avisa de `cron.log` grande, `LOG_LEVEL=debug` y `APP_DEBUG=true` en producción); se copia a un temporal antes de ejecutarse porque `git pull` puede reemplazarlo; lee `~/deploy-nominapp.conf`, fuera del repo; recupera solo el sitio si falla antes de migrar y lo deja en mantenimiento si falla después) y `Preparar-Build.ps1` (PC; arma `build.tar.gz` con `public/build/commit.txt` y lo sube por `scp`; va en ASCII). Guía: `docs/deploy-cpanel.md`. Mantenerlos en ASCII y sin nombres de clientes ni hosts. `verificar` también comprueba que `PHP_BIN` cumpla lo que exigen `vendor/composer/platform_check.php` y el `composer.json` de `origin/<rama>` (`check_php_requirements()`): antes un `PHP_BIN` viejo pasaba la verificación y `artisan down` fallaba recién al actualizar. La lista de commits pendientes usa `git log -15` (con `pipefail`, `| head -15` abortaba con código 141 si había más de 15). Un test (`CpanelDeployScriptsTest`) también exige que `composer.lock` coincida con `composer.json`.

**Variables de entorno requeridas en producción:**
- `GOOGLE_MAPS_API_KEY` — requerida por `cheesegrits/filament-google-maps` para el mapa de sucursales

**Scheduler configurado** (`crontab -l`):
```
* * * * * cd /ruta/nominapp && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> storage/logs/cron.log 2>&1
```
Tareas activas: `app:calculate-attendance` (23:00 diario), `attendance:check-missing` (cada 15min, 6am-8pm, lun-sáb), `face:expire-enrollments` (cada hora), `contracts:expire` (00:05 diario), `contracts:notify-expiring` (08:00 diario), `audits:purge` (03:00 diario).

### Deployment a Bar777 (VPS TechForge — CloudPanel)

Distinto del servidor cPanel de arriba. Bar777 corre en un VPS de TechForge (`144.202.33.145`, CloudPanel), con su propio site user y checkout del repo (la instancia Arca ya no existe).

**Mecanismo:** GitHub Actions se conecta directo por SSH y ejecuta el deploy él mismo (no hay webhook ni script server-side como `deploy.php`). La lógica del pipeline vive en un **workflow reusable** compartido: `nextup-py/deploy-actions/.github/workflows/laravel-deploy.yml`. El `deploy.yml` de este repo (`nominapp`) es solo un caller con un job por instancia (`deploy-bar777`, `deploy-nextup-demo`), disparado manualmente vía `workflow_dispatch` eligiendo la instancia.

**Usuario SSH dedicado:** `bar777-deploy` (usuario SSH separado del site user original de CloudPanel, creados en Sites → SSH/FTP → Add User). Tiene su propia clave SSH y está en el grupo Unix del site user (acceso a archivos vía permisos de grupo, no por ser dueño).

**Deploy Key de solo lectura:** `git pull` en el servidor se autentica con una Deploy Key de solo lectura del repo (guardada en `~/.ssh/id_ed25519` de `bar777-deploy`). Es independiente de la clave SSH que usa GitHub Actions para conectarse al servidor.

**Pasos del deploy** (job `deploy`, corre después de que pasa el job `test` con Pest + MySQL de servicio):
1. `artisan down`
2. `git pull origin main`
3. `composer install --no-dev --optimize-autoloader`
4. `artisan storage:link` (idempotente)
5. `npm ci` + build de Vite con ruta absoluta (`node_modules/.bin/vite build`, no `npm run build`, por riesgo de PATH en shell no interactiva)
6. Backup de BD (`mysqldump` + rotación de 7)
7. `artisan migrate --force`
8. `livewire:publish --assets`, `filament:assets`, `optimize:clear`, `optimize`, `filament:optimize`, `queue:restart`
9. `artisan up`
10. Rollback automático (`trap ERR`) al SHA anterior si cualquier paso falla
11. Tag de release best-effort (`|| true` — la Deploy Key es de solo lectura, no puede pushear tags)
12. Health check HTTP post-deploy

**Secrets** (Repository secrets en `nominapp`, prefijados `BAR777_*` / `NEXTUP_DEMO_*` — no Environment secrets, porque un job que llama a un reusable workflow no puede tener `environment:` seteado): `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY`, `DEPLOY_PATH`, `APP_URL`.

**Documentación completa** (arquitectura, gotchas encontrados, decisiones de diseño): ver `nominapp-pipeline-deploy-ssh-reusable-workflow.md` en Drive, carpeta `05-Infraestructura`.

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

### Ciclo de vida de módulos con cuotas (Préstamos, Retiros de Mercadería)

Patrón estándar para módulos que generan cuotas descontadas en nómina:

- **`reject()`**: solo desde `pending` — la solicitud nunca fue aprobada, no hay cuotas generadas.
- **`cancel()`**: solo desde `approved`, y solo si `paid_installments_count === 0` — previene cancelar registros que ya tienen cuotas descontadas en nómina.

```php
public function cancel(): array
{
    if (! $this->isApproved()) {
        return ['success' => false, 'message' => 'Solo se pueden cancelar retiros aprobados.'];
    }
    if ($this->paid_installments_count > 0) {
        return ['success' => false, 'message' => "No se puede cancelar: {$this->paid_installments_count} cuota(s) ya descontadas."];
    }
    // ...
}
```

La modal de confirmación de cancelar debe advertir explícitamente si hay cuotas pendientes (aunque ninguna pagada), para que el usuario sepa cuántas cuotas se eliminarán.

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

### Terminal: tiempo de identificación, confirmar salida por terminal y Habilitar celular

- El cliente mide cada identificación (`identification-stats.js`, últimas 20) y la manda en el reporte del dispositivo; `Terminal::identificationTiming()`/`isIdentificationSlow()` (> `SLOW_IDENTIFICATION_MS`) alimentan «Tiempo de identificación» del detalle.
- `terminals.confirm_exit` (null = heredar `terminal_confirm_exit`): `Terminal::confirmExitEnabled()`, selector Heredar/Sí/No y acción masiva `set_confirm_exit`.
- Ficha del empleado: acción **Habilitar celular** (`Employee::enableMobileMarking()`, permiso `update_employee`) con enlace de WhatsApp (`mobileLinkWhatsappUrl()`).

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

### Important Notes
- Monetary values use `decimal:2` cast
- `Employee::getAdvanceReferenceSalary()` para jornaleros = días presentes del período vigente × jornal **más** el descanso semanal devengado, calculado con `RestDayCalculator::calculateForRange()` (la misma regla que la nómina, vía `calculate()`): el adelanto nunca supera el bruto que luego paga el recibo. El descanso es proporcional por semana ISO (`min(días, 6) × jornal / 6`), sin esperar a que cierre la semana. Horas extra y otros conceptos no entran. El período vigente se busca por fecha (`Carbon::today()->toDateString()`), no por `now()`: comparar `end_date` (date) contra una hora dejaba la referencia en `null` el último día del período.
- Loan installment amount cannot exceed 25% of salary (Art. 245 CLT) — validated in `Loan::activate()`
- Advance salary cap validation (mensual only) is in `Advance::approve()` — compares sum of all active advances against gross monthly salary
- Mobile mode is for remote employees using their own device, **not** a shared kiosk
- Terminal/kiosk mode is a shared device per branch
- `attendance:check-missing` — corre cada 15 min entre 06:00-20:00. En cada corrida evalúa tanto la fecha pedida (`--date` o "hoy") como el día anterior, no solo la actual: un empleado cuyo turno (horario fijo o rotación) arranca de noche (ej. 22:00) y falta esa noche nunca llega a pasar su propio umbral antes de las 20:00 (fin de la ventana del cron) — sin mirar un día atrás, la corrida del día siguiente nunca revisaba el turno de la noche anterior que quedó sin marcar. Mirar siempre un día atrás no agrega costo real para turnos diurnos normales: el registro de ayer ya existe (se creó el mismo día dentro de la ventana del cron), así que ese chequeo extra se salta por "ya tiene registro".
- Auditoría (`audits` table): retención configurable en `GeneralSettings::$audit_retention_months` (default 24 meses, editable en Configuración General; 0 = conservar siempre). `audits:purge` (diario 03:00) elimina por lotes de 5000 los registros más antiguos que ese corte; admite `--months=N` (reemplaza la configuración) y `--dry-run`. La misma retención aplica a todos los modelos, financieros incluidos. Índice `audits_created_at_index` para que la purga no escanee la tabla.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to enhance the user's satisfaction building Laravel applications.

## Foundational Context
This application is a Laravel application and its main Laravel ecosystems package & versions are below. You are an expert with them all. Ensure you abide by these specific packages & versions.

- php - 8.4.6
- filament/filament (FILAMENT) - v3
- laravel/framework (LARAVEL) - v12
- laravel/prompts (PROMPTS) - v0
- livewire/livewire (LIVEWIRE) - v3
- laravel/mcp (MCP) - v0
- laravel/pint (PINT) - v1
- laravel/sail (SAIL) - v1
- pestphp/pest (PEST) - v3
- phpunit/phpunit (PHPUNIT) - v11
- vue (VUE) - v3
- tailwindcss (TAILWINDCSS) - v4

## Conventions
- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts
- Do not create verification scripts or tinker when tests cover that functionality and prove it works. Unit and feature tests are more important.

## Application Structure & Architecture
- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling
- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Replies
- Be concise in your explanations - focus on what's important rather than explaining obvious details.

## Documentation Files
- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

## Laravel Boost
- Laravel Boost is an MCP server that comes with powerful tools designed specifically for this application. Use them.

## Artisan
- Use the `list-artisan-commands` tool when you need to call an Artisan command to double-check the available parameters.

## URLs
- Whenever you share a project URL with the user, you should use the `get-absolute-url` tool to ensure you're using the correct scheme, domain/IP, and port.

## Tinker / Debugging
- You should use the `tinker` tool when you need to execute PHP to debug code or query Eloquent models directly.
- Use the `database-query` tool when you only need to read from the database.

## Reading Browser Logs With the `browser-logs` Tool
- You can read browser logs, errors, and exceptions using the `browser-logs` tool from Boost.
- Only recent browser logs will be useful - ignore old logs.

## Searching Documentation (Critically Important)
- Boost comes with a powerful `search-docs` tool you should use before any other approaches when dealing with Laravel or Laravel ecosystem packages. This tool automatically passes a list of installed packages and their versions to the remote Boost API, so it returns only version-specific documentation for the user's circumstance. You should pass an array of packages to filter on if you know you need docs for particular packages.
- The `search-docs` tool is perfect for all Laravel-related packages, including Laravel, Inertia, Livewire, Filament, Tailwind, Pest, Nova, Nightwatch, etc.
- You must use this tool to search for Laravel ecosystem documentation before falling back to other approaches.
- Search the documentation before making code changes to ensure we are taking the correct approach.
- Use multiple, broad, simple, topic-based queries to start. For example: `['rate limiting', 'routing rate limiting', 'routing']`.
- Do not add package names to queries; package information is already shared. For example, use `test resource table`, not `filament 4 test resource table`.

### Available Search Syntax
- You can and should pass multiple queries at once. The most relevant results will be returned first.

1. Simple Word Searches with auto-stemming - query=authentication - finds 'authenticate' and 'auth'.
2. Multiple Words (AND Logic) - query=rate limit - finds knowledge containing both "rate" AND "limit".
3. Quoted Phrases (Exact Position) - query="infinite scroll" - words must be adjacent and in that order.
4. Mixed Queries - query=middleware "rate limit" - "middleware" AND exact phrase "rate limit".
5. Multiple Queries - queries=["authentication", "middleware"] - ANY of these terms.

=== php rules ===

## PHP

- Always use curly braces for control structures, even if it has one line.

### Constructors
- Use PHP 8 constructor property promotion in `__construct()`.
    - <code-snippet>public function __construct(public GitHub $github) { }</code-snippet>
- Do not allow empty `__construct()` methods with zero parameters unless the constructor is private.

### Type Declarations
- Always use explicit return type declarations for methods and functions.
- Use appropriate PHP type hints for method parameters.

<code-snippet name="Explicit Return Types and Method Params" lang="php">
protected function isAccessible(User $user, ?string $path = null): bool
{
    ...
}
</code-snippet>

## Comments
- Prefer PHPDoc blocks over inline comments. Never use comments within the code itself unless there is something very complex going on.

## PHPDoc Blocks
- Add useful array shape type definitions for arrays when appropriate.

## Enums
- Typically, keys in an Enum should be TitleCase. For example: `FavoritePerson`, `BestLake`, `Monthly`.

=== tests rules ===

## Test Enforcement

- Every change must be programmatically tested. Write a new test or update an existing test, then run the affected tests to make sure they pass.
- Run the minimum number of tests needed to ensure code quality and speed. Use `php artisan test --compact` with a specific filename or filter.

=== laravel/core rules ===

## Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using the `list-artisan-commands` tool.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Database
- Always use proper Eloquent relationship methods with return type hints. Prefer relationship methods over raw queries or manual joins.
- Use Eloquent models and relationships before suggesting raw database queries.
- Avoid `DB::`; prefer `Model::query()`. Generate code that leverages Laravel's ORM capabilities rather than bypassing them.
- Generate code that prevents N+1 query problems by using eager loading.
- Use Laravel's query builder for very complex database operations.

### Model Creation
- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `list-artisan-commands` to check the available options to `php artisan make:model`.

### APIs & Eloquent Resources
- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

### Controllers & Validation
- Always create Form Request classes for validation rather than inline validation in controllers. Include both validation rules and custom error messages.
- Check sibling Form Requests to see if the application uses array or string based validation rules.

### Queues
- Use queued jobs for time-consuming operations with the `ShouldQueue` interface.

### Authentication & Authorization
- Use Laravel's built-in authentication and authorization features (gates, policies, Sanctum, etc.).

### URL Generation
- When generating links to other pages, prefer named routes and the `route()` function.

### Configuration
- Use environment variables only in configuration files - never use the `env()` function directly outside of config files. Always use `config('app.name')`, not `env('APP_NAME')`.

### Testing
- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

### Vite Error
- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== laravel/v12 rules ===

## Laravel 12

- Use the `search-docs` tool to get version-specific documentation.
- Since Laravel 11, Laravel has a new streamlined file structure which this project uses.

### Laravel 12 Structure
- In Laravel 12, middleware are no longer registered in `app/Http/Kernel.php`.
- Middleware are configured declaratively in `bootstrap/app.php` using `Application::configure()->withMiddleware()`.
- `bootstrap/app.php` is the file to register middleware, exceptions, and routing files.
- `bootstrap/providers.php` contains application specific service providers.
- The `app\Console\Kernel.php` file no longer exists; use `bootstrap/app.php` or `routes/console.php` for console configuration.
- Console commands in `app/Console/Commands/` are automatically available and do not require manual registration.

### Database
- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.
- Laravel 12 allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models
- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== livewire/core rules ===

## Livewire

- Use the `search-docs` tool to find exact version-specific documentation for how to write Livewire and Livewire tests.
- Use the `php artisan make:livewire [Posts\CreatePost]` Artisan command to create new components.
- State should live on the server, with the UI reflecting it.
- All Livewire requests hit the Laravel backend; they're like regular HTTP requests. Always validate form data and run authorization checks in Livewire actions.

## Livewire Best Practices
- Livewire components require a single root element.
- Use `wire:loading` and `wire:dirty` for delightful loading states.
- Add `wire:key` in loops:

    ```blade
    @foreach ($items as $item)
        <div wire:key="item-{{ $item->id }}">
            {{ $item->name }}
        </div>
    @endforeach
    ```

- Prefer lifecycle hooks like `mount()`, `updatedFoo()` for initialization and reactive side effects:

<code-snippet name="Lifecycle Hook Examples" lang="php">
    public function mount(User $user) { $this->user = $user; }
    public function updatedSearch() { $this->resetPage(); }
</code-snippet>

## Testing Livewire

<code-snippet name="Example Livewire Component Test" lang="php">
    Livewire::test(Counter::class)
        ->assertSet('count', 0)
        ->call('increment')
        ->assertSet('count', 1)
        ->assertSee(1)
        ->assertStatus(200);
</code-snippet>

<code-snippet name="Testing Livewire Component Exists on Page" lang="php">
    $this->get('/posts/create')
    ->assertSeeLivewire(CreatePost::class);
</code-snippet>

=== livewire/v3 rules ===

## Livewire 3

### Key Changes From Livewire 2
- These things changed in Livewire 3, but may not have been updated in this application. Verify this application's setup to ensure you conform with application conventions.
    - Use `wire:model.live` for real-time updates, `wire:model` is now deferred by default.
    - Components now use the `App\Livewire` namespace (not `App\Http\Livewire`).
    - Use `$this->dispatch()` to dispatch events (not `emit` or `dispatchBrowserEvent`).
    - Use the `components.layouts.app` view as the typical layout path (not `layouts.app`).

### New Directives
- `wire:show`, `wire:transition`, `wire:cloak`, `wire:offline`, `wire:target` are available for use. Use the documentation to find usage examples.

### Alpine
- Alpine is now included with Livewire; don't manually include Alpine.js.
- Plugins included with Alpine: persist, intersect, collapse, and focus.

### Lifecycle Hooks
- You can listen for `livewire:init` to hook into Livewire initialization, and `fail.status === 419` for the page expiring:

<code-snippet name="Livewire Init Hook Example" lang="js">
document.addEventListener('livewire:init', function () {
    Livewire.hook('request', ({ fail }) => {
        if (fail && fail.status === 419) {
            alert('Your session expired');
        }
    });

    Livewire.hook('message.failed', (message, component) => {
        console.error(message);
    });
});
</code-snippet>

=== pint/core rules ===

## Laravel Pint Code Formatter

- You must run `vendor/bin/pint --dirty` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test`, simply run `vendor/bin/pint` to fix any formatting issues.

=== pest/core rules ===

## Pest
### Testing
- If you need to verify a feature is working, write or update a Unit / Feature test.

### Pest Tests
- All tests must be written using Pest. Use `php artisan make:test --pest {name}`.
- You must not remove any tests or test files from the tests directory without approval. These are not temporary or helper files - these are core to the application.
- Tests should test all of the happy paths, failure paths, and weird paths.
- Tests live in the `tests/Feature` and `tests/Unit` directories.
- Pest tests look and behave like this:
<code-snippet name="Basic Pest Test Example" lang="php">
it('is true', function () {
    expect(true)->toBeTrue();
});
</code-snippet>

### Running Tests
- Run the minimal number of tests using an appropriate filter before finalizing code edits.
- To run all tests: `php artisan test --compact`.
- To run all tests in a file: `php artisan test --compact tests/Feature/ExampleTest.php`.
- To filter on a particular test name: `php artisan test --compact --filter=testName` (recommended after making a change to a related file).
- When the tests relating to your changes are passing, ask the user if they would like to run the entire test suite to ensure everything is still passing.

### Pest Assertions
- When asserting status codes on a response, use the specific method like `assertForbidden` and `assertNotFound` instead of using `assertStatus(403)` or similar, e.g.:
<code-snippet name="Pest Example Asserting postJson Response" lang="php">
it('returns all', function () {
    $response = $this->postJson('/api/docs', []);

    $response->assertSuccessful();
});
</code-snippet>

### Mocking
- Mocking can be very helpful when appropriate.
- When mocking, you can use the `Pest\Laravel\mock` Pest function, but always import it via `use function Pest\Laravel\mock;` before using it. Alternatively, you can use `$this->mock()` if existing tests do.
- You can also create partial mocks using the same import or self method.

### Datasets
- Use datasets in Pest to simplify tests that have a lot of duplicated data. This is often the case when testing validation rules, so consider this solution when writing tests for validation rules.

<code-snippet name="Pest Dataset Example" lang="php">
it('has emails', function (string $email) {
    expect($email)->not->toBeEmpty();
})->with([
    'james' => 'james@laravel.com',
    'taylor' => 'taylor@laravel.com',
]);
</code-snippet>

=== tailwindcss/core rules ===

## Tailwind CSS

- Use Tailwind CSS classes to style HTML; check and use existing Tailwind conventions within the project before writing your own.
- Offer to extract repeated patterns into components that match the project's conventions (i.e. Blade, JSX, Vue, etc.).
- Think through class placement, order, priority, and defaults. Remove redundant classes, add classes to parent or child carefully to limit repetition, and group elements logically.
- You can use the `search-docs` tool to get exact examples from the official documentation when needed.

### Spacing
- When listing items, use gap utilities for spacing; don't use margins.

<code-snippet name="Valid Flex Gap Spacing Example" lang="html">
    <div class="flex gap-8">
        <div>Superior</div>
        <div>Michigan</div>
        <div>Erie</div>
    </div>
</code-snippet>

### Dark Mode
- If existing pages and components support dark mode, new pages and components must support dark mode in a similar way, typically using `dark:`.

=== tailwindcss/v4 rules ===

## Tailwind CSS 4

- Always use Tailwind CSS v4; do not use the deprecated utilities.
- `corePlugins` is not supported in Tailwind v4.
- In Tailwind v4, configuration is CSS-first using the `@theme` directive — no separate `tailwind.config.js` file is needed.

<code-snippet name="Extending Theme in CSS" lang="css">
@theme {
  --color-brand: oklch(0.72 0.11 178);
}
</code-snippet>

- In Tailwind v4, you import Tailwind using a regular CSS `@import` statement, not using the `@tailwind` directives used in v3:

<code-snippet name="Tailwind v4 Import Tailwind Diff" lang="diff">
   - @tailwind base;
   - @tailwind components;
   - @tailwind utilities;
   + @import "tailwindcss";
</code-snippet>

### Replaced Utilities
- Tailwind v4 removed deprecated utilities. Do not use the deprecated option; use the replacement.
- Opacity values are still numeric.

| Deprecated |	Replacement |
|------------+--------------|
| bg-opacity-* | bg-black/* |
| text-opacity-* | text-black/* |
| border-opacity-* | border-black/* |
| divide-opacity-* | divide-black/* |
| ring-opacity-* | ring-black/* |
| placeholder-opacity-* | placeholder-black/* |
| flex-shrink-* | shrink-* |
| flex-grow-* | grow-* |
| overflow-ellipsis | text-ellipsis |
| decoration-slice | box-decoration-slice |
| decoration-clone | box-decoration-clone |
</laravel-boost-guidelines>

## Claude Code Plugins

### Flujo de trabajo con Superpowers

Antes de implementar cualquier feature o cambio significativo, usá el flujo de planificación:

1. `/superpowers:brainstorm` — para explorar el enfoque antes de codear (útil en features nuevas como nuevos calculadores)
2. `/superpowers:write-plan` — para generar un plan de implementación paso a paso
3. `/superpowers:execute-plan` — para ejecutar el plan en batches controlados

**Cuándo usarlo en Nominapp:**
- Features nuevas que tocan el pipeline de nómina (`PayrollService`) — siempre planificar antes
- Nuevos módulos o Resources de Filament
- Cambios en ciclos de vida de modelos (nuevos estados, transiciones)
- Integraciones con calculadoras existentes

**Cuándo ir directo sin planificación:**
- Fixes puntuales (typos, labels, colores)
- Ajustes de UI en Filament (columnas, filtros, acciones)
- Migraciones simples sin lógica de negocio

### Code Review

Ejecutar `/code-review` antes de cada PR o deploy importante.

**Prioridades para este proyecto:**
- Verificar que los cambios al pipeline de nómina respetan el orden fijo de calculadoras (pasos 1–9 en `PayrollService`)
- Idempotencia en calculadoras (`LoanInstallmentCalculator`, `AdvanceCalculator`, `MerchandiseInstallmentCalculator`)
- Limpieza correcta en `Payroll::booted()` al eliminar nóminas
- Ciclos de vida de modelos — las transiciones de estado deben validar el estado previo

### Security Review

Ejecutar `/security-review` antes de deploys que toquen:
- `WarningController`, `ContractController` y cualquier controller con generación de PDF
- Endpoints de asistencia y reconocimiento facial
- Exports bancarios (`BankPaymentExportService`, `DisbursementBatch`)
- Cualquier acción masiva (bulk actions) en Filament

### Frontend Design

El skill de frontend-design se activa automáticamente al trabajar en vistas Blade y componentes Livewire.

**Stack de UI en este proyecto:**
- Filament 3.3 para el panel admin — respetar los componentes nativos de Filament antes de crear custom
- Tailwind CSS v4 con configuración CSS-first (`@theme` en lugar de `tailwind.config.js`)
- Dark mode obligatorio si la página o componente existente lo soporta
- Sin emojis en la UI
- Locale `es`, moneda Guaraní (Gs.), timezone `America/Asuncion`

### Memoria entre sesiones (Claude MEM)

Claude MEM captura contexto automáticamente. Para maximizar su utilidad:
- Al iniciar una sesión, mencioná el módulo en el que vas a trabajar
- Si retomás un trabajo interrumpido, describí brevemente el último estado
- Las decisiones de arquitectura importantes quedan registradas automáticamente