// resources/js/attendances/terminal/unsent-alert.js
/**
 * @fileoverview Cartel rojo, visible en cualquier pantalla del terminal, cuando hay marcaciones guardadas en el equipo
 * que no se pueden enviar al servidor: hace rato que no hay una sincronización exitosa (sin internet, vínculo perdido,
 * otro equipo se quedó con el terminal). El terminal sigue marcando —las marcaciones quedan en la cola local—, pero
 * quien está frente al equipo debe avisar a soporte antes de que se pierdan (p. ej. al limpiar los datos del navegador).
 *
 * Nunca impide marcar y no se puede ocultar: desaparece solo cuando la cola se vacía o vuelve a sincronizar.
 */

/** Cada cuánto se revisa la cola y la última sincronización (ms). */
export const CHECK_INTERVAL_MS = 60 * 1000;

/** Minutos sin sincronizar (con marcaciones pendientes) a partir de los cuales aparece el cartel. */
export const STALE_AFTER_MINUTES = 15;

/**
 * Texto del cartel, o null si no corresponde mostrarlo.
 * @param {object} state
 * @param {number} state.pending - marcaciones guardadas en el equipo y todavía sin enviar.
 * @param {number|null} state.lastSyncAt - instante (ms) del último latido exitoso, o null si nunca hubo uno.
 * @param {number} state.now - instante actual (ms).
 * @returns {string|null}
 */
export function describeUnsentAlert({ pending, lastSyncAt, now }) {
    if (!(pending > 0)) return null;

    const staleMs = STALE_AFTER_MINUTES * 60 * 1000;
    if (Number.isFinite(lastSyncAt) && now - lastSyncAt < staleMs) return null;

    const noun = pending === 1 ? 'marcación' : 'marcaciones';
    const verb = pending === 1 ? 'está guardada' : 'están guardadas';

    return `${pending} ${noun} ${verb} solo en este equipo y no se pudo${pending === 1 ? '' : 'n'} enviar. Siga marcando, pero avise a soporte ya: no apague ni limpie este equipo.`;
}

/**
 * Conecta el cartel con la pantalla y lo revisa cada minuto. Las dependencias llegan inyectadas.
 * @param {object} deps
 * @param {() => Promise<number>} deps.countPending - marcaciones pendientes de envío.
 * @param {() => Promise<number|null>} deps.getLastSyncAt - instante (ms) del último latido exitoso.
 * @param {() => number} [deps.now]
 * @param {{banner: HTMLElement|null, text: HTMLElement|null}} deps.elements
 * @returns {{check: () => Promise<void>, start: () => () => void, isShowing: () => boolean}}
 */
export function createUnsentAlert({ countPending, getLastSyncAt, now = Date.now, elements }) {
    let showing = false;

    /** Lee la cola y la última sincronización y repinta; nunca lanza (ante un error el cartel queda como estaba). */
    async function check() {
        try {
            const text = describeUnsentAlert({
                pending: Number(await countPending()) || 0,
                lastSyncAt: Number(await getLastSyncAt()) || null,
                now: now(),
            });

            showing = text !== null;
            elements.banner?.classList.toggle('hidden', !showing);
            if (text && elements.text) elements.text.textContent = text;
        } catch {
            // sin dato confiable no se cambia lo que ya se muestra
        }
    }

    /** Empieza a revisar (una vez ya y luego cada minuto); devuelve la función que lo detiene. */
    function start() {
        check();
        const timer = setInterval(check, CHECK_INTERVAL_MS);

        return () => clearInterval(timer);
    }

    return { check, start, isShowing: () => showing };
}
