// resources/js/attendances/terminal/rest-mode.js
/**
 * @fileoverview Reposo de bajo consumo del terminal. Un celular que queda todo el día enchufado, con la
 * pantalla encendida y la cámara detectando rostros, se calienta: en reposo se reduce lo que se puede.
 *
 *  - Pasados `DARK_AFTER_MS` en reposo la pantalla pasa a oscuro (solo un reloj tenue) y la detección de
 *    presencia se espacia (`PRESENCE_SLOW_MS`). Tocar la pantalla o acercarse vuelve a la normalidad.
 *  - Fuera del horario de vigilancia (el servidor lo informa en cada latido, `config.watch_active`) la pantalla
 *    va oscura de inmediato y la cámara y la detección se apagan. La pantalla sigue encendida (Wake Lock):
 *    un celular suspendido no se despierta solo al abrir la sucursal.
 *
 * Sin DOM ni cámara propios: recibe callbacks, igual que `camera-control.js`.
 */

/** Tiempo en reposo antes de oscurecer la pantalla dentro del horario de atención. */
export const DARK_AFTER_MS = 2 * 60 * 1000;

/** Separación entre detecciones de presencia con la pantalla oscura. */
export const PRESENCE_SLOW_MS = 5000;

/**
 * @param {{
 *   setDark: (dark: boolean) => void,
 *   startPresence: (intervalMs: number|undefined) => void,
 *   stopPresence: () => void,
 *   stopCamera: () => void,
 *   isCameraPaused: () => boolean,
 *   darkAfterMs?: number,
 * }} deps
 */
export function createRestMode({ setDark, startPresence, stopPresence, stopCamera, isCameraPaused, darkAfterMs = DARK_AFTER_MS }) {
    let idle = false;
    let dark = false;
    let outside = false;
    let timer = null;

    function clearTimer() {
        if (timer) clearTimeout(timer);
        timer = null;
    }

    /** Oscurece y, fuera de horario, apaga cámara y detección; dentro del horario solo espacia la detección. */
    function goDark() {
        if (!idle) return;
        dark = true;
        setDark(true);
        if (outside) {
            stopPresence();
            stopCamera();
        } else if (!isCameraPaused()) {
            startPresence(PRESENCE_SLOW_MS);
        }
    }

    return {
        /** @returns {boolean} true si el servidor informó que el terminal está fuera de su horario de vigilancia. */
        isOutsideHours: () => outside,

        /** @returns {boolean} true si la pantalla está oscura. */
        isDark: () => dark,

        /** Entra en reposo: agenda el oscurecimiento (inmediato fuera de horario). */
        enter() {
            idle = true;
            dark = false;
            clearTimer();
            if (outside) goDark();
            else timer = setTimeout(goDark, darkAfterMs);
        },

        /** Sale del reposo (alguien tocó la pantalla o se acercó): pantalla normal. */
        leave() {
            idle = false;
            dark = false;
            clearTimer();
            setDark(false);
        },

        /** Arranca la detección de presencia en reposo solo si corresponde (con horario, cámara encendida). */
        resumePresence() {
            if (!idle || outside || isCameraPaused()) return;
            startPresence(dark ? PRESENCE_SLOW_MS : undefined);
        },

        /**
         * Actualiza si el terminal está fuera de su horario (viene del latido). Al cerrar se apaga todo de
         * inmediato; al abrir vuelve la detección (espaciada si la pantalla sigue oscura).
         * @param {boolean} value
         */
        setOutsideHours(value) {
            const next = Boolean(value);
            if (next === outside) return;
            outside = next;
            if (!idle) return;
            if (outside) {
                clearTimer();
                goDark();
            } else if (dark) {
                this.resumePresence();
            }
        },
    };
}
