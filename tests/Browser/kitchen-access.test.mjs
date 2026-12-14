// Generate isolated HTML first: SOFFY_RENDER_FIXTURES=1 php artisan test --filter=KitchenActorPermissionsTest
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFile, mkdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE_URL || 'playwright');
const project = fileURLToPath(new URL('../../', import.meta.url));
const output = path.join(project, 'storage/framework/testing/kitchen-access');
let browser;
before(async () => {
    await mkdir(output, { recursive: true });
    browser = await chromium.launch({ channel: 'chrome', headless: true });
});
after(async () => {
    await browser?.close();
});

for (const role of ['administrador', 'cocina']) {
    for (const theme of ['dark', 'light']) {
        for (const width of [1360, 390]) {
            test(`${role}: kitchen actions and hidden assignment / ${theme} / ${width}px`, async () => {
                const context = await browser.newContext({
                    viewport: { width, height: 900 },
                    reducedMotion: 'reduce',
                });
                try {
                    const html = await readFile(path.join(output, `${role}.html`), 'utf8');
                    await context.addInitScript(
                        (theme) => localStorage.setItem('pollos-soffy-theme', theme),
                        theme,
                    );
                    await context.route('**/*', async (route) => {
                        if (route.request().method() !== 'GET') return route.abort();
                        const url = new URL(route.request().url());
                        if (url.pathname === '/avisos-servicio') {
                            return route.fulfill({
                                contentType: 'application/json',
                                body: JSON.stringify({
                                    context: html.match(/data-context="([^"]+)"/)[1],
                                    kind: role === 'cocina' ? 'pending' : 'ready',
                                    title: 'Avisos de cocina',
                                    count: 0,
                                    checked_at: new Date().toISOString(),
                                    empty_message: 'Sin avisos de prueba.',
                                    all_url: url.origin + '/ordenes-servicio',
                                    items: [],
                                }),
                            });
                        }
                        if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/images/')) {
                            const target = path.resolve(
                                project,
                                'public',
                                '.' + decodeURIComponent(url.pathname),
                            );
                            if (!target.startsWith(path.join(project, 'public') + path.sep))
                                return route.abort();
                            return route.fulfill({ path: target });
                        }
                        return route.fulfill({ contentType: 'text/html', body: html });
                    });
                    const page = await context.newPage();
                    const errors = [];
                    page.on('pageerror', (error) => errors.push(error.message));
                    await page.goto('http://127.0.0.1:8080/cocina');
                    const tickets = page.locator('.kitchen-ticket');
                    assert.equal(await tickets.count(), 3);
                    assert.equal(await page.locator('.kitchen-responsible').count(), 0);
                    assert.equal(await page.locator('.kitchen-note').count(), 0);
                    assert.ok(
                        (await tickets.allTextContents()).every((text) => !text.includes('Responsable')),
                    );
                    assert.equal(
                        await page.getByRole('button', { name: 'Iniciar preparación', exact: true }).count(),
                        1,
                    );
                    assert.equal(
                        await page.getByRole('button', { name: 'Marcar como lista', exact: true }).count(),
                        1,
                    );
                    assert.equal(
                        await page.getByRole('button', { name: 'Confirmar entrega', exact: true }).count(),
                        role === 'administrador' ? 1 : 0,
                    );
                    assert.equal(
                        await page.locator('.kitchen-cancel-button').count(),
                        role === 'administrador' ? 3 : 0,
                    );
                    assert.equal(
                        await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
                        true,
                    );
                    for (const button of await page.locator('.kitchen-ticket button').all()) {
                        const bounds = await button.boundingBox();
                        assert.ok(bounds.width >= 44 && bounds.height >= 44);
                    }
                    await page.screenshot({
                        path: path.join(output, `${role}-${theme}-${width}.png`),
                        fullPage: true,
                    });
                    assert.deepEqual(errors, []);
                } finally {
                    await context.close();
                }
            });
        }
    }
}
