import test from 'node:test';
import assert from 'node:assert/strict';
import { chartNumber, chartHeight, initDashboardChart } from '../../resources/js/dashboard-interactions.js';

function element(dataset = {}) {
    return {
        dataset,
        textContent: '',
        style: {},
        attributes: {},
        handlers: {},
        addEventListener(event, handler) {
            this.handlers[event] = handler;
        },
        setAttribute(key, value) {
            this.attributes[key] = value;
        },
    };
}
function fixture(totals = [25, 75, 0]) {
    const buttons = ['total', 'cantidad'].map((chartMode) => element({ chartMode }));
    const controls = { hidden: true, querySelectorAll: () => buttons };
    const doc = { activeElement: null };
    const days = totals.map((total, index) => {
        const day = element({
            total: String(total),
            cantidad: String(total ? index + 1 : 0),
            date: `2026-09-${21 + index}`,
        });
        day.value = element();
        day.bar = element();
        day.querySelector = (selector) => (selector === '[data-chart-value]' ? day.value : day.bar);
        return day;
    });
    const nodes = Object.fromEntries(
        ['data-chart-total', 'data-chart-total-label', 'data-chart-insight', 'data-weekly-chart'].map(
            (key) => [`[${key}]`, element()],
        ),
    );
    nodes['[data-chart-controls]'] = controls;
    nodes['[data-chart-insight]'].textContent = 'Selecciona un día.';
    const root = {
        ownerDocument: doc,
        querySelectorAll: () => days,
        querySelector: (selector) => nodes[selector],
    };
    initDashboardChart(root);
    return { buttons, days, nodes, controls, doc };
}
test('normaliza datos sin producir alturas inválidas', () => {
    assert.equal(chartNumber('NaN'), 0);
    assert.equal(chartNumber(-4), 0);
    assert.equal(chartHeight(0, 0), 2);
    assert.equal(chartHeight(25, 100), 25);
    assert.equal(chartHeight(150, 100), 100);
    assert.doesNotThrow(() => initDashboardChart(null));
});
test('alterna entre cantidades e importes reales y refleja estado accesible', () => {
    const f = fixture();
    assert.equal(f.controls.hidden, false);
    f.buttons[1].handlers.click();
    assert.equal(f.buttons[1].attributes['aria-pressed'], 'true');
    assert.equal(f.buttons[0].attributes['aria-pressed'], 'false');
    assert.equal(f.nodes['[data-chart-total]'].textContent, '3 pedidos');
    assert.equal(f.days[0].bar.style.height, '50%');
    assert.equal(f.days[1].value.textContent, '2');
    f.buttons[0].handlers.click();
    assert.match(f.nodes['[data-chart-total]'].textContent, /^Bs 100/);
    assert.equal(f.days[0].bar.style.height, '33%');
    assert.equal(f.days[1].bar.style.height, '100%');
    assert.equal(f.days[2].bar.style.height, '2%');
});
test('muestra detalle al enfocar o pasar el cursor y restaura al salir', () => {
    const f = fixture();
    const day = f.days[0];
    day.handlers.focus();
    assert.match(f.nodes['[data-chart-insight]'].textContent, /21\/09\/2026 · 1 pedidos cerrados · Bs 25/);
    f.doc.activeElement = day;
    day.handlers.pointerleave();
    assert.match(f.nodes['[data-chart-insight]'].textContent, /25/);
    f.doc.activeElement = null;
    day.handlers.blur();
    assert.equal(f.nodes['[data-chart-insight]'].textContent, 'Selecciona un día.');
    day.handlers.pointerenter();
    day.handlers.pointerleave();
    assert.equal(f.nodes['[data-chart-insight]'].textContent, 'Selecciona un día.');
});
test('un período vacío mantiene ceros y barras válidas', () => {
    const f = fixture([0, 0, 0]);
    f.buttons[1].handlers.click();
    assert.equal(f.nodes['[data-chart-total]'].textContent, '0 pedidos');
    assert.ok(f.days.every((day) => day.bar.style.height === '2%'));
});
