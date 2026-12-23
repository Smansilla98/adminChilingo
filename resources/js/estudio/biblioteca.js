/**
 * Biblioteca del estudio, guardada en este navegador (IndexedDB): no pide cuenta ni sube
 * nada al servidor. Canciones (el archivo de audio), playlists y sonidos propios por pad.
 */
const NOMBRE = 'chilinga-estudio';
const VERSION = 1;

let abierta = null;

function abrir() {
    if (abierta) return abierta;
    abierta = new Promise((resolve, reject) => {
        if (typeof indexedDB === 'undefined') {
            reject(new Error('Este navegador no guarda archivos (IndexedDB).'));
            return;
        }
        const req = indexedDB.open(NOMBRE, VERSION);
        req.onupgradeneeded = () => {
            const db = req.result;
            if (!db.objectStoreNames.contains('canciones')) db.createObjectStore('canciones', { keyPath: 'id' });
            if (!db.objectStoreNames.contains('listas')) db.createObjectStore('listas', { keyPath: 'id' });
            if (!db.objectStoreNames.contains('sonidos')) db.createObjectStore('sonidos', { keyPath: 'pad' });
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
    return abierta;
}

async function op(store, modo, fn) {
    const db = await abrir();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(store, modo);
        const req = fn(tx.objectStore(store));
        tx.oncomplete = () => resolve(req?.result);
        tx.onerror = () => reject(tx.error);
        tx.onabort = () => reject(tx.error || new Error('No se pudo guardar (¿falta espacio?).'));
    });
}

export function nuevoId() {
    return Date.now().toString(36) + Math.random().toString(36).slice(2, 7);
}

export const canciones = {
    todas: async () => ((await op('canciones', 'readonly', (s) => s.getAll())) || [])
        .sort((a, b) => (b.favorito - a.favorito) || a.nombre.localeCompare(b.nombre, 'es')),
    una: (id) => op('canciones', 'readonly', (s) => s.get(id)),
    guardar: (c) => op('canciones', 'readwrite', (s) => s.put(c)),
    borrar: (id) => op('canciones', 'readwrite', (s) => s.delete(id)),
    /** Agrega archivos de audio. Devuelve las canciones creadas. */
    async agregar(files) {
        const nuevas = [];
        for (const f of files) {
            if (!f.type.startsWith('audio/') && !/\.(mp3|wav|ogg|m4a|aac|flac|opus|webm)$/i.test(f.name)) continue;
            const c = {
                id: nuevoId(),
                nombre: f.name.replace(/\.[^.]+$/, ''),
                archivo: f,
                tipo: f.type,
                peso: f.size,
                favorito: 0,
                velocidad: 1,
                a: null,
                b: null,
                creada: Date.now(),
            };
            await this.guardar(c);
            nuevas.push(c);
        }
        return nuevas;
    },
};

export const listas = {
    todas: async () => ((await op('listas', 'readonly', (s) => s.getAll())) || []).sort((a, b) => a.nombre.localeCompare(b.nombre, 'es')),
    guardar: (l) => op('listas', 'readwrite', (s) => s.put(l)),
    borrar: (id) => op('listas', 'readwrite', (s) => s.delete(id)),
};

export const sonidos = {
    todos: async () => (await op('sonidos', 'readonly', (s) => s.getAll())) || [],
    guardar: (pad, archivo) => op('sonidos', 'readwrite', (s) => s.put({ pad, nombre: archivo.name, archivo })),
    borrar: (pad) => op('sonidos', 'readwrite', (s) => s.delete(pad)),
};

/** Ajustes chicos (mezcla, MIDI, teclas, metrónomo, favoritos de toques). */
const CLAVE = 'chilinga-estudio-v1';

export function leerAjustes() {
    try {
        return JSON.parse(localStorage.getItem(CLAVE) || '{}') || {};
    } catch {
        return {};
    }
}

export function guardarAjustes(a) {
    try {
        localStorage.setItem(CLAVE, JSON.stringify(a));
    } catch {
        /* modo privado o sin espacio: se pierde al recargar */
    }
}
