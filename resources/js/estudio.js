/**
 * Estudio de batucada: tocar los tambores de La Chilinga con el teclado, la pantalla o una
 * batería electrónica / pad MIDI; mezclar, practicar con metrónomo y tocar encima de los
 * toques del programa o de tus canciones.
 */
import '../css/estudio.css';
import {
    TAMBORES, TECLAS_DEFAULT, pads, padId, partirPad, etiquetaTecla, nombreNota, PRESETS_MIDI,
    asignarNota, quitarNotasDe, notasDe, limpiarMapa, intensidad, CURVAS, KITS, mezclaDefault,
    aplicarKit, canalDefault, COMPASES, desvioMs, resumenPrecision, tramo, mmss,
} from './estudio/kit.js';
import { AudioEstudio } from './estudio/motor.js';
import { canciones, listas, sonidos, nuevoId, leerAjustes, guardarAjustes } from './estudio/biblioteca.js';
import { normalizarPartitura } from './partitura/model.js';
import { PanelEscribir } from './estudio/panel-escribir.js';

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const $ = (root, sel) => root.querySelector(sel);
const $$ = (root, sel) => [...root.querySelectorAll(sel)];

class Estudio {
    constructor(el) {
        this.el = el;
        this.toques = JSON.parse(el.dataset.toques || '[]');
        this.conCuenta = el.dataset.conCuenta === '1';
        this.urlToque = el.dataset.urlToque || '';
        this.urlLogin = el.dataset.urlLogin || '';
        this.muestras = JSON.parse(el.dataset.muestras || '[]');
        this.puedeEditar = el.dataset.puedeEditar === '1';
        this.urls = JSON.parse(el.dataset.urls || '{}');
        this.audio = new AudioEstudio();
        this.pads = pads();

        const a = leerAjustes();
        const preset = PRESETS_MIDI[a.midiPreset] ? a.midiPreset : 'gm';
        this.s = {
            kit: KITS[a.kit] ? a.kit : 'ensayo',
            mezcla: this._mezclaValida(a.mezcla) || aplicarKit(mezclaDefault(), 'ensayo'),
            teclas: { ...TECLAS_DEFAULT, ...(a.teclas || {}) },
            midiPreset: preset,
            midiMapa: a.midiMapa ? limpiarMapa(a.midiMapa) : PRESETS_MIDI[preset].mapa(),
            curva: CURVAS[a.curva] ? a.curva : 'lineal',
            umbral: Number.isFinite(a.umbral) ? a.umbral : 4,
            fuerza: Number.isFinite(a.fuerza) ? a.fuerza : 0.8,
            metro: { bpm: 90, compas: '4/4', subdividir: false, cuenta: 1, ...(a.metro || {}) },
            favToques: Array.isArray(a.favToques) ? a.favToques : [],
            tab: a.tab || 'tocar',
        };
        this.audio.mezcla = this.s.mezcla;

        this.aprendiendo = null; // { tipo: 'midi'|'tecla', pad }
        this.desvios = [];
        this.midi = null;
        this.toqueActual = null;
        this.cancion = null;
        this.lista = null;

        this.audio.onGolpe = (g) => this._alGolpe(g);
        this.audio.onClick = (c) => this._alClick(c);

        this._render();
        this._teclado();
        this._abrirDesdeUrl();
        this._cargarSonidosPropios();
        this._refrescarCanciones();
        this._medidores();
    }

    _mezclaValida(m) {
        if (!m || typeof m !== 'object' || !m.canales) return null;
        const base = mezclaDefault();
        TAMBORES.forEach((t) => {
            const c = m.canales[t.id];
            base.canales[t.id] = c ? { ...canalDefault(t.id), ...c, eq: { ...canalDefault(t.id).eq, ...(c.eq || {}) } } : base.canales[t.id];
        });
        ['master', 'musica', 'toque', 'metronomo', 'reverbTamaño', 'compGeneral'].forEach((k) => { if (m[k] !== undefined) base[k] = m[k]; });
        return base;
    }

    _guardar() {
        clearTimeout(this._tGuardar);
        this._tGuardar = setTimeout(() => guardarAjustes({
            kit: this.s.kit, mezcla: this.s.mezcla, teclas: this.s.teclas, midiPreset: this.s.midiPreset,
            midiMapa: this.s.midiMapa, curva: this.s.curva, umbral: this.s.umbral, fuerza: this.s.fuerza,
            metro: this.s.metro, favToques: this.s.favToques, tab: this.s.tab,
        }), 250);
    }

    async _encender() {
        if (this.audio.listo && this.audio.ctx.state === 'running') return;
        const aviso = $(this.el, '[data-encender]');
        try {
            await this.audio.iniciar();
            this.audio.aplicar(this.s.mezcla);
            if (aviso) aviso.hidden = true;
            const lat = this.audio.latenciaMs();
            const l = $(this.el, '[data-latencia]');
            if (l && lat !== null) l.textContent = `Latencia de salida ≈ ${lat} ms`;
        } catch (e) {
            this._toast(`No se pudo encender el audio: ${e.message}`);
        }
    }

    // ------------------------------------------------------------------ render

    _render() {
        this.el.innerHTML = `
            <div class="est-encender" data-encender>
                <button type="button" class="est-btn est-btn--grande" data-accion="encender"><i class="bi bi-volume-up"></i> Encender el sonido</button>
                <span>El navegador pide un toque antes de sonar. Después tocá con el teclado, la pantalla o tu batería MIDI.</span>
            </div>
            <nav class="est-tabs" role="tablist">
                ${[['tocar', 'bi-grid-3x2-gap', 'Tocar'], ['escribir', 'bi-pencil-square', 'Escribir'], ['practicar', 'bi-music-note-list', 'Practicar'], ['mezcla', 'bi-sliders', 'Mezclador'], ['midi', 'bi-usb-symbol', 'MIDI y teclado']]
                    .map(([id, ico, txt]) => `<button type="button" role="tab" class="est-tab" data-tab="${id}"><i class="bi ${ico}"></i> ${txt}</button>`).join('')}
                <span class="est-tabs__sp"></span>
                <span class="est-lat" data-latencia></span>
            </nav>
            <section class="est-panel" data-panel="tocar">${this._htmlTocar()}</section>
            <section class="est-panel" data-panel="escribir"><div data-escribir></div></section>
            <section class="est-panel" data-panel="mezcla">${this._htmlMezcla()}</section>
            <section class="est-panel" data-panel="midi">${this._htmlMidi()}</section>
            <section class="est-panel" data-panel="practicar">${this._htmlPracticar()}</section>
            <div class="est-toast" data-toast hidden></div>
        `;
        this.escribir = new PanelEscribir($(this.el, '[data-escribir]'), this);
        this._mostrarTab(this.s.tab);
        this.el.addEventListener('click', (e) => this._clic(e));
        this.el.addEventListener('input', (e) => this._cambio(e));
        this.el.addEventListener('change', (e) => this._cambio(e, true));
        this.el.addEventListener('pointerdown', (e) => this._pad(e));
        this._pintarPads();
        this._pintarMidi();
        this._pintarToques();
        const drop = $(this.el, '[data-drop]');
        drop.addEventListener('dragover', (e) => { e.preventDefault(); drop.classList.add('is-over'); });
        drop.addEventListener('dragleave', () => drop.classList.remove('is-over'));
        drop.addEventListener('drop', async (e) => {
            e.preventDefault();
            drop.classList.remove('is-over');
            const files = [...(e.dataTransfer?.files || [])];
            const nuevas = await canciones.agregar(files).catch((err) => { this._toast(err.message); return []; });
            if (!nuevas.length) { this._toast('No reconocí ningún archivo de audio.'); return; }
            await this._refrescarCanciones();
            if (!this.cancion) this._elegirCancion(nuevas[0].id, false);
        });
    }

    _mostrarTab(id) {
        this.s.tab = id;
        $$(this.el, '[data-tab]').forEach((b) => b.setAttribute('aria-selected', b.dataset.tab === id ? 'true' : 'false'));
        $$(this.el, '[data-panel]').forEach((p) => { p.hidden = p.dataset.panel !== id; });
        this._guardar();
    }

    _htmlTocar() {
        const m = this.s.metro;
        return `
            <div class="est-barra">
                <label class="est-campo">Kit
                    <select data-set="kit">${Object.entries(KITS).map(([id, k]) => `<option value="${id}" ${id === this.s.kit ? 'selected' : ''}>${esc(k.nombre)}</option>`).join('')}</select>
                </label>
                <label class="est-campo">Fuerza (teclado y pantalla)
                    <input type="range" min="0.2" max="1" step="0.05" value="${this.s.fuerza}" data-set="fuerza">
                </label>
                <span class="est-ayuda"><kbd>Mayús</kbd> + tecla = acento · <kbd>Espacio</kbd> = metrónomo</span>
                <span class="est-barra__sp"></span>
                <button type="button" class="est-btn" data-accion="grabar"><i class="bi bi-record-circle"></i> <span>Grabar toma</span></button>
            </div>
            <div class="est-toma" data-toma hidden></div>

            <div class="est-metro">
                <button type="button" class="est-btn est-btn--metro" data-accion="metro" aria-pressed="false"><i class="bi bi-play-fill"></i> Metrónomo</button>
                <label class="est-campo est-campo--bpm">BPM
                    <input type="number" min="30" max="260" value="${m.bpm}" data-metro="bpm">
                </label>
                <input type="range" min="30" max="260" value="${m.bpm}" data-metro="bpm" class="est-bpm-slider" aria-label="Tempo">
                <button type="button" class="est-btn est-btn--chico" data-accion="tap" title="Tocá varias veces al ritmo">Tap</button>
                <label class="est-campo">Compás
                    <select data-metro="compas">${Object.keys(COMPASES).map((c) => `<option ${c === m.compas ? 'selected' : ''}>${c}</option>`).join('')}</select>
                </label>
                <label class="est-check"><input type="checkbox" data-metro="subdividir" ${m.subdividir ? 'checked' : ''}> Subdivisión</label>
                <label class="est-campo">Cuenta
                    <select data-metro="cuenta">${[0, 1, 2].map((n) => `<option value="${n}" ${Number(m.cuenta) === n ? 'selected' : ''}>${n ? `${n} compás${n > 1 ? 'es' : ''}` : 'Sin cuenta'}</option>`).join('')}</select>
                </label>
                <div class="est-pulsos" data-pulsos></div>
                <div class="est-cuenta" data-cuenta hidden></div>
            </div>

            <div class="est-precision" data-precision>
                <div class="est-precision__titulo"><i class="bi bi-bullseye"></i> Precisión con el metrónomo
                    <button type="button" class="est-link" data-accion="precision-reset">reiniciar</button></div>
                <div class="est-precision__regla"><span class="est-precision__centro"></span><span class="est-precision__marca" data-marca></span>
                    <small>adelantado</small><small>atrasado</small></div>
                <div class="est-precision__datos" data-precision-datos>Prendé el metrónomo y tocá: te muestro si vas adelantado o atrasado.</div>
            </div>

            <div class="est-kit" data-kit></div>
        `;
    }

    _pintarPads() {
        const html = TAMBORES.map((t) => `
            <div class="est-tambor" style="--c:${t.color}">
                <div class="est-tambor__cab"><strong>${esc(t.nombre)}</strong><span class="est-vu"><span data-vu="${t.id}"></span></span></div>
                <div class="est-tambor__pads">
                    ${this.pads.filter((p) => p.instId === t.id).map((p) => {
                        const notas = notasDe(this.s.midiMapa, p.id);
                        return `<button type="button" class="est-pad" data-pad="${p.id}">
                            <span class="est-pad__golpe">${esc(p.golpe)}</span>
                            <span class="est-pad__info"><kbd>${esc(etiquetaTecla(this.s.teclas[p.id]))}</kbd>${notas.length ? `<small>MIDI ${notas.join(', ')}</small>` : ''}</span>
                        </button>`;
                    }).join('')}
                </div>
            </div>`).join('');
        $$(this.el, '[data-kit]').forEach((c) => { c.innerHTML = html; });
    }

    _htmlMezcla() {
        const mz = this.s.mezcla;
        const rango = (attr, min, max, step, v, etiqueta) => `
            <label class="est-mix__ctl"><span>${etiqueta}</span>
                <input type="range" min="${min}" max="${max}" step="${step}" value="${v}" ${attr}>
                <output>${this._fmt(attr, v)}</output></label>`;
        return `
            <div class="est-barra">
                <label class="est-campo">Aplicar kit
                    <select data-accion-cambio="kit-mezcla"><option value="">Elegí…</option>${Object.entries(KITS).map(([id, k]) => `<option value="${id}">${esc(k.nombre)}</option>`).join('')}</select>
                </label>
                <span class="est-barra__sp"></span>
                <button type="button" class="est-btn" data-accion="mezcla-reset"><i class="bi bi-arrow-counterclockwise"></i> Mezcla de fábrica</button>
            </div>
            <div class="est-mix">
                ${TAMBORES.map((t) => {
                    const c = mz.canales[t.id];
                    const k = (campo) => `data-canal="${t.id}" data-campo="${campo}"`;
                    return `<div class="est-mix__canal" style="--c:${t.color}">
                        <div class="est-mix__cab"><strong>${esc(t.nombre)}</strong><span class="est-vu est-vu--v"><span data-vu="${t.id}"></span></span></div>
                        <div class="est-mix__ms">
                            <button type="button" class="est-ms" data-canal="${t.id}" data-toggle="mute" aria-pressed="${c.mute}">M</button>
                            <button type="button" class="est-ms est-ms--solo" data-canal="${t.id}" data-toggle="solo" aria-pressed="${c.solo}">S</button>
                            <label class="est-check" title="Compresor del canal"><input type="checkbox" ${k('comp')} ${c.comp ? 'checked' : ''}> Comp.</label>
                        </div>
                        ${rango(k('vol'), 0, 1.2, 0.01, c.vol, 'Volumen')}
                        ${rango(k('pan'), -1, 1, 0.05, c.pan, 'Paneo')}
                        ${rango(k('afinacion'), -6, 6, 0.5, c.afinacion, 'Afinación')}
                        ${rango(k('eq.grave'), -12, 12, 1, c.eq.grave, 'Graves')}
                        ${rango(k('eq.medio'), -12, 12, 1, c.eq.medio, 'Medios')}
                        ${rango(k('eq.agudo'), -12, 12, 1, c.eq.agudo, 'Agudos')}
                        ${rango(k('reverb'), 0, 0.6, 0.01, c.reverb, 'Reverb')}
                    </div>`;
                }).join('')}
                <div class="est-mix__canal est-mix__canal--general">
                    <div class="est-mix__cab"><strong>General</strong></div>
                    <div class="est-mix__ms"><label class="est-check"><input type="checkbox" data-gen="compGeneral" ${mz.compGeneral ? 'checked' : ''}> Compresor general</label></div>
                    ${rango('data-gen="master"', 0, 1.2, 0.01, mz.master, 'Volumen general')}
                    ${rango('data-gen="reverbTamaño"', 0.3, 4, 0.1, mz.reverbTamaño, 'Tamaño de la sala')}
                    ${rango('data-gen="toque"', 0, 1.2, 0.01, mz.toque, 'Toque de fondo')}
                    ${rango('data-gen="musica"', 0, 1.2, 0.01, mz.musica, 'Canciones')}
                    ${rango('data-gen="metronomo"', 0, 1.2, 0.01, mz.metronomo, 'Metrónomo')}
                </div>
            </div>`;
    }

    _fmt(attr, v) {
        const n = Number(v);
        if (attr.includes('"pan"')) return n === 0 ? 'C' : n < 0 ? `I ${Math.round(-n * 100)}` : `D ${Math.round(n * 100)}`;
        if (attr.includes('afinacion')) return `${n > 0 ? '+' : ''}${n} st`;
        if (attr.includes('eq.')) return `${n > 0 ? '+' : ''}${n} dB`;
        if (attr.includes('reverbTamaño')) return `${n.toFixed(1)} s`;
        return `${Math.round(n * 100)}%`;
    }

    _htmlMidi() {
        const soporta = typeof navigator !== 'undefined' && !!navigator.requestMIDIAccess;
        return `
            <div class="est-barra">
                <button type="button" class="est-btn est-btn--primario" data-accion="midi-conectar" ${soporta ? '' : 'disabled'}><i class="bi bi-usb-plug"></i> Conectar MIDI</button>
                <span class="est-midi-estado" data-midi-estado>${soporta ? 'Conectá la batería o el pad por USB y tocá «Conectar MIDI».' : 'Este navegador no tiene MIDI: usá Chrome o Edge en la compu.'}</span>
            </div>
            <div class="est-barra">
                <label class="est-campo">Mapa
                    <select data-set="midiPreset">${Object.entries(PRESETS_MIDI).map(([id, p]) => `<option value="${id}" ${id === this.s.midiPreset ? 'selected' : ''}>${esc(p.nombre)}</option>`).join('')}</select>
                </label>
                <button type="button" class="est-btn est-btn--chico" data-accion="midi-preset">Volver al mapa elegido</button>
                <label class="est-campo">Respuesta a la fuerza
                    <select data-set="curva">
                        <option value="lineal" ${this.s.curva === 'lineal' ? 'selected' : ''}>Normal</option>
                        <option value="suave" ${this.s.curva === 'suave' ? 'selected' : ''}>Sensible (pads duros)</option>
                        <option value="dura" ${this.s.curva === 'dura' ? 'selected' : ''}>Firme (hay que pegar fuerte)</option>
                    </select>
                </label>
                <label class="est-campo">Ignorar golpes por debajo de
                    <input type="range" min="0" max="40" step="1" value="${this.s.umbral}" data-set="umbral"><output data-umbral>${this.s.umbral}</output>
                </label>
                <span class="est-barra__sp"></span>
                <button type="button" class="est-btn est-btn--chico" data-accion="mapa-exportar"><i class="bi bi-download"></i> Exportar mapa</button>
                <label class="est-btn est-btn--chico"><i class="bi bi-upload"></i> Importar<input type="file" accept="application/json,.json" data-archivo="mapa" hidden></label>
            </div>
            <div class="est-monitor" data-monitor>Monitor MIDI: todavía no llegó ninguna nota.</div>
            <p class="est-nota">Tocá <strong>Aprender</strong> y pegale al pad de tu batería para asignarlo. Un pad de la batería dispara un solo golpe; un golpe puede tener varios pads (por ejemplo parche y aro). También podés cambiar la tecla y cargar <strong>tu propio sonido</strong> para cualquier golpe: queda guardado en este navegador.</p>
            <div class="est-tabla-wrap"><table class="est-tabla">
                <thead><tr><th>Tambor</th><th>Golpe</th><th>Notas MIDI</th><th></th><th>Tecla</th><th>Sonido</th></tr></thead>
                <tbody data-midi-tabla></tbody>
            </table></div>
            <details class="est-nota est-nota--det">
                <summary>¿Y la latencia? ¿ASIO?</summary>
                <p>El estudio corre en el navegador, que usa el audio del sistema (en Windows, WASAPI; los drivers ASIO no están disponibles para páginas web). Para tocar con la menor demora posible: conectá la batería por USB, usá Chrome o Edge, cerrá otras pestañas que suenen y, si tenés auriculares por cable, preferilos a los Bluetooth (que suman 150 ms o más). Arriba a la derecha ves la latencia que informa el navegador.</p>
            </details>`;
    }

    _pintarMidi() {
        const tb = $(this.el, '[data-midi-tabla]');
        if (!tb) return;
        tb.innerHTML = this.pads.map((p) => {
            const notas = notasDe(this.s.midiMapa, p.id);
            const ap = this.aprendiendo?.pad === p.id;
            const propio = this.audio.tienePropio(p.id);
            return `<tr style="--c:${p.color}">
                <td><span class="est-dot"></span>${esc(p.tambor)}</td>
                <td>${esc(p.golpe)}</td>
                <td>${notas.map((n) => `<span class="est-chip">${n} <small>${nombreNota(n)}</small><button type="button" data-accion="nota-quitar" data-nota="${n}" aria-label="Quitar nota ${n}">×</button></span>`).join('') || '<span class="est-muted">—</span>'}</td>
                <td><button type="button" class="est-btn est-btn--chico ${ap && this.aprendiendo.tipo === 'midi' ? 'is-on' : ''}" data-accion="aprender" data-pad="${p.id}">${ap && this.aprendiendo.tipo === 'midi' ? 'Pegale al pad…' : 'Aprender'}</button></td>
                <td><button type="button" class="est-btn est-btn--chico ${ap && this.aprendiendo.tipo === 'tecla' ? 'is-on' : ''}" data-accion="tecla" data-pad="${p.id}">${ap && this.aprendiendo.tipo === 'tecla' ? 'Apretá una tecla…' : `<kbd>${esc(etiquetaTecla(this.s.teclas[p.id]) || '—')}</kbd>`}</button></td>
                <td class="est-sonido">${propio
                    ? `<span class="est-chip est-chip--propio">Propio<button type="button" data-accion="sonido-quitar" data-pad="${p.id}" aria-label="Volver al sonido de la escuela">×</button></span>`
                    : '<span class="est-muted">Escuela</span>'}
                    <label class="est-link">cargar<input type="file" accept="audio/*" data-archivo="sonido" data-pad="${p.id}" hidden></label></td>
            </tr>`;
        }).join('');
    }

    _htmlPracticar() {
        const tambores = TAMBORES.map((t) => `<option value="${t.id}">${esc(t.nombre)}</option>`).join('');
        return `
            <div class="est-practica">
                <div class="est-caja">
                    <h3><i class="bi bi-journal-music"></i> Toques del programa</h3>
                    ${this.conCuenta ? `
                        <p class="est-nota">Sonando con los samples de la escuela. Elegí qué tambor tocás vos y se silencia en la grabación de fondo.</p>
                        <div class="est-barra est-barra--compacta">
                            <input type="search" placeholder="Buscar toque…" data-toques-buscar class="est-input">
                            <label class="est-check"><input type="checkbox" data-toques-fav> Solo favoritos</label>
                        </div>
                        <ul class="est-lista" data-toques></ul>
                        <div class="est-reproductor" data-toque-panel hidden>
                            <div class="est-reproductor__titulo" data-toque-nombre></div>
                            <div class="est-barra est-barra--compacta">
                                <label class="est-campo">Yo toco
                                    <select data-toque="yo"><option value="">Escuchar todo</option>${tambores}</select></label>
                                <label class="est-campo">Tempo <output data-toque-bpm></output>
                                    <input type="range" min="40" max="220" step="1" data-toque="tempo"></label>
                            </div>
                            <div class="est-barra est-barra--compacta">
                                <label class="est-check"><input type="checkbox" data-toque="loop" checked> Repetir</label>
                                <label class="est-check"><input type="checkbox" data-toque="cuenta" checked> Cuenta antes</label>
                                <label class="est-check"><input type="checkbox" data-toque="click"> Click</label>
                                <span class="est-barra__sp"></span>
                                <button type="button" class="est-btn est-btn--primario" data-accion="toque-play"><i class="bi bi-play-fill"></i> Tocar</button>
                                <button type="button" class="est-btn" data-accion="toque-stop"><i class="bi bi-stop-fill"></i></button>
                            </div>
                            <div class="est-progreso"><span data-toque-prog></span></div>
                        </div>` : `
                        <p class="est-nota">Los toques del programa son material para alumnos y profes. <a href="${esc(this.urlLogin)}">Entrá con tu cuenta</a> para tocar encima de ellos. Mientras tanto podés usar tus canciones.</p>`}
                </div>

                <div class="est-caja">
                    <h3><i class="bi bi-music-note-beamed"></i> Tus canciones</h3>
                    <label class="est-drop" data-drop>
                        <i class="bi bi-cloud-arrow-up"></i> Arrastrá audios acá o <u>elegilos</u> (mp3, wav, m4a, ogg)
                        <input type="file" accept="audio/*" multiple data-archivo="canciones" hidden>
                    </label>
                    <p class="est-nota">Quedan guardadas en este navegador; no se suben a ningún lado.</p>
                    <div class="est-barra est-barra--compacta">
                        <select data-filtro-canciones class="est-input">
                            <option value="todas">Todas</option><option value="fav">★ Favoritas</option>
                        </select>
                        <button type="button" class="est-btn est-btn--chico" data-accion="lista-nueva"><i class="bi bi-plus"></i> Playlist</button>
                        <button type="button" class="est-btn est-btn--chico" data-accion="lista-borrar" hidden data-lista-borrar><i class="bi bi-trash"></i> Borrar playlist</button>
                    </div>
                    <ul class="est-lista" data-canciones></ul>

                    <div class="est-reproductor" data-player hidden>
                        <audio data-audio preload="auto"></audio>
                        <div class="est-reproductor__titulo" data-player-nombre></div>
                        <div class="est-tiempo">
                            <span data-player-t>0:00</span>
                            <div class="est-seek" data-seek><span class="est-seek__ab" data-ab-zona></span><input type="range" min="0" max="1000" value="0" data-player-pos aria-label="Posición"></div>
                            <span data-player-d>0:00</span>
                        </div>
                        <div class="est-barra est-barra--compacta">
                            <button type="button" class="est-btn est-btn--primario" data-accion="player-play"><i class="bi bi-play-fill"></i></button>
                            <button type="button" class="est-btn est-btn--chico" data-accion="player-atras" title="5 s atrás"><i class="bi bi-skip-backward"></i> 5s</button>
                            <label class="est-campo">Velocidad <output data-vel-out>100%</output>
                                <input type="range" min="0.5" max="1.5" step="0.05" value="1" data-player-vel></label>
                            <label class="est-check" title="Antes de arrancar suena la cuenta del metrónomo (tempo y compás de la pestaña Tocar)"><input type="checkbox" data-player-cuenta> Cuenta</label>
                        </div>
                        <div class="est-barra est-barra--compacta">
                            <span class="est-ayuda">Repetir un fragmento:</span>
                            <button type="button" class="est-btn est-btn--chico" data-accion="ab-a">A <small data-ab-a>—</small></button>
                            <button type="button" class="est-btn est-btn--chico" data-accion="ab-b">B <small data-ab-b>—</small></button>
                            <label class="est-check"><input type="checkbox" data-ab-loop> Repetir A–B</label>
                            <button type="button" class="est-link" data-accion="ab-borrar">borrar</button>
                        </div>
                    </div>
                </div>
            </div>`;
    }

    // ------------------------------------------------------------------ eventos

    async _clic(e) {
        const b = e.target.closest('[data-accion], [data-tab], [data-toggle], [data-ea]');
        if (!b || !this.el.contains(b)) return;
        if (b.dataset.ea) { this.escribir.clic(b); return; }
        if (b.dataset.tab) { this._mostrarTab(b.dataset.tab); return; }
        if (b.dataset.toggle) {
            const c = this.s.mezcla.canales[b.dataset.canal];
            c[b.dataset.toggle] = !c[b.dataset.toggle];
            b.setAttribute('aria-pressed', String(c[b.dataset.toggle]));
            this._mezclar();
            return;
        }
        const acc = b.dataset.accion;
        if (acc === 'encender') return this._encender();
        if (acc === 'metro') return this._toggleMetro();
        if (acc === 'tap') return this._tap();
        if (acc === 'precision-reset') { this.desvios = []; this._pintarPrecision(null); return; }
        if (acc === 'grabar') return this._grabar(b);
        if (acc === 'mezcla-reset') { this.s.mezcla = aplicarKit(mezclaDefault(), this.s.kit); this._repintarMezcla(); return; }
        if (acc === 'midi-conectar') return this._conectarMidi();
        if (acc === 'midi-preset') { this.s.midiMapa = PRESETS_MIDI[this.s.midiPreset].mapa(); this._mapaCambio(); return; }
        if (acc === 'aprender' || acc === 'tecla') {
            const tipo = acc === 'aprender' ? 'midi' : 'tecla';
            const mismo = this.aprendiendo?.pad === b.dataset.pad && this.aprendiendo.tipo === tipo;
            this.aprendiendo = mismo ? null : { tipo, pad: b.dataset.pad };
            if (tipo === 'midi' && !this.midi && !mismo) this._conectarMidi();
            this._pintarMidi();
            return;
        }
        if (acc === 'nota-quitar') {
            const m = { ...this.s.midiMapa };
            delete m[b.dataset.nota];
            this.s.midiMapa = m;
            this._mapaCambio();
            return;
        }
        if (acc === 'sonido-quitar') {
            this.audio.quitarPropio(b.dataset.pad);
            await sonidos.borrar(b.dataset.pad).catch(() => {});
            this._pintarMidi();
            return;
        }
        if (acc === 'mapa-exportar') return this._descargar('mapa-midi-chilinga.json', new Blob([JSON.stringify(this.s.midiMapa, null, 2)], { type: 'application/json' }));
        if (acc === 'toque-fav') return this._favToque(b.dataset.slug);
        if (acc === 'toque-elegir') return this._elegirToque(b.dataset.slug);
        if (acc === 'toque-escribir') { this._mostrarTab('escribir'); return this.escribir.abrir('toque', b.dataset.slug); }
        if (acc === 'toque-play') return this._playToque();
        if (acc === 'toque-stop') return this._stopToque();
        if (acc === 'cancion-elegir') return this._elegirCancion(b.dataset.id, true);
        if (acc === 'cancion-fav') return this._favCancion(b.dataset.id);
        if (acc === 'cancion-borrar') return this._borrarCancion(b.dataset.id);
        if (acc === 'lista-nueva') return this._nuevaLista();
        if (acc === 'lista-borrar') return this._borrarLista();
        if (acc === 'lista-quitar') return this._quitarDeLista(b.dataset.id);
        if (acc === 'player-play') return this._playPausa();
        if (acc === 'player-atras') { const a = this._audioEl(); a.currentTime = Math.max(0, a.currentTime - 5); return; }
        if (acc === 'ab-a' || acc === 'ab-b') return this._marcarAB(acc === 'ab-a' ? 'a' : 'b');
        if (acc === 'ab-borrar') { this.cancion.a = null; this.cancion.b = null; $(this.el, '[data-ab-loop]').checked = false; this._guardarCancion(); this._pintarAB(); }
    }

    _cambio(e, final = false) {
        const t = e.target;
        if (t.dataset.e) { this.escribir.cambio(t, final); return; }
        if (t.dataset.set) {
            const k = t.dataset.set;
            if (k === 'kit') { this.s.kit = t.value; this.s.mezcla = aplicarKit(this.s.mezcla, t.value); this._repintarMezcla(); return; }
            if (k === 'fuerza') this.s.fuerza = Number(t.value);
            if (k === 'curva') this.s.curva = t.value;
            if (k === 'umbral') { this.s.umbral = Number(t.value); $(this.el, '[data-umbral]').textContent = t.value; }
            if (k === 'midiPreset' && final) { this.s.midiPreset = t.value; this.s.midiMapa = PRESETS_MIDI[t.value].mapa(); this._mapaCambio(); return; }
            this._guardar();
            return;
        }
        if (t.dataset.accionCambio === 'kit-mezcla' && final && t.value) {
            this.s.kit = t.value;
            this.s.mezcla = aplicarKit(this.s.mezcla, t.value);
            t.value = '';
            this._repintarMezcla();
            return;
        }
        if (t.dataset.canal && t.dataset.campo) {
            const c = this.s.mezcla.canales[t.dataset.canal];
            const v = t.type === 'checkbox' ? t.checked : Number(t.value);
            if (t.dataset.campo.startsWith('eq.')) c.eq[t.dataset.campo.slice(3)] = v; else c[t.dataset.campo] = v;
            this._salida(t);
            this._mezclar();
            return;
        }
        if (t.dataset.gen) {
            this.s.mezcla[t.dataset.gen] = t.type === 'checkbox' ? t.checked : Number(t.value);
            this._salida(t);
            this._mezclar();
            return;
        }
        if (t.dataset.metro) {
            const m = this.s.metro;
            const k = t.dataset.metro;
            if (k === 'bpm') {
                const v = Math.max(30, Math.min(260, Math.round(Number(t.value) || 90)));
                if (final || t.type === 'range') m.bpm = v;
                $$(this.el, '[data-metro="bpm"]').forEach((x) => { if (x !== t) x.value = v; });
                if (final && t.type === 'number') t.value = v;
            } else if (k === 'subdividir') m.subdividir = t.checked;
            else if (k === 'cuenta') m.cuenta = Number(t.value);
            else m[k] = t.value;
            this._guardar();
            if (this.audio.metro.activo) Object.assign(this.audio.metro, { bpm: m.bpm, compas: m.compas, subdividir: m.subdividir });
            this._pintarPulsos();
            return;
        }
        if (t.dataset.archivo && final) return this._archivo(t);
        if (t.dataset.toque) return this._cambioToque(t, final);
        if (t.matches('[data-toques-buscar], [data-toques-fav]')) return this._pintarToques();
        if (t.matches('[data-filtro-canciones]') && final) return this._refrescarCanciones();
        if (t.matches('[data-lista-agregar]') && final) return this._agregarALista(t);
        if (t.matches('[data-player-pos]')) {
            const a = this._audioEl();
            if (a.duration) a.currentTime = (Number(t.value) / 1000) * a.duration;
            return;
        }
        if (t.matches('[data-player-vel]')) {
            const a = this._audioEl();
            a.playbackRate = Number(t.value);
            $(this.el, '[data-vel-out]').textContent = `${Math.round(Number(t.value) * 100)}%`;
            if (this.cancion && final) { this.cancion.velocidad = Number(t.value); this._guardarCancion(); }
        }
    }

    _salida(input) {
        const o = input.parentElement.querySelector('output');
        if (o) {
            const attr = input.dataset.campo ? `data-campo="${input.dataset.campo}"` : `data-gen="${input.dataset.gen}"`;
            o.textContent = this._fmt(attr, input.value);
        }
    }

    _mezclar() {
        this.audio.aplicar(this.s.mezcla);
        this._guardar();
    }

    _repintarMezcla() {
        $(this.el, '[data-panel="mezcla"]').innerHTML = this._htmlMezcla();
        const k = $(this.el, '[data-set="kit"]');
        if (k) k.value = this.s.kit;
        this._mezclar();
    }

    _mapaCambio() {
        this._guardar();
        this._pintarMidi();
        this._pintarPads();
    }

    // ------------------------------------------------------------------ tocar

    _pad(e) {
        const b = e.target.closest('[data-pad].est-pad');
        if (!b) return;
        e.preventDefault();
        const { instId, stroke } = partirPad(b.dataset.pad);
        this._tocar(instId, stroke, e.shiftKey ? 1 : this.s.fuerza);
    }

    async _tocar(instId, stroke, fuerza, tReal) {
        if (!this.audio.listo || this.audio.ctx.state !== 'running') await this._encender();
        this.audio.golpe(instId, stroke, fuerza, tReal);
    }

    _alGolpe({ instId, stroke, t }) {
        $$(this.el, `.est-pad[data-pad="${instId}:${stroke}"]`).forEach((b) => {
            b.classList.remove('is-hit');
            void b.offsetWidth;
            b.classList.add('is-hit');
        });
        this.escribir?.alGolpe({ instId, stroke, t });
        const m = this.audio.metro;
        if (m.activo && t >= m.t0) {
            // Lo que se escucha llega con la latencia de salida: el golpe «a tiempo» llega igual de tarde.
            const lat = (this.audio.latenciaMs() || 0) / 1000;
            const d = desvioMs(t - lat, m.t0, m.bpm, m.compas);
            this.desvios.push(d);
            if (this.desvios.length > 64) this.desvios.shift();
            this._pintarPrecision(d);
        }
    }

    _pintarPrecision(ultimo) {
        const marca = $(this.el, '[data-marca]');
        const datos = $(this.el, '[data-precision-datos]');
        if (ultimo === null) {
            marca.style.opacity = 0;
            datos.textContent = 'Prendé el metrónomo y tocá: te muestro si vas adelantado o atrasado.';
            return;
        }
        const r = resumenPrecision(this.desvios);
        const pos = Math.max(-60, Math.min(60, ultimo));
        marca.style.opacity = 1;
        marca.style.left = `${50 + (pos / 60) * 50}%`;
        marca.dataset.estado = Math.abs(ultimo) <= 15 ? 'bien' : Math.abs(ultimo) <= 35 ? 'casi' : 'lejos';
        const tendencia = Math.abs(r.promedio) <= 8 ? 'vas justo' : r.promedio < 0 ? `vas ${Math.abs(r.promedio)} ms adelantado` : `vas ${r.promedio} ms atrasado`;
        datos.innerHTML = `Último: <strong>${ultimo > 0 ? '+' : ''}${ultimo} ms</strong> · En promedio ${tendencia} · <strong>${r.enTiempo}%</strong> a tiempo (±30 ms) · regularidad ±${r.dispersion} ms · ${r.n} golpes`;
    }

    _teclado() {
        document.addEventListener('keydown', (e) => {
            if (!this.el.isConnected) return;
            if (this.aprendiendo?.tipo === 'tecla') {
                e.preventDefault();
                if (e.code !== 'Escape') {
                    const teclas = { ...this.s.teclas };
                    Object.keys(teclas).forEach((k) => { if (teclas[k] === e.code) teclas[k] = ''; });
                    teclas[this.aprendiendo.pad] = e.code;
                    this.s.teclas = teclas;
                }
                this.aprendiendo = null;
                this._mapaCambio();
                return;
            }
            if (e.repeat) return;
            if ((e.ctrlKey || e.metaKey) && this.s.tab === 'escribir') { this.escribir.tecla(e); return; }
            if (e.ctrlKey || e.metaKey || e.altKey) return;
            const tag = (e.target.tagName || '').toLowerCase();
            if (['input', 'textarea', 'select'].includes(tag) && e.target.type !== 'range' && e.target.type !== 'checkbox') return;
            if (this.s.tab === 'escribir' && this.escribir.tecla(e)) return;
            if (e.code === 'Space' && this.s.tab === 'tocar') {
                e.preventDefault();
                // Si había un botón con foco, el Espacio lo «clickearía» al soltar: lo soltamos antes.
                if (document.activeElement && document.activeElement !== document.body) document.activeElement.blur();
                this._toggleMetro();
                return;
            }
            const id = Object.keys(this.s.teclas).find((k) => this.s.teclas[k] === e.code);
            if (!id) return;
            e.preventDefault();
            const { instId, stroke } = partirPad(id);
            this._tocar(instId, stroke, e.shiftKey ? 1 : this.s.fuerza);
        });
    }

    // ------------------------------------------------------------------ metrónomo

    _pintarPulsos(activo = -1) {
        const c = COMPASES[this.s.metro.compas] || COMPASES['4/4'];
        const p = $(this.el, '[data-pulsos]');
        p.innerHTML = Array.from({ length: c.pulsos }, (_, i) => `<span class="${i === activo ? 'is-on' : ''} ${i === 0 ? 'is-uno' : ''}"></span>`).join('');
    }

    async _toggleMetro(forzar) {
        const b = $(this.el, '[data-accion="metro"]');
        const prender = forzar ?? !this.audio.metro.activo;
        if (!prender) {
            this.audio.pararMetronomo();
            b.setAttribute('aria-pressed', 'false');
            b.innerHTML = '<i class="bi bi-play-fill"></i> Metrónomo';
            $(this.el, '[data-cuenta]').hidden = true;
            this._pintarPulsos();
            return;
        }
        await this._encender();
        const m = this.s.metro;
        await this.audio.metronomo({ bpm: m.bpm, compas: m.compas, subdividir: m.subdividir, cuenta: m.cuenta });
        this.desvios = [];
        b.setAttribute('aria-pressed', 'true');
        b.innerHTML = '<i class="bi bi-stop-fill"></i> Parar';
    }

    _alClick({ pulso, cuenta, resta }) {
        this._pintarPulsos(pulso);
        const c = $(this.el, '[data-cuenta]');
        if (cuenta) {
            c.hidden = false;
            c.textContent = resta;
        } else {
            c.hidden = true;
        }
    }

    _tap() {
        const ahora = performance.now();
        this._taps = (this._taps || []).filter((t) => ahora - t < 2500);
        this._taps.push(ahora);
        if (this._taps.length < 2) return;
        const dif = [];
        for (let i = 1; i < this._taps.length; i++) dif.push(this._taps[i] - this._taps[i - 1]);
        const bpm = Math.max(30, Math.min(260, Math.round(60000 / (dif.reduce((a, b) => a + b, 0) / dif.length))));
        this.s.metro.bpm = bpm;
        $$(this.el, '[data-metro="bpm"]').forEach((x) => { x.value = bpm; });
        if (this.audio.metro.activo) this.audio.metro.bpm = bpm;
        this._guardar();
    }

    // ------------------------------------------------------------------ grabar

    async _grabar(b) {
        if (this._rec) {
            const blob = await this._rec.detener();
            this._rec = null;
            b.classList.remove('is-rec');
            b.querySelector('span').textContent = 'Grabar toma';
            const url = URL.createObjectURL(blob);
            const ext = blob.type.includes('ogg') ? 'ogg' : blob.type.includes('mp4') ? 'm4a' : 'webm';
            const toma = $(this.el, '[data-toma]');
            toma.hidden = false;
            toma.innerHTML = `<audio controls src="${url}"></audio><a class="est-btn est-btn--chico" href="${url}" download="toma-chilinga-${new Date().toISOString().slice(0, 16).replace(/[:T]/g, '-')}.${ext}"><i class="bi bi-download"></i> Descargar</a>`;
            return;
        }
        await this._encender();
        try {
            this._rec = this.audio.grabar();
            b.classList.add('is-rec');
            b.querySelector('span').textContent = 'Detener grabación';
        } catch (e) {
            this._toast(e.message);
        }
    }

    // ------------------------------------------------------------------ MIDI

    async _conectarMidi() {
        const estado = $(this.el, '[data-midi-estado]');
        if (!navigator.requestMIDIAccess) return;
        try {
            const acceso = await navigator.requestMIDIAccess();
            this.midi = acceso;
            const enganchar = () => {
                const entradas = [...acceso.inputs.values()];
                entradas.forEach((i) => { i.onmidimessage = (msg) => this._midiMensaje(msg); });
                estado.innerHTML = entradas.length
                    ? `<i class="bi bi-check-circle-fill est-ok"></i> Escuchando: ${entradas.map((i) => esc(i.name || 'MIDI')).join(', ')}`
                    : 'Acceso MIDI listo, pero no veo dispositivos. Conectá la batería por USB (se detecta sola).';
            };
            enganchar();
            acceso.onstatechange = enganchar;
            this._encender();
        } catch {
            estado.textContent = 'El navegador no dio acceso al MIDI. Revisá el permiso del sitio (candado de la barra de direcciones).';
        }
    }

    _midiMensaje(msg) {
        const [st, nota, vel] = msg.data;
        if ((st & 0xf0) !== 0x90 || vel === 0) return;
        const monitor = $(this.el, '[data-monitor]');
        if (this.aprendiendo?.tipo === 'midi') {
            this.s.midiMapa = asignarNota(this.s.midiMapa, nota, this.aprendiendo.pad);
            this.aprendiendo = null;
            this._mapaCambio();
        }
        const id = this.s.midiMapa[nota];
        const p = id ? this.pads.find((x) => x.id === id) : null;
        monitor.innerHTML = `Nota <strong>${nota}</strong> (${nombreNota(nota)}) · fuerza ${vel} → ${p ? `<strong>${esc(p.tambor)} · ${esc(p.golpe)}</strong>` : '<em>sin asignar</em>'}`;
        if (!p) return;
        const f = intensidad(vel, this.s.curva, this.s.umbral);
        if (!f) return;
        // Instante real del golpe en el reloj de audio (el mensaje puede llegar unos ms tarde).
        let tReal;
        if (this.audio.ctx && msg.timeStamp) {
            tReal = this.audio.ctx.currentTime - Math.max(0, performance.now() - msg.timeStamp) / 1000;
        }
        this._tocar(p.instId, p.stroke, f, tReal);
    }

    // ------------------------------------------------------------------ archivos

    async _archivo(input) {
        const files = [...(input.files || [])];
        input.value = '';
        if (!files.length) return;
        const tipo = input.dataset.archivo;
        try {
            if (tipo === 'mapa') {
                const mapa = limpiarMapa(JSON.parse(await files[0].text()));
                if (!Object.keys(mapa).length) throw new Error('El archivo no tiene un mapa válido.');
                this.s.midiMapa = mapa;
                this._mapaCambio();
                this._toast('Mapa importado.');
            } else if (tipo === 'sonido') {
                const f = files[0];
                if (f.size > 5 * 1024 * 1024) throw new Error('El sonido pesa más de 5 MB: usá un golpe corto.');
                await this.audio.cargarPropio(input.dataset.pad, await f.arrayBuffer());
                await sonidos.guardar(input.dataset.pad, f);
                this._pintarMidi();
                this._toast(`Sonido «${f.name}» cargado.`);
            } else if (tipo === 'canciones') {
                const nuevas = await canciones.agregar(files);
                if (!nuevas.length) throw new Error('No reconocí ningún archivo de audio.');
                await this._refrescarCanciones();
                if (!this.cancion) this._elegirCancion(nuevas[0].id, false);
            }
        } catch (e) {
            this._toast(e.message || 'No se pudo leer el archivo.');
        }
    }

    async _cargarSonidosPropios() {
        try {
            const lista = await sonidos.todos();
            if (!lista.length) return;
            for (const s of lista) {
                try { await this.audio.cargarPropio(s.pad, await s.archivo.arrayBuffer()); } catch { /* archivo roto: se ignora */ }
            }
            this._pintarMidi();
        } catch { /* sin IndexedDB */ }
    }

    _descargar(nombre, blob) {
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = nombre;
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 2000);
    }

    // ------------------------------------------------------------------ toques del programa

    _pintarToques() {
        const ul = $(this.el, '[data-toques]');
        if (!ul) return;
        const q = ($(this.el, '[data-toques-buscar]')?.value || '').trim().toLowerCase();
        const soloFav = $(this.el, '[data-toques-fav]')?.checked;
        const fav = new Set(this.s.favToques);
        const items = this.toques
            .filter((t) => t.digital !== false)
            .filter((t) => (!q || t.nombre.toLowerCase().includes(q)) && (!soloFav || fav.has(t.slug)))
            .sort((a, b) => (fav.has(b.slug) - fav.has(a.slug)) || (a.año - b.año));
        ul.innerHTML = items.length ? items.map((t) => `
            <li class="${this.toqueActual?.slug === t.slug ? 'is-on' : ''}">
                <button type="button" class="est-estrella ${fav.has(t.slug) ? 'is-on' : ''}" data-accion="toque-fav" data-slug="${esc(t.slug)}" aria-label="Favorito">★</button>
                <button type="button" class="est-lista__nombre" data-accion="toque-elegir" data-slug="${esc(t.slug)}">${esc(t.nombre)}</button>
                <span class="est-muted">${t.año}° · ${t.tempo || '—'} bpm</span>
                <button type="button" class="est-icono" data-accion="toque-escribir" data-slug="${esc(t.slug)}" title="${this.puedeEditar ? 'Abrir en Escribir para modificarlo' : 'Abrir en Escribir (podés descargar lo que cambies)'}"><i class="bi bi-pencil-square"></i></button>
            </li>`).join('') : `<li class="est-muted">${this.toques.length ? 'Nada con ese filtro.' : 'Todavía no hay toques con partitura digital para tu año.'}</li>`;
    }

    _favToque(slug) {
        const s = new Set(this.s.favToques);
        if (s.has(slug)) s.delete(slug); else s.add(slug);
        this.s.favToques = [...s];
        this._guardar();
        this._pintarToques();
    }

    async _elegirToque(slug) {
        this._stopToque();
        const panel = $(this.el, '[data-toque-panel]');
        try {
            const r = await fetch(this.urlToque.replace('__SLUG__', encodeURIComponent(slug)), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!r.ok) throw new Error(r.status === 403 ? 'Ese toque es de un año que todavía no cursás.' : 'No se pudo abrir el toque.');
            const data = await r.json();
            const score = normalizarPartitura(data.score);
            this.toqueActual = { slug, nombre: data.nombre, score, tempoOriginal: score.tempo || 100 };
            panel.hidden = false;
            $(this.el, '[data-toque-nombre]').textContent = `${data.nombre} · ${data.año}° año`;
            const tempo = $(this.el, '[data-toque="tempo"]');
            tempo.value = score.tempo || 100;
            $(this.el, '[data-toque-bpm]').textContent = `${tempo.value} bpm`;
            const yo = $(this.el, '[data-toque="yo"]');
            const presentes = new Set(score.instruments.map((i) => i.id));
            [...yo.options].forEach((o) => { o.disabled = !!o.value && !presentes.has(o.value); });
            this._pintarToques();
        } catch (e) {
            this._toast(e.message);
        }
    }

    _cambioToque(t, final) {
        if (t.dataset.toque === 'tempo') $(this.el, '[data-toque-bpm]').textContent = `${t.value} bpm`;
        if (final && this.audio.toque.playing) this._playToque();
    }

    async _playToque() {
        if (!this.toqueActual) return;
        await this._encender();
        this.escribir?.parar();
        const yo = $(this.el, '[data-toque="yo"]').value;
        const tempo = Number($(this.el, '[data-toque="tempo"]').value) || this.toqueActual.tempoOriginal;
        const score = {
            ...this.toqueActual.score,
            tempo,
            instruments: this.toqueActual.score.instruments.map((i) => ({ ...i, mute: i.id === yo, solo: false })),
        };
        const motor = this.audio.toque;
        motor.metronomo = $(this.el, '[data-toque="click"]').checked;
        motor.metroGain = this.s.mezcla.metronomo;
        const prog = $(this.el, '[data-toque-prog]');
        motor.onClock = ({ musicalSec }) => {
            const d = motor._duration || 1;
            prog.style.width = `${Math.min(100, (musicalSec / d) * 100)}%`;
        };
        motor.onStop = () => { prog.style.width = '0'; };
        motor.stop();
        await motor.play(score, { loop: $(this.el, '[data-toque="loop"]').checked, countIn: $(this.el, '[data-toque="cuenta"]').checked });
    }

    _stopToque() {
        if (this.audio.toque.ctx) this.audio.toque.stop();
    }

    // ------------------------------------------------------------------ canciones y playlists

    _audioEl() {
        const a = $(this.el, '[data-audio]');
        if (!a._enganchado) {
            a._enganchado = true;
            a.preservesPitch = true;
            a.mozPreservesPitch = true;
            a.webkitPreservesPitch = true;
            a.addEventListener('loadedmetadata', () => { $(this.el, '[data-player-d]').textContent = mmss(a.duration); this._pintarAB(); });
            a.addEventListener('play', () => { $(this.el, '[data-accion="player-play"]').innerHTML = '<i class="bi bi-pause-fill"></i>'; this._vigilarAB(); });
            a.addEventListener('pause', () => { $(this.el, '[data-accion="player-play"]').innerHTML = '<i class="bi bi-play-fill"></i>'; });
            a.addEventListener('ended', () => this._siguiente());
            a.addEventListener('timeupdate', () => {
                $(this.el, '[data-player-t]').textContent = mmss(a.currentTime);
                if (a.duration) $(this.el, '[data-player-pos]').value = Math.round((a.currentTime / a.duration) * 1000);
            });
        }
        return a;
    }

    _vigilarAB() {
        const a = this._audioEl();
        const paso = () => {
            if (a.paused) return;
            const tr = this.cancion && $(this.el, '[data-ab-loop]').checked ? tramo(this.cancion.a, this.cancion.b, a.duration) : null;
            if (tr && a.currentTime >= tr.b) a.currentTime = tr.a;
            requestAnimationFrame(paso);
        };
        requestAnimationFrame(paso);
    }

    async _refrescarCanciones() {
        const ul = $(this.el, '[data-canciones]');
        const filtro = $(this.el, '[data-filtro-canciones]');
        if (!ul || !filtro) return;
        let todas = [];
        let ls = [];
        try {
            [todas, ls] = await Promise.all([canciones.todas(), listas.todas()]);
        } catch (e) {
            ul.innerHTML = `<li class="est-muted">${esc(e.message)}</li>`;
            return;
        }
        this._listas = ls;
        const valor = filtro.value;
        filtro.innerHTML = `<option value="todas">Todas (${todas.length})</option><option value="fav">★ Favoritas</option>${ls.map((l) => `<option value="l:${esc(l.id)}">▶ ${esc(l.nombre)} (${l.canciones.length})</option>`).join('')}`;
        filtro.value = [...filtro.options].some((o) => o.value === valor) ? valor : 'todas';
        this.lista = filtro.value.startsWith('l:') ? ls.find((l) => `l:${l.id}` === filtro.value) : null;
        $(this.el, '[data-lista-borrar]').hidden = !this.lista;

        let items = todas;
        if (filtro.value === 'fav') items = todas.filter((c) => c.favorito);
        if (this.lista) {
            const porId = new Map(todas.map((c) => [c.id, c]));
            items = this.lista.canciones.map((id) => porId.get(id)).filter(Boolean);
        }
        this._visibles = items;
        const opcionesListas = ls.map((l) => `<option value="${esc(l.id)}">${esc(l.nombre)}</option>`).join('');
        ul.innerHTML = items.length ? items.map((c) => `
            <li class="${this.cancion?.id === c.id ? 'is-on' : ''}">
                <button type="button" class="est-estrella ${c.favorito ? 'is-on' : ''}" data-accion="cancion-fav" data-id="${c.id}" aria-label="Favorita">★</button>
                <button type="button" class="est-lista__nombre" data-accion="cancion-elegir" data-id="${c.id}">${esc(c.nombre)}</button>
                ${this.lista
                    ? `<button type="button" class="est-link" data-accion="lista-quitar" data-id="${c.id}">quitar</button>`
                    : (ls.length ? `<select class="est-mini" data-lista-agregar="${c.id}" aria-label="Agregar a playlist"><option value="">+ playlist</option>${opcionesListas}</select>` : '')}
                <button type="button" class="est-icono" data-accion="cancion-borrar" data-id="${c.id}" aria-label="Borrar"><i class="bi bi-trash"></i></button>
            </li>`).join('') : `<li class="est-muted">${todas.length ? 'No hay canciones acá.' : 'Todavía no cargaste canciones.'}</li>`;
    }

    async _elegirCancion(id, reproducir) {
        const c = await canciones.una(id);
        if (!c) return;
        await this._encender();
        const a = this._audioEl();
        this.audio.conectarMusica(a);
        if (a.src) URL.revokeObjectURL(a.src);
        a.src = URL.createObjectURL(c.archivo);
        this.cancion = c;
        a.playbackRate = c.velocidad || 1;
        $(this.el, '[data-player-vel]').value = c.velocidad || 1;
        $(this.el, '[data-vel-out]').textContent = `${Math.round((c.velocidad || 1) * 100)}%`;
        $(this.el, '[data-ab-loop]').checked = !!tramo(c.a, c.b, Infinity);
        $(this.el, '[data-player]').hidden = false;
        $(this.el, '[data-player-nombre]').textContent = c.nombre;
        this._pintarAB();
        this._refrescarCanciones();
        if (reproducir) this._arrancar();
    }

    async _arrancar() {
        const a = this._audioEl();
        a.playbackRate = Number($(this.el, '[data-player-vel]').value) || 1;
        const tr = this.cancion && $(this.el, '[data-ab-loop]').checked ? tramo(this.cancion.a, this.cancion.b, a.duration) : null;
        if (tr && (a.currentTime < tr.a || a.currentTime >= tr.b)) a.currentTime = tr.a;
        if ($(this.el, '[data-player-cuenta]').checked) {
            // Un compás de cuenta con el tempo y compás del metrónomo; si el metrónomo no estaba prendido, se apaga al arrancar.
            const m = this.s.metro;
            const seguia = this.audio.metro.activo;
            const t0 = await this.audio.metronomo({ bpm: m.bpm, compas: m.compas, subdividir: seguia && m.subdividir, cuenta: 1 });
            const espera = Math.max(0, (t0 - this.audio.ctx.currentTime) * 1000);
            setTimeout(() => {
                if (!seguia) this.audio.pararMetronomo();
                a.play().catch(() => {});
            }, espera);
            return;
        }
        a.play().catch((e) => this._toast(`No se pudo reproducir: ${e.message}`));
    }

    _playPausa() {
        const a = this._audioEl();
        if (!a.src) return;
        if (a.paused) this._arrancar(); else a.pause();
    }

    _siguiente() {
        const lista = this._visibles || [];
        const i = lista.findIndex((c) => c.id === this.cancion?.id);
        if (this.lista && i >= 0 && i < lista.length - 1) this._elegirCancion(lista[i + 1].id, true);
    }

    _marcarAB(cual) {
        if (!this.cancion) return;
        this.cancion[cual] = this._audioEl().currentTime;
        if (tramo(this.cancion.a, this.cancion.b, this._audioEl().duration)) $(this.el, '[data-ab-loop]').checked = true;
        this._guardarCancion();
        this._pintarAB();
    }

    _pintarAB() {
        const c = this.cancion;
        if (!c) return;
        $(this.el, '[data-ab-a]').textContent = c.a != null ? mmss(c.a) : '—';
        $(this.el, '[data-ab-b]').textContent = c.b != null ? mmss(c.b) : '—';
        const d = this._audioEl().duration;
        const tr = tramo(c.a, c.b, d);
        const zona = $(this.el, '[data-ab-zona]');
        if (tr && d) {
            zona.hidden = false;
            zona.style.left = `${(tr.a / d) * 100}%`;
            zona.style.width = `${((tr.b - tr.a) / d) * 100}%`;
        } else {
            zona.hidden = true;
        }
    }

    _guardarCancion() {
        if (this.cancion) canciones.guardar(this.cancion).catch(() => {});
    }

    async _favCancion(id) {
        const c = await canciones.una(id);
        if (!c) return;
        c.favorito = c.favorito ? 0 : 1;
        await canciones.guardar(c);
        if (this.cancion?.id === id) this.cancion.favorito = c.favorito;
        this._refrescarCanciones();
    }

    async _borrarCancion(id) {
        if (!window.confirm('¿Borrar esta canción de la biblioteca de este navegador?')) return;
        await canciones.borrar(id);
        for (const l of this._listas || []) {
            if (l.canciones.includes(id)) await listas.guardar({ ...l, canciones: l.canciones.filter((x) => x !== id) });
        }
        if (this.cancion?.id === id) {
            this._audioEl().pause();
            this.cancion = null;
            $(this.el, '[data-player]').hidden = true;
        }
        this._refrescarCanciones();
    }

    async _nuevaLista() {
        const nombre = (window.prompt('Nombre de la playlist') || '').trim().slice(0, 60);
        if (!nombre) return;
        const l = { id: nuevoId(), nombre, canciones: [] };
        await listas.guardar(l);
        await this._refrescarCanciones();
        this._toast(`Playlist «${nombre}» creada. Sumale canciones con «+ playlist».`);
    }

    async _borrarLista() {
        if (!this.lista || !window.confirm(`¿Borrar la playlist «${this.lista.nombre}»? Las canciones quedan.`)) return;
        await listas.borrar(this.lista.id);
        $(this.el, '[data-filtro-canciones]').value = 'todas';
        this._refrescarCanciones();
    }

    async _agregarALista(sel) {
        const l = (this._listas || []).find((x) => x.id === sel.value);
        const id = sel.dataset.listaAgregar;
        sel.value = '';
        if (!l || l.canciones.includes(id)) return;
        await listas.guardar({ ...l, canciones: [...l.canciones, id] });
        this._toast(`Agregada a «${l.nombre}».`);
        this._refrescarCanciones();
    }

    async _quitarDeLista(id) {
        if (!this.lista) return;
        await listas.guardar({ ...this.lista, canciones: this.lista.canciones.filter((x) => x !== id) });
        this._refrescarCanciones();
    }

    // ------------------------------------------------------------------ varios

    _medidores() {
        const loop = () => {
            if (this.audio.listo) {
                $$(this.el, '[data-vu]').forEach((v) => {
                    const n = this.audio.nivel(v.dataset.vu);
                    v.style.transform = v.parentElement.classList.contains('est-vu--v') ? `scaleY(${n})` : `scaleX(${n})`;
                });
            }
            requestAnimationFrame(loop);
        };
        requestAnimationFrame(loop);
        this._pintarPulsos();
    }

    _toast(msg) {
        const t = $(this.el, '[data-toast]');
        t.textContent = msg;
        t.hidden = false;
        clearTimeout(this._tToast);
        this._tToast = setTimeout(() => { t.hidden = true; }, 3500);
    }
}

Estudio.prototype._abrirDesdeUrl = function abrirDesdeUrl() {
    const q = new URLSearchParams(window.location.search);
    const toque = q.get('toque');
    const muestra = q.get('muestra');
    if (!toque && !muestra) return;
    this._mostrarTab('escribir');
    this.escribir.abrir(toque ? 'toque' : 'muestra', toque || muestra, { silencioso: false });
};

function montar() {
    document.querySelectorAll('[data-estudio]').forEach((el) => {
        if (el.dataset.montado) return;
        el.dataset.montado = '1';
        window.estudio = new Estudio(el);
    });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', montar);
else montar();
