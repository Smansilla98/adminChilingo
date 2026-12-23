/**
 * Escritura simple de partituras en el estudio (matriz tambor × pulso).
 * Lógica pura sobre el modelo de partituras: lo que se escribe acá es la misma partitura
 * que abre el editor completo, el visor y la app.
 */
import { TPQ, ticksDeCompas, crearPartitura, crearCompas, clonar, ops, ticksDeNota } from '../partitura/model.js';
import { ponerGolpe, quitarGolpe, celdasDeVoz, pasosPorCompas, etiquetasDePasos } from '../partitura/grilla.js';
import { MAPA_SAMPLES } from '../partitura/instruments.js';
import { TAMBORES } from './kit.js';

/** Letras de cada golpe en la matriz (como en el cuadernillo y las planillas de la escuela). */
export const LETRA = {
    nota: 'G', acentuado: '>G', chapa: 'C', tapado: 'T', agudo: 'Ag', abierto: 'A', slap: 'S',
    palma: 'P', presionado: 'Pr', dedo: 'De', fantasma: '(g)', flam: 'Fl',
};

export const NOMBRE = {
    nota: 'Golpe', acentuado: 'Acento', chapa: 'Chapa', tapado: 'Tapado', agudo: 'Agudo', abierto: 'Abierto',
    slap: 'Slap', palma: 'Palma', presionado: 'Presionado', dedo: 'Dedos', fantasma: 'Fantasma', flam: 'Flam',
};

/** Nombres de parte que se usan en la escuela. */
export const PARTES = ['Llamada', 'Base', 'Corte 1', 'Corte 2', 'Corte 3', 'Corte 4', 'Llamada final'];

export const COMPASES_ESCRITURA = ['2/4', '3/4', '4/4', '6/8', '12/8'];

/** Golpes para escribir en cada tambor: los grabados, más acento y fantasma. */
export function golpesEscribibles(instId) {
    const base = MAPA_SAMPLES[instId] || ['nota'];
    const out = [...base];
    if (!out.includes('acentuado')) out.splice(1, 0, 'acentuado');
    out.push('fantasma');
    return out;
}

export function esCompuesto(ts) {
    return ts.den === 8 && ts.num % 3 === 0;
}

/** Ticks de un pulso: negra en compases simples, negra con puntillo en 6/8 y 12/8. */
export function ticksDePulso(ts) {
    return esCompuesto(ts) ? (TPQ * 3) / 2 : Math.round((TPQ * 4) / ts.den);
}

/** Resoluciones de la matriz para el compás: lo que la escuela usa en cada caso. */
export function resoluciones(ts) {
    if (esCompuesto(ts)) {
        return [
            { id: '8', ticks: TPQ / 2, nombre: 'Corcheas (1 2 3 · 4 5 6)' },
            { id: '16', ticks: TPQ / 4, nombre: 'Semicorcheas' },
        ];
    }
    return [
        { id: '8', ticks: TPQ / 2, nombre: 'Corcheas' },
        { id: '16', ticks: TPQ / 4, nombre: 'Semicorcheas' },
    ];
}

export function pasoDe(ts, id) {
    const r = resoluciones(ts);
    return (r.find((x) => x.id === String(id)) || r[r.length - 1]).ticks;
}

export { pasosPorCompas, etiquetasDePasos };

/**
 * Figuras rápidas: pasos del compás donde va un golpe.
 * @param {'pulsos'|'corcheas'|'semicorcheas'|'contratiempo'|'sincopa'} tipo
 */
export function figuraRapida(tipo, ts, paso) {
    const cap = ticksDeCompas(ts);
    const pulso = ticksDePulso(ts);
    const ticks = [];
    if (tipo === 'pulsos') for (let t = 0; t < cap; t += pulso) ticks.push(t);
    else if (tipo === 'corcheas') for (let t = 0; t < cap; t += TPQ / 2) ticks.push(t);
    else if (tipo === 'semicorcheas') for (let t = 0; t < cap; t += TPQ / 4) ticks.push(t);
    else if (tipo === 'contratiempo') {
        // Simple: el «y» de cada pulso. Compuesto: las dos corcheas que siguen al pulso.
        for (let t = 0; t < cap; t += pulso) {
            if (esCompuesto(ts)) ticks.push(t + TPQ / 2, t + TPQ);
            else ticks.push(t + pulso / 2);
        }
    } else if (tipo === 'sincopa') {
        // Semicorchea – corchea – semicorchea en cada negra (simple); en compuesto, 1 · 3 de cada pulso.
        for (let t = 0; t < cap; t += pulso) {
            if (esCompuesto(ts)) ticks.push(t, t + TPQ);
            else ticks.push(t, t + TPQ / 4, t + (3 * TPQ) / 4);
        }
    }
    return [...new Set(ticks.filter((t) => t < cap && t % paso === 0).map((t) => t / paso))];
}

/** Partitura nueva del estudio: los seis tambores, una parte «Base» de 2 compases. */
export function partituraNueva({ titulo = 'Ritmo nuevo', compas = '4/4', tempo = 100 } = {}) {
    const score = crearPartitura({ title: titulo, instrumentos: TAMBORES.map((t) => t.id) });
    const [num, den] = compas.split('/').map(Number);
    score.tempo = tempo;
    score.sections = [{ ...score.sections[1], name: 'Base' }];
    ops.setCompasMetrico(score, num, den);
    score.sections[0].measures = [crearCompas(score.instruments.map((i) => i.id), score.timeSignature), crearCompas(score.instruments.map((i) => i.id), score.timeSignature)];
    return score;
}

/** Lista plana de compases: [{ sectionIdx, measureIdx, n }]. */
export function compasesPlanos(score) {
    const out = [];
    let n = 1;
    score.sections.forEach((s, si) => s.measures.forEach((m, mi) => out.push({ sectionIdx: si, measureIdx: mi, n: n++ })));
    return out;
}

function vozDe(score, si, mi, instId) {
    const m = score.sections[si]?.measures[mi];
    if (!m) return null;
    if (!m.voces[instId]) return null;
    return m.voces[instId];
}

/** Índice de la nota que empieza en el paso k (o -1). */
function notaEnPaso(voz, k, paso) {
    let t = 0;
    for (let i = 0; i < voz.length; i++) {
        if (t === k * paso) return voz[i].rest ? -1 : i;
        if (t > k * paso) return -1;
        t += ticksDeNota(voz[i]);
    }
    return -1;
}

/**
 * Mano que sigue: la contraria del golpe anterior del mismo tambor (en el compás o los anteriores).
 * Arranca con derecha.
 */
export function manoAuto(score, si, mi, instId, k, paso) {
    const planos = compasesPlanos(score);
    const idx = planos.findIndex((p) => p.sectionIdx === si && p.measureIdx === mi);
    for (let j = idx; j >= 0 && j >= idx - 4; j--) {
        const p = planos[j];
        const voz = vozDe(score, p.sectionIdx, p.measureIdx, instId) || [];
        const cap = ticksDeCompas(score.timeSignature);
        const celdas = celdasDeVoz(voz, cap, paso);
        const hasta = j === idx ? k - 1 : celdas.length - 1;
        for (let x = hasta; x >= 0; x--) {
            const c = celdas[x];
            if (c?.tipo === 'golpe') return c.nota.digitacion === 'D' ? 'I' : c.nota.digitacion === 'I' ? 'D' : 'D';
        }
    }
    return 'D';
}

/**
 * Escribe un golpe en (parte, compás, tambor, paso). `mano`: 'D' | 'I' | null.
 * Devuelve la partitura nueva o null si el paso no se puede editar acá (tresillos).
 */
export function escribir(score, { sectionIdx, measureIdx, instId, k, paso, stroke, mano = null, vel = null }) {
    const voz = vozDe(score, sectionIdx, measureIdx, instId);
    if (!voz) return null;
    const nueva = ponerGolpe(voz, k, paso, instId, { stroke, ...(vel ? { vel } : {}) });
    if (!nueva) return null;
    const i = notaEnPaso(nueva, k, paso);
    if (i >= 0) nueva[i] = { ...nueva[i], digitacion: mano === 'D' || mano === 'I' ? mano : null };
    const out = clonar(score);
    out.sections[sectionIdx].measures[measureIdx].voces[instId] = nueva;
    return out;
}

export function borrar(score, { sectionIdx, measureIdx, instId, k, paso }) {
    const voz = vozDe(score, sectionIdx, measureIdx, instId);
    if (!voz) return null;
    const nueva = quitarGolpe(voz, k, paso);
    if (!nueva) return null;
    const out = clonar(score);
    out.sections[sectionIdx].measures[measureIdx].voces[instId] = nueva;
    return out;
}

/** Celda de la matriz: { tipo, stroke, mano }. */
export function celdas(score, sectionIdx, measureIdx, instId, paso) {
    const voz = vozDe(score, sectionIdx, measureIdx, instId) || [];
    return celdasDeVoz(voz, ticksDeCompas(score.timeSignature), paso).map((c) => ({
        tipo: c.tipo,
        stroke: c.nota && !c.nota.rest ? c.nota.stroke : null,
        mano: c.nota?.digitacion || null,
    }));
}

/** Rellena un compás de un tambor con una figura rápida (reemplaza lo que había). */
export function aplicarFigura(score, { sectionIdx, measureIdx, instId, paso, tipo, stroke, manos = 'auto' }) {
    let out = clonar(score);
    ops.limpiarCompas(out, { sectionIdx, measureIdx, instId });
    let mano = 'D';
    figuraRapida(tipo, out.timeSignature, paso).forEach((k) => {
        const m = manos === 'auto' ? mano : manos;
        out = escribir(out, { sectionIdx, measureIdx, instId, k, paso, stroke, mano: m }) || out;
        mano = mano === 'D' ? 'I' : 'D';
    });
    return out;
}

/** Invierte D ↔ I en un compás de un tambor. */
export function invertirManos(score, { sectionIdx, measureIdx, instId }) {
    const out = clonar(score);
    const voz = out.sections[sectionIdx]?.measures[measureIdx]?.voces[instId];
    if (!voz) return score;
    out.sections[sectionIdx].measures[measureIdx].voces[instId] = voz.map((n) => (n.rest || !n.digitacion ? n : { ...n, digitacion: n.digitacion === 'D' ? 'I' : 'D' }));
    return out;
}

export function duplicarCompas(score, { sectionIdx, measureIdx }) {
    const out = clonar(score);
    const sec = out.sections[sectionIdx];
    if (!sec || sec.measures.length >= 64) return score;
    const copia = clonar(sec.measures[measureIdx]);
    copia.id = `m${Math.random().toString(36).slice(2, 9)}`;
    sec.measures.splice(measureIdx + 1, 0, copia);
    return out;
}

export function limpiarCompasTodo(score, { sectionIdx, measureIdx }) {
    const out = clonar(score);
    out.instruments.forEach((i) => ops.limpiarCompas(out, { sectionIdx, measureIdx, instId: i.id }));
    return out;
}

/**
 * Lo que se toca en vivo, a la grilla: tiempo musical (s desde el inicio del primer compás)
 * → compás y paso más cercano. Si cae pasado el último paso, va al primero del compás siguiente
 * (y del final vuelve al principio, como el loop).
 * @param {{ sectionIdx:number, measureIdx:number, musicalSec:number, duration:number }[]} inicios
 */
export function cuantizar(musicalSec, inicios, cap, paso) {
    if (!inicios.length || musicalSec < -0.5) return null;
    let i = 0;
    for (let j = 0; j < inicios.length; j++) if (musicalSec >= inicios[j].musicalSec) i = j;
    const m = inicios[i];
    const tick = Math.max(0, ((musicalSec - m.musicalSec) / m.duration) * cap);
    let k = Math.round(tick / paso);
    const n = Math.floor(cap / paso);
    if (k >= n) {
        k = 0;
        i = (i + 1) % inicios.length;
    }
    return { sectionIdx: inicios[i].sectionIdx, measureIdx: inicios[i].measureIdx, k };
}

/** Clave estable para el borrador local de lo que se está escribiendo. */
export function claveBorrador(destino) {
    if (!destino) return 'chilinga-estudio-borrador:nuevo';
    return `chilinga-estudio-borrador:${destino.tipo}:${destino.slug || 'nuevo'}`;
}
