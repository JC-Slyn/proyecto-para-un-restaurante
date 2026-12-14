/* NAVEGACIÓN ENTRE PANELES — sustituye contenido GET y conserva formularios y permisos. */

// Progressive GET navigation. Laravel remains responsible for auth, permissions and HTML.
// No page cache or saved form data: every visit reads fresh server state.
/** Comprueba que la URL pertenezca a una sección interna autorizada. */
export function panelUrl(href, current, allowedPaths) {
    try {
        const url = new URL(href, current);
        const origin = new URL(current).origin;
        return ['http:', 'https:'].includes(url.protocol) &&
            url.origin === origin &&
            !url.username &&
            !url.password &&
            allowedPaths.has(url.pathname)
            ? url
            : null;
    } catch (_) {
        return null;
    }
}

/** Distingue la navegación normal de clics con modificadores o nueva pestaña. */
export function normalClick(event, anchor) {
    return Boolean(
        anchor &&
        !event.defaultPrevented &&
        event.button === 0 &&
        !event.ctrlKey &&
        !event.metaKey &&
        !event.shiftKey &&
        !event.altKey &&
        !anchor.hasAttribute('download') &&
        !anchor.hasAttribute('onclick') &&
        !anchor.closest('[data-navigation="full"]') &&
        (!anchor.target || anchor.target === '_self'),
    );
}

/** Detecta cambios reales, sin tratar un archivo vacío como una edición. */
export function formSignature(form, FormDataClass) {
    return JSON.stringify(
        [...new FormDataClass(form)]
            .filter(([name]) => !['_token', '_method'].includes(name))
            .map(([name, value]) => {
                if (typeof value === 'string') return [name, value];
                // An unselected file input yields a new empty File on every read.
                // Its generated timestamp is not a user edit; selected files keep theirs.
                const empty = value.name === '' && value.size === 0;
                return [name, [value.name, value.size, empty ? 0 : value.lastModified]];
            }),
    );
}

const initialized = new WeakSet();
/** Gestiona navegación GET, historial, cambios pendientes y errores. */
export function initWorkspaceNavigation(doc, win) {
    const shell = doc.querySelector('[data-app-shell]');
    const main = doc.querySelector('[data-navigation-content]');
    if (!shell || !main || initialized.has(doc) || !win.fetch || !win.DOMParser || !win.AbortController)
        return;
    initialized.add(doc);
    const navLinks = () => [...doc.querySelectorAll('.sidebar-nav a[href]')];
    const allowed = new Set(navLinks().map((link) => new URL(link.href, win.location.href).pathname));
    const status = doc.querySelector('[data-navigation-status]');
    const progress = doc.querySelector('[data-navigation-progress]');
    const errorBox = doc.querySelector('[data-navigation-error]');
    const pageForms = () =>
        [...main.querySelectorAll('form')].filter((form) => form.method.toLowerCase() === 'post');
    let baselines = new WeakMap();

    // Cambios pendientes: guardar la referencia inicial sin persistir los datos del usuario.
    const captureForms = () => {
        baselines = new WeakMap();
        pageForms().forEach((form) => baselines.set(form, formSignature(form, win.FormData)));
    };
    const dirty = () =>
        pageForms().some(
            (form) => baselines.has(form) && baselines.get(form) !== formSignature(form, win.FormData),
        );
    const currentForms = () => JSON.stringify(pageForms().map((form) => formSignature(form, win.FormData)));
    const confirmLeave = () =>
        !dirty() || win.confirm('Tienes cambios sin guardar. ¿Quieres salir de esta sección y descartarlos?');
    let currentUrl = win.location.href;
    let index = Number(win.history.state?.soffy?.index) || 0;
    let requestId = 0;
    let controller;
    let retryUrl;
    let restoring = false;
    let afterRestore;
    let leaving = false;
    let scrollFrame;
    let arrivalAnimation;
    const previousScrollRestoration = win.history.scrollRestoration;
    win.history.scrollRestoration = 'manual';

    // Historial: conservar URL y desplazamiento al volver a una sección.
    const remember = () => {
        if (win.location.href !== currentUrl || restoring) return;
        win.history.replaceState(
            { ...win.history.state, soffy: { index, url: currentUrl, scroll: [win.scrollX, win.scrollY] } },
            '',
            currentUrl,
        );
    };
    remember();
    captureForms();
    const busy = (value) => {
        main.setAttribute('aria-busy', String(value));
        if (progress) progress.hidden = !value;
        doc.body.classList.toggle('is-panel-loading', value);
    };
    const announce = (text) => {
        if (status) status.textContent = text;
    };
    const fullVisit = (url) => {
        leaving = true;
        win.location.assign(url);
    };

    // Compatibilidad: una página con recursos diferentes requiere navegación completa.
    const fingerprint = (document) =>
        JSON.stringify([
            document.querySelector('[data-app-shell]')?.getAttribute('data-app-shell'),
            [...document.querySelectorAll('.sidebar-nav a[href]')].map((link) => link.getAttribute('href')),
            [
                ...document.querySelectorAll('head link[rel="stylesheet"], head script[type="module"][src]'),
            ].map((asset) => asset.getAttribute('href') || asset.getAttribute('src')),
        ]);
    const initialFingerprint = fingerprint(doc);
    const signal = (name) => doc.dispatchEvent(new win.CustomEvent(name));

    // Atrás/adelante: restaurar la entrada visible antes de continuar otra navegación.
    const restorePop = (targetIndex, resume) => {
        if (index === targetIndex) {
            win.history.replaceState(
                {
                    ...win.history.state,
                    soffy: { index, url: currentUrl, scroll: [win.scrollX, win.scrollY] },
                },
                '',
                currentUrl,
            );
            resume?.();
            return;
        }
        restoring = true;
        afterRestore = resume;
        win.history.go(index - targetIndex);
    };

    // Carga del panel: obtener HTML, validar la respuesta y reemplazar solo el contenido.
    const navigate = async (url, options = {}) => {
        if (restoring) {
            afterRestore = () => navigate(url, options);
            return;
        }
        // A click during an unfinished Back/Forward first restores the displayed entry.
        // This keeps history indexes aligned instead of pushing onto the wrong branch.
        if (!options.pop && win.location.href !== currentUrl && win.history.state?.soffy) {
            ++requestId;
            controller?.abort();
            busy(false);
            restorePop(win.history.state.soffy.index, () => navigate(url));
            return;
        }
        if (!confirmLeave()) {
            if (options.pop) restorePop(options.index);
            return;
        }
        const formState = currentForms();
        const canCommit = () => {
            if (currentForms() === formState || confirmLeave()) return true;
            if (options.pop) restorePop(options.index);
            return false;
        };
        const leaveFully = () => {
            if (canCommit()) fullVisit(url.href);
        };
        const id = ++requestId;
        controller?.abort();
        controller = new win.AbortController();
        const visitController = controller;
        if (!options.pop) remember();
        if (errorBox) errorBox.hidden = true;
        busy(true);
        announce('Cargando sección…');
        const timeout = win.setTimeout(() => visitController.abort(), 15000);
        try {
            const response = await win.fetch(url.href, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'text/html' },
                signal: visitController.signal,
            });
            if (id !== requestId) return;
            if (
                !response.ok ||
                !response.headers.get('Content-Type')?.includes('text/html') ||
                response.headers.get('Content-Disposition')?.includes('attachment')
            ) {
                leaveFully();
                return;
            }
            const html = await response.text();
            if (id !== requestId) return;
            const next = new win.DOMParser().parseFromString(html, 'text/html');
            const content = next.querySelector('[data-navigation-content]');
            if (
                !content ||
                fingerprint(next) !== initialFingerprint ||
                content.querySelector('script') ||
                !next.querySelector('.topbar-title') ||
                !next.querySelector('.topbar-subtitle')
            ) {
                leaveFully();
                return;
            }
            // A user may keep editing while a slow response is in flight.
            if (!canCommit()) return;
            const destination = new URL(response.url || url.href, currentUrl);
            if (!panelUrl(destination.href, currentUrl, allowed)) {
                leaveFully();
                return;
            }
            if (!destination.hash) destination.hash = url.hash;
            signal('soffy:before-navigate');
            arrivalAnimation?.cancel();
            main.replaceChildren(...content.childNodes);
            for (const name of ['dashboard-page', 'workspace-refined'])
                doc.body.classList.toggle(name, next.body.classList.contains(name));
            for (const selector of [
                '.topbar-title',
                '.topbar-subtitle',
                '.user-name',
                '.user-role',
                '.user-avatar',
            ]) {
                const target = doc.querySelector(selector),
                    source = next.querySelector(selector);
                if (target && source) target.textContent = source.textContent;
            }
            const nextLinks = [...next.querySelectorAll('.sidebar-nav a[href]')];
            navLinks().forEach((link, position) => {
                const active = nextLinks[position].getAttribute('aria-current') === 'page';
                link.classList.toggle('active', active);
                if (active) link.setAttribute('aria-current', 'page');
                else link.removeAttribute('aria-current');
            });
            const csrf = next.querySelector('meta[name="csrf-token"]')?.content;
            if (csrf) {
                doc.querySelector('meta[name="csrf-token"]').content = csrf;
                doc.querySelectorAll('.sidebar input[name="_token"]').forEach((input) => {
                    input.value = csrf;
                });
            }
            doc.title = next.title;
            currentUrl = destination.href;
            if (options.pop) {
                index = options.index;
                win.history.replaceState(
                    {
                        ...win.history.state,
                        soffy: { index, url: currentUrl, scroll: options.scroll || [0, 0] },
                    },
                    '',
                    currentUrl,
                );
            } else {
                index++;
                win.history.pushState({ soffy: { index, url: currentUrl, scroll: [0, 0] } }, '', currentUrl);
            }
            doc.body.classList.remove('nav-open');
            signal('soffy:navigated');
            captureForms();
            main.focus({ preventScroll: true });
            let anchor;
            try {
                anchor =
                    destination.hash && doc.getElementById(decodeURIComponent(destination.hash.slice(1)));
            } catch (_) {
                /* Invalid hashes do not prevent navigation. */
            }
            if (options.pop)
                win.scrollTo({
                    left: options.scroll?.[0] || 0,
                    top: options.scroll?.[1] || 0,
                    behavior: 'instant',
                });
            else if (anchor && main.contains(anchor))
                anchor.scrollIntoView({ behavior: 'instant', block: 'start' });
            else win.scrollTo({ top: 0, left: 0, behavior: 'instant' });
            remember();
            if (!win.matchMedia('(prefers-reduced-motion: reduce)').matches && main.animate) {
                arrivalAnimation = main.animate(
                    [
                        { opacity: 0.88, transform: 'translateY(3px)' },
                        { opacity: 1, transform: 'translateY(0)' },
                    ],
                    { duration: 160, easing: 'ease-out' },
                );
            }
            announce(`${next.querySelector('.topbar-title').textContent}. Sección abierta.`);
            retryUrl = null;
        } catch (_) {
            if (id !== requestId) return;
            retryUrl = url;
            if (errorBox) errorBox.hidden = false;
            announce('No se pudo abrir la sección. Puedes reintentar sin perder tus cambios.');
            if (options.pop) restorePop(options.index);
        } finally {
            win.clearTimeout(timeout);
            if (id === requestId) busy(false);
        }
    };

    // Eventos delegados: enlaces y formularios GET; las modificaciones siguen siendo nativas.
    const click = (event) => {
        const link = event.target.closest?.('a[href]');
        if (!normalClick(event, link) || !shell.contains(link)) return;
        // El acceso de la cabecera abre el formulario existente, incluso con cambios pendientes.
        if (link.hasAttribute('data-open-editor')) {
            const editor = doc.getElementById('registro');
            if (editor) {
                event.preventDefault();
                editor.open = true;
                editor.querySelector('summary').focus({ preventScroll: true });
                editor.scrollIntoView({ block: 'start' });
                return;
            }
        }
        if (link.getAttribute('href') === '#listado') {
            const list = doc.getElementById('listado');
            if (list) {
                event.preventDefault();
                list.focus({ preventScroll: true });
                list.scrollIntoView({ block: 'start' });
                return;
            }
        }
        const url = panelUrl(link.href, currentUrl, allowed);
        if (!url) return;
        const current = new URL(currentUrl);
        if (url.hash && url.pathname === current.pathname && url.search === current.search) return;
        event.preventDefault();
        navigate(url);
    };
    const submit = (event) => {
        const form = event.target;
        if (event.defaultPrevented || form.tagName !== 'FORM' || !shell.contains(form)) return;
        const method = (event.submitter?.getAttribute('formmethod') || form.method).toLowerCase();
        if (method !== 'get') {
            // Mutations remain native: existing validation, redirects and CSRF are unchanged.
            if (form.checkValidity()) {
                leaving = true;
                ++requestId;
                controller?.abort();
                busy(false);
            }
            return;
        }
        if (form.closest('[data-navigation="full"]') || (form.target && form.target !== '_self')) return;
        const url = panelUrl(event.submitter?.getAttribute('formaction') || form.action, currentUrl, allowed);
        if (!url) return;
        const params = new URLSearchParams();
        for (const [name, value] of new win.FormData(form))
            if (typeof value === 'string') params.append(name, value);
        if (event.submitter?.name) params.append(event.submitter.name, event.submitter.value);
        url.search = params.toString();
        event.preventDefault();
        navigate(url);
    };
    const pop = (event) => {
        if (restoring) {
            restoring = false;
            const resume = afterRestore;
            afterRestore = null;
            resume?.();
            return;
        }
        const target = event.state?.soffy;
        const url = target && panelUrl(win.location.href, currentUrl, allowed);
        if (!url) {
            fullVisit(win.location.href);
            return;
        }
        navigate(url, { pop: true, index: target.index, scroll: target.scroll });
    };
    const scroll = () => {
        if (scrollFrame) return;
        scrollFrame = win.requestAnimationFrame(() => {
            scrollFrame = null;
            remember();
        });
    };
    // Salida del sitio: advertir únicamente cuando existan cambios sin guardar.
    const beforeUnload = (event) => {
        if (!leaving && dirty()) {
            event.preventDefault();
            event.returnValue = '';
        }
    };
    const retry = () => {
        if (retryUrl) navigate(retryUrl);
    };
    const dismiss = () => {
        if (errorBox) errorBox.hidden = true;
    };
    const pageShow = () => {
        leaving = false;
    };
    doc.addEventListener('click', click);
    doc.addEventListener('submit', submit);
    win.addEventListener('popstate', pop);
    win.addEventListener('scroll', scroll, { passive: true });
    win.addEventListener('beforeunload', beforeUnload);
    win.addEventListener('pageshow', pageShow);
    doc.querySelector('[data-navigation-retry]')?.addEventListener('click', retry);
    doc.querySelector('[data-navigation-dismiss]')?.addEventListener('click', dismiss);
    return () => {
        ++requestId;
        controller?.abort();
        arrivalAnimation?.cancel();
        busy(false);
        doc.removeEventListener('click', click);
        doc.removeEventListener('submit', submit);
        win.removeEventListener('popstate', pop);
        win.removeEventListener('scroll', scroll);
        win.removeEventListener('beforeunload', beforeUnload);
        win.removeEventListener('pageshow', pageShow);
        doc.querySelector('[data-navigation-retry]')?.removeEventListener('click', retry);
        doc.querySelector('[data-navigation-dismiss]')?.removeEventListener('click', dismiss);
        if (scrollFrame) win.cancelAnimationFrame(scrollFrame);
        win.history.scrollRestoration = previousScrollRestoration;
        initialized.delete(doc);
    };
}
