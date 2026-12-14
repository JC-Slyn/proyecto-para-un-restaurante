/* MENÚ LATERAL — apertura, cierre, foco y accesibilidad del menú móvil. */

const initializedSidebars = new WeakMap();

// Off-screen menus must also leave the keyboard and accessibility trees.
/** Coordina el menú con ratón, teclado y pantalla pequeña. */
export function initSidebarInteractions(doc = document, win = window) {
    const sidebar = doc.getElementById('sidebar');
    const button = doc.getElementById('sidebarToggle');
    const main = doc.querySelector('.app-main');
    if (!sidebar || !button || !main) return;
    if (initializedSidebars.has(doc)) return initializedSidebars.get(doc);
    const breakpoint = win.matchMedia('(max-width: 991.98px)');
    const previousRole = sidebar.getAttribute('role');
    const previousTabindex = sidebar.getAttribute('tabindex');
    const previousToggle = win.toggleSidebar;
    const previousClose = win.closeSidebar;
    let modalOpen = false;
    sidebar.tabIndex = -1;
    const focusable = () =>
        [...sidebar.querySelectorAll('a[href], button, input, select, textarea, [tabindex]')].filter(
            (element) =>
                !element.disabled &&
                element.tabIndex >= 0 &&
                !element.closest('[inert]') &&
                element.getClientRects().length,
        );
    const expanded = () =>
        breakpoint.matches
            ? doc.body.classList.contains('nav-open')
            : !doc.body.classList.contains('nav-collapsed');

    const sync = () => {
        const open = expanded();
        const nextModal = breakpoint.matches && open;
        // Release the background first, and move focus before hiding its old owner.
        if (!nextModal) main.inert = false;
        if (!open && (sidebar.contains(doc.activeElement) || modalOpen))
            button.focus({ preventScroll: true });
        sidebar.inert = !open;
        if (open) sidebar.removeAttribute('aria-hidden');
        else sidebar.setAttribute('aria-hidden', 'true');
        if (nextModal) {
            sidebar.setAttribute('role', 'dialog');
            sidebar.setAttribute('aria-modal', 'true');
            if (!modalOpen || !sidebar.contains(doc.activeElement))
                (focusable()[0] || sidebar).focus({ preventScroll: true });
            main.inert = true;
        } else {
            sidebar.removeAttribute('aria-modal');
            if (previousRole === null) sidebar.removeAttribute('role');
            else sidebar.setAttribute('role', previousRole);
        }
        modalOpen = nextModal;
        button.setAttribute('aria-expanded', String(open));
        button.setAttribute('aria-label', open ? 'Ocultar menú principal' : 'Mostrar menú principal');
    };
    const toggle = () => {
        doc.body.classList.toggle(breakpoint.matches ? 'nav-open' : 'nav-collapsed');
        sync();
    };
    const close = () => {
        doc.body.classList.remove('nav-open');
        sync();
    };
    const resize = () => {
        doc.body.classList.remove('nav-open', 'nav-collapsed');
        sync();
    };
    const keydown = (event) => {
        if (!modalOpen) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            // Escape belongs to this modal, not to an inactive dropdown behind it.
            event.stopPropagation();
            close();
        } else if (event.key === 'Tab') {
            const items = focusable();
            const first = items[0] || sidebar;
            const last = items.at(-1) || sidebar;
            if (
                !items.length ||
                !sidebar.contains(doc.activeElement) ||
                (event.shiftKey && doc.activeElement === first) ||
                (!event.shiftKey && doc.activeElement === last)
            ) {
                event.preventDefault();
                (event.shiftKey ? last : first).focus();
            }
        }
    };
    win.toggleSidebar = toggle;
    win.closeSidebar = close;
    breakpoint.addEventListener('change', resize);
    doc.addEventListener('keydown', keydown, true);
    doc.addEventListener('soffy:before-navigate', close);
    doc.addEventListener('soffy:navigated', close);
    sync();
    const dispose = () => {
        main.inert = false;
        sidebar.inert = false;
        sidebar.removeAttribute('aria-hidden');
        sidebar.removeAttribute('aria-modal');
        if (previousRole === null) sidebar.removeAttribute('role');
        else sidebar.setAttribute('role', previousRole);
        if (previousTabindex === null) sidebar.removeAttribute('tabindex');
        else sidebar.setAttribute('tabindex', previousTabindex);
        breakpoint.removeEventListener('change', resize);
        doc.removeEventListener('keydown', keydown, true);
        doc.removeEventListener('soffy:before-navigate', close);
        doc.removeEventListener('soffy:navigated', close);
        win.toggleSidebar = previousToggle;
        win.closeSidebar = previousClose;
        initializedSidebars.delete(doc);
    };
    initializedSidebars.set(doc, dispose);
    return dispose;
}
