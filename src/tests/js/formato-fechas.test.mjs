/**
 * Tests del formato de fechas del panel (`panel.blade.php`): la API habla ISO
 * y la pantalla muestra dd/mm/yyyy.
 *
 * Corre con Node, aparte de PHPUnit:
 *
 *     node --test "src/tests/js/*.test.mjs"
 *
 * Igual que los otros tests de JS, **extrae el bloque real del .blade** (entre
 * `==== inicio/fin formato de fechas ====`) y lo corre bajo varias zonas
 * horarias de navegador.
 *
 * Lo de las zonas no es de más: la tentación al formatear es hacer
 * `new Date('2026-08-20')`, que se parsea como UTC y muestra 19/08 en
 * cualquier navegador al oeste de Greenwich. Los strings ya vienen en la hora
 * de pared del restaurante, así que el formateo es puro manejo de texto y el
 * resultado tiene que ser idéntico en toda zona. Estos tests lo fijan.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const PANEL = resolve(dirname(fileURLToPath(import.meta.url)), '../../resources/views/panel.blade.php');

const MARCA_INICIO = '// ==== inicio formato de fechas ====';
const MARCA_FIN = '// ==== fin formato de fechas ====';

const ZONAS_DE_NAVEGADOR = [
    'America/Argentina/Buenos_Aires',
    'UTC',
    'Europe/Madrid',
    'Pacific/Kiritimati',  // UTC+14
    'America/Los_Angeles', // el que más corre las fechas para atrás
];

function cargarBloque() {
    const fuente = readFileSync(PANEL, 'utf8');
    const desde = fuente.indexOf(MARCA_INICIO);
    const hasta = fuente.indexOf(MARCA_FIN);

    assert.notEqual(desde, -1, `No se encontró "${MARCA_INICIO}" en panel.blade.php`);
    assert.ok(hasta > desde, `No se encontró "${MARCA_FIN}" después del inicio en panel.blade.php`);

    return new Function(`${fuente.slice(desde, hasta)}; return { formatearFecha, formatearFechaHora };`)();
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

paraCadaZona('formatea una fecha ISO como dd/mm/yyyy', ({ formatearFecha }) => {
    assert.equal(formatearFecha('2026-08-20'), '20/08/2026');
});

paraCadaZona('conserva los ceros a la izquierda', ({ formatearFecha }) => {
    assert.equal(formatearFecha('2026-01-05'), '05/01/2026');
});

paraCadaZona('el día 1 no se corre a la medianoche', ({ formatearFecha }) => {
    // El caso clásico de `new Date('2026-03-01')`: en Buenos Aires muestra
    // 28/02. Acá tiene que dar 01/03 en cualquier zona.
    assert.equal(formatearFecha('2026-03-01'), '01/03/2026');
    assert.equal(formatearFecha('2026-01-01'), '01/01/2026');
});

paraCadaZona('acepta un datetime y se queda con la fecha', ({ formatearFecha }) => {
    assert.equal(formatearFecha('2026-08-20 20:00:00'), '20/08/2026');
});

paraCadaZona('formatea datetime como dd/mm/yyyy HH:MM, sin segundos', ({ formatearFechaHora }) => {
    assert.equal(formatearFechaHora('2026-08-20 20:00:00'), '20/08/2026 20:00');
    assert.equal(formatearFechaHora('2026-08-20 22:30:00'), '20/08/2026 22:30');
});

paraCadaZona('no corre la hora ni cruzando la medianoche', ({ formatearFechaHora }) => {
    // La cola del sábado cae en la fecha del domingo (ver HorarioService):
    // 00:00 tiene que seguir siendo 00:00 del día que dice la API.
    assert.equal(formatearFechaHora('2026-08-23 00:00:00'), '23/08/2026 00:00');
    assert.equal(formatearFechaHora('2026-08-22 23:30:00'), '22/08/2026 23:30');
});

paraCadaZona('acepta el separador "T" del ISO 8601', ({ formatearFechaHora }) => {
    assert.equal(formatearFechaHora('2026-08-20T20:00:00'), '20/08/2026 20:00');
});

paraCadaZona('un datetime sin hora cae al formato de fecha sola', ({ formatearFechaHora }) => {
    assert.equal(formatearFechaHora('2026-08-20'), '20/08/2026');
});

paraCadaZona('devuelve el valor tal cual si no lo reconoce', ({ formatearFecha, formatearFechaHora }) => {
    // Preferimos que un cambio de formato en la API se vea en pantalla antes
    // que mostrar una celda vacía o un "Invalid Date".
    assert.equal(formatearFecha('20/08/2026'), '20/08/2026'); // ya formateada
    assert.equal(formatearFecha('cualquier cosa'), 'cualquier cosa');
    assert.equal(formatearFechaHora('cualquier cosa'), 'cualquier cosa');
});

paraCadaZona('tolera null/undefined sin romper el render', ({ formatearFecha, formatearFechaHora }) => {
    assert.equal(formatearFecha(null), '');
    assert.equal(formatearFecha(undefined), '');
    assert.equal(formatearFechaHora(null), '');
    assert.equal(formatearFechaHora(undefined), '');
});
