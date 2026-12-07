<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceEvent;
use App\Models\Terminal;
use App\Services\TerminalReliabilityService;
use App\Settings\GeneralSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Heartbeat del terminal — se llama periódicamente mientras hay conexión
 * (y desde el botón "Forzar sincronización") para mantener `last_seen_at`/
 * `last_heartbeat_at` vivos y entregar la configuración vigente de
 * reconocimiento facial, así el terminal no depende de un sync completo de
 * empleados para tener el umbral actualizado. Autenticado vía Sanctum
 * (ability `terminal:sync`).
 *
 * `last_heartbeat_at` (a diferencia de `last_seen_at`, que también se
 * actualiza con cada carga de página vía sesión) solo se actualiza acá —
 * es la señal que usa `Terminal::connectivity_status` para el badge de
 * conectividad en Filament (ver TerminalResource).
 *
 * También recibe opcionalmente `pending_events`/`conflict_events` — el
 * tamaño de la cola offline del terminal (`outbound_events` en IndexedDB, ver
 * terminal-offline/queue.js) al momento del heartbeat. Sin esto, un
 * terminal con la cola atascada (ej. eventos en conflicto que requieren
 * revisión) se ve "en línea" igual que uno sano, porque el heartbeat en sí
 * sigue llegando — ver `Terminal::sync_queue_status` para el badge en Filament.
 *
 * Opcionalmente trae `device`: reporte de estado del dispositivo (versión de la app,
 * batería, cámara, empleados en caché, desfase de reloj, almacenamiento) que se
 * muestra en el detalle del terminal y alimenta las alertas (ver
 * `terminals:evaluate-health`).
 *
 * Devuelve además `roster` (empleados activos y con rostro de la sucursal) para que la pantalla de
 * "sin empleados" del terminal explique la causa.
 *
 * Canal de comandos remotos (Fase 3): el cliente envía `command_acks` (confirmaciones de
 * comandos ejecutados) y recibe `commands` (los pendientes, ver `TerminalCommand`).
 */
class TerminalHeartbeatController extends Controller
{
    /**
     * Campos del reporte de estado del dispositivo que se guardan (todos opcionales:
     * dependen de lo que el navegador informe; los clientes viejos no envían `device`).
     *
     * @var array<int, string>
     */
    private const DEVICE_REPORT_KEYS = [
        'app_version', 'standalone', 'sw_active', 'battery_level', 'battery_charging',
        'camera', 'cached_employees', 'clock_skew_seconds', 'storage_used_mb', 'storage_quota_mb', 'wake_lock', 'wake_lock_error',
        'display_mode', 'visible', 'identification_median_ms', 'identification_p90_ms', 'identification_samples',
        'identification_attempts', 'identification_failures', 'identification_successes', 'identification_ms_total',
        'device_memory_gb', 'cpu_cores', 'connection_type', 'network_type', 'save_data', 'screen', 'language', 'timezone', 'platform',
        'location', 'location_error',
    ];

    public function store(Request $request, GeneralSettings $settings): JsonResponse
    {
        $data = $request->validate([
            'pending_events' => ['nullable', 'integer', 'min:0'],
            'conflict_events' => ['nullable', 'integer', 'min:0'],
            'command_acks' => ['nullable', 'array', 'max:20'],
            'command_acks.*.id' => ['required', 'integer'],
            'command_acks.*.status' => ['required', 'string', 'in:done,failed'],
            'command_acks.*.message' => ['nullable', 'string', 'max:255'],
            'device' => ['nullable', 'array'],
            'device.app_version' => ['nullable', 'string', 'max:40'],
            'device.standalone' => ['nullable', 'boolean'],
            'device.display_mode' => ['nullable', 'string', 'in:browser,standalone,fullscreen,minimal-ui,window-controls-overlay'],
            'device.visible' => ['nullable', 'boolean'],
            'device.sw_active' => ['nullable', 'boolean'],
            'device.battery_level' => ['nullable', 'integer', 'between:0,100'],
            'device.battery_charging' => ['nullable', 'boolean'],
            'device.camera' => ['nullable', 'string', 'in:granted,denied,prompt,unavailable'],
            'device.cached_employees' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'device.clock_skew_seconds' => ['nullable', 'integer', 'between:-31536000,31536000'],
            'device.wake_lock' => ['nullable', 'boolean'],
            'device.wake_lock_error' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'device.identification_median_ms' => ['nullable', 'integer', 'min:0', 'max:600000'],
            'device.identification_p90_ms' => ['nullable', 'integer', 'min:0', 'max:600000'],
            'device.identification_samples' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'device.identification_attempts' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'device.identification_failures' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'device.identification_successes' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'device.identification_ms_total' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'device.device_id' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            'device.device_memory_gb' => ['nullable', 'numeric', 'min:0', 'max:1024'],
            'device.cpu_cores' => ['nullable', 'integer', 'min:1', 'max:512'],
            'device.connection_type' => ['nullable', 'string', 'in:slow-2g,2g,3g,4g'],
            'device.network_type' => ['nullable', 'string', 'in:wifi,cellular,ethernet,other'],
            'device.save_data' => ['nullable', 'boolean'],
            'device.screen' => ['nullable', 'string', 'regex:/^\d{2,5}x\d{2,5}$/'],
            'device.language' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/'],
            'device.timezone' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_\/+-]+$/'],
            'device.platform' => ['nullable', 'string', 'max:40'],
            'device.storage_used_mb' => ['nullable', 'integer', 'min:0'],
            'device.storage_quota_mb' => ['nullable', 'integer', 'min:0'],
            'device.location' => ['nullable', 'array'],
            'device.location.lat' => ['required_with:device.location', 'numeric', 'between:-90,90'],
            'device.location.lng' => ['required_with:device.location', 'numeric', 'between:-180,180'],
            'device.location.accuracy_m' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'device.location.read_at' => ['nullable', 'date'],
            'device.location_error' => ['nullable', 'string', 'in:denied,unavailable,timeout'],
        ]);

        /** @var Terminal $terminal */
        $terminal = $request->user();

        $deviceReport = isset($data['device']) ? array_intersect_key($data['device'], array_flip(self::DEVICE_REPORT_KEYS)) : null;

        if ($deviceReport !== null) {
            // La ubicación solo se guarda de los equipos móviles y solo la última lectura (sin historial de recorridos).
            if (! $terminal->is_mobile) {
                unset($deviceReport['location'], $deviceReport['location_error']);
            } elseif (isset($deviceReport['location'])) {
                $deviceReport['location'] = Arr::only($deviceReport['location'], ['lat', 'lng', 'accuracy_m', 'read_at']);
            }
        }

        // Antes de guardar el reporte nuevo se compara con el anterior: la diferencia de los contadores acumulados
        // son las identificaciones de este intervalo (ver TerminalReliabilityService::recordIdentification()).
        if ($deviceReport !== null) {
            app(TerminalReliabilityService::class)->recordIdentification($terminal, $terminal->device_report, $deviceReport);
        }

        $terminal->recordHeartbeat(
            $data['pending_events'] ?? null,
            $data['conflict_events'] ?? null,
            $deviceReport,
        );

        // Un dispositivo vinculado antes de que existiera el identificador lo aprende del primer latido: así el
        // historial y la comparación «mismo dispositivo» funcionan sin tener que volver a vincularlo.
        if (! empty($data['device']['device_id'])) {
            $terminal->activeDevice()->whereNull('device_id')->update(['device_id' => $data['device']['device_id']]);
        }

        // `command_acks` (aunque vacío) indica que el cliente entiende comandos remotos: los
        // clientes viejos no lo envían y por eso nunca reciben uno que no podrían ejecutar.
        $supportsCommands = array_key_exists('command_acks', $data);
        if (! empty($data['command_acks'])) {
            $terminal->acknowledgeCommands($data['command_acks']);
        }

        return response()->json([
            'ok' => true,
            'commands' => $supportsCommands ? $terminal->deliverPendingCommands() : [],
            'server_time' => now()->toIso8601String(),
            'app_version' => Terminal::currentAppVersion(),
            // Cuántos empleados activos tiene la sucursal y cuántos pueden identificarse (con rostro): el terminal lo
            // usa para explicar por qué no tiene a nadie en caché (ver terminal/empty-state.js).
            'roster' => [
                'active_employees' => $terminal->activeEmployeesCount(),
                'enrolled_employees' => $terminal->enrolledEmployeesCount(),
            ],
            'config' => [
                'overnight_max_hours' => (int) $settings->attendance_overnight_max_hours,
                // Motivos y tolerancia para pedir el motivo al marcar una salida con horas extra (ver terminal/overtime-reason.js).
                'overtime_reasons' => AttendanceEvent::getOvertimeReasonOptions(),
                'overtime_tolerance_minutes' => (int) $settings->attendance_overtime_tolerance_minutes,
                'overtime_reason_required' => (bool) $settings->attendance_overtime_reason_required,
                'overtime_reason_timeout_seconds' => max(5, (int) $settings->attendance_overtime_reason_timeout_seconds),
                'camera_resume_minutes' => (int) $settings->terminal_camera_resume_minutes,
                // false = fuera del horario de vigilancia: el terminal oscurece la pantalla y apaga cámara y detección.
                'watch_active' => $terminal->isWithinWatchWindow(),
                'no_charger_minutes' => (int) $settings->terminal_no_charger_minutes,
                'low_battery_percent' => (int) $settings->terminal_low_battery_percent,
                'location_check' => (bool) $terminal->is_mobile,
                'confirm_exit' => $terminal->confirmExitEnabled($settings),
                'selection_timeout_seconds' => (int) $settings->terminal_selection_timeout_seconds,
                'face_threshold' => (float) $settings->face_threshold,
                'face_min_confidence_gap' => (float) $settings->face_min_confidence_gap,
                // null = la empresa no tiene aviso: el terminal borra el que tenía guardado.
                'privacy' => $terminal->branch?->company?->privacyNoticePayload(),
                // null = sin PIN: el terminal borra el que tenía guardado. Solo viaja el derivado (PBKDF2), nunca el PIN.
                'admin_pin' => $terminal->adminPinConfig(),
            ],
        ]);
    }
}
