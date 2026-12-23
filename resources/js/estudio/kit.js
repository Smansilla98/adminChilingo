/**
 * Estudio de batucada: qué se puede tocar y cómo se dispara.
 * Lógica pura (sin DOM ni audio) para poder testearla con node --test.
 */
import { MAPA_SAMPLES, GOLPES, midiDeGolpe } from '../partitura/instruments.js';

/** Los seis tambores del estudio, en el orden en que se ven. */
export const TAMBORES = [
    { id: 'surdo_grave', nombre: 'Fondo grave', corto: 'F. grave', color: '#e86a3c' },
    { id: 'surdo_agudo', nombre: 'Fondo agudo', corto: 'F. agudo', color: '#f0a04b' },
    { id: 'surdo_medio', nombre: 'Surdo medio', corto: 'S. medio', color: '#d1a054' },
    { id: 'redoblante', nombre: 'Redoblante', corto: 'Redo', color: '#5b9ef0' },
    { id: 'repique', nombre: 'Repique', corto: 'Repique', color: '#4a9a86' },
    { id: 'timbal', nombre: 'Timbal bahiano', corto: 'Timbal', color: '#9c8ad1' },
];

/** Nombres de golpe pensados para tocar (no para leer partitura). */
const NOMBRE_GOLPE = {
    nota: 'Golpe',
    acentuado: 'Acento',
    chapa: 'Chapa',
    tapado: 'Tapado',
    agudo: 'Agudo',
    abierto: 'Abierto',
    slap: 'Slap',
    palma: 'Palma',
    presionado: 'Presionado',
    dedo: 'Dedos',
};

/** Teclas por defecto (KeyboardEvent.code: no depende de la distribución del teclado). */
export const TECLAS_DEFAULT = {
    'surdo_grave:nota': 'KeyZ', 'surdo_grave:chapa': 'KeyX', 'surdo_grave:tapado': 'KeyC',
    'surdo_agudo:nota': 'KeyV', 'surdo_agudo:chapa': 'KeyB', 'surdo_agudo:tapado': 'KeyN',
    'surdo_medio:nota': 'KeyM', 'surdo_medio:chapa': 'Comma', 'surdo_medio:tapado': 'Period',
    'redoblante:nota': 'KeyA', 'redoblante:acentuado': 'KeyS', 'redoblante:chapa': 'KeyD', 'redoblante:agudo': 'KeyF',
    'repique:nota': 'KeyG', 'repique:acentuado': 'KeyH', 'repique:chapa': 'KeyJ', 'repique:agudo': 'KeyK',
    'timbal:abierto': 'KeyQ', 'timbal:slap': 'KeyW', 'timbal:palma': 'KeyE', 'timbal:presionado': 'KeyR', 'timbal:dedo': 'KeyT',
};

export function padId(instId, stroke) {
    return `${instId}:${stroke}`;
}

export function partirPad(id) {
    const [instId, stroke] = String(id).split(':');
    return { instId, stroke };
}

/** Todos los pads: un golpe con sonido grabado por tambor. */
export function pads() {
    return TAMBORES.flatMap((t) => (MAPA_SAMPLES[t.id] || []).map((stroke) => ({
        id: padId(t.id, stroke),
        instId: t.id,
        stroke,
        tambor: t.nombre,
        golpe: NOMBRE_GOLPE[stroke] || GOLPES[stroke]?.label || stroke,
        color: t.color,
    })));
}

export function esPad(id) {
    return pads().some((p) => p.id === id);
}

/** Texto corto de una tecla: KeyZ → Z, Comma → «,». */
export function etiquetaTecla(code) {
    if (!code) return '';
    if (code.startsWith('Key')) return code.slice(3);
    if (code.startsWith('Digit')) return code.slice(5);
    return { Comma: ',', Period: '.', Semicolon: 'Ñ', Slash: '-', Space: 'Espacio', BracketLeft: '´', BracketRight: '+', Quote: '{', Backslash: '}' }[code] || code;
}

/** Nombre de nota MIDI (36 → C1, convención de las baterías electrónicas). */
export function nombreNota(n) {
    const nombres = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'];
    return `${nombres[n % 12]}${Math.floor(n / 12) - 2}`;
}

/**
 * Mapa General MIDI de las baterías electrónicas (Donner, Alesis, Roland, Yamaha, Medeli…).
 * El bombo va al fondo grave, los toms a los fondos y al repique, el redoblante al redoblante
 * y los platos al timbal, que es el que tiene más golpes distintos.
 */
const MAPA_GM = {
    36: 'surdo_grave:nota', 35: 'surdo_grave:nota',
    44: 'surdo_grave:tapado',
    43: 'surdo_medio:nota', 58: 'surdo_medio:chapa', 41: 'surdo_medio:nota',
    45: 'surdo_agudo:nota', 47: 'surdo_agudo:chapa',
    48: 'repique:nota', 50: 'repique:chapa',
    42: 'repique:acentuado', 46: 'repique:agudo', 26: 'repique:agudo', 22: 'repique:acentuado',
    38: 'redoblante:nota', 40: 'redoblante:acentuado', 37: 'redoblante:chapa', 39: 'timbal:palma',
    51: 'timbal:abierto', 59: 'timbal:dedo', 53: 'timbal:slap',
    49: 'timbal:slap', 55: 'timbal:presionado', 57: 'redoblante:agudo',
    52: 'surdo_medio:tapado', 54: 'surdo_grave:chapa', 56: 'surdo_agudo:tapado',
};

/** Mismo mapa que usa la exportación MIDI de las partituras: exportar → tocar → importar coincide. */
function mapaChilinga() {
    const out = {};
    pads().forEach((p) => {
        const n = midiDeGolpe(p.instId, p.stroke);
        if (out[n] === undefined) out[n] = p.id;
    });
    return out;
}

export const PRESETS_MIDI = {
    gm: { nombre: 'Batería electrónica (General MIDI)', mapa: () => ({ ...MAPA_GM }) },
    chilinga: { nombre: 'Chilinga (igual que el MIDI de las partituras)', mapa: mapaChilinga },
};

/** Una nota dispara un solo pad; un pad puede tener varias notas (p. ej. parche y aro). */
export function asignarNota(mapa, nota, id) {
    const out = { ...mapa };
    out[nota] = id;
    return out;
}

export function quitarNotasDe(mapa, id) {
    return Object.fromEntries(Object.entries(mapa).filter(([, v]) => v !== id));
}

export function notasDe(mapa, id) {
    return Object.entries(mapa).filter(([, v]) => v === id).map(([n]) => Number(n)).sort((a, b) => a - b);
}

/** Valida un mapa importado: notas 0–127 hacia pads que existen. */
export function limpiarMapa(raw) {
    const out = {};
    if (!raw || typeof raw !== 'object') return out;
    Object.entries(raw).forEach(([n, id]) => {
        const nota = Number(n);
        if (Number.isInteger(nota) && nota >= 0 && nota <= 127 && esPad(id)) out[nota] = id;
    });
    return out;
}

/**
 * Velocidad MIDI → intensidad 0..1.
 * - lineal: tal cual.
 * - suave: los golpes flojos suenan más (pads duros o poco sensibles).
 * - dura: hay que pegar fuerte para que suene fuerte.
 * Por debajo del umbral se ignora (evita el «crosstalk» entre pads).
 */
export const CURVAS = { lineal: 1, suave: 0.6, dura: 1.6 };

export function intensidad(vel, curva = 'lineal', umbral = 0) {
    const v = Math.max(0, Math.min(127, Number(vel) || 0));
    if (v <= umbral) return 0;
    const exp = CURVAS[curva] ?? 1;
    return Math.max(0.05, (v / 127) ** exp);
}

/**
 * Kits: el mismo set de sonidos grabados en la escuela, con afinación y sala distintas.
 * Cada kit se aplica sobre el mezclador; después se puede retocar a mano.
 */
export const KITS = {
    ensayo: {
        nombre: 'Ensayo (sala chica)',
        reverb: { tamaño: 1.2, envio: 0.12 }, afinacion: 0, eq: { grave: 0, medio: 0, agudo: 0 }, comp: false,
    },
    calle: {
        nombre: 'Calle (al aire libre)',
        reverb: { tamaño: 0.6, envio: 0.04 }, afinacion: 0, eq: { grave: 2, medio: -1, agudo: 2 }, comp: true,
    },
    escenario: {
        nombre: 'Escenario (sala grande)',
        reverb: { tamaño: 2.8, envio: 0.28 }, afinacion: 0, eq: { grave: 3, medio: 0, agudo: 1 }, comp: true,
    },
    seco: {
        nombre: 'Seco (para grabar)',
        reverb: { tamaño: 1.0, envio: 0 }, afinacion: 0, eq: { grave: 0, medio: 0, agudo: 0 }, comp: false,
    },
    agudo: {
        nombre: 'Parches tensos (+2 st)',
        reverb: { tamaño: 1.2, envio: 0.1 }, afinacion: 2, eq: { grave: -1, medio: 1, agudo: 2 }, comp: false,
    },
    grave: {
        nombre: 'Parches flojos (−2 st)',
        reverb: { tamaño: 1.6, envio: 0.14 }, afinacion: -2, eq: { grave: 3, medio: -1, agudo: -1 }, comp: true,
    },
};

/** Canal del mezclador con los valores neutros. */
export function canalDefault(instId) {
    const vol = { surdo_grave: 0.9, surdo_agudo: 0.8, surdo_medio: 0.8, redoblante: 0.85, repique: 0.85, timbal: 0.85 }[instId] ?? 0.85;
    const pan = { surdo_grave: 0, surdo_agudo: -0.25, surdo_medio: 0.25, redoblante: -0.35, repique: 0.35, timbal: 0.15 }[instId] ?? 0;
    return { vol, pan, mute: false, solo: false, afinacion: 0, eq: { grave: 0, medio: 0, agudo: 0 }, comp: false, reverb: 0.12 };
}

export function mezclaDefault() {
    return {
        canales: Object.fromEntries(TAMBORES.map((t) => [t.id, canalDefault(t.id)])),
        master: 0.8,
        musica: 0.8,
        toque: 0.7,
        metronomo: 0.6,
        reverbTamaño: 1.2,
        compGeneral: true,
    };
}

/** Aplica un kit sobre la mezcla (sin tocar volúmenes, paneo, mute ni solo). */
export function aplicarKit(mezcla, kitId) {
    const kit = KITS[kitId];
    if (!kit) return mezcla;
    const canales = {};
    Object.entries(mezcla.canales).forEach(([id, c]) => {
        canales[id] = { ...c, afinacion: kit.afinacion, eq: { ...kit.eq }, comp: kit.comp, reverb: kit.reverb.envio };
    });
    return { ...mezcla, canales, reverbTamaño: kit.reverb.tamaño };
}

/** ¿Suena este canal, con los solos activos? */
export function audible(mezcla, instId) {
    const c = mezcla.canales[instId];
    if (!c || c.mute) return false;
    const haySolo = Object.values(mezcla.canales).some((x) => x.solo);
    return !haySolo || c.solo;
}

/** Semitonos → playbackRate. */
export function rateDe(semitonos) {
    return 2 ** ((Number(semitonos) || 0) / 12);
}

/** Compases del metrónomo: pulsos y si el pulso es de negra o de negra con punto. */
export const COMPASES = {
    '2/4': { pulsos: 2, sub: 2, nombre: '2/4' },
    '3/4': { pulsos: 3, sub: 2, nombre: '3/4' },
    '4/4': { pulsos: 4, sub: 2, nombre: '4/4' },
    '6/8': { pulsos: 2, sub: 3, nombre: '6/8' },
    '12/8': { pulsos: 4, sub: 3, nombre: '12/8' },
};

/**
 * Clicks de un compás: segundos desde el inicio, si es el primero (acento) y si es subdivisión.
 * @param {number} bpm pulsos por minuto
 * @param {string} compas clave de COMPASES
 * @param {boolean} subdividir sonar también las subdivisiones
 */
export function clicksDeCompas(bpm, compas = '4/4', subdividir = false) {
    const c = COMPASES[compas] || COMPASES['4/4'];
    const pulso = 60 / bpm;
    const out = [];
    for (let p = 0; p < c.pulsos; p++) {
        out.push({ t: p * pulso, fuerte: p === 0, sub: false });
        if (subdividir) {
            for (let s = 1; s < c.sub; s++) out.push({ t: p * pulso + (s * pulso) / c.sub, fuerte: false, sub: true });
        }
    }
    return { clicks: out, duracion: c.pulsos * pulso };
}

/**
 * Desvío de un golpe respecto de la grilla del metrónomo, en milisegundos.
 * Negativo = adelantado, positivo = atrasado. La grilla es la subdivisión del compás.
 */
export function desvioMs(tGolpe, tInicio, bpm, compas = '4/4') {
    const c = COMPASES[compas] || COMPASES['4/4'];
    const paso = 60 / bpm / c.sub;
    const rel = tGolpe - tInicio;
    const k = Math.round(rel / paso);
    return Math.round((rel - k * paso) * 1000);
}

/** Resumen de precisión de los últimos golpes: promedio, dispersión y % dentro de ±tolerancia. */
export function resumenPrecision(desvios, tolerancia = 30) {
    if (!desvios.length) return { n: 0, promedio: 0, dispersion: 0, enTiempo: 0 };
    const n = desvios.length;
    const promedio = desvios.reduce((a, b) => a + b, 0) / n;
    const dispersion = Math.sqrt(desvios.reduce((a, b) => a + (b - promedio) ** 2, 0) / n);
    const enTiempo = desvios.filter((d) => Math.abs(d) <= tolerancia).length / n;
    return { n, promedio: Math.round(promedio), dispersion: Math.round(dispersion), enTiempo: Math.round(enTiempo * 100) };
}

/** A–B: normaliza el tramo a repetir (A < B, al menos medio segundo). */
export function tramo(a, b, duracion) {
    if (a == null || b == null) return null;
    let x = Math.max(0, Math.min(a, b));
    let y = Math.min(duracion || Infinity, Math.max(a, b));
    if (y - x < 0.5) return null;
    return { a: x, b: y };
}

/** Formato m:ss para el reproductor. */
export function mmss(seg) {
    const s = Math.max(0, Math.floor(Number(seg) || 0));
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}
