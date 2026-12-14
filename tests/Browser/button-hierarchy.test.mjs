// First build, then render WorkspaceConsistencyTest and ButtonHierarchyPresentationTest
// with SOFFY_RENDER_FIXTURES=1. All browser traffic is fulfilled from isolated fixtures.
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFile, mkdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE_URL || 'playwright');
const project = fileURLToPath(new URL('../../', import.meta.url));
const output = path.join(project, 'storage/framework/testing/button-previews');
const primary =
    '.category-save-button,.workspace-primary-link,.order-state-button.is-primary,.kitchen-next-button,.btn-dark,.login-submit';
const secondary =
    '.category-secondary-button,.category-clear-button,.category-filter-button,.category-icon-button:not(.is-danger),.service-view-button,.report-action-button,.order-add-line,.dashboard-refresh,.btn-outline-secondary';
const danger = '.category-icon-button.is-danger,.order-state-button.is-danger,.kitchen-cancel-button';
let browser;
before(async () => {
    await mkdir(output, { recursive: true });
    browser = await chromium.launch({ channel: 'chrome', headless: true });
});
after(async () => {
    await browser?.close();
});

function contrast(foreground, background) {
    const luminance = (color) =>
        color
            .match(/[\d.]+/g)
            .slice(0, 3)
            .map(Number)
            .map((value) => value / 255)
            .map((value) => (value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4))
            .reduce((sum, value, index) => sum + value * [0.2126, 0.7152, 0.0722][index], 0);
    const values = [luminance(foreground), luminance(background)].sort((a, b) => b - a);
    return (values[0] + 0.05) / (values[1] + 0.05);
}

async function openFixture(name, theme, width) {
    const context = await browser.newContext({ viewport: { width, height: 900 }, reducedMotion: 'reduce' });
    await context.addInitScript((theme) => localStorage.setItem('pollos-soffy-theme', theme), theme);
    const folder =
        name.endsWith('-editar') || name === 'cocina-Cocina' ? 'button-previews' : 'workspace-previews';
    const html = await readFile(
        path.join(project, 'storage/framework/testing', folder, name + '.html'),
        'utf8',
    );
    await context.route('**/*', async (route) => {
        const url = new URL(route.request().url());
        if (url.pathname === '/avisos-servicio') {
            return route.fulfill({
                contentType: 'application/json',
                body: JSON.stringify({
                    context: html.match(/data-context="([^"]+)"/)[1],
                    kind: 'ready',
                    title: 'Listos para entregar',
                    count: 0,
                    checked_at: new Date().toISOString(),
                    empty_message: 'No hay pedidos esperando entrega.',
                    all_url: url.origin + '/ordenes-servicio?estado=lista',
                    items: [],
                }),
            });
        }
        if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/images/')) {
            const target = path.resolve(project, 'public', '.' + decodeURIComponent(url.pathname));
            if (!target.startsWith(path.join(project, 'public') + path.sep)) return route.abort();
            return route.fulfill({ path: target });
        }
        return route.fulfill({ contentType: 'text/html', body: html });
    });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto('http://127.0.0.1:8080/' + (name === 'login' ? 'login' : 'dashboard'));
    return { context, page, errors };
}

const pages = [
    'dashboard-Administrador',
    'dashboard-Mesero',
    'dashboard-Cocina',
    'menu',
    'menu-categorias',
    'mesas',
    'pedidos',
    'clientes',
    'usuarios',
    'cocina',
    'cocina-Cocina',
    'ordenes-servicio',
    'ordenes-detalle',
    'reportes',
    'pedidos-editar',
    'menu-editar',
];
const cases = pages.flatMap((name) =>
    [1360, 390].flatMap((width) => ['dark', 'light'].map((theme) => [name, width, theme])),
);
cases.push(['login', 1360, 'dark'], ['login', 390, 'dark']);
for (const [name, width, theme] of cases) {
    test(`${name} ${width}px ${theme}: hierarchy, contrast, touch targets and neutral navigation`, async () => {
        const f = await openFixture(name, theme, width);
        try {
            const controls = await f.page
                .locator([primary, secondary, danger].join(','))
                .evaluateAll((nodes) =>
                    nodes
                        .filter((el) => el.getClientRects().length)
                        .map((el) => {
                            const style = getComputedStyle(el);
                            const bounds = el.getBoundingClientRect();
                            return {
                                text: el.textContent.trim(),
                                classes: el.className,
                                foreground: style.color,
                                background: style.backgroundColor,
                                width: bounds.width,
                                height: bounds.height,
                            };
                        }),
                );
            assert.ok(controls.length > 0);
            for (const control of controls) {
                assert.ok(control.height >= 44 && control.width >= 44, JSON.stringify(control));
                assert.ok(
                    contrast(control.foreground, control.background) >= 4.5,
                    `Contrast < 4.5: ${JSON.stringify(control)}`,
                );
            }
            for (const control of await f.page.locator(primary).all()) {
                if (await control.isVisible())
                    assert.equal(
                        await control.evaluate((el) => getComputedStyle(el).backgroundColor),
                        name !== 'login' ? 'rgb(38, 99, 77)' : 'rgb(15, 118, 110)',
                    );
            }
            for (const control of await f.page.locator(secondary).all()) {
                if (await control.isVisible())
                    assert.equal(
                        await control.evaluate((el) => getComputedStyle(el).backgroundColor),
                        theme === 'dark' ? 'rgb(39, 39, 39)' : 'rgb(242, 240, 233)',
                    );
            }
            assert.equal(
                await f.page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
                true,
                'Page overflows horizontally',
            );
            if (name !== 'login') {
                assert.equal(
                    await f.page
                        .locator('.sidebar .nav-link.active')
                        .evaluate((el) => getComputedStyle(el).backgroundColor),
                    'rgb(58, 58, 58)',
                );
                if (theme === 'dark')
                    assert.equal(
                        await f.page
                            .locator('.content-wrap')
                            .evaluate((el) => getComputedStyle(el).backgroundColor),
                        'rgb(0, 0, 0)',
                    );
                for (const button of await f.page.locator('.theme-choice,.chart-mode button').all()) {
                    assert.notEqual(
                        await button.evaluate((el) => getComputedStyle(el).backgroundColor),
                        'rgb(15, 118, 110)',
                        'Segmented controls are not primary actions',
                    );
                }
            }
            if (['pedidos-editar', 'menu', 'cocina-Cocina', 'login', 'dashboard-Mesero'].includes(name))
                await f.page.screenshot({
                    path: path.join(output, `${name}-${width}-${theme}.png`),
                    fullPage: true,
                });
            assert.deepEqual(f.errors, []);
        } finally {
            await f.context.close();
        }
    });
}

for (const theme of ['dark', 'light']) {
    test(`primary, secondary and danger interaction states remain distinct in ${theme}`, async () => {
        const f = await openFixture('pedidos-editar', theme, 1360);
        try {
            for (const selector of [
                '.category-save-button',
                '.category-filter-button',
                '.order-state-button.is-danger',
            ]) {
                const button = f.page.locator(selector).first();
                const normal = await button.evaluate((el) => getComputedStyle(el).backgroundColor);
                await button.hover();
                const hover = await button.evaluate((el) => ({
                    foreground: getComputedStyle(el).color,
                    background: getComputedStyle(el).backgroundColor,
                }));
                assert.notEqual(hover.background, normal);
                assert.ok(contrast(hover.foreground, hover.background) >= 4.5);
                await f.page.mouse.down();
                const active = await button.evaluate((el) => ({
                    foreground: getComputedStyle(el).color,
                    background: getComputedStyle(el).backgroundColor,
                }));
                assert.ok(contrast(active.foreground, active.background) >= 4.5);
                // Move away before releasing: this fixture must never submit a form.
                await f.page.mouse.move(0, 0);
                await f.page.mouse.up();
                await f.page.keyboard.press('Tab');
                await button.focus();
                assert.equal(await button.evaluate((el) => getComputedStyle(el).outlineWidth), '3px');
                await button.evaluate((el) => {
                    el.disabled = true;
                });
                const disabled = await button.evaluate((el) => ({
                    background: getComputedStyle(el).backgroundColor,
                    opacity: getComputedStyle(el).opacity,
                    border: getComputedStyle(el).borderStyle,
                    cursor: getComputedStyle(el).cursor,
                }));
                assert.notEqual(disabled.background, normal);
                assert.equal(disabled.opacity, '1');
                assert.equal(disabled.border, 'dashed');
                assert.equal(disabled.cursor, 'not-allowed');
                await button.evaluate((el) => {
                    el.disabled = false;
                });
            }
            assert.deepEqual(f.errors, []);
        } finally {
            await f.context.close();
        }
    });
}
