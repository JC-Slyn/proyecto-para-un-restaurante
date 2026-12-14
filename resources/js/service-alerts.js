/* AVISOS EN VIVO — consulta y presentación de comandas según el perfil. */

const instances = new WeakMap();

/** Acepta únicamente destinos de avisos válidos para el mismo sitio. */
export function alertLink(value, base) {
    try {
        const url = new URL(value, base),
            expected = new URL(base);
        return url.origin === expected.origin &&
            url.pathname === expected.pathname &&
            !url.username &&
            !url.password
            ? url.href
            : null;
    } catch (_) {
        return null;
    }
}

/** Valida la estructura del mensaje y su correspondencia con la sesión. */
export function validAlerts(data, context) {
    return (
        data &&
        data.context === context &&
        ['ready', 'incoming'].includes(data.kind) &&
        Number.isSafeInteger(data.count) &&
        data.count >= 0 &&
        Array.isArray(data.items) &&
        data.items.length <= 6 &&
        data.items.length <= data.count &&
        ['title', 'empty_message', 'all_url', 'checked_at'].every((key) => typeof data[key] === 'string') &&
        data.items.every(
            (item) =>
                Number.isSafeInteger(item.id) &&
                ['code', 'location', 'url'].every((key) => typeof item[key] === 'string'),
        )
    );
}

/** Consulta avisos y actualiza su contador, conservando enlaces y foco. */
export function initServiceAlerts(root, doc = document, win = window) {
    if (!root || !win.fetch) return () => {};
    if (instances.has(root)) return instances.get(root);
    const summary = root.querySelector('summary');
    const badge = root.querySelector('[data-alert-count]');
    const list = root.querySelector('[data-alert-list]');
    const title = root.querySelector('[data-alert-title]');
    const status = root.querySelector('[data-alert-status]');
    const empty = root.querySelector('[data-alert-empty]');
    const all = root.querySelector('[data-alert-all]');
    const button = root.querySelector('[data-alert-refresh]');
    const live = root.querySelector('[data-alert-announcement]');
    const baseLink = all.href;
    let timer,
        controller,
        stopped = false,
        suspended = false,
        failures = 0,
        lastSuccess = 0,
        lastSignature;
    button.hidden = false;
    status.textContent = 'Consultando avisos…';
    const online = () => !suspended && !doc.hidden && win.navigator.onLine !== false;

    // Consulta periódica: programar solo cuando la página y la conexión lo permiten.
    const schedule = () => {
        win.clearTimeout(timer);
        if (!stopped && online())
            timer = win.setTimeout(() => refresh(), Math.min(120000, 30000 * 2 ** failures));
    };
    const clock = (value) => {
        const date = new Date(value);
        return Number.isNaN(date.getTime())
            ? ''
            : date.toLocaleTimeString('es-BO', { hour: '2-digit', minute: '2-digit' });
    };

    // Seguridad de sesión: descartar los avisos cuando cambia la identidad autenticada.
    const sessionEnded = () => {
        stopped = true;
        list.replaceChildren();
        badge.hidden = true;
        empty.hidden = true;
        status.textContent = 'Tu sesión cambió o terminó. Actualiza la página para continuar.';
        summary.setAttribute('aria-label', 'Avisos no disponibles. Actualiza la página.');
        button.disabled = true;
    };

    // Presentación: renovar contador y lista sin interpretar texto del servidor como HTML.
    const render = (data) => {
        const destination = alertLink(data.all_url, baseLink);
        if (!destination || data.items.some((item) => !alertLink(item.url, baseLink)))
            throw new Error('Invalid destination');
        title.textContent = data.title;
        badge.textContent = data.count > 99 ? '99+' : String(data.count);
        badge.hidden = data.count === 0;
        summary.setAttribute('aria-label', `${data.title}: ${data.count}. Abrir avisos.`);
        empty.textContent = data.empty_message;
        empty.hidden = data.count > 0;
        const signature = JSON.stringify([data.kind, data.count, data.items]);
        // Keep links/focus intact if no operational data changed during polling.
        if (signature !== lastSignature) {
            const entries = data.items.map((item) => {
                const li = doc.createElement('li'),
                    link = doc.createElement('a');
                const info = doc.createElement('span'),
                    code = doc.createElement('strong'),
                    location = doc.createElement('small');
                code.textContent = item.code;
                location.textContent = item.location;
                info.append(code, location);
                link.href = alertLink(item.url, baseLink);
                link.append(info);
                if (item.since && clock(item.since)) {
                    const time = doc.createElement('time');
                    time.dateTime = item.since;
                    time.textContent = clock(item.since);
                    time.title = data.kind === 'ready' ? 'Listo desde esta hora' : 'Recibido a esta hora';
                    link.append(time);
                }
                li.append(link);
                return li;
            });
            list.replaceChildren(...entries);
            live.textContent = data.count ? `${data.title}: ${data.count}.` : data.empty_message;
        }
        lastSignature = signature;
        all.href = destination;
        status.textContent = `Actualizado ${clock(data.checked_at)}${data.count > data.items.length ? ` · Mostrando ${data.items.length} de ${data.count}` : ''}`;
    };

    // Actualización: consultar el servidor y mostrar el último estado disponible ante errores.
    const refresh = async (force = false) => {
        win.clearTimeout(timer);
        if (controller || stopped || !online()) return;
        if (!force && lastSuccess && Date.now() - lastSuccess < 5000) {
            schedule();
            return;
        }
        controller = new win.AbortController();
        const active = controller;
        button.disabled = true;
        const timeout = win.setTimeout(() => active.abort(), 10000);
        try {
            const response = await win.fetch(root.dataset.endpoint, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
                signal: active.signal,
            });
            if (stopped || active.signal.aborted) return;
            if ([401, 403, 419].includes(response.status) || response.redirected) {
                sessionEnded();
                return;
            }
            if (!response.ok) throw new Error('Unavailable');
            const data = await response.json();
            if (stopped || active.signal.aborted) return;
            if (data?.context !== root.dataset.context) {
                sessionEnded();
                return;
            }
            if (!validAlerts(data, root.dataset.context)) throw new Error('Invalid response');
            render(data);
            failures = 0;
            lastSuccess = Date.now();
        } catch (_) {
            if (!stopped && online()) {
                failures = Math.min(2, failures + 1);
                status.textContent =
                    'No se pudo actualizar. Los avisos visibles pueden haber cambiado. Reintenta con ↻.';
                badge.hidden = true;
                summary.setAttribute('aria-label', 'Avisos sin actualizar. Abrir para reintentar.');
            }
        } finally {
            win.clearTimeout(timeout);
            controller = null;
            button.disabled = stopped;
            schedule();
        }
    };
    const toggle = () => {
        if (root.open) refresh();
    };
    const manual = () => refresh(true);
    const outside = (event) => {
        if (root.open && !root.contains(event.target)) root.open = false;
    };
    const escape = (event) => {
        if (event.key === 'Escape' && root.open) {
            root.open = false;
            if (root.contains(doc.activeElement)) summary.focus();
        }
    };
    const visibility = () => {
        if (!online()) {
            win.clearTimeout(timer);
            controller?.abort();
        } else refresh(true);
    };
    const navigation = () => {
        root.open = false;
        refresh();
    };
    const pagehide = () => {
        suspended = true;
        win.clearTimeout(timer);
        controller?.abort();
    };
    const pageshow = () => {
        suspended = false;
        refresh(true);
    };
    button.addEventListener('click', manual);
    root.addEventListener('toggle', toggle);
    doc.addEventListener('click', outside);
    doc.addEventListener('keydown', escape);
    doc.addEventListener('visibilitychange', visibility);
    doc.addEventListener('soffy:navigated', navigation);
    win.addEventListener('online', visibility);
    win.addEventListener('offline', visibility);
    win.addEventListener('pagehide', pagehide);
    win.addEventListener('pageshow', pageshow);
    // Limpieza: retirar eventos y temporizadores para no duplicarlos al cambiar de panel.
    const dispose = () => {
        stopped = true;
        win.clearTimeout(timer);
        controller?.abort();
        button.removeEventListener('click', manual);
        root.removeEventListener('toggle', toggle);
        doc.removeEventListener('click', outside);
        doc.removeEventListener('keydown', escape);
        doc.removeEventListener('visibilitychange', visibility);
        doc.removeEventListener('soffy:navigated', navigation);
        win.removeEventListener('online', visibility);
        win.removeEventListener('offline', visibility);
        win.removeEventListener('pagehide', pagehide);
        win.removeEventListener('pageshow', pageshow);
        instances.delete(root);
    };
    instances.set(root, dispose);
    refresh();
    return dispose;
}

if (typeof document !== 'undefined') initServiceAlerts(document.querySelector('[data-service-alerts]'));
