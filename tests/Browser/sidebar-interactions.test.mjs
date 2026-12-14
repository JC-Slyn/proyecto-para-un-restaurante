// Mocked HTML only; no live server, database or existing browser profile.
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE_URL || 'playwright');
const source = (
    await readFile(new URL('../../resources/js/sidebar-interactions.js', import.meta.url), 'utf8')
).replace(/^export /gm, '');
const navigation = (
    await readFile(new URL('../../resources/js/workspace-navigation.js', import.meta.url), 'utf8')
).replace(/^export /gm, '');
let browser;
before(async () => {
    browser = await chromium.launch({ channel: 'chrome', headless: true });
});
after(async () => {
    await browser?.close();
});
const base = 'http://soffy.test';
function html(url) {
    const path = new URL(url).pathname;
    return `<!doctype html><html><head><title>${path}</title><meta name="csrf-token" content="fixture">
    <style>.sidebar{position:fixed;inset:0 auto 0 0;width:230px;background:white;z-index:2}.app-main{margin-left:240px}.sidebar-backdrop{display:none}body.nav-collapsed .sidebar{transform:translateX(-100%)}body.nav-collapsed .app-main{margin-left:0}@media(max-width:991.98px){.sidebar{transform:translateX(-100%)}.app-main{margin-left:0}body.nav-open .sidebar{transform:none}body.nav-open .sidebar-backdrop{display:block;position:fixed;inset:0;z-index:1}}</style></head>
    <body><div data-app-shell="1:1"><aside id="sidebar" class="sidebar" aria-label="Menú principal"><nav class="sidebar-nav"><a href="${base}/dashboard">Panel</a><a href="${base}/menu">Productos</a></nav><button id="logout">Cerrar sesión</button></aside><button class="sidebar-backdrop" onclick="closeSidebar()" aria-label="Cerrar menú"></button><div class="app-main"><header><button id="sidebarToggle" onclick="toggleSidebar()">Menú</button><h1 class="topbar-title">${path}</h1><span class="topbar-subtitle">Vista</span><details id="alerts"><summary>Avisos</summary><a href="${base}/menu">Ver aviso</a></details></header><main data-navigation-content tabindex="-1"><h2>${path}</h2><input aria-label="Buscar"></main></div></div></body></html>`;
}
async function fixture(width = 390) {
    const context = await browser.newContext({ viewport: { width, height: 800 } });
    const requests = [];
    await context.route(`${base}/**`, async (route) => {
        requests.push(route.request().resourceType());
        await route.fulfill({ contentType: 'text/html', body: html(route.request().url()) });
    });
    const page = await context.newPage();
    await page.goto(`${base}/dashboard`);
    await page.addScriptTag({
        content: `${source}\n${navigation}\nwindow.disposeSidebar=initSidebarInteractions(document,window);initWorkspaceNavigation(document,window);document.addEventListener('keydown',event=>{if(event.key==='Escape')document.getElementById('alerts').open=false});`,
    });
    return { context, page, requests };
}

test('closed sidebar leaves tab order; mobile opening traps focus and Escape restores the toggle', async () => {
    const f = await fixture();
    try {
        assert.equal(await f.page.locator('#sidebar').evaluate((el) => el.inert), true);
        assert.equal(await f.page.locator('#sidebar').getAttribute('aria-hidden'), 'true');
        await f.page.keyboard.press('Tab');
        assert.equal(
            await f.page.locator('#sidebarToggle').evaluate((el) => el === document.activeElement),
            true,
        );
        await f.page.evaluate(() => {
            document.getElementById('alerts').open = true;
        });
        await f.page.keyboard.press('Enter');
        assert.equal(
            await f.page
                .locator('.sidebar-nav a')
                .first()
                .evaluate((el) => el === document.activeElement),
            true,
        );
        assert.equal(await f.page.locator('.app-main').evaluate((el) => el.inert), true);
        assert.equal(await f.page.locator('#sidebar').getAttribute('aria-modal'), 'true');
        await f.page.keyboard.press('Shift+Tab');
        assert.equal(await f.page.locator('#logout').evaluate((el) => el === document.activeElement), true);
        await f.page.keyboard.press('Tab');
        assert.equal(
            await f.page
                .locator('.sidebar-nav a')
                .first()
                .evaluate((el) => el === document.activeElement),
            true,
        );
        await f.page.keyboard.press('Escape');
        assert.equal(
            await f.page.locator('#sidebarToggle').evaluate((el) => el === document.activeElement),
            true,
        );
        assert.equal(await f.page.locator('.app-main').evaluate((el) => el.inert), false);
        assert.equal(
            await f.page.locator('#alerts').evaluate((el) => el.open),
            true,
            'Escape must not act on a dropdown behind the sidebar',
        );
        assert.equal(await f.page.locator('#sidebarToggle').getAttribute('aria-expanded'), 'false');
    } finally {
        await f.context.close();
    }
});

test('partial navigation releases mobile focus before hiding sidebar and focuses new content', async () => {
    const f = await fixture();
    try {
        await f.page.locator('#sidebarToggle').click();
        await f.page.locator('.sidebar-nav a').last().click();
        await f.page.waitForFunction(() => document.querySelector('main h2').textContent === '/menu');
        assert.equal(
            await f.page
                .locator('#sidebar')
                .evaluate((el) => el.inert && !el.contains(document.activeElement)),
            true,
        );
        assert.equal(await f.page.locator('.app-main').evaluate((el) => el.inert), false);
        assert.equal(await f.page.locator('main').evaluate((el) => el === document.activeElement), true);
        assert.equal(await f.page.locator('#sidebarToggle').getAttribute('aria-expanded'), 'false');
        assert.equal(f.requests.filter((type) => type === 'document').length, 1);
    } finally {
        await f.context.close();
    }
});

test('desktop collapse and breakpoint changes keep hidden links unfocusable without trapping desktop', async () => {
    const f = await fixture(1360);
    try {
        await f.page.locator('.sidebar-nav a').first().focus();
        await f.page.evaluate(() => toggleSidebar());
        assert.equal(
            await f.page.locator('#sidebarToggle').evaluate((el) => el === document.activeElement),
            true,
        );
        assert.equal(await f.page.locator('#sidebar').evaluate((el) => el.inert), true);
        await f.page.locator('#sidebarToggle').click();
        assert.equal(await f.page.locator('#sidebar').evaluate((el) => el.inert), false);
        assert.equal(await f.page.locator('.app-main').evaluate((el) => el.inert), false);
        await f.page.setViewportSize({ width: 390, height: 800 });
        await f.page.waitForFunction(() => document.getElementById('sidebar').inert);
        await f.page.locator('#sidebarToggle').click();
        await f.page.setViewportSize({ width: 1360, height: 800 });
        await f.page.waitForFunction(() => !document.querySelector('.app-main').inert);
        assert.equal(await f.page.locator('#sidebar').getAttribute('aria-modal'), null);
        assert.equal(await f.page.locator('#sidebar').evaluate((el) => el.inert), false);
        assert.equal(await f.page.locator('#sidebarToggle').getAttribute('aria-expanded'), 'true');
    } finally {
        await f.context.close();
    }
});
