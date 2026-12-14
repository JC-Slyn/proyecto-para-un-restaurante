import test from 'node:test';
import assert from 'node:assert/strict';
import {
    initProductInteractions,
    releaseProductPreviews,
    restoreProductPreviews,
    initFormFeedback,
} from '../../resources/js/product-interactions.js';

function node(properties = {}) {
    return {
        handlers: {},
        attributes: {},
        dataset: {},
        disabled: false,
        ...properties,
        addEventListener(type, handler) {
            (this.handlers[type] ??= []).push(handler);
        },
        emit(type, event = {}) {
            this.handlers[type]?.forEach((handler) => handler(event));
        },
        getAttribute(key) {
            return this.attributes[key] ?? null;
        },
        setAttribute(key, value) {
            this.attributes[key] = value;
        },
        removeAttribute(key) {
            delete this.attributes[key];
            if (key === 'src') delete this.src;
        },
    };
}
function photoFixture() {
    const input = node({
        files: [],
        setCustomValidity(error) {
            this.error = error;
        },
    });
    const preview = node({ attributes: { src: '/original.jpg' } });
    const placeholder = node();
    const status = node({ classList: { toggle() {} } });
    const remove = node({ checked: false });
    const nodes = {
        '[data-photo-input]': input,
        '[data-photo-preview]': preview,
        '[data-photo-placeholder]': placeholder,
        '[data-photo-status]': status,
        '[data-photo-remove]': remove,
    };
    const editor = { querySelector: (selector) => nodes[selector] };
    const root = {
        querySelectorAll: (selector) => (selector === '[data-photo-editor]' ? [editor] : []),
        querySelector: () => null,
    };
    return { root, input, preview, placeholder, status, remove };
}

test('editor de fotos es idempotente y libera blobs sólo cuando se descarta la vista', (t) => {
    releaseProductPreviews({ leaving: true });
    let created = 0;
    const revoked = [];
    t.mock.method(URL, 'createObjectURL', () => `blob:preview-${++created}`);
    t.mock.method(URL, 'revokeObjectURL', (value) => revoked.push(value));
    const f = photoFixture();
    initProductInteractions(f.root);
    initProductInteractions(f.root);
    f.input.files = [{ type: 'image/png', size: 100, name: 'pollo.png' }];
    f.input.emit('change');
    assert.equal(created, 1);
    assert.equal(f.preview.src, 'blob:preview-1');
    initProductInteractions(f.root);
    assert.deepEqual(revoked, []);
    releaseProductPreviews();
    assert.deepEqual(revoked, ['blob:preview-1']);
    restoreProductPreviews();
    assert.equal(f.preview.src, 'blob:preview-2');
    releaseProductPreviews({ leaving: true });
    restoreProductPreviews();
    assert.equal(created, 2);
    assert.deepEqual(revoked, ['blob:preview-1', 'blob:preview-2']);
    const next = photoFixture();
    initProductInteractions(next.root);
    next.input.files = [{ type: 'image/png', size: 20, name: 'otro.png' }];
    next.input.emit('change');
    assert.equal(created, 3);
    releaseProductPreviews({ leaving: true });
});

test('validación de imagen continúa bloqueando formatos inválidos y archivos grandes', () => {
    const f = photoFixture();
    initProductInteractions(f.root);
    for (const file of [
        { type: 'text/html', size: 10 },
        { type: 'image/png', size: 3 * 1024 * 1024 },
    ]) {
        f.input.files = [file];
        f.input.emit('change');
        assert.equal(f.input.error, 'Usa JPG, PNG o WebP de hasta 2 MB.');
        assert.equal(f.preview.src, '/original.jpg');
    }
    f.input.files = [];
    f.remove.checked = true;
    f.remove.emit('change');
    assert.equal(f.preview.hidden, true);
    assert.equal(f.placeholder.hidden, false);
    assert.equal(f.input.error, '');
    releaseProductPreviews({ leaving: true });
});

test('zoom de imágenes conserva enfoque y no duplica sus eventos al navegar', () => {
    const title = node();
    const image = node();
    const close = node();
    let opened = 0;
    let focused = 0;
    const dialog = node({
        open: false,
        querySelector: (selector) =>
            ({ '[data-image-title]': title, '[data-dialog-image]': image, '[data-close-image]': close })[
                selector
            ],
        showModal() {
            opened++;
            this.open = true;
        },
        close() {
            this.open = false;
            this.emit('close');
        },
    });
    const button = node({
        dataset: { imageTitle: 'Pollo', imageSrc: '/foto.jpg' },
        focus() {
            focused++;
        },
    });
    const root = {
        querySelectorAll: (selector) => (selector === '[data-image-zoom]' ? [button] : []),
        querySelector: () => dialog,
    };
    initProductInteractions(root);
    initProductInteractions(root);
    button.emit('click');
    assert.equal(opened, 1);
    assert.equal(title.textContent, 'Pollo');
    assert.equal(image.src, '/foto.jpg');
    close.emit('click');
    assert.equal(focused, 1);
    assert.equal(button.handlers.click.length, 1);
});

function feedbackFixture() {
    const button = node();
    const previouslyDisabled = node({ disabled: true });
    const form = node({
        tagName: 'FORM',
        method: 'post',
        valid: true,
        checkValidity() {
            return this.valid;
        },
        querySelectorAll: () => [button, previouslyDisabled],
    });
    const doc = node({ querySelectorAll: () => [button, previouslyDisabled] });
    const win = node();
    initFormFeedback(doc, win);
    initFormFeedback(doc, win);
    return { button, previouslyDisabled, form, doc, win };
}

test('feedback delegado funciona para formularios nuevos y restaura sólo botones que deshabilitó', async () => {
    const f = feedbackFixture();
    assert.equal(f.doc.handlers.submit.length, 1);
    assert.equal(f.win.handlers.pageshow.length, 1);
    const newForm = { ...f.form };
    f.doc.emit('submit', { target: newForm, defaultPrevented: false });
    await Promise.resolve();
    assert.equal(f.button.disabled, true);
    assert.equal(f.button.attributes['aria-busy'], 'true');
    f.win.emit('pageshow');
    assert.equal(f.button.disabled, false);
    assert.equal(f.button.attributes['aria-busy'], undefined);
    assert.equal(f.previouslyDisabled.disabled, true);
});

test('cancelar confirmación, prevenir submit o validación fallida no deja botones bloqueados', async () => {
    const f = feedbackFixture();
    const cancelled = { target: f.form, defaultPrevented: false };
    f.doc.emit('submit', cancelled);
    cancelled.defaultPrevented = true;
    await Promise.resolve();
    assert.equal(f.button.disabled, false);
    f.form.valid = false;
    f.doc.emit('submit', { target: f.form });
    await Promise.resolve();
    assert.equal(f.button.disabled, false);
    f.form.valid = true;
    f.form.method = 'get';
    f.doc.emit('submit', { target: f.form });
    await Promise.resolve();
    assert.equal(f.button.disabled, false);
});
