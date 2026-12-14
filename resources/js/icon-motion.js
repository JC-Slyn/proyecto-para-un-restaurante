/* ANIMACIONES CONTEXTUALES — movimientos por icono sin retrasar las acciones. */

// Controles principales compartidos por el login, la navegación y los módulos.
export const primaryActions = [
    '.sidebar .nav-link',
    '.hamburger-button',
    '.logout-button',
    '.login-submit',
    '.category-save-button',
    '.module-primary-button',
    '.order-add-line',
    '.order-state-button.is-primary',
    '.kitchen-next-button',
    '.report-action-button',
    '.workspace-primary-link',
    '.password-toggle',
    '.menu-stat-link',
    '.category-filter-button',
    '[data-primary-action]',
].join(', ');

const gentle = 'cubic-bezier(.25,.1,.25,1)';
const hoverIntentMs = 100;
// Suaviza cada cambio de dirección dentro de un gesto compuesto.
const transforms = (...values) => values.map((transform) => ({ transform, easing: 'ease-in-out' }));

/** MOVIMIENTOS POR ICONO — duración, trayectoria y partes animadas. */
export const motionProfiles = {
    // Preserve the clock's complete turn and the category blocks' original spring exactly.
    rotate: {
        duration: 1350,
        frames: [{ transform: 'rotate(0deg)' }, { transform: 'rotate(360deg)' }],
        easing: 'cubic-bezier(.45,0,.2,1)',
    },
    categories: {
        duration: 1900,
        easing: 'linear',
        target: '[data-category-block]',
        requiredTargets: 3,
        frames: (block) => {
            const direction = { top: -1, middle: 0, bottom: 1 }[block.dataset.categoryBlock] ?? 0;
            return [
                { transform: 'translateY(0px) scaleY(1)', offset: 0, easing: 'cubic-bezier(.2,.65,.3,1)' },
                {
                    transform: `translateY(${direction * 3}px) scaleY(1)`,
                    offset: 0.24,
                    easing: 'cubic-bezier(.55,0,.7,.45)',
                },
                {
                    transform: `translateY(${direction * -0.8}px) scaleY(.88)`,
                    offset: 0.59,
                    easing: 'ease-out',
                },
                {
                    transform: `translateY(${direction * 1.2}px) scaleY(1.05)`,
                    offset: 0.76,
                    easing: 'ease-in-out',
                },
                {
                    transform: `translateY(${direction * -0.25}px) scaleY(.98)`,
                    offset: 0.9,
                    easing: 'ease-out',
                },
                { transform: 'translateY(0px) scaleY(1)', offset: 1 },
            ];
        },
    },
    download: {
        target: '[data-motion-part="download-arrow"]',
        duration: 1300,
        easing: 'linear',
        frames: [
            { transform: 'translateY(0)', offset: 0, easing: gentle },
            { transform: 'translateY(4px)', offset: 0.55, easing: 'ease-in-out' },
            { transform: 'translateY(0)', offset: 1 },
        ],
    },
    tiles: {
        duration: 1250,
        easing: gentle,
        target: '[data-motion-part="tile"]',
        stagger: 60,
        frames: transforms('translateY(0)', 'translateY(-1.5px)', 'translateY(0)'),
    },
    write: {
        duration: 1200,
        easing: gentle,
        target: '[data-motion-part="order-lines"]',
        stagger: 130,
        frames: [
            { transform: 'scaleX(1)', offset: 0, easing: 'ease-in-out' },
            { transform: 'scaleX(.32)', offset: 0.32, easing: 'ease-in-out' },
            { transform: 'scaleX(1)', offset: 1 },
        ],
    },
    chef: {
        duration: 1500,
        easing: 'ease-in-out',
        target: '[data-motion-part="chef-top"]',
        frames: transforms(
            'translateY(0) rotate(0deg)',
            'translateY(-2px) rotate(-6deg)',
            'translateY(-1px) rotate(3deg)',
            'translateY(0) rotate(0deg)',
        ),
    },
    chairs: {
        duration: 1450,
        easing: gentle,
        target: '[data-motion-part="chair"]',
        frames: (chair) => {
            const direction = chair.dataset.motionSide === 'left' ? -1 : 1;
            return transforms(
                'translateX(0)',
                `translateX(${direction * 1.6}px)`,
                `translateX(${direction * -0.3}px)`,
                'translateX(0)',
            );
        },
    },
    book: {
        duration: 1500,
        easing: 'ease-in-out',
        target: '[data-motion-part="menu-cover"]',
        frames: transforms(
            'perspective(64px) rotateY(0deg)',
            'perspective(64px) rotateY(-38deg)',
            'perspective(64px) rotateY(0deg)',
        ),
    },
    cutlery: {
        duration: 1400,
        easing: gentle,
        target: '[data-motion-part="cutlery"]',
        frames: transforms(
            'translateX(0) rotate(0deg)',
            'translateX(1px) rotate(7deg)',
            'translateX(0) rotate(-2deg)',
            'translateX(0) rotate(0deg)',
        ),
    },
    add: {
        duration: 1250,
        easing: gentle,
        target: '[data-motion-part="plus-stem"]',
        frames: transforms('scaleY(1)', 'scaleY(.35)', 'scaleY(1.08)', 'scaleY(1)'),
    },
    check: {
        duration: 1300,
        easing: gentle,
        target: '[data-motion-part="check"]',
        frames: [
            { strokeDasharray: '1', strokeDashoffset: '0', offset: 0 },
            { strokeDasharray: '1', strokeDashoffset: '.78', offset: 0.28, easing: 'ease-in-out' },
            { strokeDasharray: '1', strokeDashoffset: '0', offset: 1 },
        ],
    },
    pencil: {
        duration: 1500,
        easing: 'ease-in-out',
        target: '[data-motion-part="pencil"]',
        frames: transforms(
            'translate(0, 0)',
            'translate(1px, -1px)',
            'translate(-1px, 1px)',
            'translate(2px, -1px)',
            'translate(0, 0)',
        ),
    },
    lid: {
        duration: 1500,
        easing: 'ease-in-out',
        target: '[data-motion-part="bin-lid"]',
        frames: transforms(
            'translateY(0) rotate(0deg)',
            'translateY(-1px) rotate(-22deg)',
            'translateY(0) rotate(0deg)',
        ),
    },
    companion: {
        duration: 1450,
        easing: gentle,
        target: '[data-motion-part="companion"]',
        frames: [
            { transform: 'translateX(0)', opacity: 1 },
            { transform: 'translateX(1.8px)', opacity: 0.8, easing: 'ease-in-out' },
            { transform: 'translateX(0)', opacity: 1 },
        ],
    },
    nod: {
        duration: 1300,
        easing: 'ease-in-out',
        target: '[data-motion-part="user-head"]',
        frames: transforms(
            'translateY(0) scale(1)',
            'translateY(1px) scale(.93)',
            'translateY(-.3px) scale(1.02)',
            'translateY(0) scale(1)',
        ),
    },
    chart: {
        duration: 1600,
        easing: 'ease-in-out',
        target: '[data-motion-part="chart-line"]',
        frames: [
            { strokeDasharray: '1', strokeDashoffset: '0', offset: 0 },
            { strokeDasharray: '1', strokeDashoffset: '.68', offset: 0.32, easing: gentle },
            { strokeDasharray: '1', strokeDashoffset: '0', offset: 1 },
        ],
    },
    coin: {
        duration: 1500,
        easing: 'cubic-bezier(.45,0,.2,1)',
        frames: [{ transform: 'rotateY(0deg)' }, { transform: 'rotateY(360deg)' }],
    },
    exit: {
        duration: 1400,
        easing: 'ease-in-out',
        target: '[data-motion-part="exit-arrow"]',
        frames: transforms('translateX(0)', 'translateX(4px)', 'translateX(0)'),
    },
    enter: {
        duration: 1450,
        easing: gentle,
        target: '[data-motion-part="exit-arrow"]',
        frames: transforms('translateX(0)', 'translateX(-3px)', 'translateX(1px)', 'translateX(0)'),
    },
    bell: {
        duration: 1600,
        easing: 'ease-in-out',
        frames: transforms(
            'rotate(0deg)',
            'rotate(-14deg)',
            'rotate(11deg)',
            'rotate(-6deg)',
            'rotate(3deg)',
            'rotate(0deg)',
        ),
    },
    paper: {
        duration: 1450,
        easing: 'ease-in-out',
        target: '[data-motion-part="paper"]',
        frames: transforms('translateY(0)', 'translateY(-2.5px)', 'translateY(1px)', 'translateY(0)'),
    },
    search: {
        duration: 1500,
        easing: 'ease-in-out',
        frames: transforms(
            'translate(0, 0)',
            'translate(1.5px, -1px)',
            'translate(2px, 1px)',
            'translate(-1px, 1.5px)',
            'translate(0, 0)',
        ),
    },
    alert: {
        duration: 1500,
        easing: 'ease-in-out',
        target: '[data-motion-part="exclamation"]',
        frames: transforms('translateY(0)', 'translateY(-1.5px)', 'translateY(.3px)', 'translateY(0)'),
    },
    page: {
        duration: 1500,
        easing: 'ease-in-out',
        target: '[data-motion-part="calendar-page"]',
        frames: transforms('scaleY(1)', 'scaleY(.45)', 'scaleY(1)'),
    },
    unlock: {
        duration: 1550,
        easing: 'ease-in-out',
        target: '[data-motion-part="shackle"]',
        frames: transforms(
            'translateY(0) rotate(0deg)',
            'translateY(-2px) rotate(8deg)',
            'translateY(-2px) rotate(0deg)',
            'translateY(0) rotate(0deg)',
        ),
    },
    blink: {
        duration: 1250,
        easing: 'ease-in-out',
        frames: [
            { transform: 'scaleY(1)', offset: 0, easing: 'ease-in' },
            { transform: 'scaleY(.22)', offset: 0.36, easing: 'ease-out' },
            { transform: 'scaleY(1)', offset: 1 },
        ],
    },
    closeEye: {
        duration: 1250,
        easing: 'ease-in-out',
        frames: transforms('scaleY(1)', 'scaleY(.3)', 'scaleY(1.04)', 'scaleY(1)'),
    },
    rays: {
        duration: 1500,
        easing: 'ease-in-out',
        target: '[data-motion-part="sun-rays"]',
        frames: transforms('rotate(0deg) scale(1)', 'rotate(45deg) scale(1.08)', 'rotate(90deg) scale(1)'),
    },
    moon: {
        duration: 1600,
        easing: 'ease-in-out',
        frames: transforms('rotate(0deg)', 'rotate(-17deg)', 'rotate(4deg)', 'rotate(0deg)'),
    },
    phone: {
        duration: 1450,
        easing: 'ease-in-out',
        frames: transforms(
            'rotate(0deg)',
            'rotate(9deg)',
            'rotate(-9deg)',
            'rotate(6deg)',
            'rotate(-3deg)',
            'rotate(0deg)',
        ),
    },
    peck: {
        duration: 1500,
        easing: 'ease-in-out',
        frames: transforms(
            'rotate(0deg) translateY(0)',
            'rotate(9deg) translateY(1px)',
            'rotate(0deg) translateY(0)',
        ),
    },
    hen: {
        duration: 1550,
        easing: 'ease-in-out',
        frames: transforms(
            'rotate(0deg) translateX(0)',
            'rotate(-5deg) translateX(1px)',
            'rotate(5deg) translateX(-1px)',
            'rotate(0deg) translateX(0)',
        ),
    },
    hamburger: {
        duration: 1250,
        easing: gentle,
        frames: transforms('scaleX(1)', 'scaleX(.72)', 'scaleX(1.04)', 'scaleX(1)'),
    },
};

/** MOVIMIENTOS POR ACCIÓN — variantes para botones con una función concreta. */
export const namedProfiles = {
    panel: 'tiles',
    pedidos: 'write',
    cocina: 'chef',
    mesas: 'chairs',
    menu: 'book',
    plato: 'cutlery',
    categorias: 'categories',
    buscar: 'search',
    mas: 'add',
    verificar: 'check',
    editar: 'pencil',
    eliminar: 'lid',
    clientes: 'companion',
    usuarios: 'nod',
    reportes: 'chart',
    dinero: 'coin',
    reloj: 'rotate',
    alerta: 'alert',
    salir: 'exit',
    campana: 'bell',
    descargar: 'download',
    imprimir: 'paper',
    calendario: 'page',
    ojo: 'blink',
    'ojo-cerrado': 'closeEye',
    candado: 'unlock',
    sol: 'rays',
    luna: 'moon',
    telefono: 'phone',
    pollo: 'peck',
    'pollo-linea': 'hen',
    hamburger: 'hamburger',
};

/** Registra animaciones y respeta la preferencia de movimiento reducido. */
export function initIconMotion(doc, win) {
    const reducedMotion = win.matchMedia('(prefers-reduced-motion: reduce)');
    const running = new Map();
    let hoverTimer;
    let keyboard = false;
    let disposed = false;

    const animateAction = (button) => {
        if (
            disposed ||
            !button ||
            button.isConnected === false ||
            doc.hidden ||
            reducedMotion.matches ||
            button.matches(':disabled, [aria-disabled="true"], .disabled')
        )
            return;
        const icon = [...button.querySelectorAll('.app-icon:not([hidden]), .hamburger-lines')].find(
            (candidate) => candidate.getClientRects().length && typeof candidate.animate === 'function',
        );
        if (!icon) return;
        // A password toggle may replace its visible icon during this same click.
        const active = running.get(button);
        if (active?.icon === icon) return;
        if (active) active.cancel();

        const name = icon.classList.contains('hamburger-lines') ? 'hamburger' : icon.dataset.icon;
        const override = button.dataset?.iconMotion;
        const profile = motionProfiles[override ?? namedProfiles[name]];
        if (!profile) return;
        const targets = profile.target
            ? [...icon.querySelectorAll(profile.target)]
            : [icon.querySelector('[data-motion-glyph]') ?? icon];
        // Missing SVG parts should not make the entire icon disappear or distort it.
        if (!targets.length || (profile.requiredTargets && targets.length !== profile.requiredTargets))
            return;
        const animations = [];
        try {
            targets.forEach((target, index) => {
                animations.push(
                    target.animate(
                        typeof profile.frames === 'function' ? profile.frames(target) : profile.frames,
                        {
                            duration: profile.duration,
                            easing: profile.easing,
                            delay: (profile.stagger ?? 0) * index,
                            iterations: 1,
                            fill: 'none',
                        },
                    ),
                );
            });
        } catch {
            animations.forEach((animation) => animation.cancel());
            return; // Enhancement failure never blocks the underlying link, form or button.
        }
        const group = { icon, cancel: () => animations.forEach((animation) => animation.cancel()) };
        running.set(button, group);
        let remaining = animations.length;
        animations.forEach((animation) => {
            let settled = false;
            const clear = () => {
                if (settled) return;
                settled = true;
                if (--remaining === 0 && running.get(button) === group) running.delete(button);
            };
            animation.onfinish = clear;
            animation.oncancel = clear;
        });
    };
    const actionFor = (event) => event.target?.closest?.(primaryActions);
    const cancelHover = () => {
        win.clearTimeout(hoverTimer);
        hoverTimer = undefined;
    };
    const pointerOver = (event) => {
        if (event.pointerType === 'touch' || reducedMotion.matches) return;
        const button = actionFor(event);
        if (!button || button.contains(event.relatedTarget ?? null)) return;
        cancelHover();
        hoverTimer = win.setTimeout(() => animateAction(button), hoverIntentMs);
    };
    const pointerOut = (event) => {
        const button = actionFor(event);
        if (button && !button.contains(event.relatedTarget ?? null)) cancelHover();
    };
    const pointerDown = () => {
        cancelHover();
        keyboard = false;
    };
    const keyDown = (event) => {
        cancelHover();
        if (['Tab', 'Enter', ' '].includes(event.key)) keyboard = true;
    };
    const focusIn = (event) => {
        if (keyboard) animateAction(actionFor(event));
    };
    const click = (event) => {
        cancelHover();
        const action = actionFor(event);
        // Run after the existing click handlers update hidden icons. No navigation is delayed.
        (win.queueMicrotask ?? queueMicrotask)(() => animateAction(action));
    };
    const cancelAll = () => {
        cancelHover();
        running.forEach((group) => group.cancel());
        running.clear();
    };
    const preferenceChanged = () => {
        if (reducedMotion.matches) cancelAll();
    };
    const visibilityChanged = () => {
        if (doc.hidden) cancelAll();
    };
    const events = {
        pointerover: pointerOver,
        pointerout: pointerOut,
        pointercancel: cancelHover,
        pointerdown: pointerDown,
        keydown: keyDown,
        focusin: focusIn,
        click,
        visibilitychange: visibilityChanged,
        'soffy:before-navigate': cancelAll,
    };
    Object.entries(events).forEach(([type, handler]) => doc.addEventListener(type, handler));
    reducedMotion.addEventListener('change', preferenceChanged);
    win.addEventListener('pagehide', cancelAll);
    win.addEventListener('beforeprint', cancelAll);
    return () => {
        disposed = true;
        cancelAll();
        Object.entries(events).forEach(([type, handler]) => doc.removeEventListener(type, handler));
        reducedMotion.removeEventListener('change', preferenceChanged);
        win.removeEventListener('pagehide', cancelAll);
        win.removeEventListener('beforeprint', cancelAll);
    };
}

if (typeof document !== 'undefined' && typeof window !== 'undefined') initIconMotion(document, window);
