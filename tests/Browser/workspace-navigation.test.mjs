// Isolated browser integration tests. All HTTP responses are fixtures: no real user/DB.
// Set PLAYWRIGHT_MODULE_URL to a local Playwright installation, or install Playwright.
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE_URL || 'playwright');
const source = (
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
const paths = ['/dashboard', '/menu', '/pedidos', '/mesas', '/cocina', '/reportes'];
function html(url, { identity = '1:1', asset = '', script = '' } = {}) {
    const path = new URL(url).pathname;
    return `<!doctype html><html data-theme="light"><head><title>${path}</title><meta name="csrf-token" content="csrf-${path}">${asset}</head>
    <body class="app-appearance ${path === '/dashboard' ? 'dashboard-page' : ''} ${path === '/cocina' ? '' : 'workspace-refined'}">
    <div data-app-shell="${identity}"><div data-navigation-progress hidden></div><p data-navigation-status></p>
    <div data-navigation-error hidden><button data-navigation-retry>Retry</button><button data-navigation-dismiss>Dismiss</button></div>
    <aside class="sidebar"><nav class="sidebar-nav">${paths.map((p) => `<a href="${base + p}" ${p === path ? 'class="active" aria-current="page"' : ''}>${p}</a>`).join('')}</nav><form method="post"><input name="_token" value="old"></form></aside>
    <header class="topbar"><h1 class="topbar-title">${path}</h1><span class="topbar-subtitle">Section ${path}</span><button data-theme-choice>Theme</button></header>
    <main data-navigation-content tabindex="-1"><h2>${path}</h2><p data-query>${new URL(url).search}</p>
    <form method="get" action="${base + path}" id="filter"><input name="buscar"><button>Filtrar</button></form>
    <form method="post" action="${base + path}" id="editor"><input name="_token" value="token"><input name="nombre" value="original"><button>Guardar</button></form>
    <a data-navigation="full" id="export" href="${base}/reportes/exportar">CSV</a><div id="registro" style="margin-top:1600px">Registro</div>${script}</main></div></body></html>`;
}
async function fixture(override) {
    const context = await browser.newContext();
    const requests = [];
    await context.route(`${base}/**`, async (route) => {
        requests.push({
            url: route.request().url(),
            type: route.request().resourceType(),
            method: route.request().method(),
        });
        if (override && (await override(route))) return;
        await route.fulfill({ contentType: 'text/html', body: html(route.request().url()) });
    });
    const page = await context.newPage();
    await page.goto(`${base}/dashboard`);
    await page.addScriptTag({
        content: `${source}\nwindow.disposeNav=initWorkspaceNavigation(document,window); window.refs={main:document.querySelector('main'),sidebar:document.querySelector('aside'),topbar:document.querySelector('header')}; document.body.classList.add('nav-collapsed');`,
    });
    return { context, page, requests };
}

test('a link during a pending Back preserves the correct history branch', async () => {
    let blockBack = false,
        release;
    const gate = new Promise((resolve) => {
        release = resolve;
    });
    const f = await fixture(async (route) => {
        if (
            blockBack &&
            route.request().resourceType() === 'fetch' &&
            new URL(route.request().url()).pathname === '/dashboard'
        ) {
            await gate;
            await route
                .fulfill({ contentType: 'text/html', body: html(route.request().url()) })
                .catch(() => {});
            return true;
        }
    });
    try {
        await visit(f.page, '/menu');
        blockBack = true;
        await f.page.evaluate(() => history.back());
        await f.page.waitForURL('**/dashboard');
        await visit(f.page, '/pedidos');
        release();
        blockBack = false;
        await f.page.evaluate(() => history.back());
        await f.page.waitForFunction(() => document.querySelector('main h2').textContent === '/menu');
        assert.equal(new URL(f.page.url()).pathname, '/menu');
        await f.page.locator('#editor [name="nombre"]').fill('sin perder');
        f.page.once('dialog', (d) => d.dismiss());
        await f.page.evaluate(() => history.back());
        await f.page.waitForURL('**/menu');
        assert.equal(await f.page.locator('#editor [name="nombre"]').inputValue(), 'sin perder');
    } finally {
        release();
        await f.context.close();
    }
});

test('the production bundle initializes navigation and chart after repeated visits', async () => {
    const manifest = JSON.parse(
        await readFile(new URL('../../public/build/manifest.json', import.meta.url), 'utf8'),
    );
    const f = await fixture(async (route) => {
        const assetPath = new URL(route.request().url()).pathname;
        if (/^\/build\/assets\/[\w.-]+\.js$/.test(assetPath)) {
            const body = await readFile(new URL(`../../public${assetPath}`, import.meta.url), 'utf8');
            await route.fulfill({ contentType: 'application/javascript', body });
            return true;
        }
        const body = html(route.request().url()).replace(
            '</main>',
            `<div data-dashboard-chart><div data-chart-controls hidden><button data-chart-mode="total">Importes</button><button data-chart-mode="cantidad">Pedidos</button></div><strong data-chart-total></strong><small data-chart-total-label></small><div data-weekly-chart><a data-chart-day data-total="25" data-cantidad="2" data-date="2026-09-23" href="/reportes"><strong data-chart-value></strong><span class="weekly-bar-track"><span></span></span></a></div><p data-chart-insight>Consulta</p></div></main>`,
        );
        await route.fulfill({ contentType: 'text/html', body });
        return true;
    });
    try {
        await f.page.evaluate(() => {
            window.disposeNav();
            localStorage.setItem('pollos-soffy-theme', 'light');
        });
        await f.page.evaluate(async (url) => {
            await import(url);
        }, `${base}/build/${manifest['resources/js/app.js'].file}`);
        await f.page.waitForFunction(() => !document.querySelector('[data-chart-controls]').hidden);
        for (const path of ['/menu', '/dashboard', '/mesas', '/dashboard']) {
            await visit(f.page, path);
            await f.page.locator('[data-chart-mode="cantidad"]').click();
            assert.equal(await f.page.locator('[data-chart-total]').textContent(), '2 pedidos');
        }
        assert.equal(await f.page.evaluate(() => refs.sidebar === document.querySelector('aside')), true);
        assert.equal(f.requests.filter((r) => r.type === 'document').length, 1);
    } finally {
        await f.context.close();
    }
});
async function visit(page, path) {
    await page.locator(`.sidebar-nav a[href="${base + path}"]`).click();
    await page.waitForFunction(
        (p) =>
            document.querySelector('main h2').textContent === p &&
            document.querySelector('main').getAttribute('aria-busy') === 'false',
        path,
    );
}

async function uploadFixture() {
    return fixture(async (route) => {
        const body = html(route.request().url())
            .replace(
                '<form method="post" action=',
                '<details id="product-editor"><summary>Nuevo producto</summary><form method="post" action=',
            )
            .replace(
                '<button>Guardar</button></form>',
                '<input type="file" name="imagen" accept="image/png"><button>Guardar</button></form></details>',
            );
        await route.fulfill({ contentType: 'text/html', body });
        return true;
    });
}

test('an untouched collapsed image form can navigate and reload without false warnings', async () => {
    const f = await uploadFixture();
    const dialogs = [];
    f.page.on('dialog', async (dialog) => {
        dialogs.push(dialog.type());
        await dialog.accept();
    });
    try {
        await f.page.locator('#product-editor summary').click();
        await f.page.locator('#product-editor summary').click();
        // Search filters do not create unsaved product data.
        await f.page.locator('#filter input').fill('pollo');
        await visit(f.page, '/menu');
        assert.deepEqual(dialogs, []);
        await f.page.reload();
        assert.deepEqual(dialogs, []);
    } finally {
        await f.context.close();
    }
});

test('real product edits still warn, but restoring values or clearing a new image is clean', async () => {
    const f = await uploadFixture();
    const needsWarning = () =>
        f.page.evaluate(() => {
            const event = new Event('beforeunload', { cancelable: true });
            window.dispatchEvent(event);
            return event.defaultPrevented;
        });
    try {
        await f.page.locator('#product-editor summary').click();
        await f.page.locator('#editor [name="nombre"]').fill('cambiado');
        assert.equal(await needsWarning(), true);
        await f.page.locator('#editor [name="nombre"]').fill('original');
        assert.equal(await needsWarning(), false);
        await f.page
            .locator('[name="imagen"]')
            .setInputFiles({ name: 'pollo.png', mimeType: 'image/png', buffer: Buffer.from('test image') });
        await f.page.locator('#product-editor summary').click();
        assert.equal(await needsWarning(), true, 'Closing the editor must not discard a real selection');
        f.page.once('dialog', (dialog) => dialog.dismiss());
        await f.page.locator('.sidebar-nav a[href$="/menu"]').click();
        assert.equal(new URL(f.page.url()).pathname, '/dashboard');
        await f.page.locator('[name="imagen"]').setInputFiles([]);
        assert.equal(await needsWarning(), false);
        await visit(f.page, '/menu');
    } finally {
        await f.context.close();
    }
});

test('reuses shell/main, title, active menu, CSRF, theme and collapsed state', async () => {
    const f = await fixture();
    try {
        await visit(f.page, '/menu');
        assert.deepEqual(
            await f.page.evaluate(() => ({
                main: refs.main === document.querySelector('main'),
                sidebar: refs.sidebar === document.querySelector('aside'),
                topbar: refs.topbar === document.querySelector('header'),
                theme: document.documentElement.dataset.theme,
                collapsed: document.body.classList.contains('nav-collapsed'),
                dashboard: document.body.classList.contains('dashboard-page'),
                title: document.title,
                csrf: document.querySelector('.sidebar input').value,
                active: document.querySelector('[aria-current="page"]').textContent,
            })),
            {
                main: true,
                sidebar: true,
                topbar: true,
                theme: 'light',
                collapsed: true,
                dashboard: false,
                title: '/menu',
                csrf: 'csrf-/menu',
                active: '/menu',
            },
        );
        await visit(f.page, '/cocina');
        assert.equal(
            await f.page.evaluate(() => document.body.classList.contains('workspace-refined')),
            false,
        );
        await visit(f.page, '/dashboard');
        assert.equal(f.requests.filter((r) => r.type === 'document').length, 1);
    } finally {
        await f.context.close();
    }
});

test('GET filters and hash links work without document reload', async () => {
    const f = await fixture();
    try {
        await f.page.locator('#filter input').fill('pollo especial');
        await f.page.locator('#filter button').click();
        await f.page.waitForURL('**/dashboard?buscar=pollo+especial');
        assert.equal(await f.page.locator('[data-query]').textContent(), '?buscar=pollo+especial');
        await f.page.evaluate(() => {
            const a = document.createElement('a');
            a.href = '/pedidos?nuevo=1#registro';
            a.id = 'new';
            a.textContent = 'Nuevo';
            document.querySelector('main').prepend(a);
        });
        await f.page.locator('#new').click();
        await f.page.waitForURL('**/pedidos?nuevo=1#registro');
        await f.page.waitForFunction(() => window.scrollY > 500);
        assert.equal(f.requests.filter((r) => r.type === 'document').length, 1);
    } finally {
        await f.context.close();
    }
});

test('back/forward requests fresh pages and restores scroll', async () => {
    const f = await fixture();
    try {
        await f.page.evaluate(() => window.scrollTo(0, 600));
        await f.page.waitForFunction(() => history.state?.soffy?.scroll[1] === 600);
        // DOM click avoids Playwright scrolling the sidebar back into view.
        await f.page.evaluate(() => document.querySelector('.sidebar-nav a[href$="/menu"]').click());
        await f.page.waitForURL('**/menu');
        await f.page.evaluate(() => history.back());
        await f.page.waitForFunction(
            () => document.querySelector('main h2').textContent === '/dashboard' && window.scrollY === 600,
        );
        await f.page.evaluate(() => history.forward());
        await f.page.waitForFunction(() => document.querySelector('main h2').textContent === '/menu');
        assert.equal(f.requests.filter((r) => r.type === 'fetch').length, 3);
    } finally {
        await f.context.close();
    }
});

test('dirty form cancellation and back cancellation preserve inputs and URL', async () => {
    const f = await fixture();
    try {
        await visit(f.page, '/menu');
        await f.page.locator('#editor [name="nombre"]').fill('sin guardar');
        f.page.once('dialog', (d) => d.dismiss());
        await f.page.locator('.sidebar-nav a[href$="/pedidos"]').click();
        assert.equal(new URL(f.page.url()).pathname, '/menu');
        assert.equal(await f.page.locator('#editor [name="nombre"]').inputValue(), 'sin guardar');
        f.page.once('dialog', (d) => d.dismiss());
        await f.page.evaluate(() => history.back());
        await f.page.waitForURL('**/menu');
        assert.equal(await f.page.locator('main h2').textContent(), '/menu');
        f.page.once('dialog', (d) => d.accept());
        await visit(f.page, '/pedidos');
    } finally {
        await f.context.close();
    }
});

test('latest request wins when an earlier fetch responds slowly', async () => {
    let release;
    const gate = new Promise((resolve) => {
        release = resolve;
    });
    const f = await fixture(async (route) => {
        if (
            route.request().resourceType() === 'fetch' &&
            new URL(route.request().url()).pathname === '/menu'
        ) {
            await gate;
            await route
                .fulfill({ contentType: 'text/html', body: html(route.request().url()) })
                .catch(() => {});
            return true;
        }
    });
    try {
        await f.page.locator('.sidebar-nav a[href$="/menu"]').click();
        await visit(f.page, '/pedidos');
        release();
        await f.page.waitForFunction(
            () => !document.querySelector('[data-navigation-progress]').hidden === false,
        );
        assert.equal(new URL(f.page.url()).pathname, '/pedidos');
        assert.equal(await f.page.locator('main h2').textContent(), '/pedidos');
    } finally {
        release();
        await f.context.close();
    }
});

test('failed network retains content and permits retry', async () => {
    let failed = false;
    const f = await fixture(async (route) => {
        if (!failed && route.request().resourceType() === 'fetch') {
            failed = true;
            await route.abort('failed');
            return true;
        }
    });
    try {
        await f.page.locator('.sidebar-nav a[href$="/menu"]').click();
        await f.page.locator('[data-navigation-error]').waitFor({ state: 'visible' });
        assert.equal(await f.page.locator('main h2').textContent(), '/dashboard');
        await f.page.locator('[data-navigation-retry]').click();
        await f.page.waitForURL('**/menu');
        assert.equal(f.requests.filter((r) => r.type === 'document').length, 1);
    } finally {
        await f.context.close();
    }
});

test('typing while a failing request is in flight is not discarded silently', async () => {
    let release;
    const gate = new Promise((resolve) => {
        release = resolve;
    });
    const f = await fixture(async (route) => {
        if (route.request().resourceType() === 'fetch') {
            await gate;
            await route.fulfill({ status: 403, contentType: 'text/html', body: 'Forbidden' });
            return true;
        }
    });
    try {
        await f.page.locator('.sidebar-nav a[href$="/menu"]').click();
        await f.page.locator('#editor [name="nombre"]').fill('conservar');
        f.page.once('dialog', (d) => d.dismiss());
        release();
        await f.page.waitForFunction(
            () => document.querySelector('main').getAttribute('aria-busy') === 'false',
        );
        assert.equal(await f.page.locator('#editor [name="nombre"]').inputValue(), 'conservar');
        assert.equal(f.requests.filter((r) => r.type === 'document').length, 1);
    } finally {
        release();
        await f.context.close();
    }
});

test('login/permission/asset/script mismatches use native navigation, never inject a panel', async () => {
    for (const variant of [
        { identity: '2:3' },
        { asset: '<script type="module" src="/new-build.js"></script>' },
        { script: '<script>window.bad=true</script>' },
    ]) {
        const f = await fixture(async (route) => {
            if (route.request().resourceType() === 'fetch') {
                await route.fulfill({ contentType: 'text/html', body: html(route.request().url(), variant) });
                return true;
            }
        });
        try {
            await f.page.locator('.sidebar-nav a[href$="/menu"]').click();
            await f.page.waitForFunction(() => document.title === '/menu' && !window.refs);
            assert.equal(await f.page.evaluate(() => window.bad), undefined);
            assert.equal(f.requests.filter((r) => r.type === 'document').length, 2);
        } finally {
            await f.context.close();
        }
    }
});

test('CSV bypass and POST remain native, not fetch navigation', async () => {
    const f = await fixture();
    try {
        await f.page.locator('#export').click();
        await f.page.waitForURL('**/reportes/exportar');
        assert.equal(f.requests.filter((r) => r.type === 'fetch').length, 0);
    } finally {
        await f.context.close();
    }
    const g = await fixture();
    try {
        await g.page.locator('#editor [name="nombre"]').fill('guardar');
        await g.page.locator('#editor button').click();
        await g.page.waitForFunction(() => !window.refs);
        assert.equal(g.requests.at(-1).method, 'POST');
    } finally {
        await g.context.close();
    }
});
