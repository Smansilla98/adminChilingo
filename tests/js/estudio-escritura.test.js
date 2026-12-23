/**
 * Escritura de partituras desde el estudio (matriz tambor × pulso).
 * Ejecutar: node --test tests/js/estudio-escritura.test.js
 */
import { describe, it } from 'node:test';
import assert from 'node:assert/strict';
import { TPQ, normalizarPartitura, eventosMusicales } from '../../resources/js/partitura/model.js';
import {
    partituraNueva, escribir, borrar, celdas, manoAuto, figuraRapida, aplicarFigura, invertirManos,
    duplicarCompas, limpiarCompasTodo, cuantizar, pasoDe, golpesEscribibles, compasesPlanos, ticksDePulso,
} from '../../resources/js/estudio/escritura.js';

const SEMI = TPQ / 4;
const pos = (k, instId = 'repique') => ({ sectionIdx: 0, measureIdx: 0, instId, k, paso: SEMI });

describe('partitura nueva', () => {
    it('trae los seis tambores, una parte Base de dos compases y el compás pedido', () => {
        const s = partituraNueva({ titulo: 'Prueba', compas: '6/8', tempo: 110 });
        assert.deepEqual(s.instruments.map((i) => i.id), ['surdo_grave', 'surdo_agudo', 'surdo_medio', 'redoblante', 'repique', 'timbal']);
        assert.equal(s.sections.length, 1);
        assert.equal(s.sections[0].name, 'Base');
        assert.equal(s.sections[0].measures.length, 2);
        assert.deepEqual(s.timeSignature, { num: 6, den: 8 });
        assert.equal(s.tempo, 110);
        assert.ok(normalizarPartitura(s));
    });
});

describe('escribir en la matriz', () => {
    it('pone un golpe con su mano y lo saca', () => {
        let s = partituraNueva();
        s = escribir(s, { ...pos(2), stroke: 'chapa', mano: 'I' });
        const c = celdas(s, 0, 0, 'repique', SEMI);
        assert.equal(c.length, 16);
        assert.deepEqual(c[2], { tipo: 'golpe', stroke: 'chapa', mano: 'I' });
        assert.equal(c[0].tipo, 'vacio');
        s = borrar(s, pos(2));
        assert.equal(celdas(s, 0, 0, 'repique', SEMI)[2].tipo, 'vacio');
    });

    it('lo escrito suena: genera eventos para el motor de audio', () => {
        let s = partituraNueva({ compas: '4/4' });
        s = escribir(s, { ...pos(0, 'surdo_grave'), stroke: 'nota', mano: 'D' });
        s = escribir(s, { ...pos(4, 'surdo_grave'), stroke: 'tapado', mano: 'I' });
        const ev = eventosMusicales(normalizarPartitura(s)).filter((e) => e.instrument === 'surdo_grave');
        assert.deepEqual(ev.map((e) => e.articulation), ['nota', 'tapado']);
    });

    it('no rompe la partitura original (inmutable)', () => {
        const s = partituraNueva();
        escribir(s, { ...pos(1), stroke: 'nota' });
        assert.equal(celdas(s, 0, 0, 'repique', SEMI)[1].tipo, 'vacio');
    });

    it('la mano automática alterna D, I, D… siguiendo los golpes anteriores', () => {
        let s = partituraNueva();
        assert.equal(manoAuto(s, 0, 0, 'repique', 0, SEMI), 'D');
        s = escribir(s, { ...pos(0), stroke: 'nota', mano: 'D' });
        assert.equal(manoAuto(s, 0, 0, 'repique', 3, SEMI), 'I');
        s = escribir(s, { ...pos(3), stroke: 'nota', mano: 'I' });
        assert.equal(manoAuto(s, 0, 0, 'repique', 6, SEMI), 'D');
        // En el compás siguiente sigue la cuenta.
        assert.equal(manoAuto(s, 0, 1, 'repique', 0, SEMI), 'D');
    });

    it('invertir cambia D por I en el compás', () => {
        let s = partituraNueva();
        s = escribir(s, { ...pos(0), stroke: 'nota', mano: 'D' });
        s = invertirManos(s, { sectionIdx: 0, measureIdx: 0, instId: 'repique' });
        assert.equal(celdas(s, 0, 0, 'repique', SEMI)[0].mano, 'I');
    });
});

describe('figuras rápidas', () => {
    it('en 4/4 con semicorcheas', () => {
        const ts = { num: 4, den: 4 };
        assert.deepEqual(figuraRapida('pulsos', ts, SEMI), [0, 4, 8, 12]);
        assert.deepEqual(figuraRapida('corcheas', ts, SEMI), [0, 2, 4, 6, 8, 10, 12, 14]);
        assert.deepEqual(figuraRapida('contratiempo', ts, SEMI), [2, 6, 10, 14]);
        assert.deepEqual(figuraRapida('sincopa', ts, SEMI), [0, 1, 3, 4, 5, 7, 8, 9, 11, 12, 13, 15]);
    });

    it('en 6/8 el pulso es la negra con puntillo', () => {
        const ts = { num: 6, den: 8 };
        const corchea = TPQ / 2;
        assert.equal(ticksDePulso(ts), 72);
        assert.deepEqual(figuraRapida('pulsos', ts, corchea), [0, 3]);
        assert.deepEqual(figuraRapida('corcheas', ts, corchea), [0, 1, 2, 3, 4, 5]);
        assert.deepEqual(figuraRapida('contratiempo', ts, corchea), [1, 2, 4, 5]);
        assert.equal(pasoDe(ts, '8'), corchea);
    });

    it('aplicar una figura reemplaza el compás y alterna manos', () => {
        let s = partituraNueva();
        s = escribir(s, { ...pos(1), stroke: 'chapa' });
        s = aplicarFigura(s, { sectionIdx: 0, measureIdx: 0, instId: 'repique', paso: SEMI, tipo: 'pulsos', stroke: 'nota' });
        const c = celdas(s, 0, 0, 'repique', SEMI);
        assert.equal(c[1].tipo, 'vacio');
        assert.deepEqual([0, 4, 8, 12].map((k) => c[k].mano), ['D', 'I', 'D', 'I']);
    });
});

describe('compases y tocar en vivo', () => {
    it('duplicar y limpiar compases', () => {
        let s = partituraNueva();
        s = escribir(s, { ...pos(0), stroke: 'nota' });
        s = duplicarCompas(s, { sectionIdx: 0, measureIdx: 0 });
        assert.equal(compasesPlanos(s).length, 3);
        assert.equal(celdas(s, 0, 1, 'repique', SEMI)[0].tipo, 'golpe');
        s = limpiarCompasTodo(s, { sectionIdx: 0, measureIdx: 1 });
        assert.equal(celdas(s, 0, 1, 'repique', SEMI)[0].tipo, 'vacio');
    });

    it('cuantiza el golpe al paso más cercano y pasa al compás siguiente', () => {
        // 4/4 a 120: compás de 2 s; semicorchea = 0,125 s.
        const cap = TPQ * 4;
        const inicios = [
            { sectionIdx: 0, measureIdx: 0, musicalSec: 0, duration: 2 },
            { sectionIdx: 0, measureIdx: 1, musicalSec: 2, duration: 2 },
        ];
        assert.deepEqual(cuantizar(0.13, inicios, cap, SEMI), { sectionIdx: 0, measureIdx: 0, k: 1 });
        assert.deepEqual(cuantizar(1.97, inicios, cap, SEMI), { sectionIdx: 0, measureIdx: 1, k: 0 });
        assert.deepEqual(cuantizar(3.98, inicios, cap, SEMI), { sectionIdx: 0, measureIdx: 0, k: 0 });
        assert.equal(cuantizar(-2, inicios, cap, SEMI), null);
    });

    it('cada tambor tiene sus golpes para escribir, con acento y fantasma', () => {
        assert.deepEqual(golpesEscribibles('timbal'), ['abierto', 'acentuado', 'slap', 'palma', 'presionado', 'dedo', 'fantasma']);
        assert.deepEqual(golpesEscribibles('surdo_grave'), ['nota', 'acentuado', 'chapa', 'tapado', 'fantasma']);
    });
});
