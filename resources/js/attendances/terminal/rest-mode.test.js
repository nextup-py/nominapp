import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { createRestMode, DARK_AFTER_MS, PRESENCE_SLOW_MS } from './rest-mode.js';

function build(overrides = {}) {
    const deps = {
        setDark: vi.fn(),
        startPresence: vi.fn(),
        stopPresence: vi.fn(),
        stopCamera: vi.fn(),
        isCameraPaused: () => false,
        ...overrides,
    };
    return { deps, rest: createRestMode(deps) };
}

describe('rest-mode', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('dentro del horario oscurece a los 2 minutos y espacia la detección', () => {
        const { deps, rest } = build();
        rest.enter();
        rest.resumePresence();
        expect(deps.startPresence).toHaveBeenLastCalledWith(undefined);

        vi.advanceTimersByTime(DARK_AFTER_MS - 1);
        expect(deps.setDark).not.toHaveBeenCalled();

        vi.advanceTimersByTime(1);
        expect(deps.setDark).toHaveBeenLastCalledWith(true);
        expect(deps.startPresence).toHaveBeenLastCalledWith(PRESENCE_SLOW_MS);
        expect(deps.stopCamera).not.toHaveBeenCalled();
    });

    it('al salir del reposo vuelve a pantalla normal y cancela el oscurecimiento', () => {
        const { deps, rest } = build();
        rest.enter();
        rest.leave();
        expect(deps.setDark).toHaveBeenLastCalledWith(false);

        vi.advanceTimersByTime(DARK_AFTER_MS * 2);
        expect(deps.setDark).not.toHaveBeenCalledWith(true);
    });

    it('fuera de horario oscurece de inmediato y apaga cámara y detección', () => {
        const { deps, rest } = build();
        rest.setOutsideHours(true);
        rest.enter();
        rest.resumePresence();

        expect(deps.setDark).toHaveBeenLastCalledWith(true);
        expect(deps.stopPresence).toHaveBeenCalled();
        expect(deps.stopCamera).toHaveBeenCalled();
        expect(deps.startPresence).not.toHaveBeenCalled();
    });

    it('si cierra el horario estando en reposo apaga todo; al abrir vuelve la detección espaciada', () => {
        const { deps, rest } = build();
        rest.enter();
        rest.setOutsideHours(true);
        expect(deps.stopCamera).toHaveBeenCalledTimes(1);

        rest.setOutsideHours(false);
        expect(deps.startPresence).toHaveBeenLastCalledWith(PRESENCE_SLOW_MS);
    });

    it('con la cámara apagada a mano no arranca la detección', () => {
        const { deps, rest } = build({ isCameraPaused: () => true });
        rest.enter();
        rest.resumePresence();
        vi.advanceTimersByTime(DARK_AFTER_MS);
        expect(deps.startPresence).not.toHaveBeenCalled();
    });

    it('un cambio de horario fuera de reposo no toca la cámara', () => {
        const { deps, rest } = build();
        rest.setOutsideHours(true);
        expect(deps.stopCamera).not.toHaveBeenCalled();
        expect(rest.isOutsideHours()).toBe(true);
    });
});
