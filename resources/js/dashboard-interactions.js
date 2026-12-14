/* GRÁFICO DEL PANEL — alternar ingresos y cantidades y consultar cada día. */

/** Normaliza los valores del gráfico y evita cantidades negativas o inválidas. */
export function chartNumber(value) {
    const number = Number(value);
    return Number.isFinite(number) ? Math.max(0, number) : 0;
}

/** Calcula la altura de cada barra respecto al máximo del período. */
export function chartHeight(value, maximum) {
    return Math.max(
        2,
        Math.min(100, Math.round((chartNumber(value) / Math.max(1, chartNumber(maximum))) * 100)),
    );
}

const initializedCharts = new WeakSet();

/** Conecta los controles de ingresos/cantidades y el detalle de cada día. */
export function initDashboardChart(root) {
    if (!root || initializedCharts.has(root)) return;
    const days = [...root.querySelectorAll('[data-chart-day]')];
    const controls = root.querySelector('[data-chart-controls]');
    if (!days.length || !controls) return;
    initializedCharts.add(root);
    const money = (value, digits = 2) =>
        `Bs ${chartNumber(value).toLocaleString('es-BO', { minimumFractionDigits: digits, maximumFractionDigits: digits })}`;
    const count = (value) => `${chartNumber(value).toLocaleString('es-BO')} pedidos`;
    const insight = root.querySelector('[data-chart-insight]');
    const initialInsight = insight.textContent;
    const describe = (day) => {
        insight.textContent = `${day.dataset.date.split('-').reverse().join('/')} · ${count(day.dataset.cantidad)} cerrados · ${money(day.dataset.total)}. Haz clic para ver el reporte.`;
    };
    controls.hidden = false;
    controls.querySelectorAll('[data-chart-mode]').forEach((button) => {
        button.addEventListener('click', () => {
            const key = button.dataset.chartMode === 'cantidad' ? 'cantidad' : 'total';
            const values = days.map((day) => chartNumber(day.dataset[key]));
            const maximum = Math.max(1, ...values);
            const total = values.reduce((sum, value) => sum + value, 0);
            controls
                .querySelectorAll('[data-chart-mode]')
                .forEach((choice) => choice.setAttribute('aria-pressed', String(choice === button)));
            root.querySelector('[data-chart-total]').textContent =
                key === 'total' ? money(total) : count(total);
            root.querySelector('[data-chart-total-label]').textContent =
                key === 'total' ? 'Importe cerrado · últimos 7 días' : 'Pedidos cerrados · últimos 7 días';
            root.querySelector('[data-weekly-chart]').setAttribute(
                'aria-label',
                key === 'total'
                    ? 'Importes de pedidos cerrados durante los últimos siete días'
                    : 'Cantidad de pedidos cerrados durante los últimos siete días',
            );
            days.forEach((day, index) => {
                day.querySelector('[data-chart-value]').textContent =
                    key === 'total' ? money(values[index], 0) : values[index].toLocaleString('es-BO');
                day.querySelector('.weekly-bar-track > span').style.height =
                    `${chartHeight(values[index], maximum)}%`;
            });
            insight.textContent = initialInsight;
        });
    });
    days.forEach((day) => {
        day.addEventListener('pointerenter', () => describe(day));
        day.addEventListener('focus', () => describe(day));
        day.addEventListener('pointerleave', () => {
            if (root.ownerDocument.activeElement !== day) insight.textContent = initialInsight;
        });
        day.addEventListener('blur', () => {
            insight.textContent = initialInsight;
        });
    });
}

if (typeof document !== 'undefined') {
    const initialize = () => initDashboardChart(document.querySelector('[data-dashboard-chart]'));
    initialize();
    document.addEventListener('soffy:navigated', initialize);
}
