// Isolated, real SVG fixtures. No live routes, database, sessions, or browser profile.
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFile, mkdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE_URL || 'playwright');
const project = fileURLToPath(new URL('../../', import.meta.url));
const source = await readFile(path.join(project, 'resources/js/icon-motion.js'), 'utf8');
const css = await readFile(path.join(project, 'resources/css/icon-motion.css'), 'utf8');
const component = await readFile(path.join(project, 'resources/views/components/icon.blade.php'), 'utf8');
const cases = new Map(
    [...component.matchAll(/@case\('([^']+)'\)([\s\S]*?)@break/g)].map((match) => [
        match[1],
        match[2].trim(),
    ]),
);
const previews = path.join(project, 'storage/framework/testing/icon-motion-previews');
let browser;
before(async () => {
    browser = await chromium.launch({ channel: 'chrome', headless: true });
});
after(async () => {
    await browser?.close();
});

function icon(name, extra = '') {
    assert.ok(cases.has(name), `Real Blade SVG exists for ${name}`);
    return `<svg class="app-icon" data-icon="${name}" ${extra} width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${cases.get(name)}</svg>`;
}
function button(name, extra = '') {
    return `<button type="button" id="icon-${name}" data-primary-action ${extra}>${icon(name)}<span>${name}</span></button>`;
}
async function fixture({
    body = [...cases.keys()].map((name) => button(name)).join(''),
    reducedMotion = 'no-preference',
    theme = 'dark',
} = {}) {
    const context = await browser.newContext({ reducedMotion, viewport: { width: 1200, height: 950 } });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.setContent(`<!doctype html><html lang="es" data-theme="${theme}"><head><meta charset="utf-8"><title>Animaciones contextuales</title><style>
        *{box-sizing:border-box}body{margin:0;padding:32px;background:#171717;color:#ececec;font:15px system-ui}h1{font-size:24px}main{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:16px}button,a{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;min-height:110px;border:1px solid #454545;border-radius:14px;background:#242424;color:#5fe0c2;font:inherit;cursor:pointer;text-decoration:none}button:nth-child(4n+2){color:#ffb556}button:nth-child(4n+3){color:#f7696c}button:nth-child(4n){color:#81bafa}span{color:#e9e9e9}svg{overflow:visible}[hidden]{display:none!important}[data-theme=light] body{background:#f5f5f5;color:#222}[data-theme=light] button,[data-theme=light] a{background:#fff;border-color:#d7d7d7}[data-theme=light] span{color:#222}[data-theme=light] button{color:#0a8c72}[data-theme=light] button:nth-child(4n+2){color:#b76500}[data-theme=light] button:nth-child(4n+3){color:#cd3038}[data-theme=light] button:nth-child(4n){color:#3975b5}${css}
        </style></head><body><h1>Pollos Soffy · Iconos / ${theme}</h1><main>${body}</main></body></html>`);
    await page.evaluate(async (moduleSource) => {
        const moduleUrl = URL.createObjectURL(new Blob([moduleSource], { type: 'text/javascript' }));
        window.__motionModule = await import(moduleUrl);
        URL.revokeObjectURL(moduleUrl);
    }, source);
    return { context, page, errors };
}
async function hover(page, name, expectMotion = true) {
    await page
        .locator(`#icon-${name}`)
        .dispatchEvent('pointerover', { pointerType: 'mouse', relatedTarget: null });
    if (expectMotion) {
        await page.waitForFunction(
            (id) => document.getElementById(id).getAnimations({ subtree: true }).length > 0,
            `icon-${name}`,
            { timeout: 2500 },
        );
    } else {
        await page.waitForTimeout(160);
    }
}
async function animations(page, name, time = 0) {
    return page.locator(`#icon-${name}`).evaluate(
        (el, currentTime) =>
            el.getAnimations({ subtree: true }).map((animation) => {
                animation.pause();
                animation.currentTime = currentTime;
                const target = animation.effect.target;
                return {
                    tag: target.tagName.toLowerCase(),
                    part: target.dataset.motionPart ?? null,
                    block: target.dataset.categoryBlock ?? null,
                    icon: target.dataset.icon ?? null,
                    duration: animation.effect.getTiming().duration,
                    iterations: animation.effect.getTiming().iterations,
                    frames: animation.effect.getKeyframes(),
                    transform: getComputedStyle(target).transform,
                    strokeDashoffset: getComputedStyle(target).strokeDashoffset,
                };
            }),
        time,
    );
}

test('every registered contextual icon animates its intended SVG parts only on interaction', async () => {
    const f = await fixture();
    try {
        assert.equal(
            await f.page.evaluate(() => document.getAnimations().length),
            0,
            'No automatic or looping animations',
        );
        const names = await f.page.evaluate(() => Object.keys(window.__motionModule.namedProfiles));
        assert.ok(names.length >= 27, 'Contextual mapping covers the application icons');
        for (const name of names) {
            if (!cases.has(name)) continue;
            await hover(f.page, name);
            const actual = await animations(f.page, name);
            assert.ok(actual.length > 0, `${name} has a real SVG animation`);
            assert.ok(
                actual.every((item) => item.iterations === 1),
                `${name} is not an infinite loop`,
            );
            assert.ok(
                actual.every((item) => item.duration >= 1000 && item.duration <= 2100),
                `${name} remains calm and readable`,
            );
        }
        assert.deepEqual(f.errors, []);
    } finally {
        await f.context.close();
    }
});

test('clock keeps its full 1350ms rotation and categories their three soft 1900ms blocks', async () => {
    const f = await fixture();
    try {
        await hover(f.page, 'reloj');
        const [clock] = await animations(f.page, 'reloj');
        assert.equal(clock.duration, 1350);
        assert.equal(clock.frames[0].transform, 'rotate(0deg)');
        assert.equal(clock.frames.at(-1).transform, 'rotate(360deg)');
        await hover(f.page, 'categorias');
        const categories = await animations(f.page, 'categorias');
        assert.equal(categories.length, 3);
        assert.deepEqual(
            categories.map((item) => item.block),
            ['top', 'middle', 'bottom'],
        );
        assert.ok(categories.every((item) => item.duration === 1900));
        assert.equal(categories[0].frames[1].transform, 'translateY(-3px) scaleY(1)');
        assert.equal(categories[2].frames[1].transform, 'translateY(3px) scaleY(1)');
        assert.equal(categories[0].frames.at(-1).transform, 'translateY(0px) scaleY(1)');
    } finally {
        await f.context.close();
    }
});

test('CSV download travels down four pixels without side movement', async () => {
    const f = await fixture();
    try {
        await hover(f.page, 'descargar');
        const actual = await animations(f.page, 'descargar', 715);
        assert.equal(actual.length, 1);
        assert.equal(actual[0].duration, 1300);
        assert.equal(actual[0].part, 'download-arrow');
        assert.equal(actual[0].transform, 'matrix(1, 0, 0, 1, 0, 4)');
        assert.match(actual[0].frames.at(-1).transform, /^translateY\(0(?:px)?\)$/);
    } finally {
        await f.context.close();
    }
});

test('editing, deleting and printing move meaningful subparts without rotating the entire icon', async () => {
    const f = await fixture();
    try {
        for (const [name, expectedPart] of [
            ['editar', 'pencil'],
            ['eliminar', 'bin-lid'],
            ['imprimir', 'paper'],
        ]) {
            await hover(f.page, name);
            const actual = await animations(f.page, name, 700);
            assert.equal(actual.length, 1, `${name} animates one meaningful piece`);
            assert.equal(actual[0].part, expectedPart);
            assert.notEqual(actual[0].tag, 'svg');
            assert.equal(
                await f.page.locator(`#icon-${name} > svg`).evaluate((el) => getComputedStyle(el).transform),
                'none',
            );
        }
        const [print] = await animations(f.page, 'imprimir', 700);
        assert.ok(print.frames.some((frame) => /translateY\(/.test(frame.transform ?? '')));
        assert.ok(print.frames.every((frame) => !/rotate/.test(frame.transform ?? '')));
    } finally {
        await f.context.close();
    }
});

test('report line draws, menu opens, sun rays rotate, moon rocks and coin completes a 3D turn', async () => {
    const f = await fixture();
    try {
        for (const name of ['reportes', 'menu', 'sol', 'luna', 'dinero']) await hover(f.page, name);
        const [report] = await animations(f.page, 'reportes', 650);
        assert.ok(
            report.frames.some((frame) => Object.hasOwn(frame, 'strokeDashoffset')),
            'Report draws its trend',
        );
        assert.notEqual(report.strokeDashoffset, '0px');
        const [menu] = await animations(f.page, 'menu', 650);
        assert.ok(
            menu.frames.some((frame) => /rotateY\(/.test(frame.transform ?? '')),
            'Menu cover opens',
        );
        const sun = await animations(f.page, 'sol', 650);
        assert.ok(sun.some((item) => item.part === 'sun-rays'));
        const [moon] = await animations(f.page, 'luna', 650);
        assert.notDeepEqual(moon.frames, sun[0].frames);
        const coin = await animations(f.page, 'dinero', 650);
        assert.ok(
            coin.some((item) => item.frames.some((frame) => /rotateY\(360deg\)/.test(frame.transform ?? ''))),
        );
        assert.deepEqual(f.errors, []);
    } finally {
        await f.context.close();
    }
});

test('disabled controls and decorative icons remain still; reduced motion also cancels existing motion', async () => {
    const f = await fixture({
        body: `${button('editar', 'disabled')}${button('eliminar', 'aria-disabled="true"')}${button('reloj')}<div id="decoration">${icon('sol')}</div>`,
    });
    try {
        for (const name of ['editar', 'eliminar']) {
            await hover(f.page, name, false);
            assert.deepEqual(await animations(f.page, name), []);
        }
        await f.page.locator('#decoration').dispatchEvent('pointerover', { pointerType: 'mouse' });
        assert.equal(
            await f.page.locator('#decoration').evaluate((el) => el.getAnimations({ subtree: true }).length),
            0,
        );
        await hover(f.page, 'reloj');
        assert.ok((await animations(f.page, 'reloj')).length > 0);
        await f.page.emulateMedia({ reducedMotion: 'reduce' });
        await f.page.waitForFunction(() => document.getAnimations().length === 0);
        await hover(f.page, 'reloj', false);
        assert.deepEqual(await animations(f.page, 'reloj'), []);
        assert.deepEqual(f.errors, []);
    } finally {
        await f.context.close();
    }
});

test('hover followed by click does not restart or delay the action', async () => {
    const f = await fixture();
    try {
        await hover(f.page, 'editar');
        await f.page.evaluate(() => {
            const button = document.getElementById('icon-editar');
            window.__before = button.getAnimations({ subtree: true });
            window.__before.forEach((animation) => animation.pause());
            window.__clicked = 0;
            button.addEventListener('click', (event) => {
                window.__clicked++;
                window.__prevented = event.defaultPrevented;
            });
            button.click();
        });
        assert.deepEqual(
            await f.page.evaluate(() => ({
                clicked: window.__clicked,
                prevented: window.__prevented,
                same: window.__before.every((animation) =>
                    document
                        .getElementById('icon-editar')
                        .getAnimations({ subtree: true })
                        .includes(animation),
                ),
            })),
            { clicked: 1, prevented: false, same: true },
        );
    } finally {
        await f.context.close();
    }
});

test('keyboard focus animates controls, but an initial reduced-motion preference keeps them still', async () => {
    for (const reducedMotion of ['no-preference', 'reduce']) {
        const f = await fixture({ body: button('reloj'), reducedMotion });
        try {
            await f.page.keyboard.press('Tab');
            assert.equal(
                await f.page.locator('#icon-reloj').evaluate((el) => el === document.activeElement),
                true,
            );
            const actual = await animations(f.page, 'reloj');
            assert.equal(actual.length > 0, reducedMotion === 'no-preference');
            assert.deepEqual(f.errors, []);
        } finally {
            await f.context.close();
        }
    }
});

test('password toggle animates the newly visible eye without interfering with reveal', async () => {
    const f = await fixture({
        body: `<input id="password" type="password" value="prueba"><button type="button" id="eye" class="password-toggle" data-primary-action>${icon('ojo')}${icon('ojo-cerrado', 'hidden')}</button>`,
    });
    try {
        await f.page.evaluate(() => {
            const button = document.getElementById('eye');
            button.addEventListener('click', () => {
                const password = document.getElementById('password');
                password.type = password.type === 'password' ? 'text' : 'password';
                for (const svg of button.querySelectorAll('svg')) svg.toggleAttribute('hidden');
            });
        });
        await f.page.locator('#eye').dispatchEvent('pointerover', { pointerType: 'mouse' });
        await f.page.locator('#eye').click();
        assert.equal(await f.page.locator('#password').getAttribute('type'), 'text');
        assert.ok(
            await f.page
                .locator('#eye svg:not([hidden])')
                .evaluate((el) => el.getAnimations({ subtree: true }).length > 0),
        );
        assert.equal(
            await f.page
                .locator('#eye svg[hidden]')
                .evaluate((el) => el.getAnimations({ subtree: true }).length),
            0,
        );
        assert.deepEqual(f.errors, []);
    } finally {
        await f.context.close();
    }
});

test('delegated motion supports replaced content and never prevents native anchor navigation', async () => {
    const f = await fixture({ body: '<section id="replacement"></section>' });
    try {
        await f.page.locator('#replacement').evaluate(
            (el, markup) => {
                el.innerHTML = markup;
            },
            `<a id="icon-salir" data-primary-action href="#destination">${icon('salir')}Salir</a><section id="destination">Destino</section>`,
        );
        await hover(f.page, 'salir');
        assert.ok((await animations(f.page, 'salir')).length > 0);
        await f.page.locator('#icon-salir').click();
        assert.equal(new URL(f.page.url()).hash, '#destination');
        await f.page.evaluate(() => document.dispatchEvent(new Event('soffy:before-navigate')));
        assert.equal(await f.page.evaluate(() => document.getAnimations().length), 0);
        assert.deepEqual(f.errors, []);
    } finally {
        await f.context.close();
    }
});

test('contact sheets show real icon geometry at rest and at 60% in light and dark', async () => {
    await mkdir(previews, { recursive: true });
    for (const theme of ['dark', 'light']) {
        const f = await fixture({ theme });
        try {
            await f.page.screenshot({ path: path.join(previews, `${theme}-rest.png`), fullPage: true });
            await f.page.evaluate(async () => {
                for (const button of document.querySelectorAll('[data-primary-action]')) {
                    button.click();
                    await Promise.resolve();
                    for (const animation of button.getAnimations({ subtree: true })) {
                        animation.pause();
                        animation.currentTime = animation.effect.getTiming().duration * 0.6;
                    }
                }
            });
            await f.page.screenshot({ path: path.join(previews, `${theme}-motion.png`), fullPage: true });
            assert.deepEqual(f.errors, []);
        } finally {
            await f.context.close();
        }
    }
});
