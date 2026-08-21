/**
 * Tests del conteo de reservas por día que alimenta el gráfico del listado
 * (`panel.blade.php`, pestaña "Listado por fecha").
 *
 * Corre con Node, aparte de PHPUnit:
 *
 *     node --test "src/tests/js/*.test.mjs"
 *
 * Mismo criterio que `horarios.test.mjs`:
 *
 * 1. **Extrae el bloque real del .blade** (entre `==== inicio/fin conteo por
 *    día ====`) en vez de copiar las funciones acá, para que no se
 *    desincronice.
 *
 * 2. **Repite todo bajo varias zonas horarias de navegador.** Armar los días
 *    del rango es exactamente el tipo de código que se rompe con `new
 *    Date('YYYY-MM-DD')` (se parsea como UTC y corre un día para atrás al
 *    oeste de Greenwich). El rango es el que eligió el admin: tiene que dar
 *    los mismos días en cualquier navegador.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const PANEL = resolve(dirname(fileURLToPath(import.meta.url)), '../../resources/views/panel.blade.php');

const MARCA_INICIO = '// ==== inicio conteo por día ====';
const MARCA_FIN = '// ==== fin conteo por día ====';

const ZONAS_DE_NAVEGADOR = [
    'America/Argentina/Buenos_Aires',
    'UTC',
    'Europe/Madrid',
    'Pacific/Kiritimati',  // UTC+14, el extremo
    'America/Los_Angeles', // el que más corre las fechas para atrás
];

function cargarBloque() {
    const fuente = readFileSync(PANEL, 'utf8');
    const desde = fuente.indexOf(MARCA_INICIO);
    const hasta = fuente.indexOf(MARCA_FIN);

    assert.notEqual(desde, -1, `No se encontró "${MARCA_INICIO}" en panel.blade.php`);
    assert.ok(hasta > desde, `No se encontró "${MARCA_FIN}" después del inicio en panel.blade.php`);

    const bloque = fuente.slice(desde, hasta);

    return new Function(`${bloque}; return { diasDelRango, reservasPorDia };`)();
}

/** Corre `fn` con el TZ del "navegador" fijado en `zona`. */
function enZona(zona, fn) {
    const previo = process.env.TZ;
    process.env.TZ = zona;
    try {
        fn(cargarBloque());
    } finally {
        process.env.TZ = previo;
    }
}

function paraCadaZona(nombre, fn) {
    ZONAS_DE_NAVEGADOR.forEach(zona => {
        test(`${nombre} [navegador en ${zona}]`, () => enZona(zona, fn));
    });
}

const reserva = (fecha) => ({ fecha, inicio: `${fecha} 20:00:00` });

paraCadaZona('el rango es inclusivo en ambos extremos', ({ diasDelRango }) => {
    const dias = diasDelRango('2026-08-20', '2026-08-27');

    assert.equal(dias.length, 8);
    assert.equal(dias[0].iso, '2026-08-20');
    assert.equal(dias.at(-1).iso, '2026-08-27');
});

paraCadaZona('un rango de un solo día devuelve ese día', ({ diasDelRango }) => {
    const dias = diasDelRango('2026-08-20', '2026-08-20');

    assert.deepEqual(dias.map(d => d.iso), ['2026-08-20']);
});

paraCadaZona('cruza fin de mes sin saltearse ni repetir días', ({ diasDelRango }) => {
    const dias = diasDelRango('2026-08-30', '2026-09-02');

    assert.deepEqual(dias.map(d => d.iso), ['2026-08-30', '2026-08-31', '2026-09-01', '2026-09-02']);
});

paraCadaZona('cruza el 29 de febrero de un año bisiesto', ({ diasDelRango }) => {
    const dias = diasDelRango('2028-02-27', '2028-03-01');

    assert.deepEqual(dias.map(d => d.iso), ['2028-02-27', '2028-02-28', '2028-02-29', '2028-03-01']);
});

paraCadaZona('el día de la semana de la etiqueta no depende del navegador', ({ diasDelRango }) => {
    // 2026-08-20 es jueves; 2026-08-23, domingo.
    const dias = diasDelRango('2026-08-20', '2026-08-23');

    assert.deepEqual(dias.map(d => d.etiqueta), [
        'jue 20/08', 'vie 21/08', 'sáb 22/08', 'dom 23/08',
    ]);
});

paraCadaZona('cuenta las reservas de cada día', ({ reservasPorDia }) => {
    const dias = reservasPorDia(
        [reserva('2026-08-20'), reserva('2026-08-20'), reserva('2026-08-22')],
        '2026-08-20',
        '2026-08-22'
    );

    assert.deepEqual(dias.map(d => [d.iso, d.cantidad]), [
        ['2026-08-20', 2],
        ['2026-08-21', 0], // el hueco del medio se muestra igual, en cero
        ['2026-08-22', 1],
    ]);
});

paraCadaZona('los días sin reservas valen 0, no se omiten', ({ reservasPorDia }) => {
    const dias = reservasPorDia([], '2026-08-20', '2026-08-22');

    assert.equal(dias.length, 3);
    assert.ok(dias.every(d => d.cantidad === 0));
});

paraCadaZona('ignora reservas fuera del rango', ({ reservasPorDia }) => {
    const dias = reservasPorDia(
        [reserva('2026-08-19'), reserva('2026-08-20'), reserva('2026-08-23')],
        '2026-08-20',
        '2026-08-22'
    );

    assert.deepEqual(dias.map(d => d.cantidad), [1, 0, 0]);
});

paraCadaZona('tolera que la API devuelva fecha con hora', ({ reservasPorDia }) => {
    // MySQL trunca `fecha` a DATE, pero sqlite guarda el datetime completo;
    // el gráfico no debería depender de cuál de los dos está atrás.
    const dias = reservasPorDia(
        [{ fecha: '2026-08-20 00:00:00' }, { fecha: '2026-08-20' }],
        '2026-08-20',
        '2026-08-20'
    );

    assert.deepEqual(dias.map(d => d.cantidad), [2]);
});
