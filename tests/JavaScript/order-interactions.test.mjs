import test from 'node:test';
import assert from 'node:assert/strict';
import { initOrderInteractions } from '../../resources/js/order-interactions.js';

function node(properties = {}) {
    return {
        handlers: {},
        dataset: {},
        textContent: '',
        ...properties,
        addEventListener(type, handler) {
            (this.handlers[type] ??= []).push(handler);
        },
        emit(type, event = {}) {
            this.handlers[type]?.forEach((handler) => handler(event));
        },
        click() {
            this.emit('click');
        },
        focus() {
            this.focused = true;
        },
    };
}

function fixture() {
    const lines = [];
    const options = [
        { dataset: { price: '0' }, textContent: 'Selecciona un producto' },
        { dataset: { price: '25', image: '/photo/pollo' }, textContent: 'Pollo' },
    ];
    const makeLine = () => {
        const subtotal = node();
        const quantity = node({ value: 1, name: 'detalles[0][cantidad]', hasAttribute: () => true });
        const note = node({ value: '', name: 'detalles[0][observacion]', hasAttribute: () => false });
        const select = node({
            value: '',
            name: 'detalles[0][producto_id]',
            get selectedOptions() {
                return [options[this.value === '1' ? 1 : 0]];
            },
        });
        // Object spread above evaluates getters; preserve this live DOM-like property.
        Object.defineProperty(select, 'selectedOptions', {
            get: () => [options[select.value === '1' ? 1 : 0]],
        });
        Object.defineProperty(select, 'selectedIndex', {
            set: (value) => {
                if (value === 0) select.value = '';
            },
        });
        const image = node({
            removeAttribute(name) {
                delete this[name];
            },
        });
        const label = node();
        const preview = node({ querySelector: (selector) => (selector === 'img' ? image : label) });
        const nodes = {
            '[data-product-select]': select,
            select,
            '[data-quantity]': quantity,
            '[data-line-total]': subtotal,
            '[data-order-photo]': preview,
        };
        const line = node({
            querySelector: (selector) => nodes[selector],
            querySelectorAll: (selector) =>
                selector === 'select'
                    ? [select]
                    : selector === 'input'
                      ? [quantity, note]
                      : [select, quantity, note],
            cloneNode: () => makeLine(),
            remove() {
                lines.splice(lines.indexOf(line), 1);
            },
            select,
            quantity,
            subtotal,
            preview,
            image,
            note,
        });
        select.closest = () => line;
        return line;
    };
    lines.push(makeLine());
    const container = node({
        querySelector: () => lines[0],
        querySelectorAll: (selector) =>
            selector === '[data-product-select]' ? lines.map((line) => line.select) : lines,
        appendChild: (line) => lines.push(line),
    });
    const type = node({ value: 'mesa' });
    const tableSelect = node();
    const table = node({ querySelector: () => tableSelect });
    const add = node();
    const total = node();
    const units = node();
    const status = node();
    const search = node();
    const badge = node({
        toggleAttribute(_, value) {
            this.selected = value;
        },
    });
    const card = node({
        dataset: { pickProduct: '1', pickerName: 'Pollo al carbón' },
        querySelector: () => badge,
    });
    const nodes = {
        '[data-order-lines]': container,
        '[data-order-type]': type,
        '[data-table-field]': table,
        '[data-add-order-line]': add,
        '[data-order-total]': total,
        '[data-order-units]': units,
        '[data-picker-status]': status,
        '[data-picker-search]': search,
    };
    const form = { querySelector: (selector) => nodes[selector], querySelectorAll: () => [card] };
    const root = { querySelectorAll: () => [form] };
    return {
        root,
        form,
        lines,
        container,
        type,
        table,
        tableSelect,
        add,
        total,
        units,
        badge,
        status,
        card,
        search,
    };
}

test('reinicializar pedidos no duplica eventos, productos ni líneas', () => {
    const f = fixture();
    initOrderInteractions(f.root);
    initOrderInteractions(f.root);
    f.card.click();
    f.card.click();
    assert.equal(f.lines[0].quantity.value, 2);
    assert.match(f.total.textContent, /^Bs 50/);
    assert.equal(f.units.textContent, '2 unidades');
    assert.equal(f.badge.textContent, '×2');
    assert.equal(f.lines[0].image.src, '/photo/pollo');
    f.add.click();
    assert.equal(f.lines.length, 2);
    assert.equal(f.lines[1].quantity.name, 'detalles[1][cantidad]');
    assert.equal(f.lines[1].select.name, 'detalles[1][producto_id]');
    assert.equal(f.lines[1].select.focused, true);
});

test('elegir un plato con la primera línea ocupada conserva el foco en el catálogo', () => {
    const f = fixture();
    f.lines[0].select.value = '2';
    initOrderInteractions(f.root);
    f.card.click();
    assert.equal(f.lines.length, 2);
    assert.equal(f.lines[1].select.value, '1');
    assert.ok(!f.lines[1].select.focused);
    assert.equal(f.units.textContent, '2 unidades');
    assert.equal(f.badge.textContent, '×1');
});

test('formularios nuevos tras navegación vuelven a funcionar sin reiniciar los anteriores', () => {
    const old = fixture();
    initOrderInteractions(old.root);
    old.card.click();
    const next = fixture();
    next.lines[0].select.value = '1';
    next.lines[0].quantity.value = 3;
    initOrderInteractions(next.root);
    assert.match(next.total.textContent, /^Bs 75/);
    next.card.click();
    assert.equal(next.lines[0].quantity.value, 4);
    assert.equal(old.lines[0].quantity.value, 1);
    next.type.value = 'llevar';
    next.type.emit('change');
    assert.equal(next.table.hidden, true);
    assert.equal(next.tableSelect.disabled, true);
    assert.equal(next.tableSelect.required, false);
    next.type.value = 'mesa';
    next.type.emit('change');
    assert.equal(next.tableSelect.required, true);
});

test('búsqueda sigue tolerando tildes y quitar última línea reinicia su total y foto', () => {
    const f = fixture();
    initOrderInteractions(f.root);
    f.search.emit('input', { target: { value: 'carbon' } });
    assert.equal(f.card.hidden, false);
    f.search.emit('input', { target: { value: 'Sopa' } });
    assert.equal(f.card.hidden, true);
    assert.equal(f.status.textContent, 'No se encontraron productos.');
    f.card.click();
    f.container.emit('click', { target: { closest: () => ({ closest: () => f.lines[0] }) } });
    assert.equal(f.lines.length, 1);
    assert.equal(f.lines[0].select.value, '');
    assert.match(f.total.textContent, /^Bs 0/);
    assert.equal(f.lines[0].preview.hidden, true);
    assert.equal(f.units.textContent, '0 unidades');
    assert.equal(f.badge.selected, false);
});

test('mantiene límites de cantidad y número de líneas', () => {
    const f = fixture();
    initOrderInteractions(f.root);
    f.lines[0].select.value = '1';
    f.lines[0].quantity.value = 99;
    f.card.click();
    assert.equal(f.lines[0].quantity.value, 99);
    for (let i = 0; i < 35; i++) f.add.click();
    assert.equal(f.lines.length, 30);
});
