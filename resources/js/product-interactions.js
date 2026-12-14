/* PRODUCTOS Y FORMULARIOS — imágenes, ampliación y respuesta visual al guardar. */

const initializedEditors = new WeakSet();
const initializedDialogs = new WeakSet();
const initializedZoomButtons = new WeakSet();
const feedbackDocuments = new WeakSet();
const activeEditors = new Map();
const dialogOpeners = new WeakMap();

/** Libera las vistas previas temporales al abandonar un formulario. */
export function releaseProductPreviews({ leaving = false } = {}) {
    activeEditors.forEach(({ release }) => release());
    if (leaving) activeEditors.clear();
}

/** Restaura las vistas previas activas después de una navegación cancelada. */
export function restoreProductPreviews() {
    activeEditors.forEach(({ refresh }) => refresh());
}

/** Conecta selección de imágenes, vista previa y ampliación del producto. */
export function initProductInteractions(root = document) {
    root.querySelectorAll('[data-photo-editor]').forEach((editor) => {
        if (initializedEditors.has(editor)) return;
        const input = editor.querySelector('[data-photo-input]');
        const preview = editor.querySelector('[data-photo-preview]');
        const placeholder = editor.querySelector('[data-photo-placeholder]');
        const status = editor.querySelector('[data-photo-status]');
        const remove = editor.querySelector('[data-photo-remove]');
        if (!input || !preview || !placeholder || !status) return;
        initializedEditors.add(editor);
        const original = preview.getAttribute('src');
        let temporary;
        const release = () => {
            if (!temporary) return;
            URL.revokeObjectURL(temporary);
            temporary = null;
        };
        const refresh = () => {
            release();
            const file = input.files[0];
            const error =
                file &&
                (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) ||
                    file.size > 2 * 1024 * 1024)
                    ? 'Usa JPG, PNG o WebP de hasta 2 MB.'
                    : '';
            input.setCustomValidity(error);
            status.textContent = error || (file ? file.name : '');
            status.classList.toggle('field-error', Boolean(error));
            const source =
                file && !error ? (temporary = URL.createObjectURL(file)) : remove?.checked ? null : original;
            preview.hidden = !source;
            placeholder.hidden = Boolean(source);
            if (source) preview.src = source;
            else preview.removeAttribute('src');
        };
        input.addEventListener('change', () => {
            if (input.files.length && remove) remove.checked = false;
            refresh();
        });
        remove?.addEventListener('change', () => {
            if (remove.checked) input.value = '';
            refresh();
        });
        activeEditors.set(editor, { release, refresh });
    });

    const dialog = root.querySelector('[data-image-dialog]');
    if (!dialog) return;
    if (!initializedDialogs.has(dialog)) {
        initializedDialogs.add(dialog);
        dialog.querySelector('[data-close-image]')?.addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });
        dialog.addEventListener('close', () => dialogOpeners.get(dialog)?.focus());
    }
    root.querySelectorAll('[data-image-zoom]').forEach((button) => {
        if (initializedZoomButtons.has(button)) return;
        initializedZoomButtons.add(button);
        button.addEventListener('click', () => {
            dialogOpeners.set(dialog, button);
            dialog.querySelector('[data-image-title]').textContent = button.dataset.imageTitle;
            const image = dialog.querySelector('[data-dialog-image]');
            image.src = button.dataset.imageSrc;
            image.alt = button.dataset.imageTitle;
            if (!dialog.open) dialog.showModal();
        });
    });
}

// Delegate once: new forms retain their normal CSRF, validation and confirmation behavior.
/** Gestiona el envío sin sustituir validación, confirmaciones ni CSRF. */
export function initFormFeedback(doc = document, win = window) {
    if (feedbackDocuments.has(doc)) return;
    feedbackDocuments.add(doc);
    const previousBusyState = new WeakMap();
    doc.addEventListener('submit', (event) => {
        const form = event.target;
        if (form.tagName !== 'FORM' || form.method.toLowerCase() !== 'post') return;
        // Wait for all submit listeners, including a cancelled confirmation, to finish.
        queueMicrotask(() => {
            if (event.defaultPrevented || !form.checkValidity()) return;
            form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(
                (button) => {
                    if (button.disabled) return;
                    previousBusyState.set(button, button.getAttribute('aria-busy'));
                    button.disabled = true;
                    button.dataset.busy = 'true';
                    button.setAttribute('aria-busy', 'true');
                },
            );
        });
    });
    win.addEventListener('pageshow', () =>
        doc.querySelectorAll('[data-busy]').forEach((button) => {
            if (!previousBusyState.has(button)) return;
            button.disabled = false;
            delete button.dataset.busy;
            const previous = previousBusyState.get(button);
            if (previous === null) button.removeAttribute('aria-busy');
            else button.setAttribute('aria-busy', previous);
            previousBusyState.delete(button);
        }),
    );
}

if (typeof document !== 'undefined') {
    initProductInteractions();
    initFormFeedback();
    document.addEventListener('soffy:navigated', () => initProductInteractions());
    // Navigation emits this only after fetching/validating the replacement document.
    document.addEventListener('soffy:before-navigate', () => releaseProductPreviews({ leaving: true }));
    window.addEventListener('pagehide', () => releaseProductPreviews());
    window.addEventListener('pageshow', restoreProductPreviews);
}
