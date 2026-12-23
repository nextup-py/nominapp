# Créditos y pagos: préstamos, adelantos, mercadería, lotes bancarios y efectivo

Detalle movido desde `CLAUDE.md` (sin cambios de contenido). `CLAUDE.md` indica cuándo leer este archivo.

### Módulo de Préstamos

**Ciclo de vida:** `pending` → `activate()` → `approved` → `disburse()` → `disbursed` → auto-`paid` (`checkIfPaid()` cuando todas las cuotas están pagadas). Desde `pending`: `reject()` → `rejected`. Desde `pending` / `approved`: `cancel()` → `cancelled`.

**Integración con nómina — pipeline de deducción:**
`LoanInstallmentCalculator.calculate()` se ejecuta **antes** que `DeductionCalculator` en `PayrollService`. Por cada cuota con `due_date` dentro del período y estado `pending`, crea un `EmployeeDeduction` puntual (`start_date = end_date = due_date`) usando el código `PRE001`. `DeductionCalculator` luego las procesa junto al resto de deducciones del empleado de forma uniforme.

**Dependencia crítica:** El registro `PRE001` debe existir en la tabla `deductions`. Sembrado por `ProductionSeeder` y `DeductionSeeder`. Sin él, las cuotas se omiten con un warning en el log.

**Idempotencia:** Llamar a `calculate()` dos veces en el mismo período no duplica `EmployeeDeduction`. Si la cuota ya tiene `employee_deduction_id`, actualiza el registro existente.

**Limpieza al eliminar nómina (reversión de cuotas al borrar un recibo, dic. 2026):** `Payroll::booted()` identifica las cuotas de préstamos y de mercadería **por `payroll_id`** (incluye las vencidas de períodos anteriores cobradas en ese recibo); solo las cuotas sin `payroll_id`, anteriores a que se guardara, se reconocen por vencimiento dentro del período. Las vuelve a `pending`, recalcula `outstanding_balance` desde las pendientes, devuelve a `disbursed` un préstamo (o a `approved` un retiro) que había quedado `paid` y elimina sus `EmployeeDeduction`. **Bug corregido:** antes filtraba préstamos `approved` (las cuotas se cobran de préstamos `disbursed`), así que borrar un recibo nunca revertía las cuotas de préstamos; y al revertir por rango de fechas podía devolver a pendiente una cuota que había descontado **otro** recibo. Test: `OverdueInstallmentsTest`.

**UI — acciones disponibles según estado:**
- `pending`: Aprobar, Rechazar, Cancelar, Editar. Sin DeleteAction en ViewRecord.
- `approved`: Marcar como Entregado, Cancelar, Descargar PDF.
- `disbursed` / `paid`: Descargar PDF. Sin acciones de mutación.
- `rejected` / `cancelled`: sin acciones disponibles.

**Reglas de préstamos (dic. 2026):** `LoanInstallmentCalculator` cobra **todas** las cuotas `pending` de préstamos `disbursed` con `due_date` hasta el fin del período, no solo las del período: las vencidas de períodos anteriores (Macro casi no generó nóminas, así que quedaban sin cobrar y el préstamo nunca llegaba a `paid`) se agrupan en la deducción PRE001 fechada con el inicio del período (`max(due_date, start_date)`) para que `DeductionCalculator` las tome, con la nota «N vencida(s) de períodos anteriores». No hay `disbursed_at`: un préstamo entregado después de su primer vencimiento cobra las anteriores en la siguiente nómina. `PayrollPreflightService` suma dos avisos informativos (no están en `RESOLVE_FIRST`): `overdue_loan_installments` y `loan_cap_exceeded` (suma de cuotas a cobrar sobre `loan_installment_cap_percent` de `Loan::deductionBaseFor()`); solo informan, no recortan. `Loan::reject($reason, $rejectedById)` **exige el motivo** y guarda `reject_reason`, `rejected_by_id` y `rejected_at` (migración `add_rejection_to_loans_table`; en `$auditInclude`; los rechazados anteriores conservan el texto en `notes` y muestran «Sin registro» en la sección **Rechazo**). `Loan::cancel()` se bloquea con `disbursement_batch_id` (retirarlo del lote primero). `generateInstallments()` usa `addMonthsNoOverflow($i - 1)` desde la primera cuota (antes `addMonth()` acumulado: 31/1 → 3/3). Se quitó de `CreateLoan` la advertencia de deuda total, inalcanzable porque un préstamo activo ya detiene la creación.

**Pantalla y comprobante de entrega (dic. 2026):** la ficha (`ViewLoan`) deja a la vista Aprobar, Marcar como Entregado y Editar y agrupa en «Más acciones» Descargar PDF, Rechazar y Cancelar (rojo, al final); las filas del listado dejan Aprobar y Marcar Entregado y agrupan Cambiar método de pago, Rechazar y Descargar PDF. `Loan::disburse($userId, ?$receiptPath)` guarda `disbursed_at`, `disbursed_by_id` y `disbursement_receipt_path` (migración `add_disbursement_to_loans_table`; en `$auditInclude`; lo anterior queda en nulo y la sección **Entrega** del detalle muestra «Sin registro»). El comprobante es **opcional** y va al disco privado `local` (`Loan::RECEIPT_DISK`, carpeta `loans/receipts`) servido por `loans.receipt` (`can:view`, sin caché, 404 si falta el archivo); el campo del formulario de «Marcar como Entregado» declara `->visibility('private')` (ver «Gotcha: FileUpload en disco privado sin visibility('private')» en `nomina.md`). También lo guardan los otros caminos de `disburse()` (lote bancario y planilla de efectivo, sin comprobante). La sección **Aprobación** del detalle ahora también se ve con el préstamo entregado (antes solo Aprobado o Pagado). `disbursed_at` aún **no** lo usa el calculador de cuotas.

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

**Pantalla y comprobante (dic. 2026):** la ficha (`ViewAdvance`) deja a la vista Aprobar, Marcar Entregado y Editar y agrupa en «Más acciones» Descargar PDF, Desaprobar, Revertir, Rechazar y Cancelar (rojo, al final); las filas del listado dejan Aprobar y Marcar Entregado y agrupan el resto. El comprobante de entrega va al disco privado `local` (`Advance::RECEIPT_DISK`, carpeta `advances/receipts`) y se sirve por `advances.receipt` (`can:view`, sin caché, 404 si falta el archivo); la migración `move_advance_receipts_to_private_disk` movió los existentes (idempotente, misma ruta relativa) y `revertToApproved()` borra el archivo del disco privado. El campo del formulario declara `->visibility('private')` (ver «Gotcha: FileUpload en disco privado sin visibility('private')» en `nomina.md`).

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
`MerchandiseInstallmentCalculator.calculate()` se ejecuta antes que `DeductionCalculator` en `PayrollService`. Por cada cuota `pending` de un retiro `approved` con `due_date` **hasta el fin del período** (dic. 2026: antes solo las del período, y una cuota vencida en un período sin nómina no se cobraba nunca), crea un `EmployeeDeduction` puntual usando el código `MER001`, con la misma regla que préstamos: las vencidas de períodos anteriores van en la fila del primer día del período con la nota «N vencida(s) de períodos anteriores». `DeductionCalculator` luego las procesa de forma uniforme. `PayrollPreflightService` suma el aviso informativo `overdue_merchandise_installments` (no está en `RESOLVE_FIRST`).

**Dependencia crítica:** El registro `MER001` debe existir en la tabla `deductions`. Sembrado por `ProductionSeeder` y `DeductionSeeder`. Sin él, las cuotas se omiten con un warning en el log.

**Idempotencia:** Llamar a `calculate()` dos veces en el mismo período no duplica `EmployeeDeduction`. Si la cuota ya tiene `employee_deduction_id`, actualiza el registro existente.

**Limpieza al eliminar nómina:** `Payroll::booted()` revierte a `pending` las cuotas descontadas por ese recibo, restaura `outstanding_balance`, devuelve a `approved` un retiro que había quedado `paid` y elimina sus `EmployeeDeduction` (ver «Reversión de cuotas al borrar un recibo» en el módulo de préstamos).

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

**Pagos en efectivo (`CashPaymentSheet`, `CashPaymentSheetItem`, `CashPaymentSheetService`, página `CashPayments`, slug `pagos-en-efectivo`, grupo Nóminas):** análogo en efectivo del lote bancario, con constancia firmada. `create($type, $companyId, $periodId, ...)` arma una planilla `pending` con todo lo **elegible** (`eligible()`: `payment_method = 'cash'`, estado previo a la entrega —recibo y adelanto `approved`, préstamo `approved`, aguinaldo `pending`—, sin lote bancario y fuera de otra planilla pendiente; en planilla de salarios filtra por `payroll_period_id`; la empresa sale de la sucursal del empleado) y copia concepto y monto a cada renglón. `confirm($sheet, $signedPath, $notDeliveredIds, $userId)` exige la planilla firmada y aplica **la transición de cada módulo** (`Payroll::markAsDisbursed()`, `Advance::markAsDisbursed()`, `Loan::disburse()`, `Aguinaldo::markAsPaid()`); quien no cobró queda con `delivered = false` y vuelve a ser elegible, y un registro que ya no está en el estado esperado se omite y se cuenta. `cancel()` libera los pagos. Una planilla nunca se elimina (hook `deleting`). El botón `mark_cash_paid` de `ViewPayrollPeriod` (recibos directo a `paid`) sigue existiendo aparte. La firmada se guarda en el disco privado `local` (`cash-sheets/`) y se sirve por `cash-sheets.signed`; el campo del formulario de «Registrar la entrega» declara `->visibility('private')` (ver «Gotcha: FileUpload en disco privado sin visibility('private')» en `nomina.md`). `cash-sheets.sheet` y `cash-sheets.receipts` (`CashPaymentSheetController`, PDF `pdf.cash-payment-sheet` y `pdf.cash-payment-receipts` con copia empleado y copia empresa) llevan `can:viewAny` de `DisbursementBatch`. Es una Page (sin permisos nuevos): ver = `DisbursementBatchResource::canViewAny()`, generar = `create_disbursement_batch`, registrar entrega = `confirm_disbursement_batch`, cancelar = `cancel_disbursement_batch`.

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

### Nota: salario de referencia del adelanto (antes en «Important Notes»)

- `Employee::getAdvanceReferenceSalary()` para jornaleros = días presentes del período vigente × jornal **más** el descanso semanal devengado, calculado con `RestDayCalculator::calculateForRange()` (la misma regla que la nómina, vía `calculate()`): el adelanto nunca supera el bruto que luego paga el recibo. El descanso es proporcional por semana ISO (`min(días, 6) × jornal / 6`), sin esperar a que cierre la semana. Horas extra y otros conceptos no entran. El período vigente se busca por fecha (`Carbon::today()->toDateString()`), no por `now()`: comparar `end_date` (date) contra una hora dejaba la referencia en `null` el último día del período.
