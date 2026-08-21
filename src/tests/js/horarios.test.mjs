/**
 * Tests de la lógica de horarios del panel (`panel.blade.php`).
 *
 * Corre con Node, aparte de PHPUnit:
 *
 *     node --test "src/tests/js/*.test.mjs"
 *
 * Dos cosas que hace a propósito:
 *
 * 1. **Extrae el bloque real del .blade** (entre los marcadores
 *    `==== inicio/fin lógica de horarios ====`) en vez de copiar las
 *    funciones acá. Una copia se desincroniza y el test pasa igual.
 *
 * 2. **Repite todo bajo varias zonas horarias de navegador.** El bug que
 *    motivó estos tests: la antelación de 15' se medía contra el reloj del
 *    navegador y no contra el del restaurante, así que un usuario con el
 *    navegador en UTC veía "No hay horarios disponibles" a las 19:35 de
 *    Argentina (para ese navegador ya eran las 22:35 y se filtraba todo el
 *    día), y uno en Madrid veía horarios ya pasados.
 *
 * La matriz de bordes es la misma que `tests/Unit/HorarioServiceTest.php`:
 * las dos implementaciones tienen que coincidir.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const PANEL = resolve(dirname(fileURLToPath(import.meta.url)), '../../resources/views/panel.blade.php');

const MARCA_INICIO = '// ==== inicio lógica de horarios ====';
const MARCA_FIN = '// ==== fin lógica de horarios ====';

const ZONA_RESTAURANTE = 'America/Argentina/Buenos_Aires';

// Zonas de *navegador* a probar. El resultado tiene que ser idéntico en todas:
// lo único que manda es el reloj del restaurante.
const ZONAS_DE_NAVEGADOR = [
    'America/Argentina/Buenos_Aires', // igual que el restaurante
    'UTC',                            // adelantado 3hs — el caso del bug
    'Europe/Madrid',                  // adelantado 5hs, cruza la medianoche
    'Pacific/Kiritimati',             // UTC+14, el extremo
    'America/Los_Angeles',            // atrasado 4hs
];

/**
 * Carga el bloque de horarios del panel con la zona del restaurante y el
 * instante actual inyectados, para que los tests sean deterministas.
 *
 * @param {string} instanteISO  "ahora" absoluto (con offset explícito)
 */
function cargarPanel(instanteISO) {
    const fuente = readFileSync(PANEL, 'utf8');
    const desde = fuente.indexOf(MARCA_INICIO);
    const hasta = fuente.indexOf(MARCA_FIN);

    assert.notEqual(desde, -1, `No se encontró "${MARCA_INICIO}" en panel.blade.php`);
    assert.ok(hasta > desde, `No se encontró "${MARCA_FIN}" después del inicio en panel.blade.php`);

    const bloque = fuente
        .slice(desde, hasta)
        // Lo único de Blade que hay en el bloque: la zona sale de config().
        .replace("@json(config('app.timezone'))", JSON.stringify(ZONA_RESTAURANTE));

    assert.ok(
        !bloque.includes('@json') && !bloque.includes('{{'),
        'Quedó sintaxis Blade sin resolver en el bloque extraído; revisá el reemplazo.'
    );

    // `new Date()` sin argumentos devuelve el instante fijo; con argumentos se
    // comporta normal (construcción naíf en la zona del proceso = navegador).
    const instante = new Date(instanteISO);
    class DateFijo extends Date {
        constructor(...args) {
            if (args.length === 0) super(instante.getTime());
            else super(...args);
        }
        static now() { return instante.getTime(); }
    }

    return new Function('Date', `${bloque}\n return { slotsPara, ahoraEnElRestaurante, hoyISO, describirSlots, ZONA_RESTAURANTE };`)(DateFijo);
}

function conZonaDeNavegador(zona, fn) {
    const previa = process.env.TZ;
    process.env.TZ = zona;
    try {
        return fn();
    } finally {
        if (previa === undefined) delete process.env.TZ;
        else process.env.TZ = previa;
    }
}

// ---------------------------------------------------------------------------
// Bordes de cada ventana (misma matriz que HorarioServiceTest.php)
// ---------------------------------------------------------------------------

// "Ahora" bien lejos, para que la antelación no filtre nada y se midan solo
// las ventanas. 2026-08-17 es lunes.
const AHORA_LEJANO = '2026-08-17T08:00:00-03:00';

const VENTANAS_ESPERADAS = {
    // Miércoles: 10:00 a 24:00, último inicio 22:00 (termina a medianoche).
    '2026-08-19': ['10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '13:00', '13:30',
        '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00', '17:30',
        '18:00', '18:30', '19:00', '19:30', '20:00', '20:30', '21:00', '21:30', '22:00'],
    // Sábado: 22:00 a 02:00 del domingo (en la fecha del sábado, hasta 23:30).
    '2026-08-22': ['22:00', '22:30', '23:00', '23:30'],
    // Domingo: la cola del sábado (solo 00:00, que termina justo 02:00) + 12:00 a 16:00.
    '2026-08-23': ['00:00', '12:00', '12:30', '13:00', '13:30', '14:00'],
};

for (const [fecha, esperados] of Object.entries(VENTANAS_ESPERADAS)) {
    test(`ventana completa de ${fecha} (igual en toda zona de navegador)`, () => {
        for (const zona of ZONAS_DE_NAVEGADOR) {
            const slots = conZonaDeNavegador(zona, () => cargarPanel(AHORA_LEJANO).slotsPara(fecha));
            assert.deepEqual(slots, esperados, `falló con el navegador en ${zona}`);
        }
    });
}

test('no ofrece horarios de un día ya cerrado', () => {
    for (const zona of ZONAS_DE_NAVEGADOR) {
        // Jueves 23:00: el local cierra a medianoche y ya pasó el último inicio.
        const slots = conZonaDeNavegador(zona, () =>
            cargarPanel('2026-08-20T23:00:00-03:00').slotsPara('2026-08-20'));
        assert.deepEqual(slots, [], `falló con el navegador en ${zona}`);
    }
});

// ---------------------------------------------------------------------------
// Regresión: el caso reportado
// ---------------------------------------------------------------------------

test('a las 19:35 de Argentina todavía se puede reservar para hoy', () => {
    // Exactamente el caso reportado: jueves 19:35 hora de Argentina.
    // Antes del fix, un navegador en UTC (para el que son las 22:35)
    // devolvía [] y el panel mostraba "No hay horarios disponibles".
    const instante = '2026-08-20T19:35:00-03:00';

    for (const zona of ZONAS_DE_NAVEGADOR) {
        const { slotsPara, hoyISO } = conZonaDeNavegador(zona, () => {
            const panel = cargarPanel(instante);
            return { slotsPara: panel.slotsPara('2026-08-20'), hoyISO: panel.hoyISO() };
        });

        assert.deepEqual(slotsPara, ['20:00', '20:30', '21:00', '21:30', '22:00'],
            `con el navegador en ${zona} no se ofrecieron los horarios de hoy`);
        assert.equal(hoyISO, '2026-08-20',
            `con el navegador en ${zona} "hoy" no es el día del restaurante`);
    }
});

test('la antelación mínima de 15 minutos se mide contra el reloj del restaurante', () => {
    for (const zona of ZONAS_DE_NAVEGADOR) {
        // 19:45 → las 20:00 quedan a 15' justos: entra (borde inclusivo).
        const justo = conZonaDeNavegador(zona, () =>
            cargarPanel('2026-08-20T19:45:00-03:00').slotsPara('2026-08-20'));
        assert.ok(justo.includes('20:00'), `con el navegador en ${zona} se perdió el borde de 15'`);

        // 19:46 → faltan 14': ya no.
        const tarde = conZonaDeNavegador(zona, () =>
            cargarPanel('2026-08-20T19:46:00-03:00').slotsPara('2026-08-20'));
        assert.ok(!tarde.includes('20:00'), `con el navegador en ${zona} se ofreció un horario sin antelación`);
    }
});

test('cerca de medianoche "hoy" sigue siendo el día del restaurante', () => {
    // 23:30 en Argentina = 02:30 UTC del día siguiente. Un navegador en UTC
    // (o en Madrid/Kiritimati) no tiene que adelantar el día y bloquear el
    // día en curso con el `min` del input date.
    for (const zona of ZONAS_DE_NAVEGADOR) {
        const hoy = conZonaDeNavegador(zona, () =>
            cargarPanel('2026-08-20T23:30:00-03:00').hoyISO());
        assert.equal(hoy, '2026-08-20', `con el navegador en ${zona} "hoy" se corrió de día`);
    }
});

// ---------------------------------------------------------------------------
// Ayuda que se muestra debajo del <select>
// ---------------------------------------------------------------------------

test('describe los tramos contiguos, separando la cola del sábado', () => {
    const { slotsPara, describirSlots } = cargarPanel(AHORA_LEJANO);
    assert.equal(describirSlots(slotsPara('2026-08-23')), '00:00, 12:00 a 14:00');
    assert.equal(describirSlots(slotsPara('2026-08-22')), '22:00 a 23:30');
});

test('la zona del restaurante sale de config(app.timezone), no está hardcodeada en el JS', () => {
    const fuente = readFileSync(PANEL, 'utf8');
    assert.ok(
        fuente.includes("const ZONA_RESTAURANTE = @json(config('app.timezone'));"),
        'El panel tiene que tomar la zona de la config de Laravel para no desincronizarse del backend.'
    );
});
