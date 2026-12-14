// Run WorkspaceConsistencyTest with SOFFY_RENDER_FIXTURES=1 before this optional QA.
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFile, mkdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE_URL || 'playwright');
const project = fileURLToPath(new URL('../../', import.meta.url));
const output = path.join(project, 'storage/framework/testing/workspace-previews');
let browser;

function contrastOnWhite(background) {
    const luminance = background
        .match(/[\d.]+/g)
        .slice(0, 3)
        .map(Number)
        .map((value) => value / 255)
        .map((value) => (value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4))
        .reduce((sum, value, index) => sum + value * [0.2126, 0.7152, 0.0722][index], 0);
    return 1.05 / (luminance + 0.05);
}

const solidPalette = {
    light: ['rgb(40, 99, 78)', 'rgb(163, 68, 54)', 'rgb(135, 95, 30)', 'rgb(49, 94, 119)'],
    dark: ['rgb(36, 87, 69)', 'rgb(142, 65, 53)', 'rgb(119, 85, 31)', 'rgb(44, 80, 103)'],
};
before(async () => {
    await mkdir(output, { recursive: true });
    browser = await chromium.launch({ channel: 'chrome', headless: true });
});
after(async () => await browser?.close());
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
    'ordenes-servicio',
    'ordenes-detalle',
    'reportes',
];
const cases = pages.flatMap((name) =>
    [1360, 390].flatMap((width) => ['dark', 'light'].map((theme) => [name, width, theme])),
);
cases.push(['login', 1360, 'dark'], ['login', 390, 'dark']);
for (const [name, width, theme] of cases) {
    test(`rendered ${name} fits ${width}px / ${theme}, with readable controls and selection`, async () => {
        const context = await browser.newContext({ viewport: { width, height: 900 } });
        try {
            await context.addInitScript((theme) => localStorage.setItem('pollos-soffy-theme', theme), theme);
            const html = await readFile(path.join(output, name + '.html'), 'utf8');
            await context.route('**/*', async (route) => {
                const url = new URL(route.request().url());
                if (url.pathname === '/avisos-servicio') {
                    const identity = html.match(/data-context="([^"]+)"/)[1];
                    return route.fulfill({
                        contentType: 'application/json',
                        body: JSON.stringify({
                            context: identity,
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
            await page.goto('http://127.0.0.1:8080/dashboard');
            if (name !== 'login')
                await page.waitForFunction(() =>
                    document.querySelector('[data-alert-status]').textContent.startsWith('Actualizado'),
                );
            const fits = await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);
            if (!fits) {
                await page.screenshot({
                    path: path.join(output, `${name}-${width}-${theme}-overflow.png`),
                    fullPage: true,
                });
                const overflowing = await page.evaluate(() =>
                    [...document.querySelectorAll('main *')]
                        .filter((el) => el.getBoundingClientRect().right > innerWidth + 1)
                        .slice(0, 12)
                        .map((el) => ({
                            tag: el.tagName,
                            classes: el.className,
                            width: el.getBoundingClientRect().width,
                            right: el.getBoundingClientRect().right,
                        })),
                );
                assert.fail(`${name} ${width}: horizontal overflow ${JSON.stringify(overflowing)}`);
            }
            if (name !== 'login') {
                assert.equal(
                    await page.locator('.sidebar').evaluate((el) => getComputedStyle(el).backgroundColor),
                    'rgb(23, 23, 23)',
                );
                assert.equal(
                    await page
                        .locator('.sidebar .nav-link.active')
                        .evaluate((el) => getComputedStyle(el).backgroundColor),
                    'rgb(58, 58, 58)',
                );
                for (const icon of await page.locator('.app-shell .app-icon').all()) {
                    assert.equal(
                        await icon.evaluate((el) => getComputedStyle(el).filter),
                        'none',
                        'Ambos modos usan iconos naturales sin resplandor de neón',
                    );
                }
                if (theme === 'light') {
                    assert.equal(
                        await page
                            .locator('.hamburger-lines')
                            .evaluate((el) => getComputedStyle(el).backgroundColor),
                        'rgb(255, 255, 255)',
                        'El menú claro comparte el trazo blanco de los demás iconos',
                    );
                    assert.equal(
                        await page
                            .locator('[data-theme-choice="dark"]')
                            .evaluate((el) => getComputedStyle(el).backgroundColor),
                        'rgba(0, 0, 0, 0)',
                        'La opción no seleccionada no debe parecer activa ni tener un bloque oscuro',
                    );
                    const strokes = await page
                        .locator('.app-shell .app-icon')
                        .evaluateAll((icons) => [
                            ...new Set(icons.map((icon) => getComputedStyle(icon).stroke)),
                        ]);
                    assert.deepEqual(strokes, ['rgb(255, 255, 255)']);
                } else {
                    const navStrokes = await page
                        .locator('.sidebar-nav .app-icon')
                        .evaluateAll((icons) => icons.map((icon) => getComputedStyle(icon).stroke));
                    assert.equal(
                        new Set(navStrokes).size,
                        navStrokes.length,
                        'Cada módulo tiene su matiz en oscuro',
                    );
                }
                for (const card of await page
                    .locator('.summary-card,.menu-stat,.report-stat,.restaurant-table')
                    .all()) {
                    const style = await card.evaluate((el) => {
                        const css = getComputedStyle(el);
                        return {
                            background: css.backgroundColor,
                            image: css.backgroundImage,
                            opacity: css.opacity,
                            label: el.querySelector('strong')
                                ? getComputedStyle(el.querySelector('strong')).color
                                : null,
                        };
                    });
                    assert.equal(
                        style.image,
                        'none',
                        'Las tarjetas no usan degradados ni capas translúcidas',
                    );
                    assert.equal(style.opacity, '1');
                    assert.ok(
                        solidPalette[theme].includes(style.background),
                        `${name}: fondo sólido ${style.background}`,
                    );
                    assert.ok(contrastOnWhite(style.background) >= 4.5, `${name}: texto legible sobre color`);
                    if (style.label) assert.equal(style.label, 'rgb(255, 255, 255)');
                }
                assert.equal(
                    await page
                        .locator('.content-wrap')
                        .evaluate((el) => getComputedStyle(el).backgroundColor),
                    theme === 'dark' ? 'rgb(0, 0, 0)' : 'rgb(246, 243, 237)',
                );
                for (const surface of await page
                    .locator(
                        '.mini-card,.category-list-card,.dashboard-panel,.order-form-card,.service-detail-card,.report-panel,.workspace-editor',
                    )
                    .all()) {
                    assert.equal(
                        await surface.evaluate((el) => getComputedStyle(el).backgroundColor),
                        theme === 'dark' ? 'rgb(25, 25, 25)' : 'rgb(255, 255, 255)',
                        `${name}: neutral panel`,
                    );
                }
            }
            if (name.startsWith('dashboard')) {
                const welcome = page.locator('.dashboard-heading');
                assert.equal(await welcome.locator('time,.date-chip').count(), 0);
                assert.equal(await welcome.getByText('Nuevo pedido', { exact: false }).count(), 0);
                assert.equal(
                    await welcome.getByText('Tu restaurante, de un vistazo. Cada detalle cuenta.').count(),
                    0,
                );
            }
            if (theme === 'light' && name.startsWith('dashboard')) {
                for (const heading of await page
                    .locator('.panel-header strong, .panel-header .app-icon')
                    .all()) {
                    assert.notEqual(
                        await heading.evaluate((el) => getComputedStyle(el).color),
                        'rgb(255, 255, 255)',
                        'Dashboard header must remain visible on white',
                    );
                }
            }
            if (name === 'menu') {
                assert.equal(
                    await page.evaluate(() => {
                        const event = new Event('beforeunload', { cancelable: true });
                        window.dispatchEvent(event);
                        return event.defaultPrevented;
                    }),
                    false,
                    'An untouched product form must not warn on reload',
                );
                const editor = page.locator('#registro');
                await editor.locator('summary').click();
                assert.equal(await editor.evaluate((el) => el.open), false);
                await page.locator('[data-open-editor]').click();
                assert.equal(await editor.evaluate((el) => el.open), true);
                assert.equal(
                    await editor.locator('summary').evaluate((el) => el === document.activeElement),
                    true,
                );
                assert.ok(
                    (await page.locator('#nombre').evaluate((el) => el.getBoundingClientRect().height)) >= 44,
                );
                assert.equal(
                    await page.locator('.editor-guidance').evaluate((el) => getComputedStyle(el).color),
                    theme === 'dark' ? 'rgb(191, 191, 191)' : 'rgb(89, 102, 95)',
                );
                await page.locator('.category-table').getByText('Pollo de prueba', { exact: true }).waitFor();
                assert.equal(
                    await page
                        .locator('.category-name-cell .product-photo-empty')
                        .evaluate((el) => getComputedStyle(el).backgroundColor),
                    theme === 'dark' ? 'rgb(40, 40, 40)' : 'rgb(82, 101, 114)',
                );
            }
            if (name === 'clientes')
                assert.ok(
                    (await page
                        .locator('.category-form input[type="text"]')
                        .first()
                        .evaluate((el) => el.getBoundingClientRect().height)) >= 44,
                );
            if (name === 'pedidos' && width === 390) {
                const editor = page.locator('#registro');
                await editor.locator('summary').click();
                await page.locator('[data-open-editor]').click();
                const card = page.locator('[data-pick-product]').first();
                await card.click();
                await card.click();
                assert.equal(await card.locator('[data-picker-quantity]').textContent(), '×2');
                assert.equal(await page.locator('[data-order-units]').textContent(), '2 unidades');
                const submit = await editor.locator('button.category-save-button').boundingBox();
                assert.ok(
                    submit.y >= 0 && submit.y + submit.height <= 901,
                    'Guardar se ve al elegir productos',
                );
                await page.locator('.module-list-link[href="#listado"]').click();
                await page.waitForFunction(() => {
                    const top = document.getElementById('listado').getBoundingClientRect().top;
                    return top >= 0 && top < innerHeight / 2;
                });
                assert.equal(await page.locator('[data-quantity]').first().inputValue(), '2');
                await page.locator('[data-open-editor]').click();
                await page.locator('[data-remove-order-line]').first().click();
                await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
            }
            await page.screenshot({
                path: path.join(output, `${name}-${width}-${theme}.png`),
                fullPage: true,
            });
            if (name !== 'login') {
                await page.locator('[data-service-alerts] summary').click();
                const bounds = await page.locator('.service-alerts-panel').boundingBox();
                assert.ok(
                    bounds.x >= 0 && bounds.x + bounds.width <= width + 1,
                    `${name}: alerts out of viewport`,
                );
            }
            assert.deepEqual(errors, []);
        } finally {
            await context.close();
        }
    });
}
