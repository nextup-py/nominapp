import { describe, it, expect, vi } from 'vitest';
import { describeUnsentAlert, createUnsentAlert, STALE_AFTER_MINUTES } from './unsent-alert.js';

const MIN = 60 * 1000;

describe('describeUnsentAlert', () => {
    it('avisa con pendientes y sin sincronizar hace rato', () => {
        const text = describeUnsentAlert({ pending: 3, lastSyncAt: 0, now: STALE_AFTER_MINUTES * MIN });

        expect(text).toContain('3 marcaciones están guardadas solo en este equipo');
        expect(text).toContain('soporte');
    });

    it('usa el singular con una sola marcación', () => {
        expect(describeUnsentAlert({ pending: 1, lastSyncAt: null, now: 0 })).toContain('1 marcación está guardada');
    });

    it('avisa si nunca hubo una sincronización exitosa', () => {
        expect(describeUnsentAlert({ pending: 2, lastSyncAt: null, now: 0 })).not.toBeNull();
    });

    it.each([
        ['sin pendientes', { pending: 0, lastSyncAt: 0, now: 99 * MIN }],
        ['sincronizó hace poco', { pending: 5, lastSyncAt: 10 * MIN, now: 12 * MIN }],
    ])('no avisa: %s', (_name, state) => {
        expect(describeUnsentAlert(state)).toBeNull();
    });
});

describe('createUnsentAlert', () => {
    const elements = () => ({
        banner: { classList: { toggle: vi.fn() } },
        text: { textContent: '' },
    });

    it('muestra el cartel con el texto cuando corresponde', async () => {
        const els = elements();
        const alert = createUnsentAlert({ countPending: async () => 4, getLastSyncAt: async () => null, now: () => 0, elements: els });

        await alert.check();

        expect(alert.isShowing()).toBe(true);
        expect(els.banner.classList.toggle).toHaveBeenLastCalledWith('hidden', false);
        expect(els.text.textContent).toContain('4 marcaciones');
    });

    it('lo oculta cuando la cola se vacía', async () => {
        const els = elements();
        let pending = 2;
        const alert = createUnsentAlert({ countPending: async () => pending, getLastSyncAt: async () => null, now: () => 0, elements: els });

        await alert.check();
        pending = 0;
        await alert.check();

        expect(alert.isShowing()).toBe(false);
        expect(els.banner.classList.toggle).toHaveBeenLastCalledWith('hidden', true);
    });

    it('si falla la lectura no cambia lo mostrado ni lanza', async () => {
        const alert = createUnsentAlert({
            countPending: async () => { throw new Error('idb'); },
            getLastSyncAt: async () => null,
            elements: elements(),
        });

        await expect(alert.check()).resolves.toBeUndefined();
        expect(alert.isShowing()).toBe(false);
    });
});
