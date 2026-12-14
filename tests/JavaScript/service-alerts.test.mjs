import test from 'node:test';
import assert from 'node:assert/strict';
import { alertLink, validAlerts } from '../../resources/js/service-alerts.js';
const base = 'http://localhost:8000/ordenes-servicio';
const payload = {
    context: '1:1',
    kind: 'ready',
    title: 'Listos',
    count: 1,
    empty_message: 'Sin pendientes',
    all_url: base,
    checked_at: '2026-09-23T12:00:00Z',
    items: [{ id: 1, code: 'P-1', location: 'Mesa 1', url: base + '?ver=1' }],
};
test('los destinos de avisos no permiten origen externo ni protocolos o rutas distintas', () => {
    assert.equal(alertLink(base + '?estado=lista&ver=1', base), base + '?estado=lista&ver=1');
    for (const url of [
        'javascript:alert(1)',
        'https://otro.test/ordenes-servicio',
        'http://usr:pwd@localhost:8000/ordenes-servicio',
        '/usuarios',
        '/logout',
    ])
        assert.equal(alertLink(url, base), null);
});
test('el contenido exige el contexto de usuario/rol correcto y una lista limitada', () => {
    assert.equal(validAlerts(payload, '1:1'), true);
    for (const data of [
        { ...payload, context: '2:1' },
        { ...payload, count: -1 },
        { ...payload, count: 0 },
        { ...payload, count: 1.5 },
        { ...payload, kind: 'admin' },
        { ...payload, items: new Array(7).fill(payload.items[0]) },
        { ...payload, items: [{ id: '1' }] },
    ])
        assert.equal(Boolean(validAlerts(data, '1:1')), false);
    assert.equal(validAlerts({ ...payload, count: 0, items: [] }, '1:1'), true);
});
