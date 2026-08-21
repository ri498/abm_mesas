/**
 * Tests del puente ISO <-> Date que conecta el panel con Tempus Dominus
 * (`panel.blade.php`).
 *
 * Corre con Node, aparte de PHPUnit:
 *
 *     node --test "src/tests/js/*.test.mjs"
 *
 * Por qué existe: TD trabaja con objetos `DateTime` y el input que maneja
 * guarda el texto `dd/mm/yyyy`, **no** ISO. Todo el resto del panel (la API,
 * `hoyISO()`, los límites del rango) habla ISO, así que estas dos funciones
 * son el único punto de traducción y conviene tenerlas clavadas.
 *
 * Se corre bajo varias zonas de navegador porque la forma "obvia" de
 * escribirlas —`toISOString()` y `new Date('YYYY-MM-DD')`— pasa por UTC y
 * corre el día. Con `toISOString()`, el 20/08 a medianoche en Buenos Aires
 * se guarda como 2026-08-20T03:00Z y devuelve "2026-08-20"… pero el 01/03 a
 * medianoche devuelve "2026-03-01" sólo si el offset es negativo; en
 * Kiritimati (UTC+14) devuelve el día anterior. Estos tests lo detectan.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const PANEL = resolve(dirname(fileURLToPath(import.meta.url)), '../../resources/views/panel.blade.php');

const MARCA_INICIO = '// ==== inicio conversión ISO <-> Date ====';
const MARCA_FIN = '// ==== fin conversión ISO <-> Date ====';

const ZONAS_DE_NAVEGADOR = [
    'America/Argentina/Buenos_Aires',
    'UTC',
    'Europe/Madrid',
    'Pacific/Kiritimati',  // UTC+14: rompe toISOString() para el otro lado
    'America/Los_Angeles',
];

function cargarBloque() {
    const fuente = readFileSync(PANEL, 'utf8');
    const desde = fuente.indexOf(MARCA_INICIO);
    const hasta = fuente.indexOf(MARCA_FIN);

    assert.notEqual(desde, -1, `No se encontró "${MARCA_INICIO}" en panel.blade.php`);
    assert.ok(hasta > desde, `No se encontró "${MARCA_FIN}" después del inicio en panel.blade.php`);

    return new Function(`${fuente.slice(desde, hasta)}; return { fechaAISO, isoAFecha };`)();
}

function paraCadaZona(nombre, fn) {
    ZONAS_DE_NAVEGADOR.forEach(zona => {
        test(`${nombre} [navegador en ${zona}]`, () => {
            const previo = process.env.TZ;
            process.env.TZ = zona;
            try {
                fn(cargarBloque());
            } finally {
                process.env.TZ = previo;
            }
        });
    });
}

const FECHAS = ['2026-08-20', '2026-01-01', '2026-03-01', '2026-12-31', '2028-02-29'];

paraCadaZona('ida y vuelta ISO -> Date -> ISO no corre el día', ({ fechaAISO, isoAFecha }) => {
    FECHAS.forEach(iso => {
        assert.equal(fechaAISO(isoAFecha(iso)), iso, `se corrió el día en ${iso}`);
    });
});

paraCadaZona('isoAFecha construye la medianoche local, no UTC', ({ isoAFecha }) => {
    const d = isoAFecha('2026-08-20');

    assert.equal(d.getFullYear(), 2026);
    assert.equal(d.getMonth(), 7); // agosto = 7
    assert.equal(d.getDate(), 20);
    assert.equal(d.getHours(), 0);
});

paraCadaZona('isoAFecha acepta un datetime y se queda con la fecha', ({ fechaAISO, isoAFecha }) => {
    assert.equal(fechaAISO(isoAFecha('2026-08-20 20:00:00')), '2026-08-20');
});

paraCadaZona('isoAFecha devuelve null si no reconoce el valor', ({ isoAFecha }) => {
    [null, undefined, '', 'cualquier cosa', '20/08/2026'].forEach(v => {
        assert.equal(isoAFecha(v), null, `esperaba null para ${JSON.stringify(v)}`);
    });
});

paraCadaZona('fechaAISO tolera vacío/inválido sin romper el render', ({ fechaAISO }) => {
    assert.equal(fechaAISO(null), '');
    assert.equal(fechaAISO(undefined), '');
    assert.equal(fechaAISO(new Date('cualquier cosa')), ''); // Invalid Date
});

paraCadaZona('fechaAISO rellena con ceros a la izquierda', ({ fechaAISO }) => {
    assert.equal(fechaAISO(new Date(2026, 0, 5)), '2026-01-05');
});

paraCadaZona('sobrevive al cambio de horario de verano', ({ fechaAISO, isoAFecha }) => {
    // En Madrid el DST arranca el 29/03/2026 y en Los Ángeles el 08/03/2026:
    // esos días la medianoche local puede no existir o duplicarse.
    ['2026-03-29', '2026-03-08', '2026-10-25', '2026-11-01'].forEach(iso => {
        assert.equal(fechaAISO(isoAFecha(iso)), iso, `se corrió el día en ${iso}`);
    });
});
