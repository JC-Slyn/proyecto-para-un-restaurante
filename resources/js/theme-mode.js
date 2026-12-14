/* APARIENCIA — cambio entre claro y oscuro y conservación de la preferencia. */

export const themeStorageKey = 'pollos-soffy-theme';

/** Actualiza la apariencia elegida y sincroniza los controles sol/luna. */
export function initThemeMode(doc, win) {
    const buttons = [...doc.querySelectorAll('[data-theme-choice]')];
    if (!buttons.length) return () => {};
    const apply = (theme) => {
        const selected = theme === 'light' ? 'light' : 'dark';
        doc.documentElement.dataset.theme = selected;
        buttons.forEach((button) =>
            button.setAttribute('aria-pressed', String(button.dataset.themeChoice === selected)),
        );
    };
    const restore = () => {
        try {
            apply(win.localStorage.getItem(themeStorageKey));
        } catch (_) {
            apply(doc.documentElement.dataset.theme);
        }
    };
    const handlers = buttons.map((button) => {
        const handler = () => {
            const theme = button.dataset.themeChoice;
            if (!['light', 'dark'].includes(theme)) return;
            apply(theme);
            try {
                win.localStorage.setItem(themeStorageKey, theme);
            } catch (_) {
                /* Switching still works without storage. */
            }
        };
        button.addEventListener('click', handler);
        return [button, handler];
    });
    const sync = (event) => {
        if (event.key === themeStorageKey || event.key === null) restore();
    };
    restore();
    win.addEventListener('storage', sync);
    win.addEventListener('pageshow', restore);
    return () => {
        handlers.forEach(([button, handler]) => button.removeEventListener('click', handler));
        win.removeEventListener('storage', sync);
        win.removeEventListener('pageshow', restore);
    };
}

if (typeof document !== 'undefined') initThemeMode(document, window);
