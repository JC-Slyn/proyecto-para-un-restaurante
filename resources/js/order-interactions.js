/* FORMULARIO DE PEDIDOS — selección de productos, cantidades y vista previa de totales. */

const initializedForms = new WeakSet();

/** Inicializa una sola vez el selector de productos y las líneas de cada pedido. */
export function initOrderInteractions(root = document) {
    root.querySelectorAll('[data-order-form]').forEach((orderForm) => {
        if (initializedForms.has(orderForm)) return;
        const linesContainer = orderForm.querySelector('[data-order-lines]');
        const typeSelect = orderForm.querySelector('[data-order-type]');
        const tableField = orderForm.querySelector('[data-table-field]');
        const tableSelect = tableField?.querySelector('select');
        const unitsLabel = orderForm.querySelector('[data-order-units]');
        if (!linesContainer || !typeSelect || !tableField) return;
        initializedForms.add(orderForm);
        const cards = [...orderForm.querySelectorAll('[data-pick-product]')];
        const badges = new Map(
            cards.map((card) => [card.dataset.pickProduct, card.querySelector('[data-picker-quantity]')]),
        );

        const money = (value) =>
            `Bs ${value.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

        // Nombres de campos: mantener índices continuos al agregar o quitar productos.
        const reindexLines = () => {
            linesContainer.querySelectorAll('[data-order-line]').forEach((line, index) => {
                line.querySelectorAll('[name]').forEach((field) => {
                    field.name = field.name.replace(/detalles\[\d+]/, `detalles[${index}]`);
                });
            });
        };

        // Vista previa: subtotales, importe total y fotografía de cada línea.
        const calculateOrder = () => {
            let total = 0;
            let units = 0;
            const picked = new Map();
            linesContainer.querySelectorAll('[data-order-line]').forEach((line) => {
                const product = line.querySelector('[data-product-select]');
                const quantity = line.querySelector('[data-quantity]');
                const price = Number(product?.selectedOptions[0]?.dataset.price || 0);
                const count = product?.value ? Math.max(Number(quantity?.value || 0), 0) : 0;
                const subtotal = price * count;
                units += count;
                if (count) picked.set(product.value, (picked.get(product.value) || 0) + count);
                line.querySelector('[data-line-total]').textContent = money(subtotal);
                total += subtotal;
                const preview = line.querySelector('[data-order-photo]');
                if (preview) {
                    const photo = product?.selectedOptions[0]?.dataset.image;
                    preview.hidden = !photo;
                    const img = preview.querySelector('img');
                    if (photo) {
                        img.src = photo;
                        img.alt = product.selectedOptions[0].textContent;
                    } else img.removeAttribute('src');
                    preview.querySelector('[data-order-photo-label]').textContent =
                        product?.selectedOptions[0]?.textContent || '';
                }
            });
            orderForm.querySelector('[data-order-total]').textContent = money(total);
            if (unitsLabel) unitsLabel.textContent = units === 1 ? '1 unidad' : `${units} unidades`;
            for (const [id, badge] of badges) {
                if (!badge) continue;
                const quantity = picked.get(id) || 0;
                badge.textContent = quantity ? `×${quantity}` : '+';
                badge.toggleAttribute('data-in-order', quantity > 0);
            }
            return picked;
        };

        // Tipo de atención: la selección de mesa solo corresponde al consumo en salón.
        const syncOrderType = () => {
            const usesTable = typeSelect.value === 'mesa';
            tableField.hidden = !usesTable;
            if (tableSelect) {
                tableSelect.required = usesTable;
                tableSelect.disabled = !usesTable;
            }
        };

        // Controles del detalle: agregar, modificar o quitar líneas del pedido.
        const appendLine = () => {
            const source = linesContainer.querySelector('[data-order-line]');
            if (!source || linesContainer.querySelectorAll('[data-order-line]').length >= 30) return;
            const clone = source.cloneNode(true);
            clone.querySelectorAll('select').forEach((field) => {
                field.selectedIndex = 0;
            });
            clone.querySelectorAll('input').forEach((field) => {
                field.value = field.hasAttribute('data-quantity') ? 1 : '';
            });
            clone.querySelector('[data-line-total]').textContent = money(0);
            linesContainer.appendChild(clone);
            reindexLines();
            return clone.querySelector('[data-product-select]');
        };
        orderForm.querySelector('[data-add-order-line]')?.addEventListener('click', () => {
            const select = appendLine();
            if (!select) {
                orderForm.querySelector('[data-picker-status]').textContent =
                    'Máximo 30 productos por pedido.';
                return;
            }
            select.focus();
            calculateOrder();
        });
        linesContainer.addEventListener('click', (event) => {
            const removeButton = event.target.closest('[data-remove-order-line]');
            if (!removeButton) return;
            const lines = linesContainer.querySelectorAll('[data-order-line]');
            if (lines.length === 1) {
                lines[0].querySelectorAll('select').forEach((field) => {
                    field.selectedIndex = 0;
                });
                lines[0].querySelectorAll('input').forEach((field) => {
                    field.value = field.hasAttribute('data-quantity') ? 1 : '';
                });
            } else {
                removeButton.closest('[data-order-line]').remove();
            }
            reindexLines();
            calculateOrder();
        });
        linesContainer.addEventListener('input', calculateOrder);
        linesContainer.addEventListener('change', calculateOrder);
        typeSelect.addEventListener('change', syncOrderType);
        syncOrderType();
        orderForm.querySelector('[data-picker-search]')?.addEventListener('input', (event) => {
            const query = event.target.value
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLocaleLowerCase('es')
                .trim();
            let visible = 0;
            cards.forEach((card) => {
                const name = card.dataset.pickerName
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .toLocaleLowerCase('es');
                card.hidden = !name.includes(query);
                if (!card.hidden) visible++;
            });
            orderForm.querySelector('[data-picker-status]').textContent = visible
                ? ''
                : 'No se encontraron productos.';
        });
        cards.forEach((card) =>
            card.addEventListener('click', () => {
                let select = [...linesContainer.querySelectorAll('[data-product-select]')].find(
                    (field) => field.value === card.dataset.pickProduct,
                );
                if (select) {
                    const quantity = select.closest('[data-order-line]').querySelector('[data-quantity]');
                    quantity.value = Math.min(99, Math.max(0, Number(quantity.value) || 0) + 1);
                } else {
                    select = [...linesContainer.querySelectorAll('[data-product-select]')].find(
                        (field) => !field.value,
                    );
                    if (!select) {
                        select = appendLine();
                    }
                    if (!select) {
                        orderForm.querySelector('[data-picker-status]').textContent =
                            'Máximo 30 productos por pedido.';
                        return;
                    }
                    select.value = card.dataset.pickProduct;
                    select.closest('[data-order-line]').querySelector('[data-quantity]').value = 1;
                }
                const quantityInOrder = calculateOrder().get(card.dataset.pickProduct);
                orderForm.querySelector('[data-picker-status]').textContent =
                    `${card.dataset.pickerName}, ${quantityInOrder} en el pedido.`;
            }),
        );
        calculateOrder();
    });
}
