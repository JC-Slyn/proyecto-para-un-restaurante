import test from 'node:test';
import assert from 'node:assert/strict';
import { initThemeMode, themeStorageKey } from '../../resources/js/theme-mode.js';

function fixture({ saved = null, blocked = false, login = false } = {}) {
    const storage = new Map(saved ? [[themeStorageKey, saved]] : []);
    const events = new Map();
    const buttons = ['light', 'dark'].map((theme) => ({
        dataset: { themeChoice: theme },
        attributes: {},
        handlers: new Map(),
        setAttribute(name, value) {
            this.attributes[name] = value;
        },
        addEventListener(name, handler) {
            this.handlers.set(name, handler);
        },
        removeEventListener(name) {
            this.handlers.delete(name);
        },
        click() {
            this.handlers.get('click')?.();
        },
    }));
    const doc = {
        documentElement: { dataset: { theme: 'dark' } },
        querySelectorAll: () => (login ? [] : buttons),
    };
    const win = {
        localStorage: {
            getItem(key) {
                if (blocked) throw Error('Storage disabled');
                return storage.get(key) ?? null;
            },
            setItem(key, value) {
                if (blocked) throw Error('Storage disabled');
                storage.set(key, value);
            },
        },
        addEventListener: (name, handler) => events.set(name, handler),
        removeEventListener: (name) => events.delete(name),
    };
    const dispose = initThemeMode(doc, win);
    return { doc, buttons, storage, events, dispose };
}

test('mantiene el oscuro actual por defecto; el sol activa claro y la luna oscuro', () => {
    const f = fixture();
    assert.equal(f.doc.documentElement.dataset.theme, 'dark');
    assert.equal(f.buttons[1].attributes['aria-pressed'], 'true');
    f.buttons[0].click();
    assert.equal(f.doc.documentElement.dataset.theme, 'light');
    assert.equal(f.buttons[0].attributes['aria-pressed'], 'true');
    assert.equal(f.buttons[1].attributes['aria-pressed'], 'false');
    assert.equal(f.storage.get(themeStorageKey), 'light');
    f.buttons[1].click();
    assert.equal(f.doc.documentElement.dataset.theme, 'dark');
    assert.equal(f.storage.get(themeStorageKey), 'dark');
});

test('recupera la elección al navegar y sincroniza otras pestañas', () => {
    const f = fixture({ saved: 'light' });
    assert.equal(f.doc.documentElement.dataset.theme, 'light');
    f.storage.set(themeStorageKey, 'dark');
    f.events.get('storage')({ key: themeStorageKey });
    assert.equal(f.doc.documentElement.dataset.theme, 'dark');
    f.storage.set(themeStorageKey, 'light');
    f.events.get('pageshow')();
    assert.equal(f.doc.documentElement.dataset.theme, 'light');
});

test('funciona aunque el navegador no permita guardar preferencias', () => {
    const f = fixture({ blocked: true });
    f.buttons[0].click();
    assert.equal(f.doc.documentElement.dataset.theme, 'light');
    f.events.get('pageshow')();
    assert.equal(f.doc.documentElement.dataset.theme, 'light');
});

test('no modifica el login y descarta preferencias inválidas', () => {
    assert.equal(fixture({ login: true, saved: 'light' }).doc.documentElement.dataset.theme, 'dark');
    assert.equal(fixture({ saved: 'invalid' }).doc.documentElement.dataset.theme, 'dark');
});

test('limpia manejadores sin tocar datos del sistema', () => {
    const f = fixture();
    f.dispose();
    f.buttons[0].click();
    assert.equal(f.doc.documentElement.dataset.theme, 'dark');
    assert.equal(f.events.size, 0);
});
