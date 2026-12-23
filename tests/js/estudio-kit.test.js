/**
 * Estudio de batucada: pads, teclas, mapas MIDI, mezcla y precisión.
 * Ejecutar: node --test tests/js/estudio-kit.test.js
 */
import { describe, it } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import {
    TAMBORES, TECLAS_DEFAULT, pads, padId, partirPad, etiquetaTecla, nombreNota, PRESETS_MIDI,
    asignarNota, quitarNotasDe, notasDe, limpiarMapa, intensidad, KITS, mezclaDefault, aplicarKit,
    audible, rateDe, clicksDeCompas, desvioMs, resumenPrecision, tramo, mmss,
} from '../../resources/js/estudio/kit.js';
import { nombreArchivoSample } from '../../resources/js/partitura/instruments.js';

const raiz = join(dirname(fileURLToPath(import.meta.url)), '../..');

describe('kit', () => {
    it('tiene los seis tambores de la batucada', () => {
        assert.deepEqual(TAMBORES.map((t) => t.nombre), ['Fondo grave', 'Fondo agudo', 'Surdo medio', 'Redoblante', 'Repique', 'Timbal bahiano']);
    });

    it('cada pad tiene su sonido grabado en public/sounds/perc', () => {
        const ps = pads();
        assert.equal(ps.length, 22);
        ps.forEach((p) => {
            const archivo = join(raiz, 'public/sounds/perc', `${nombreArchivoSample(p.instId, p.stroke)}.wav`);
            assert.ok(existsSync(archivo), `falta ${archivo}`);
        });
    });

    it('cada pad tiene una tecla y no hay teclas repetidas', () => {
        const ids = pads().map((p) => p.id);
        assert.deepEqual(Object.keys(TECLAS_DEFAULT).sort(), [...ids].sort());
        const teclas = Object.values(TECLAS_DEFAULT);
        assert.equal(new Set(teclas).size, teclas.length);
        assert.equal(etiquetaTecla('KeyZ'), 'Z');
        assert.equal(etiquetaTecla('Comma'), ',');
    });

    it('padId y partirPad son inversos', () => {
        assert.deepEqual(partirPad(padId('timbal', 'slap')), { instId: 'timbal', stroke: 'slap' });
    });
});

describe('MIDI', () => {
    it('el mapa General MIDI cubre todos los golpes y el bombo va al fondo grave', () => {
        const mapa = PRESETS_MIDI.gm.mapa();
        const usados = new Set(Object.values(mapa));
        pads().forEach((p) => assert.ok(usados.has(p.id), `${p.id} sin nota GM`));
        assert.equal(mapa[36], 'surdo_grave:nota');
        assert.equal(mapa[38], 'redoblante:nota');
    });

    it('una nota dispara un solo golpe; un golpe puede tener varias notas', () => {
        let m = asignarNota({}, 38, 'redoblante:nota');
        m = asignarNota(m, 40, 'redoblante:nota');
        assert.deepEqual(notasDe(m, 'redoblante:nota'), [38, 40]);
        m = asignarNota(m, 38, 'repique:nota');
        assert.deepEqual(notasDe(m, 'redoblante:nota'), [40]);
        assert.deepEqual(quitarNotasDe(m, 'redoblante:nota'), { 38: 'repique:nota' });
    });

    it('un mapa importado se limpia: notas fuera de rango y golpes inexistentes', () => {
        assert.deepEqual(limpiarMapa({ 36: 'surdo_grave:nota', 200: 'repique:nota', 40: 'agogo:nota', x: 'timbal:slap' }), { 36: 'surdo_grave:nota' });
        assert.deepEqual(limpiarMapa(null), {});
    });

    it('la curva de fuerza respeta el umbral y las curvas', () => {
        assert.equal(intensidad(3, 'lineal', 4), 0);
        assert.equal(intensidad(127, 'lineal'), 1);
        assert.ok(intensidad(40, 'suave') > intensidad(40, 'lineal'));
        assert.ok(intensidad(40, 'dura') < intensidad(40, 'lineal'));
        assert.equal(nombreNota(36), 'C1');
    });
});

describe('mezcla', () => {
    it('un kit cambia afinación, ecualización y sala pero no los volúmenes', () => {
        const base = mezclaDefault();
        base.canales.repique.vol = 0.3;
        base.canales.repique.mute = true;
        const m = aplicarKit(base, 'agudo');
        assert.equal(m.canales.repique.vol, 0.3);
        assert.equal(m.canales.repique.mute, true);
        assert.equal(m.canales.repique.afinacion, KITS.agudo.afinacion);
        assert.equal(m.reverbTamaño, KITS.agudo.reverb.tamaño);
    });

    it('solo y mute deciden qué suena', () => {
        const m = mezclaDefault();
        assert.ok(audible(m, 'timbal'));
        m.canales.repique.solo = true;
        assert.ok(audible(m, 'repique'));
        assert.ok(!audible(m, 'timbal'));
        m.canales.repique.mute = true;
        assert.ok(!audible(m, 'repique'));
    });

    it('afinación: 12 semitonos duplican la velocidad', () => {
        assert.equal(rateDe(12), 2);
        assert.equal(rateDe(0), 1);
    });
});

describe('metrónomo y práctica', () => {
    it('los clicks de 4/4 y 6/8 caen donde corresponde', () => {
        const c44 = clicksDeCompas(120, '4/4');
        assert.equal(c44.clicks.length, 4);
        assert.equal(c44.duracion, 2);
        assert.ok(c44.clicks[0].fuerte && !c44.clicks[1].fuerte);
        const c68 = clicksDeCompas(60, '6/8', true);
        assert.equal(c68.clicks.length, 6);
        assert.equal(c68.clicks.filter((c) => !c.sub).length, 2);
    });

    it('el desvío dice si el golpe fue adelantado o atrasado respecto de la subdivisión', () => {
        // 120 bpm en 4/4: grilla de corcheas = 0,25 s.
        assert.equal(desvioMs(10.26, 10, 120, '4/4'), 10);
        assert.equal(desvioMs(10.49, 10, 120, '4/4'), -10);
        assert.equal(desvioMs(10.5, 10, 120, '4/4'), 0);
    });

    it('el resumen calcula promedio, regularidad y porcentaje a tiempo', () => {
        const r = resumenPrecision([10, -10, 50, 0]);
        assert.equal(r.n, 4);
        assert.equal(r.promedio, 13);
        assert.equal(r.enTiempo, 75);
        assert.deepEqual(resumenPrecision([]), { n: 0, promedio: 0, dispersion: 0, enTiempo: 0 });
    });

    it('el tramo A–B se ordena y exige medio segundo', () => {
        assert.deepEqual(tramo(30, 10, 100), { a: 10, b: 30 });
        assert.equal(tramo(10, 10.2, 100), null);
        assert.deepEqual(tramo(90, 140, 100), { a: 90, b: 100 });
        assert.equal(mmss(125), '2:05');
    });
});
