import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE_URL || 'playwright');
const source = (await readFile(new URL('../../resources/js/service-alerts.js', import.meta.url), 'utf8'))
    .replace(/^export /gm, '')
    .split('\nif (typeof document')[0];
const styles = await readFile(new URL('../../resources/css/service-alerts.css', import.meta.url), 'utf8');
let browser;
before(async () => {
    browser = await chromium.launch({ channel: 'chrome', headless: true });
});
after(async () => {
    await browser?.close();
});
const base = 'http://alerts.test';
const data = {
    context: '1:2',
    kind: 'ready',
    title: 'Listos para entregar',
    count: 1,
    checked_at: '2026-09-23T15:30:00-04:00',
    empty_message: 'No hay pedidos esperando entrega.',
    all_url: base + '/ordenes-servicio?estado=lista',
    items: [
        {
            id: 1,
            code: 'PED-001',
            location: 'Mesa 4 · Piso 2',
            since: '2026-09-23T15:20:00-04:00',
            url: base + '/ordenes-servicio?estado=lista&ver=1',
        },
    ],
};
async function fixture() {
    const context = await browser.newContext();
    let payload = structuredClone(data),
        status = 200,
        requests = 0;
    await context.route(base + '/**', async (route) => {
        if (route.request().url().includes('/avisos')) {
            requests++;
            await route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(payload) });
        } else
            await route.fulfill({
                contentType: 'text/html',
                body: `<html data-theme="dark"><head><style>${styles}</style></head><body class="app-appearance"><details data-service-alerts class="service-alerts" data-context="1:2" data-endpoint="${base}/avisos"><summary class="service-alerts-toggle">Avisos<span data-alert-count hidden></span></summary><section class="service-alerts-panel"><header><h2 data-alert-title></h2><button data-alert-refresh hidden>↻</button></header><p data-alert-status></p><ul class="service-alerts-list" data-alert-list></ul><p data-alert-empty hidden></p><footer><a data-alert-all href="${base}/ordenes-servicio">Ver órdenes</a></footer></section><span data-alert-announcement></span></details><button id="outside">Fuera</button></body></html>`,
            });
    });
    const page = await context.newPage();
    await page.goto(base);
    await page.addScriptTag({
        content:
            source +
            `\nwindow.timers=new Map();let nextTimer=0; window.testWindow={fetch:window.fetch.bind(window),navigator:window.navigator,AbortController:window.AbortController,setTimeout:(fn,delay)=>{const id=++nextTimer;timers.set(id,{fn,delay});return id;},clearTimeout:id=>timers.delete(id),addEventListener:window.addEventListener.bind(window),removeEventListener:window.removeEventListener.bind(window)};window.root=document.querySelector('[data-service-alerts]');window.disposeAlerts=initServiceAlerts(root,document,testWindow);window.reinitialize=()=>initServiceAlerts(root,document,testWindow);`,
    });
    await page.waitForFunction(() => document.querySelector('[data-alert-count]').textContent === '1');
    await page.locator('summary').click();
    return {
        page,
        context,
        set: (value, http = 200) => {
            payload = value;
            status = http;
        },
        requests: () => requests,
    };
}
async function refresh(f) {
    await f.page.locator('[data-alert-refresh]').click();
    await f.page.waitForFunction(() => !document.querySelector('[data-alert-refresh]').disabled);
}
test('bell presents ready orders with links, closes with Escape and supports empty refresh', async () => {
    const f = await fixture();
    try {
        assert.equal(await f.page.locator('[data-alert-list] strong').textContent(), 'PED-001');
        assert.equal(await f.page.locator('[data-alert-list] small').textContent(), 'Mesa 4 · Piso 2');
        assert.equal(await f.page.locator('[data-alert-list] a').getAttribute('href'), data.items[0].url);
        await f.page.locator('[data-alert-list] a').focus();
        await f.page.keyboard.press('Escape');
        assert.equal(await f.page.locator('details').getAttribute('open'), null);
        assert.equal(await f.page.evaluate(() => document.activeElement.tagName), 'SUMMARY');
        await f.page.locator('summary').click();
        f.set({ ...data, count: 0, items: [] });
        await refresh(f);
        assert.equal(await f.page.locator('[data-alert-count]').isVisible(), false);
        assert.equal(await f.page.locator('[data-alert-list] a').count(), 0);
        assert.match(await f.page.locator('[data-alert-empty]').textContent(), /No hay pedidos/);
    } finally {
        await f.context.close();
    }
});
test('reinitializing and partial navigation do not duplicate the polling timer', async () => {
    const f = await fixture();
    try {
        await f.page.evaluate(() => {
            reinitialize();
            reinitialize();
            document.dispatchEvent(new CustomEvent('soffy:navigated'));
        });
        assert.equal(f.requests(), 1);
        assert.equal(
            await f.page.evaluate(() => [...timers.values()].filter((t) => t.delay === 30000).length),
            1,
        );
        assert.equal(await f.page.locator('details').getAttribute('open'), null);
        await f.page.evaluate(() => {
            window.hiddenForTest = true;
            Object.defineProperty(document, 'hidden', {
                get: () => window.hiddenForTest,
                configurable: true,
            });
            document.dispatchEvent(new Event('visibilitychange'));
        });
        assert.equal(await f.page.evaluate(() => timers.size), 0);
        await f.page.evaluate(() => {
            window.hiddenForTest = false;
            document.dispatchEvent(new Event('visibilitychange'));
        });
        await f.page.waitForFunction(() => [...timers.values()].some((t) => t.delay === 30000));
        assert.equal(f.requests(), 2);
    } finally {
        await f.context.close();
    }
});
test('connection failures show stale status and recover without clearing the page', async () => {
    const f = await fixture();
    try {
        f.set({}, 500);
        await refresh(f);
        assert.match(await f.page.locator('[data-alert-status]').textContent(), /No se pudo actualizar/);
        assert.equal(await f.page.locator('[data-alert-count]').isVisible(), false);
        assert.equal(await f.page.locator('[data-alert-list] strong').textContent(), 'PED-001');
        assert.equal(await f.page.evaluate(() => [...timers.values()].some((t) => t.delay === 60000)), true);
        f.set(data);
        await refresh(f);
        assert.equal(await f.page.locator('[data-alert-count]').textContent(), '1');
        assert.match(await f.page.locator('[data-alert-status]').textContent(), /Actualizado/);
    } finally {
        await f.context.close();
    }
});
test('changed session stops polling and clears prior operational data', async () => {
    const f = await fixture();
    try {
        f.set({ ...data, context: '2:3' });
        await f.page.locator('[data-alert-refresh]').click();
        await f.page.waitForFunction(() =>
            document.querySelector('[data-alert-status]').textContent.includes('sesión'),
        );
        assert.equal(await f.page.locator('[data-alert-list] a').count(), 0);
        assert.equal(await f.page.evaluate(() => timers.size), 0);
        assert.equal(await f.page.locator('[data-alert-refresh]').isDisabled(), true);
    } finally {
        await f.context.close();
    }
});
test('server text is displayed as text, not executable HTML', async () => {
    const f = await fixture();
    try {
        f.set({ ...data, items: [{ ...data.items[0], code: '<img src=x onerror="window.injected=true">' }] });
        await refresh(f);
        assert.equal(await f.page.locator('[data-alert-list] img').count(), 0);
        assert.match(await f.page.locator('[data-alert-list] strong').textContent(), /<img/);
        assert.equal(await f.page.evaluate(() => window.injected), undefined);
    } finally {
        await f.context.close();
    }
});
