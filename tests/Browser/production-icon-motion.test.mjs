// Render SQLite fixtures with SOFFY_RENDER_FIXTURES=1 and the two presentation tests first.
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE_URL || 'playwright');
const project = fileURLToPath(new URL('../../', import.meta.url));
let browser;
before(async () => {
    browser = await chromium.launch({ channel: 'chrome', headless: true });
});
after(async () => {
    await browser?.close();
});

async function fixture(relativePath, url) {
    const context = await browser.newContext({ reducedMotion: 'no-preference' });
    const html = await readFile(path.join(project, 'storage/framework/testing', relativePath), 'utf8');
    await context.route('**/*', async (route) => {
        const pathname = new URL(route.request().url()).pathname;
        if (pathname.startsWith('/build/') || pathname.startsWith('/images/')) {
            const target = path.resolve(project, 'public', '.' + decodeURIComponent(pathname));
            if (!target.startsWith(path.join(project, 'public') + path.sep)) return route.abort();
            return route.fulfill({ path: target });
        }
        return route.fulfill({ contentType: 'text/html', body: html });
    });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto('http://127.0.0.1:8080' + url);
    return { context, page, errors };
}

test('los pedidos se trazan por línea y las acciones secundarias permanecen quietas en ambos temas', async () => {
    const f = await fixture('workspace-previews/menu.html', '/menu');
    try {
        for (const theme of ['dark', 'light']) {
            await f.page.locator(`[data-theme-choice="${theme}"]`).click();
            const orders = f.page
                .locator('.sidebar .nav-link')
                .filter({ has: f.page.locator('[data-icon="pedidos"]') });
            const glyph = orders.locator('svg');
            await orders.hover();
            await f.page.waitForFunction(
                () =>
                    document.querySelector('.sidebar [data-icon="pedidos"]').getAnimations({ subtree: true })
                        .length === 2,
            );
            const result = await glyph.evaluate((svg) => ({
                root: svg.getAnimations().length,
                lines: svg
                    .getAnimations({ subtree: true })
                    .map((a) => [a.effect.target.dataset.motionPart, a.effect.getTiming().delay]),
                theme: document.documentElement.dataset.theme,
            }));
            assert.deepEqual(result, {
                root: 0,
                lines: [
                    ['order-lines', 0],
                    ['order-lines', 130],
                ],
                theme,
            });
            const edit = f.page.locator('.category-icon-button').first();
            await edit.hover();
            await f.page.waitForTimeout(170);
            assert.equal(
                await edit.locator('svg').evaluate((svg) => svg.getAnimations({ subtree: true }).length),
                0,
            );
            await f.page.waitForFunction(
                () =>
                    !document.querySelector('.sidebar [data-icon="pedidos"]').getAnimations({ subtree: true })
                        .length,
            );
        }
        assert.deepEqual(f.errors, []);
    } finally {
        await f.context.close();
    }
});

test('compiled login preserves password visibility and animates the current eye and entry arrow', async () => {
    const f = await fixture('workspace-previews/login.html', '/login');
    try {
        await f.page.locator('#password').fill('prueba-visual');
        const toggle = f.page.locator('.password-toggle');
        await toggle.click();
        assert.equal(await f.page.locator('#password').getAttribute('type'), 'text');
        assert.equal(await toggle.getAttribute('aria-pressed'), 'true');
        assert.equal(
            await toggle.evaluate(
                (el) => el.querySelector('[data-icon="ojo-cerrado"]').getAnimations({ subtree: true }).length,
            ),
            1,
            await toggle.evaluate((el) =>
                JSON.stringify(
                    [...el.querySelectorAll('svg')].map((icon) => ({
                        name: icon.dataset.icon,
                        hidden: icon.hasAttribute('hidden'),
                        display: getComputedStyle(icon).display,
                        animations: icon.getAnimations({ subtree: true }).length,
                    })),
                ),
            ),
        );
        await toggle.click();
        assert.equal(await f.page.locator('#password').getAttribute('type'), 'password');
        assert.equal(await toggle.getAttribute('aria-pressed'), 'false');
        assert.equal(
            await toggle.evaluate(
                (el) => el.querySelector('[data-icon="ojo"]').getAnimations({ subtree: true }).length,
            ),
            1,
        );
        const submit = f.page.locator('.login-submit');
        await submit.hover();
        await f.page.waitForFunction(
            () =>
                document.querySelector('.login-submit [data-motion-part="exit-arrow"]').getAnimations()
                    .length > 0,
        );
        const frames = await submit.evaluate((el) =>
            el.querySelector('[data-motion-part="exit-arrow"]').getAnimations()[0].effect.getKeyframes(),
        );
        assert.ok(
            frames.some((frame) => frame.transform === 'translateX(-3px)'),
            'Login uses entry, not logout motion',
        );
        assert.deepEqual(f.errors, []);
    } finally {
        await f.context.close();
    }
});
