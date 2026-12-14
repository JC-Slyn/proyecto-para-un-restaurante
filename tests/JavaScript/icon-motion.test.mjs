import test from 'node:test';
import assert from 'node:assert/strict';
import {
    initIconMotion,
    primaryActions,
    motionProfiles,
    namedProfiles,
} from '../../resources/js/icon-motion.js';

function fixture({ name = 'menu', eligible = true, disabled = false, missingParts = false, override } = {}) {
    const events = new Map();
    const windowEvents = new Map();
    const preferences = new Map();
    const pending = [];
    const media = {
        matches: false,
        addEventListener: (k, f) => preferences.set(k, f),
        removeEventListener: (k) => preferences.delete(k),
    };
    const timers = new Map();
    const calls = [];
    const doc = {
        hidden: false,
        addEventListener: (k, f) => events.set(k, f),
        removeEventListener: (k) => events.delete(k),
    };
    const win = {
        matchMedia: () => media,
        setTimeout(callback, delay) {
            timers.set(callback, delay);
            return callback;
        },
        clearTimeout: (id) => timers.delete(id),
        queueMicrotask: (callback) => pending.push(callback),
        addEventListener: (k, f) => windowEvents.set(k, f),
        removeEventListener: (k) => windowEvents.delete(k),
    };
    const animate = function (frames, options) {
        const animation = {
            target: this,
            frames,
            options,
            cancelled: false,
            cancel() {
                this.cancelled = true;
                this.oncancel?.();
            },
        };
        calls.push(animation);
        return animation;
    };
    const createIcon = (iconName = name) => {
        const icon = {
            dataset: { icon: iconName },
            classList: {
                contains: (className) => className === 'hamburger-lines' && iconName === 'hamburger',
            },
            getClientRects: () => [1],
            animate,
        };
        const parts =
            iconName === 'categorias'
                ? ['top', 'middle', 'bottom'].map((position) => ({
                      dataset: { categoryBlock: position },
                      animate,
                  }))
                : iconName === 'mesas'
                  ? ['left', 'right'].map((side) => ({ dataset: { motionSide: side }, animate }))
                  : Array.from({ length: iconName === 'panel' ? 4 : 1 }, () => ({ dataset: {}, animate }));
        icon.querySelector = () => null;
        icon.querySelectorAll = () => (missingParts ? [] : parts);
        return icon;
    };
    const icon = createIcon();
    let currentIcon = icon;
    const button = {
        dataset: { iconMotion: override },
        isConnected: true,
        matches: () => disabled,
        querySelectorAll: () => [currentIcon],
        contains: (target) => target === currentIcon,
    };
    const target = { closest: (selector) => (selector === primaryActions && eligible ? button : null) };
    const dispose = initIconMotion(doc, win);
    const flush = () => {
        while (pending.length) pending.shift()();
    };
    return {
        calls,
        doc,
        media,
        preferences,
        dispose,
        icon,
        button,
        events,
        windowEvents,
        createIcon,
        flush,
        setIcon: (value) => {
            currentIcon = value;
        },
        dwell() {
            for (const [callback, delay] of timers) {
                assert.equal(delay, 100);
                timers.delete(callback);
                callback();
            }
        },
        queueClick: () => events.get('click')?.({ target }),
        fire: (type, extras = {}) => {
            events.get(type)?.({ target, ...extras });
            flush();
        },
    };
}

test('solo los controles principales y las tarjetas de acción activan movimiento', () => {
    const selectors = primaryActions.split(', ');
    for (const selector of [
        '.sidebar .nav-link',
        '.workspace-primary-link',
        '.password-toggle',
        '[data-primary-action]',
    ])
        assert.ok(selectors.includes(selector));
    for (const selector of ['button', 'a[href]', 'summary', '.catalog-search', '.login-input-group'])
        assert.ok(!selectors.includes(selector));
    const f = fixture({ eligible: false });
    f.fire('pointerover');
    f.fire('click');
    assert.equal(f.calls.length, 0);
});

test('cada nombre conocido selecciona un perfil contextual diferente', () => {
    const profiles = Object.values(namedProfiles);
    assert.equal(profiles.length, new Set(profiles).size);
    const signatures = new Set();
    for (const [name, kind] of Object.entries(namedProfiles)) {
        const f = fixture({ name });
        f.fire('click');
        assert.ok(f.calls.length, `${name} debe animarse`);
        const profile = motionProfiles[kind];
        const signature = JSON.stringify(f.calls.map((animation) => animation.frames));
        assert.ok(!signatures.has(signature), `${name} no debe copiar otro movimiento`);
        signatures.add(signature);
        assert.equal(f.calls[0].options.duration, profile.duration);
        assert.equal(f.calls[0].options.easing, profile.easing);
    }
});

test('el hover intencional se reproduce una vez y devuelve el icono a su posición', () => {
    const f = fixture();
    assert.equal(f.calls.length, 0);
    f.fire('pointerover');
    assert.equal(f.calls.length, 0);
    f.dwell();
    assert.equal(f.calls[0].options.iterations, 1);
    assert.equal(f.calls[0].options.fill, 'none');
    for (const [name, profile] of Object.entries(motionProfiles)) {
        assert.ok(profile.duration >= 1200 && profile.duration <= (name === 'categories' ? 1900 : 1600));
    }
});

test('hover, foco y clic no reinician ni superponen el movimiento', () => {
    const f = fixture();
    f.fire('pointerover');
    f.dwell();
    f.fire('keydown', { key: 'Tab' });
    f.fire('focusin');
    f.fire('click');
    assert.equal(f.calls.length, 1);
    assert.equal(f.calls[0].cancelled, false);
    f.calls[0].onfinish();
    f.fire('pointerover');
    f.dwell();
    assert.equal(f.calls.length, 2);
});

test('mover el puntero entre hijos del mismo botón no reinicia la animación', () => {
    const f = fixture();
    f.fire('pointerover', { relatedTarget: f.icon });
    f.dwell();
    assert.equal(f.calls.length, 0);
});

test('un paso rápido, un puntero cancelado o un cambio de vista descartan el hover pendiente', () => {
    for (const event of ['pointerout', 'pointercancel', 'soffy:before-navigate']) {
        const f = fixture();
        f.fire('pointerover');
        f.fire(event);
        f.dwell();
        assert.equal(f.calls.length, 0, event);
    }
});

test('el tacto ignora hover sintetizado y anima al pulsar', () => {
    const f = fixture();
    f.fire('pointerover', { pointerType: 'touch' });
    f.dwell();
    assert.equal(f.calls.length, 0);
    f.fire('click');
    assert.equal(f.calls.length, 1);
});

test('el teclado anima al enfocar, no al autofocus ni después de interacción táctil', () => {
    const f = fixture();
    f.fire('focusin');
    assert.equal(f.calls.length, 0);
    f.fire('keydown', { key: 'Tab' });
    f.fire('focusin');
    assert.equal(f.calls.length, 1);
    f.calls[0].onfinish();
    f.fire('pointerdown');
    f.fire('focusin');
    assert.equal(f.calls.length, 1);
});

test('respeta movimiento reducido antes y durante las animaciones', () => {
    const f = fixture();
    f.media.matches = true;
    f.fire('click');
    assert.equal(f.calls.length, 0);
    f.media.matches = false;
    f.fire('click');
    f.media.matches = true;
    f.preferences.get('change')();
    assert.equal(f.calls[0].cancelled, true);
    f.fire('click');
    assert.equal(f.calls.length, 1);
});

test('no anima controles deshabilitados, ocultos, desconectados o iconos desconocidos', () => {
    const disabled = fixture({ disabled: true });
    disabled.fire('click');
    assert.equal(disabled.calls.length, 0);
    const hidden = fixture();
    hidden.icon.getClientRects = () => [];
    hidden.fire('click');
    assert.equal(hidden.calls.length, 0);
    const detached = fixture();
    detached.button.isConnected = false;
    detached.fire('click');
    assert.equal(detached.calls.length, 0);
    const unknown = fixture({ name: 'desconocido' });
    unknown.fire('click');
    assert.equal(unknown.calls.length, 0);
});

test('el reloj conserva exactamente giro, duración y aceleración anteriores', () => {
    const f = fixture({ name: 'reloj' });
    f.fire('click');
    assert.deepEqual(f.calls[0].frames, [{ transform: 'rotate(0deg)' }, { transform: 'rotate(360deg)' }]);
    assert.equal(f.calls[0].options.duration, 1350);
    assert.equal(f.calls[0].options.easing, 'cubic-bezier(.45,0,.2,1)');
});

test('la moneda gira 360 grados sobre su propio eje vertical', () => {
    const f = fixture({ name: 'dinero' });
    f.fire('click');
    assert.deepEqual(f.calls[0].frames, [{ transform: 'rotateY(0deg)' }, { transform: 'rotateY(360deg)' }]);
});

test('exportar conserva desplazamiento vertical de cuatro píxeles, sin giro ni salto lateral', () => {
    const f = fixture({ name: 'descargar' });
    f.fire('click');
    assert.equal(f.calls[0].options.duration, 1300);
    assert.deepEqual(f.calls[0].frames, [
        { transform: 'translateY(0)', offset: 0, easing: 'cubic-bezier(.25,.1,.25,1)' },
        { transform: 'translateY(4px)', offset: 0.55, easing: 'ease-in-out' },
        { transform: 'translateY(0)', offset: 1 },
    ]);
});

test('categorías conserva tres bloques, distancia y compresión elástica exactas', () => {
    const f = fixture({ name: 'categorias' });
    f.fire('pointerover');
    f.fire('click');
    assert.equal(f.calls.length, 3);
    for (const [index, direction] of [
        [0, -1],
        [1, 0],
        [2, 1],
    ]) {
        const animation = f.calls[index];
        assert.equal(animation.options.duration, 1900);
        assert.equal(animation.options.easing, 'linear');
        assert.equal(animation.options.delay, 0);
        assert.deepEqual(animation.frames, [
            { transform: 'translateY(0px) scaleY(1)', offset: 0, easing: 'cubic-bezier(.2,.65,.3,1)' },
            {
                transform: `translateY(${direction * 3}px) scaleY(1)`,
                offset: 0.24,
                easing: 'cubic-bezier(.55,0,.7,.45)',
            },
            { transform: `translateY(${direction * -0.8}px) scaleY(.88)`, offset: 0.59, easing: 'ease-out' },
            {
                transform: `translateY(${direction * 1.2}px) scaleY(1.05)`,
                offset: 0.76,
                easing: 'ease-in-out',
            },
            { transform: `translateY(${direction * -0.25}px) scaleY(.98)`, offset: 0.9, easing: 'ease-out' },
            { transform: 'translateY(0px) scaleY(1)', offset: 1 },
        ]);
    }
    f.calls[0].onfinish();
    f.calls[0].oncancel();
    f.fire('click');
    assert.equal(f.calls.length, 3, 'un callback repetido no liquida las otras partes');
    f.calls[1].onfinish();
    f.fire('click');
    assert.equal(f.calls.length, 3);
    f.calls[2].onfinish();
    f.fire('click');
    assert.equal(f.calls.length, 6);
});

test('panel anima las cuatro piezas sucesivamente y mesas abre ambas sillas simétricamente', () => {
    const panel = fixture({ name: 'panel' });
    panel.fire('click');
    assert.deepEqual(
        panel.calls.map((animation) => animation.options.delay),
        [0, 60, 120, 180],
    );
    const tables = fixture({ name: 'mesas' });
    tables.fire('click');
    assert.equal(tables.calls[0].frames[1].transform, 'translateX(-1.6px)');
    assert.equal(tables.calls[1].frames[1].transform, 'translateX(1.6px)');
});

test('las partes ausentes no ocultan ni deforman el icono completo', () => {
    for (const name of ['reportes', 'verificar', 'categorias', 'menu']) {
        const f = fixture({ name, missingParts: true });
        f.fire('click');
        assert.equal(f.calls.length, 0);
    }
});

test('el login puede indicar entrada sin cambiar el icono de salida de sesión', () => {
    const login = fixture({ name: 'salir', override: 'enter' });
    login.fire('click');
    assert.deepEqual(login.calls[0].frames, motionProfiles.enter.frames);
    const logout = fixture({ name: 'salir' });
    logout.fire('click');
    assert.deepEqual(logout.calls[0].frames, motionProfiles.exit.frames);
});

test('el ojo actualizado se anima al mismo clic y cancela el anterior oculto', () => {
    const f = fixture({ name: 'ojo' });
    f.fire('pointerover');
    f.dwell();
    assert.equal(f.calls.length, 1);
    f.queueClick();
    const closed = f.createIcon('ojo-cerrado');
    f.icon.getClientRects = () => [];
    f.setIcon(closed);
    f.flush();
    assert.equal(f.calls.length, 2);
    assert.equal(f.calls[0].cancelled, true);
    assert.equal(f.calls[1].target, closed);
    assert.deepEqual(f.calls[1].frames, motionProfiles.closeEye.frames);
    f.fire('click');
    assert.equal(f.calls.length, 2, 'no reinicia el mismo ojo');
    f.icon.getClientRects = () => [1];
    f.setIcon(f.icon);
    f.fire('click');
    assert.equal(f.calls.length, 3, 'la vuelta al ojo visible no queda bloqueada por cooldown');
});

test('fallo parcial de Web Animations cancela las partes creadas sin impedir el botón', () => {
    const f = fixture({ name: 'categorias' });
    const parts = f.icon.querySelectorAll();
    parts[1].animate = () => {
        throw new Error('API no disponible');
    };
    assert.doesNotThrow(() => f.fire('click'));
    assert.equal(f.calls.length, 1);
    assert.equal(f.calls[0].cancelled, true);
});

test('preferencias, navegación y salida cancelan todas las partes como un grupo', () => {
    for (const action of ['reduce', 'soffy:before-navigate', 'pagehide', 'beforeprint']) {
        const f = fixture({ name: 'categorias' });
        f.fire('click');
        if (action === 'reduce') {
            f.media.matches = true;
            f.preferences.get('change')();
        } else if (f.windowEvents.has(action)) f.windowEvents.get(action)();
        else f.fire(action);
        assert.ok(
            f.calls.every((animation) => animation.cancelled),
            action,
        );
        f.dispose();
    }
});

test('ocultar la página detiene los movimientos y destruir el motor retira listeners', () => {
    const f = fixture();
    f.fire('click');
    f.doc.hidden = true;
    f.fire('visibilitychange');
    assert.equal(f.calls[0].cancelled, true);
    f.dispose();
    assert.equal(f.events.size, 0);
    assert.equal(f.windowEvents.size, 0);
    assert.equal(f.preferences.size, 0);
    f.fire('click');
    assert.equal(f.calls.length, 1);
});

test('un clic pendiente no anima después de desmontar el motor', () => {
    const f = fixture();
    f.queueClick();
    f.dispose();
    f.flush();
    assert.equal(f.calls.length, 0);
});
