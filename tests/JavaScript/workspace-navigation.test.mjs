import test from 'node:test';
import assert from 'node:assert/strict';
import { panelUrl, normalClick, formSignature } from '../../resources/js/workspace-navigation.js';

const current = 'http://localhost:8000/dashboard';
const allowed = new Set(['/dashboard', '/menu', '/mesas']);
test('solo navega por GET hacia las vistas internas autorizadas; no exportación, archivos o login', () => {
    assert.equal(
        panelUrl('/menu?editar=1#registro', current, allowed).href,
        'http://localhost:8000/menu?editar=1#registro',
    );
    for (const url of [
        'https://otro.test/menu',
        'http://usuario:secreto@localhost:8000/menu',
        '/reportes/exportar',
        '/menu/1/imagen',
        '/login',
        '/logout',
        'javascript:alert(1)',
        'mailto:correo@test.local',
    ]) {
        assert.equal(panelUrl(url, current, allowed), null, url);
    }
});
test('conserva Ctrl, Meta, nueva pestaña, botones secundarios y enlaces especiales', () => {
    const anchor = { target: '', hasAttribute: () => false, closest: () => null };
    assert.equal(normalClick({ button: 0 }, anchor), true);
    for (const change of [
        { button: 1 },
        { defaultPrevented: true },
        { ctrlKey: true },
        { metaKey: true },
        { shiftKey: true },
        { altKey: true },
    ]) {
        assert.equal(normalClick({ button: 0, ...change }, anchor), false);
    }
    assert.equal(normalClick({ button: 0 }, { ...anchor, target: '_blank' }), false);
    assert.equal(normalClick({ button: 0 }, { ...anchor, hasAttribute: (n) => n === 'download' }), false);
    assert.equal(normalClick({ button: 0 }, { ...anchor, closest: () => ({}) }), false);
});
test('detecta campos, cantidades y archivos, sin considerar CSRF un cambio del usuario', () => {
    class Data {
        constructor(form) {
            return form;
        }
    }
    const base = [
        ['_token', 'uno'],
        ['nombre', 'Pollo'],
        ['cantidad', '1'],
    ];
    assert.equal(
        formSignature(base, Data),
        formSignature(
            [
                ['_token', 'dos'],
                ['_method', 'PUT'],
                ['nombre', 'Pollo'],
                ['cantidad', '1'],
            ],
            Data,
        ),
    );
    assert.notEqual(
        formSignature(base, Data),
        formSignature(
            [
                ['nombre', 'Pollo'],
                ['cantidad', '2'],
            ],
            Data,
        ),
    );
    assert.notEqual(
        formSignature(base, Data),
        formSignature([...base, ['imagen', { name: 'foto.png', size: 2048, lastModified: 123 }]], Data),
    );
});

test('un selector de imagen vacío es estable aunque el navegador regenere su fecha', () => {
    class Data {
        constructor(form) {
            return form;
        }
    }
    const snapshot = (lastModified) => [
        ['nombre', 'Pollo'],
        ['imagen', { name: '', size: 0, lastModified }],
    ];
    assert.equal(formSignature(snapshot(100), Data), formSignature(snapshot(200), Data));
    const selected = (lastModified) => [
        ['nombre', 'Pollo'],
        ['imagen', { name: 'foto.png', size: 0, lastModified }],
    ];
    assert.notEqual(formSignature(snapshot(100), Data), formSignature(selected(100), Data));
    assert.notEqual(formSignature(selected(100), Data), formSignature(selected(200), Data));
});
