/**
 * Tests de la grilla del calendario del selector de reserva
 * (`panel.blade.php`, pestaña "Reservar" y modal de editar).
 *
 * Corre con Node, aparte de PHPUnit:
 *
 *     node --test "src/tests/js/*.test.mjs"
 *
 * Mismo criterio que los otros tests de `tests/js`:
 *
 * 1. **Extrae los bloques reales del .blade** en vez de copiarlos acá. Son
 *    dos: la grilla (`==== inicio/fin grilla del calendario ====`) y la
 *    conversión ISO, de la que depende para armar la fecha de cada celda.
 *
 * 2. **Repite todo bajo varias zonas horarias de navegador.** Un calendario
 *    es justo donde pegan los bugs de zona: `new Date('YYYY-MM-DD')` se
 *    parsea como UTC y corre un día para atrás al oeste de Greenwich, y
 *    `toISOString()` hace lo propio para el este. El día 1 tiene que caer en
 *    el mismo casillero en cualquier navegador.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const PANEL = resolve(dirname(fileURLToPath(import.meta.url)), '../../resources/views/panel.blade.php');

const BLOQUES = [
    ['// ==== inicio conversión ISO <-> Date ====', '// ==== fin conversión ISO <-> Date ===='],
    ['// ==== inicio grilla del calendario ====', '// ==== fin grilla del calendario ===='],
];

const ZONAS_DE_NAVEGADOR = [
    'America/Argentina/Buenos_Aires',
    'UTC',
    'Europe/Madrid',
    'Pacific/Kiritimati',  // UTC+14, el extremo
    'America/Los_Angeles', // el que más corre las fechas para atrás
];

function cargarBloques() {
    const fuente = readFileSync(PANEL, 'utf8');

    const codigo = BLOQUES.map(([marcaInicio, marcaFin]) => {
        const desde = fuente.indexOf(marcaInicio);
        const hasta = fuente.indexOf(marcaFin);

        assert.notEqual(desde, -1, `No se encontró "${marcaInicio}" en panel.blade.php`);
        assert.ok(hasta > desde, `No se encontró "${marcaFin}" después del inicio en panel.blade.php`);

        return fuente.slice(desde, hasta);
    }).join('\n');

    return new Function(`${codigo}; return { semanasDelMes, mesCorrido, limitesDelMes };`)();
}

/** Corre `fn` con el TZ del "navegador" fijado en `zona`. */
function enZona(zona, fn) {
    const previo = process.env.TZ;
    process.env.TZ = zona;
    try {
        fn(cargarBloques());
    } finally {
        process.env.TZ = previo;
    }
}

function paraCadaZona(nombre, fn) {
    ZONAS_DE_NAVEGADOR.forEach(zona => {
        test(`${nombre} [navegador en ${zona}]`, () => enZona(zona, fn));
    });
}

// ---------------------------------------------------------------------------
// Grilla
// ---------------------------------------------------------------------------

paraCadaZona('la semana arranca el lunes y el día 1 cae en su casillero', ({ semanasDelMes }) => {
    // Agosto de 2026 arranca sábado: los cinco primeros casilleros (lunes a
    // viernes) quedan vacíos.
    const semanas = semanasDelMes(2026, 8);

    assert.deepEqual(semanas[0].slice(0, 5), [null, null, null, null, null]);
    assert.deepEqual(semanas[0][5], { dia: 1, iso: '2026-08-01' });
    assert.deepEqual(semanas[0][6], { dia: 2, iso: '2026-08-02' });
});

paraCadaZona('un mes que arranca lunes no lleva relleno adelante', ({ semanasDelMes }) => {
    // Junio de 2026 arranca lunes.
    assert.deepEqual(semanasDelMes(2026, 6)[0][0], { dia: 1, iso: '2026-06-01' });
});

paraCadaZona('todas las filas tienen 7 celdas y están todos los días del mes', ({ semanasDelMes }) => {
    for (const [anio, mes, dias] of [[2026, 2, 28], [2024, 2, 29], [2026, 8, 31], [2026, 4, 30]]) {
        const semanas = semanasDelMes(anio, mes);

        semanas.forEach(semana => assert.equal(semana.length, 7, `${anio}-${mes}: fila incompleta`));

        const delMes = semanas.flat().filter(celda => celda !== null);
        assert.equal(delMes.length, dias, `${anio}-${mes} tendría que tener ${dias} días`);
        assert.equal(delMes[0].dia, 1);
        assert.equal(delMes[delMes.length - 1].dia, dias);
    }
});

paraCadaZona('el ISO de cada celda es el de su propio día, sin correrse', ({ semanasDelMes }) => {
    // El bug clásico: construir la fecha vía UTC hace que el día 1 se muestre
    // como el último del mes anterior (o al revés, según la zona).
    semanasDelMes(2026, 3).flat().filter(Boolean).forEach(({ dia, iso }) => {
        assert.equal(iso, `2026-03-${String(dia).padStart(2, '0')}`);
    });
});

paraCadaZona('el horario de verano no saltea ni duplica días', ({ semanasDelMes }) => {
    // Noviembre 2026: cambio de hora en Madrid (25/10) ya pasado y en varias
    // zonas de EE.UU. el 1/11. Si las celdas se armaran sumando 24hs, un día
    // de 23 o 25 horas correría toda la grilla.
    const dias = semanasDelMes(2026, 11).flat().filter(Boolean).map(c => c.iso);

    assert.equal(dias.length, 30);
    assert.equal(dias[0], '2026-11-01');
    assert.equal(dias[29], '2026-11-30');
    assert.equal(new Set(dias).size, 30, 'hay días repetidos en la grilla');
});

// ---------------------------------------------------------------------------
// Navegación entre meses
// ---------------------------------------------------------------------------

paraCadaZona('pasar de mes cruza bien el fin de año', ({ mesCorrido }) => {
    assert.deepEqual(mesCorrido(2026, 12, 1), { anio: 2027, mes: 1 });
    assert.deepEqual(mesCorrido(2026, 1, -1), { anio: 2025, mes: 12 });
    assert.deepEqual(mesCorrido(2026, 8, 1), { anio: 2026, mes: 9 });
});

paraCadaZona('los límites del mes son su primer y último día', ({ limitesDelMes }) => {
    assert.deepEqual(limitesDelMes(2026, 8), { desde: '2026-08-01', hasta: '2026-08-31' });
    assert.deepEqual(limitesDelMes(2026, 2), { desde: '2026-02-01', hasta: '2026-02-28' });
    assert.deepEqual(limitesDelMes(2024, 2), { desde: '2024-02-01', hasta: '2024-02-29' });
});
