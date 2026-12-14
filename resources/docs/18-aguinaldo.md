# Aguinaldo (13.° salario)

El aguinaldo es el salario adicional obligatorio que corresponde a cada empleado al cierre del año, calculado sobre el total de ingresos percibidos durante el año.

---

## Fórmula de cálculo

```
Aguinaldo = Total de ingresos del año ÷ 12
```

El **total de ingresos** es la suma, mes a mes, de las nóminas del empleado dentro del año del período que ya no están en **Borrador** (aprobadas, acreditadas o pagadas) — de **salario base + percepciones que afectan IPS** (las salariales, como bonos o comisiones) **+ horas extra**. Las percepciones que no afectan IPS (viáticos, subsidios) **no** se incluyen en la base del aguinaldo.

> Un recibo en **Borrador** todavía puede cambiar, por eso no suma: aprobar los recibos del mes antes de generar o regenerar el aguinaldo. Si un mes solo tiene recibos en borrador, se toma el monto cargado con **Cargar devengado**, si lo hay.

> "Meses trabajados" es un dato informativo (la cantidad de meses con nómina o monto cargado ese año) — **no** multiplica el resultado. Un empleado que ingresó a mitad de año ya tiene un total de ingresos menor porque solo tuvo nóminas esos meses; la fórmula sigue siendo simplemente dividir ese total entre 12.

---

## Flujo del período de aguinaldo

```
Borrador → En Proceso → Cerrado
```

Todo el proceso se gestiona desde **Nóminas → Aguinaldo**.

---

## Paso 1 — Crear el período de aguinaldo

1. Ir a **Nóminas → Aguinaldo**
2. Clic en **Nuevo Período**
3. Seleccionar la **empresa** y el **año**
4. Guardar

> Solo puede existir un período de aguinaldo por empresa y año.

---

![Período de aguinaldo con sus registros individuales](/docs-images/18-aguinaldo-periodo.png)

## Paso 2 — Generar los aguinaldos individuales

1. Abrir el período de aguinaldo
2. Si hay meses del año sin nómina en el sistema, **Cargar devengado** (ver abajo) antes de generar
3. Clic en **Generar** (disponible mientras el período no esté cerrado). El sistema calcula un registro por cada empleado con al menos una nómina (que no esté en borrador) o un monto cargado en el año —incluidos quienes dejaron la empresa durante el año— y pasa el período a **En Proceso**. Si hay empleados activos sin ninguna nómina ni monto cargado, el aviso de confirmación los nombra: quedarán sin aguinaldo hasta completarlos. Volver a generar solo crea los que faltan
4. Revisar los montos calculados en la pestaña de aguinaldos del período — el recibo en PDF de cada uno se genera automáticamente al crearse

**Cargar devengado** (período no cerrado): para los meses en que no se generó la nómina en el sistema. **Descargar plantilla** trae una fila por empleado activo (CI, nombre y los doce meses); completar lo devengado de cada mes (salario, horas extra y bonos habituales; sin viáticos ni subsidios), subirla y revisar la vista previa antes de **Cargar las filas válidas**. El empleado se identifica por su CI. **El sistema manda**: un mes que ya tiene nómina (aprobada, acreditada o pagada) se omite aunque el archivo traiga un monto, y una celda vacía no borra lo cargado antes. Volver a cargar el archivo actualiza los montos. Los meses cargados cuentan como mes trabajado y aparecen en el desglose del recibo. Para incorporarlos a un aguinaldo ya generado, usar **Regenerar**.

**Ver Provisión** (disponible en cualquier estado del período): abre un reporte que muestra, mes a mes, cuánto lleva acumulado cada empleado en concepto de aguinaldo hasta el mes elegido — útil para contabilidad antes de cerrar el año. Tiene su propio botón **Exportar Excel**.

**Regenerar** un aguinaldo individual (solo con el período En Proceso): recalcula el monto de ese empleado si cambió alguna nómina del año, sin afectar al resto.

---

## Paso 3 — Gestionar el pago

Cada aguinaldo individual tiene método de pago (**Acreditación bancaria** o **Efectivo**), tomado del contrato del empleado al generarse — se puede cambiar con **Cambiar método de pago** mientras el aguinaldo esté Pendiente, sin lote bancario asignado, y el período siga En Proceso.

**Pago en efectivo:**
- **Marcar Pagado** en el aguinaldo individual, o **Pagar Todos** desde el período para marcar de una vez todos los pendientes.
- **Marcar Pendiente** revierte un aguinaldo ya pagado (mientras el período siga En Proceso).

**Pago por transferencia:**
- Desde el período, **Enviar al Banco** arma un lote con los aguinaldos pendientes por transferencia (bloquea si algún empleado no tiene cuenta bancaria activa registrada) y genera el archivo bancario — ver el capítulo **Lotes de Pagos Bancarios**. Al confirmarse la respuesta del banco, esos aguinaldos pasan automáticamente a Pagado.

**Recibo en PDF:** desde el aguinaldo individual, **Descargar PDF** (o **PDF** en el listado). También se puede acceder a todos los recibos desde el resumen **Nóminas → Recibos Aguinaldo**.

---

## Cerrar el período

**Cerrar** (disponible En Proceso) bloquea el período — no se podrán generar más aguinaldos. Si quedan aguinaldos pendientes de pago, el sistema lo advierte antes de confirmar: una vez cerrado, esos pendientes ya no podrán marcarse como pagados.

**Reabrir** (disponible con el período Cerrado) lo vuelve a En Proceso para poder seguir gestionando pagos.

**Eliminar** (En Proceso o Cerrado) borra el período completo junto con todos los aguinaldos e ítems generados — acción irreversible. **No se puede eliminar un período que tenga aguinaldos pagados o dentro de un lote bancario**: en ese caso se cierra para conservarlo como registro.

A nivel de aguinaldo individual, **Eliminar** solo está disponible para los **pendientes sin lote bancario** (en el listado y dentro del período). Un aguinaldo pagado no se elimina; la eliminación masiva omite los pagados y los que están en un lote, y avisa cuántos omitió.

**Exportar** (En Proceso o Cerrado): descarga a Excel todos los aguinaldos del período.

---

## Estados del aguinaldo individual

| Estado | Descripción |
|--------|-------------|
| **Pendiente** | Calculado, aún sin pagar |
| **Pagado** | Pago registrado |

> El PDF del recibo de aguinaldo se guarda en un disco privado y solo se abre con sesión iniciada y permiso para ver aguinaldos.

---

## Tarjetas en el Escritorio

Mientras haya un período de aguinaldo **Borrador** o **En Proceso**, el **Escritorio** muestra cuatro tarjetas con su resumen:

| Tarjeta | Qué muestra |
|---------|-------------|
| **Período de Aguinaldo** | El año del período y su estado |
| **Aguinaldos Generados** | Cantidad de empleados incluidos |
| **Pendientes de Pago** | Cuántos aguinaldos aún no se marcaron como pagados (o *Todos los aguinaldos pagados*) |
| **Total a Pagar** | Suma en Gs. de los aguinaldos que siguen **Pendientes**; baja a medida que se marcan como pagados |

Al cerrar el período las tarjetas dejan de mostrarse.

![Tarjetas de aguinaldo en el Escritorio](/docs-images/18-aguinaldo-tarjetas-panel.png)

---

## Desglose mensual

Cada aguinaldo individual contiene un desglose mes a mes con:
- Salario base del mes
- Percepciones del mes (sin incluir horas extra, que se muestran aparte)
- Horas extra del mes
- Total del mes
