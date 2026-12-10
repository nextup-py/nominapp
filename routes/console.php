<?php

use App\Models\AttendanceMarkFailure;
use App\Services\SystemHealthService;
use App\Support\ConfiguredTime;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

/**
 * Comando de ejemplo para mostrar frases inspiradoras
 */
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * Calcular asistencias del día
 * Se ejecuta todos los días a las 23:00 (hora Paraguay)
 * Calcula horas trabajadas, descansos, tardanzas, etc.
 */
Schedule::command('app:calculate-attendance')
    ->dailyAt('23:00')
    ->withoutOverlapping()
    ->onSuccess(function () {
        Log::info('Cálculo automático de asistencias completado con éxito');
    })
    ->onFailure(function () {
        Log::error('Falló el cálculo automático de asistencias');
    });

/**
 * Verificar y generar registros de ausencias faltantes
 * Se ejecuta cada 15 minutos durante horario laboral (6am - 8pm)
 * Solo días laborables: Lunes a Sabado
 */
Schedule::command('attendance:check-missing')
    ->everyFifteenMinutes()
    ->between('06:00', '20:00')
    ->days([1, 2, 3, 4, 5, 6]) // 1 = Monday, 6 = Saturday
    ->withoutOverlapping()
    ->onSuccess(function () {
        Log::info('Verificación de ausencias completada con éxito');
    })
    ->onFailure(function () {
        Log::error('Falló la verificación de ausencias');
    });

/**
 * Limpiar registros de fallos de marcación con más de 30 días
 * Se ejecuta diariamente a las 02:00 para evitar crecimiento indefinido de la tabla.
 *
 * Solo elimina los ya revisados (approved/dismissed) — un fallo 'pending' de más
 * de 30 días significa que nadie lo revisó todavía; borrarlo pierde para siempre
 * la evidencia y la posibilidad de reconstruir esa marcación.
 */
Schedule::call(function () {
    $deleted = AttendanceMarkFailure::where('occurred_at', '<', now()->subDays(30))
        ->whereIn('resolution_status', ['approved', 'dismissed'])
        ->delete();
    if ($deleted > 0) {
        Log::info("Limpieza de fallos de marcación: {$deleted} registros eliminados");
    }
})->dailyAt('02:00')->name('cleanup-mark-failures')->withoutOverlapping();

/**
 * Generar balances de vacaciones para todos los empleados activos
 * Se ejecuta el 1° de enero a las 00:05 para el año entrante
 */
Schedule::command('vacations:generate-annual-balances')
    ->yearlyOn(1, 1, '00:05')
    ->withoutOverlapping()
    ->onSuccess(function () {
        Log::info('Generación automática de balances de vacaciones completada');
    })
    ->onFailure(function () {
        Log::error('Falló la generación automática de balances de vacaciones');
    });

/**
 * Marcar como vencidos los contratos activos cuya end_date ya pasó
 * Se ejecuta a las 00:05 para que los estados estén actualizados al inicio del día
 */
Schedule::command('contracts:expire')
    ->dailyAt('00:05')
    ->withoutOverlapping()
    ->onSuccess(function () {
        Log::info('Expiración automática de contratos completada');
    })
    ->onFailure(function () {
        Log::error('Falló la expiración automática de contratos');
    });

/**
 * Notificar contratos próximos a vencer o ya vencidos
 * Se ejecuta diariamente a las 08:00 — una sola notificación por contrato (no duplica)
 */
Schedule::command('contracts:notify-expiring')
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->onSuccess(function () {
        Log::info('Notificación de contratos por vencer completada');
    })
    ->onFailure(function () {
        Log::error('Falló la notificación de contratos por vencer');
    });

/**
 * Avisar a RR.HH. de las jornadas con entrada y sin salida (desde el día siguiente al turno).
 * Se ejecuta a las 08:52, cuando ya terminaron los turnos nocturnos; no repite si el aviso sigue sin leer.
 */
Schedule::command('attendance:notify-open-shifts')
    ->dailyAt('08:52')
    ->withoutOverlapping();

/** Avisar de las deducciones con saldo por saldarse o recién saldadas (08:48). */
Schedule::command('deductions:notify-balances')
    ->dailyAt('08:48')
    ->withoutOverlapping();

/**
 * Cierre automático de jornadas sin salida y aviso del mismo día: corren a la hora configurada en Configuración
 * General (y solo si están activados). Se revisa cada minuto sin lanzar un proceso: el comando solo se ejecuta
 * en el minuto exacto.
 */
Schedule::command('attendance:auto-close-open-shifts')
    ->everyMinute()
    ->when(fn () => ConfiguredTime::isDue('attendance_auto_close_enabled', 'attendance_auto_close_time'))
    ->withoutOverlapping();

Schedule::command('attendance:notify-no-exit-today')
    ->everyMinute()
    ->when(fn () => ConfiguredTime::isDue('attendance_no_exit_notice_enabled', 'attendance_no_exit_notice_time'))
    ->withoutOverlapping();

/**
 * Avisar a RR.HH. de los empleados activos sin horario asignado (no se les calcula tardanza ni extras
 * ni se les detectan faltas). Una vez al día; no repite si el aviso sigue sin leer.
 */
Schedule::command('documents:notify-expiring')
    ->dailyAt('08:10')
    ->withoutOverlapping();

Schedule::command('contracts:notify-trial-ending')
    ->dailyAt('08:05')
    ->withoutOverlapping();

Schedule::command('attendance:notify-silent-branches')
    ->dailyAt('10:30')
    ->days([1, 2, 3, 4, 5, 6])
    ->withoutOverlapping();

Schedule::command('liquidaciones:notify-unclosed')
    ->weeklyOn(1, '08:30')
    ->withoutOverlapping();

Schedule::command('attendance:notify-silent-employees')
    ->weeklyOn(1, '08:58')
    ->withoutOverlapping();

Schedule::command('attendance:notify-marking-habits')
    ->weeklyOn(1, '09:02')
    ->withoutOverlapping();

Schedule::command('attendance:notify-mass-lateness')
    ->hourlyAt(15)
    ->between('08:00', '12:00')
    ->days([1, 2, 3, 4, 5, 6])
    ->withoutOverlapping();

Schedule::command('attendance:notify-no-schedule')
    ->dailyAt('08:55')
    ->withoutOverlapping();

/**
 * Avisar a quienes aprueban de las solicitudes pendientes (adelantos, préstamos, retiros de mercadería y permisos).
 * Una vez al día; no repite si el aviso sigue sin leer.
 */
Schedule::command('overtime:escalate-requests')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('overtime:notify-accumulation')
    ->dailyAt('08:20')
    ->withoutOverlapping();

Schedule::command('overtime:expire-requests')
    ->dailyAt('00:10')
    ->withoutOverlapping();

Schedule::command('approvals:notify-pending')
    ->dailyAt('08:50')
    ->withoutOverlapping();

/**
 * Avisos de vacaciones para RR.HH. (pendientes, sin pagar, derecho anual sin tomar los lunes, primer año).
 * Se activan y se dimensionan en Configuración de nómina.
 */
Schedule::command('vacations:notify')
    ->dailyAt('08:45')
    ->withoutOverlapping();

/**
 * Resumen diario de avisos: entrega a cada usuario, a la hora que eligió en «Mis notificaciones»,
 * lo que dejó para el resumen. Corre cada hora y solo procesa a quienes les toca esa hora.
 */
Schedule::command('notifications:send-digests')
    ->hourly()
    ->withoutOverlapping();

/**
 * Expirar enrollments faciales vencidos
 * Se ejecuta cada hora para marcar como 'expired' los registros
 * en estado pending_capture cuyo expires_at ya pasó
 */
Schedule::command('face:expire-enrollments')
    ->hourly()
    ->withoutOverlapping()
    ->onSuccess(function () {
        Log::info('Expiración automática de enrollments faciales completada');
    })
    ->onFailure(function () {
        Log::error('Falló la expiración automática de enrollments faciales');
    });

/**
 * Purgar el historial de auditoría más antiguo que la retención configurada
 * Se ejecuta a las 03:00 (retención en Configuración General; 0 = conservar siempre)
 */
Schedule::command('audits:purge')
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falló la purga automática del historial de auditoría');
    });

/**
 * Vencer solicitudes de vinculación de terminales sin resolver
 * Se ejecuta cada minuto: las solicitudes pendientes duran 10 minutos
 */
Schedule::command('terminals:expire-pairing')
    ->everyMinute()
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falló el vencimiento de solicitudes de vinculación de terminales');
    });

/**
 * Cerrar ventanas de vinculación vencidas sin usarse y avisar a quien las abrió
 * Se ejecuta cada minuto: las ventanas duran 15 minutos
 */
Schedule::command('terminals:expire-link-windows')
    ->everyMinute()
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falló el cierre de ventanas de vinculación de terminales vencidas');
    });

/**
 * Vencer comandos remotos de terminales sin entregar o sin confirmar
 * Se ejecuta cada minuto: los comandos duran 15 minutos
 */
Schedule::command('terminals:expire-commands')
    ->everyMinute()
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falló el vencimiento de comandos remotos de terminales');
    });

/**
 * Evaluar la salud de los terminales y avisar solo en las transiciones
 * Se ejecuta cada minuto: el heartbeat del terminal va cada ~90 segundos
 */
Schedule::command('terminals:evaluate-health')
    ->everyMinute()
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falló la evaluación de salud de los terminales');
    });

/**
 * Purgar la bitácora de terminales más antigua que la retención configurada
 * Se ejecuta a las 03:30 (retención en Configuración General; 0 = conservar siempre)
 */
Schedule::command('terminals:purge-events')
    ->dailyAt('03:30')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falló la purga automática de la bitácora de terminales');
    });

/**
 * Purgar el resumen diario de confiabilidad de terminales más antiguo que la retención configurada
 * Se ejecuta a las 03:40 (retención en Configuración General; 0 = conservar siempre)
 */
Schedule::command('terminals:purge-stats')
    ->dailyAt('03:40')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falló la purga del historial de confiabilidad de terminales');
    });

/**
 * Avisar de los terminales con muchas marcaciones rechazadas por conflicto de sincronización en el día
 * Se ejecuta cada hora entre las 07:00 y las 21:00; un solo aviso por terminal y por día
 */
Schedule::command('terminals:notify-sync-conflicts')
    ->hourly()
    ->between('07:00', '21:00')
    ->withoutOverlapping();

/**
 * Avisar de los terminales con poca disponibilidad en la semana anterior
 * Se ejecuta los lunes a las 08:20 (mínimo en Configuración General; 0 = no avisar)
 */
Schedule::command('terminals:evaluate-availability')
    ->weeklyOn(1, '08:20')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falló la evaluación semanal de disponibilidad de terminales');
    });

/**
 * Avisar de los terminales que se cortan varias veces por día durante varios días seguidos
 * Se ejecuta todos los días a las 08:35 sobre los últimos 5 días cerrados
 */
Schedule::command('terminals:notify-recurrent-outages')
    ->dailyAt('08:35')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falló la evaluación de cortes repetidos de terminales');
    });

/**
 * Descartar los fallos de marcación que son ruido evidente (marcación ya registrada, doble toque, empleado inactivo)
 * Se ejecuta todos los días a las 05:45 sobre fallos de más de 24 horas
 */
Schedule::command('attendance:dismiss-noise-failures --force')
    ->dailyAt('05:45')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falló el descarte automático de fallos de marcación');
    });

/**
 * Latido del programador: cada minuto deja la hora de su última corrida para «Salud del sistema».
 */
Schedule::call(fn () => Cache::forever(SystemHealthService::SCHEDULER_KEY, now()))
    ->everyMinute()
    ->name('system-heartbeat');

/** Avisa a los Super Admin de errores nuevos en los logs (cada hora). */
Schedule::command('logs:notify-new-errors')->hourly()->withoutOverlapping();

/** Mantiene chico el directorio de logs (diario, de madrugada). */
Schedule::command('logs:rotate')->dailyAt('03:50')->withoutOverlapping();

/** Avisa a RR.HH. si faltan los feriados del año (diario, a la mañana). */
Schedule::command('holidays:notify-missing')->dailyAt('08:40')->withoutOverlapping();
Schedule::command('holidays:notify-moving')->dailyAt('08:42')->withoutOverlapping();

/** Solo en una instancia de demostración (APP_DEMO=true): mantiene el día de hoy y los terminales vigentes. */
Schedule::command('demo:refresh')->everyTenMinutes()->withoutOverlapping()->when(fn () => (bool) config('app.demo'));
