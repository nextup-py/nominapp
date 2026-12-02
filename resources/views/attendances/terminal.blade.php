<!doctype html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light dark">
    <x-favicon-links />
    @vite('resources/css/attendances/terminal.css')
    @isset($terminal)
        <x-pwa-meta manifest-url="{{ route('terminal.manifest', $terminal->code) }}" app-title="Nominapp Terminal" />
    @endisset
    @vite('resources/js/attendances/terminal.js')
</head>

<body>
    <noscript>
        <div class="no-js-warning">Esta página requiere JavaScript para funcionar correctamente.</div>
    </noscript>

    <div class="terminal-container">
        <header class="terminal-header">
            <div class="terminal-header-brand">
                <img id="terminalHeaderLogo" class="header-logo hidden" alt="">
                <div class="terminal-header-titles">
                    <span class="terminal-mode-badge">Modo Terminal</span>
                    <span id="terminalHeaderLocation" class="terminal-location-badge"></span>
                </div>
            </div>
            <div class="terminal-header-right">
                <span class="connectivity-dot" id="connectivityDot" aria-hidden="true"></span>
                {{-- Región viva accesible: el dot es solo visual y el texto vive dentro del
                sheet (aria-hidden mientras está cerrado), así que ninguno de los dos anuncia
                cambios a lectores de pantalla — este span espejo sí lo hace. --}}
                <span id="connectivityLabelSr" class="sr-only" aria-live="polite"></span>
                {{-- Sincronizar siempre a mano: el punto indica pendientes (ámbar) o un error (rojo). Ver terminal/sync-control.js --}}
                {{-- Aviso de privacidad completo; solo se muestra si la empresa cargó uno --}}
                <button type="button" id="btnPrivacyInfo" class="menu-trigger hidden" aria-haspopup="dialog" aria-controls="privacyModal" aria-label="Aviso de privacidad" title="Aviso de privacidad">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="12" y1="16" x2="12" y2="12"/>
                        <line x1="12" y1="8" x2="12.01" y2="8"/>
                    </svg>
                </button>
                <button type="button" id="btnHeaderSync" class="menu-trigger sync-trigger" aria-label="Sincronizar ahora" title="Sincronizar ahora">
                    <svg id="btnHeaderSyncIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="23 4 23 10 17 10"/>
                        <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
                    </svg>
                    <span class="sync-trigger-badge" aria-hidden="true"></span>
                </button>
                <button type="button" id="btnTerminalMenu" class="menu-trigger" aria-haspopup="dialog"
                    aria-expanded="false" aria-controls="terminalMenuSheet" aria-label="Más opciones">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="5" r="1.5"/>
                        <circle cx="12" cy="12" r="1.5"/>
                        <circle cx="12" cy="19" r="1.5"/>
                    </svg>
                </button>
                <div class="terminal-clock" id="terminalHeaderClock" aria-live="off" aria-label="Hora actual">--:--:--</div>
            </div>
        </header>

        <x-attendance.terminal-menu-sheet />
        <x-attendance.terminal-privacy />
        <x-attendance.terminal-admin-pin />

        <div id="offlineBanner" class="offline-banner" role="alert" aria-live="assertive" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="1" y1="1" x2="23" y2="23"/>
                <path d="M16.72 11.06A10.94 10.94 0 0 1 19 12.55"/>
                <path d="M5 12.55a10.94 10.94 0 0 1 5.17-2.39"/>
                <path d="M10.71 5.05A16 16 0 0 1 22.56 9"/>
                <path d="M1.42 9a15.91 15.91 0 0 1 4.7-2.88"/>
                <path d="M8.53 16.11a6 6 0 0 1 6.95 0"/>
                <circle cx="12" cy="20" r="1" fill="currentColor"/>
            </svg>
            <span>Sin conexión — las marcaciones no pueden registrarse</span>
        </div>

        {{-- Cartel de batería baja sin cargador: en cualquier pantalla, no impide marcar (ver terminal/low-battery-alert.js) --}}
        <div id="batteryAlert" class="battery-alert hidden" role="alert" aria-live="assertive">
            <span id="batteryAlertText"></span>
            <button type="button" id="btnBatteryAlertDismiss" class="idle-sync-btn" aria-label="Entendido, recordar en unos minutos">Entendido</button>
        </div>

        {{-- Cartel rojo de marcaciones guardadas que no se pueden enviar: en cualquier pantalla, no impide marcar (ver terminal/unsent-alert.js) --}}
        <div id="unsentAlert" class="battery-alert is-critical hidden" role="alert" aria-live="assertive">
            <span id="unsentAlertText"></span>
        </div>

        <main id="main-content">
            <x-attendance.terminal-start-gate />
            <x-attendance.terminal-loading />
            <x-attendance.terminal-idle />
            <x-attendance.terminal-type-selector />
            <x-attendance.terminal-overtime-reason />
            <x-attendance.terminal-video-section />
            <x-attendance.terminal-success />
            <x-attendance.terminal-unlinked />
            <x-attendance.terminal-empty />
            {{--
                Solo puede mostrarse en /terminal (legacy, sin código) — si $terminal ya
                está presente (arquitectura actual, /terminal/{code}), no hay nada que migrar.
                El JS decide si corresponde: busca el terminal_code ya guardado en IndexedDB
                por una provisión anterior y, si lo encuentra, reemplaza TODA la pantalla por
                esta (bloqueante, sin botón "Comenzar") — la ruta legacy va a darse de baja,
                así que no debe poder seguir usándose para marcar una vez detectada.
            --}}
            @empty($terminal)
                <x-attendance.terminal-legacy-migration />
            @endempty
        </main>
    </div>

    <script defer src="{{ asset('js/face-api.min.js') }}"></script>
    @isset($terminal)
    {{-- Datos de la terminal identificada — disponibles en window.terminalData para el JS --}}
    <script>
        window.terminalData = {
            id: {{ $terminal->id }},
            code: @json($terminal->code),
            name: @json($terminal->name),
            branch_id: {{ $terminal->branch_id ?? 'null' }},
            branch_name: @json($terminal->branch?->name),
            company_name: @json($terminal->branch?->company?->name),
            company_logo: @json($terminal->branch?->company?->logo_thumbnail),
            privacy: @json($terminal->branch?->company?->privacyNoticePayload()),
            device_brand: @json($terminal->device_brand),
            device_model: @json($terminal->device_model),
            app_version: @json(\App\Models\Terminal::currentAppVersion()),
        };
    </script>
    @endisset

    {{-- Service worker offline — scope acotado a /terminal/, no afecta el resto de la app --}}
    <script>
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/sw.js', { scope: '/terminal/' })
                .catch((error) => console.warn('No se pudo registrar el service worker:', error));
        }
    </script>
</body>

</html>
