/**
 * Pestaña «Escribir» del estudio: crear o modificar partituras en una matriz tambor × pulso,
 * a mano (clic en la celda) o tocando (pads, teclado o MIDI) con la partitura sonando.
 * Guarda en el mismo lugar que el editor completo: el toque del programa o una muestra.
 */
import { ticksDeCompas, normalizarPartitura, clonar, ops } from '../partitura/model.js';
import { exportarMIDI, descargarBlob } from '../partitura/exporters.js';
import { TAMBORES } from './kit.js';
import {
    LETRA, NOMBRE, PARTES, COMPASES_ESCRITURA, golpesEscribibles, resoluciones, pasoDe, pasosPorCompas,
    etiquetasDePasos, partituraNueva, compasesPlanos, escribir, borrar, celdas, manoAuto, aplicarFigura,
    invertirManos, duplicarCompas, limpiarCompasTodo, cuantizar, claveBorrador, esCompuesto, ticksDePulso,
} from './escritura.js';

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const COLOR = Object.fromEntries(TAMBORES.map((t) => [t.id, t.color]));
const NOMBRE_TAMBOR = Object.fromEntries(TAMBORES.map((t) => [t.id, t.nombre]));
const MAX_HISTORIA = 80;

export class PanelEscribir {
    /**
     * @param {HTMLElement} host
     * @param {object} estudio instancia de Estudio (audio, toques, toast, urls)
     */
    constructor(host, estudio) {
        this.host = host;
        this.e = estudio;
        this.audio = estudio.audio;
        this.puedeEditar = estudio.puedeEditar;
        this.destino = { tipo: 'nuevo', slug: null, nombre: 'Ritmo nuevo' };
        this.score = partituraNueva();
        this.resol = '16';
        this.activo = 'repique';
        this.golpe = {};
        this.mano = 'auto';
        this.sel = { sectionIdx: 0, measureIdx: 0, k: 0 };
        this.enVivo = false;
        this.historia = [];
        this.futuro = [];
        this.sucio = false;
        this.tocando = false;
        this.render();
        this._restaurarBorrador(true);
    }

    get paso() {
        return pasoDe(this.score.timeSignature, this.resol);
    }

    // ------------------------------------------------------------------ estructura

    render() {
        const ts = this.score.timeSignature;
        const compas = `${ts.num}/${ts.den}`;
        this.host.innerHTML = `
            <div class="esc-cab">
                <label class="est-campo">Abrir
                    <select data-e="abrir" class="esc-abrir">${this._opcionesAbrir()}</select>
                </label>
                <input type="text" class="est-input esc-titulo" data-e="titulo" maxlength="160" value="${esc(this.score.title)}" aria-label="Nombre del ritmo">
                <span class="esc-estado" data-e-estado></span>
                <span class="est-barra__sp"></span>
                ${this.puedeEditar
                    ? '<button type="button" class="est-btn est-btn--primario" data-ea="guardar"><i class="bi bi-cloud-check"></i> <span>Guardar</span></button>'
                    : ''}
                <div class="esc-menu">
                    <button type="button" class="est-btn" data-ea="menu-descargar"><i class="bi bi-download"></i> Descargar</button>
                    <div class="esc-menu__lista" data-e-menu hidden>
                        <button type="button" data-ea="midi">MIDI (.mid)</button>
                        <button type="button" data-ea="json">Partitura (.json)</button>
                        <label>Abrir un .json o .mid<input type="file" accept=".json,.mid,.midi,application/json,audio/midi" data-e="importar" hidden></label>
                    </div>
                </div>
                <a class="est-btn" data-e-completo hidden target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> Editor completo</a>
            </div>
            ${this.puedeEditar ? '' : `<p class="est-nota">Podés escribir y descargar lo que quieras. Para <strong>guardarlo en la escuela</strong> (en un toque del programa o como muestra) hace falta una cuenta con permiso de edición de partituras.</p>`}

            <div class="esc-transporte">
                <button type="button" class="est-btn est-btn--metro" data-ea="play" aria-pressed="false"><i class="bi bi-play-fill"></i> Tocar</button>
                <label class="est-check"><input type="checkbox" data-e="loop" checked> Repetir</label>
                <label class="est-check"><input type="checkbox" data-e="cuenta" checked> Cuenta</label>
                <label class="est-check"><input type="checkbox" data-e="click"> Click</label>
                <label class="est-campo">Tempo <input type="number" min="40" max="240" value="${this.score.tempo}" data-e="tempo" class="esc-num"></label>
                <label class="est-campo">Compás <select data-e="compas">${COMPASES_ESCRITURA.map((c) => `<option ${c === compas ? 'selected' : ''}>${c}</option>`).join('')}${COMPASES_ESCRITURA.includes(compas) ? '' : `<option selected>${compas}</option>`}</select></label>
                <label class="est-campo">Grilla <select data-e="resol">${resoluciones(ts).map((r) => `<option value="${r.id}" ${r.id === this.resol ? 'selected' : ''}>${r.nombre}</option>`).join('')}</select></label>
                <button type="button" class="est-btn esc-vivo" data-ea="vivo" aria-pressed="${this.enVivo}" title="Lo que tocás en los pads, el teclado o la batería MIDI queda escrito"><i class="bi bi-record-fill"></i> Escribir tocando</button>
                <span class="est-barra__sp"></span>
                <button type="button" class="est-btn est-btn--chico" data-ea="deshacer" title="Deshacer (Ctrl+Z)"><i class="bi bi-arrow-counterclockwise"></i></button>
                <button type="button" class="est-btn est-btn--chico" data-ea="rehacer" title="Rehacer (Ctrl+Y)"><i class="bi bi-arrow-clockwise"></i></button>
            </div>
            <div class="esc-ayuda-vivo" data-e-vivo-ayuda hidden></div>

            <div class="esc-tambores">
                <span class="esc-rotulo">Tambores</span>
                ${TAMBORES.map((t) => {
                    const on = this.score.instruments.some((i) => i.id === t.id);
                    return `<button type="button" class="esc-chip ${on ? 'is-on' : ''}" style="--c:${t.color}" data-ea="tambor" data-inst="${t.id}">${on ? '✓' : '+'} ${esc(t.nombre)}</button>`;
                }).join('')}
            </div>

            <div class="esc-herr" data-e-herr></div>
            <div class="esc-matriz" data-e-matriz></div>
            <details class="esc-pads" ${this.enVivo ? 'open' : ''}>
                <summary><i class="bi bi-grid-3x2-gap"></i> Pads para escribir tocando</summary>
                <div class="est-kit est-kit--mini" data-kit></div>
            </details>
            <p class="est-nota">Clic en una celda: pone el golpe elegido (o lo saca si ya está). Clic en el nombre del tambor para elegirlo. Teclas: <kbd>1</kbd>–<kbd>7</kbd> golpe, <kbd>0</kbd> borrar, <kbd>←</kbd><kbd>→</kbd> moverse, <kbd>Espacio</kbd> tocar/parar, <kbd>Ctrl</kbd>+<kbd>Z</kbd> deshacer. Tresillos, repeticiones y señas: en el editor completo.</p>
        `;
        this._pintarHerramientas();
        this._pintarMatriz();
        this._pintarEstado();
        this._linkCompleto();
        this.e._pintarPads?.();
    }

    _opcionesAbrir() {
        const d = this.destino;
        const sel = (tipo, slug) => (d.tipo === tipo && (d.slug || null) === (slug || null) ? 'selected' : '');
        const toques = this.e.toques.filter((t) => t.digital || this.puedeEditar);
        return `
            <option value="nuevo:" ${sel('nuevo', null)}>➕ Ritmo nuevo</option>
            ${toques.length ? `<optgroup label="Toques del programa">${toques.map((t) => `<option value="toque:${esc(t.slug)}" ${sel('toque', t.slug)}>${t.digital ? '' : '✎ '}${esc(t.nombre)} · ${t.año}°${t.digital ? '' : ' (crear partitura)'}</option>`).join('')}</optgroup>` : ''}
            ${this.e.muestras.length ? `<optgroup label="Muestras">${this.e.muestras.map((m) => `<option value="muestra:${esc(m.slug)}" ${sel('muestra', m.slug)}>${esc(m.nombre)}</option>`).join('')}</optgroup>` : ''}`;
    }

    _pintarHerramientas() {
        const inst = this.activo;
        const golpes = golpesEscribibles(inst);
        if (!golpes.includes(this.golpe[inst])) this.golpe[inst] = golpes[0];
        const planos = compasesPlanos(this.score);
        const actual = planos.find((p) => p.sectionIdx === this.sel.sectionIdx && p.measureIdx === this.sel.measureIdx) || planos[0];
        const sec = this.score.sections[this.sel.sectionIdx];
        const nombres = [...new Set([...PARTES, ...this.score.sections.map((s) => s.name)])];
        this.host.querySelector('[data-e-herr]').innerHTML = `
            <div class="esc-fila" style="--c:${COLOR[inst] || '#888'}">
                <span class="esc-activo">${esc(NOMBRE_TAMBOR[inst] || inst)}</span>
                ${golpes.map((g, i) => `<button type="button" class="esc-golpe ${this.golpe[inst] === g ? 'is-on' : ''}" data-ea="golpe" data-golpe="${g}"><b>${esc(LETRA[g] || g)}</b> ${esc(NOMBRE[g] || g)} <kbd>${i + 1}</kbd></button>`).join('')}
                <button type="button" class="esc-golpe ${this.golpe[inst] === '__borrar' ? 'is-on' : ''}" data-ea="golpe" data-golpe="__borrar"><b>·</b> Borrar <kbd>0</kbd></button>
                <span class="esc-sep"></span>
                <span class="esc-rotulo">Mano</span>
                ${[['auto', 'Auto D-I'], ['D', 'D'], ['I', 'I'], ['', 'Sin']].map(([v, t]) => `<button type="button" class="esc-mano ${this.mano === v ? 'is-on' : ''}" data-ea="mano" data-mano="${v}">${t}</button>`).join('')}
                <button type="button" class="est-btn est-btn--chico" data-ea="invertir">Invertir D↔I</button>
            </div>
            <div class="esc-fila">
                <span class="esc-rotulo">Compás #${actual?.n || 1}</span>
                <label class="est-campo">Parte
                    <select data-e="parte">${nombres.map((n) => `<option ${n === sec?.name ? 'selected' : ''}>${esc(n)}</option>`).join('')}<option value="__otro">Otro nombre…</option></select>
                </label>
                <button type="button" class="est-btn est-btn--chico" data-ea="compas-mas"><i class="bi bi-plus"></i> Compás</button>
                <button type="button" class="est-btn est-btn--chico" data-ea="compas-dup">Duplicar</button>
                <button type="button" class="est-btn est-btn--chico" data-ea="compas-limpiar">Limpiar</button>
                <button type="button" class="est-btn est-btn--chico" data-ea="compas-quitar">Quitar</button>
                <button type="button" class="est-btn est-btn--chico" data-ea="parte-mas"><i class="bi bi-plus"></i> Parte nueva</button>
                <span class="esc-sep"></span>
                <span class="esc-rotulo">Figuras rápidas</span>
                ${[['pulsos', esCompuesto(this.score.timeSignature) ? 'Pulsos' : 'Negras'], ['corcheas', 'Corcheas'], ['semicorcheas', 'Semicorcheas'], ['contratiempo', 'Contratiempo'], ['sincopa', 'Síncopa']]
                    .map(([id, t]) => `<button type="button" class="est-btn est-btn--chico" data-ea="figura" data-figura="${id}">${t}</button>`).join('')}
            </div>`;
    }

    _pintarMatriz() {
        const cont = this.host.querySelector('[data-e-matriz]');
        const ts = this.score.timeSignature;
        const paso = this.paso;
        const n = pasosPorCompas(ts, paso);
        const etiquetas = etiquetasDePasos(ts, paso);
        const pulso = Math.max(1, Math.round(ticksDePulso(ts) / paso));
        const insts = this.score.instruments.filter((i) => i.id !== 'todos');
        let num = 0;
        cont.style.setProperty('--pasos', n);
        cont.innerHTML = this.score.sections.map((sec, si) => `
            <div class="esc-parte"><span>${esc(sec.name || 'Parte')}</span><small>${sec.measures.length} compás${sec.measures.length === 1 ? '' : 'es'}</small></div>
            ${sec.measures.map((m, mi) => {
                num++;
                const activo = si === this.sel.sectionIdx && mi === this.sel.measureIdx;
                return `<div class="esc-compas ${activo ? 'is-activo' : ''}" data-si="${si}" data-mi="${mi}">
                    <div class="esc-grilla">
                        <button type="button" class="esc-num-compas" data-ea="compas" data-si="${si}" data-mi="${mi}">${num}</button>
                        ${etiquetas.map((t, k) => `<span class="esc-paso ${k % pulso === 0 ? 'is-pulso' : ''}" data-k="${k}">${esc(t)}</span>`).join('')}
                        ${insts.map((ins) => {
                            const cs = celdas(this.score, si, mi, ins.id, paso);
                            return `<button type="button" class="esc-inst ${ins.id === this.activo ? 'is-on' : ''} ${ins.mute ? 'is-mute' : ''}" style="--c:${COLOR[ins.id] || '#888'}" data-ea="activo" data-inst="${ins.id}" title="Elegir ${esc(NOMBRE_TAMBOR[ins.id] || ins.id)}">
                                    <span>${esc(NOMBRE_TAMBOR[ins.id] || ins.id)}</span><i data-ea="mute" data-inst="${ins.id}" title="Silenciar al tocar">M</i></button>
                                ${cs.map((c, k) => {
                                    const sel = activo && k === this.sel.k && ins.id === this.activo;
                                    const cls = `esc-celda ${c.tipo === 'golpe' ? 'is-golpe' : ''} ${c.tipo === 'fuera' ? 'is-fuera' : ''} ${c.tipo === 'sostiene' ? 'is-sostiene' : ''} ${sel ? 'is-sel' : ''} ${k % pulso === 0 ? 'is-pulso' : ''}`;
                                    const txt = c.tipo === 'golpe' ? `<b>${esc(LETRA[c.stroke] || c.stroke)}</b>${c.mano ? `<small>${c.mano}</small>` : ''}` : c.tipo === 'fuera' ? '<b>3</b>' : '';
                                    return `<button type="button" class="${cls}" style="--c:${COLOR[ins.id] || '#888'}" data-ea="celda" data-si="${si}" data-mi="${mi}" data-inst="${ins.id}" data-k="${k}" aria-label="${esc(NOMBRE_TAMBOR[ins.id] || ins.id)} compás ${num} paso ${k + 1}${c.tipo === 'golpe' ? `: ${esc(NOMBRE[c.stroke] || c.stroke)}` : ''}">${txt}</button>`;
                                }).join('')}`;
                        }).join('')}
                    </div>
                </div>`;
            }).join('')}`).join('');
    }

    _pintarEstado() {
        const el = this.host.querySelector('[data-e-estado]');
        const d = this.destino;
        const donde = d.tipo === 'toque' ? 'Toque del programa' : d.tipo === 'muestra' ? 'Muestra' : 'Sin guardar en la escuela';
        el.innerHTML = `${esc(donde)}${this.sucio ? ' · <span class="esc-sucio">cambios sin guardar</span>' : ''}`;
        const b = this.host.querySelector('[data-ea="guardar"] span');
        if (b) b.textContent = d.tipo === 'nuevo' ? 'Guardar como muestra' : 'Guardar';
    }

    _linkCompleto() {
        const a = this.host.querySelector('[data-e-completo]');
        const d = this.destino;
        let url = null;
        if (this.puedeEditar && d.tipo === 'toque') url = this.e.urls.editorToque.replace('__SLUG__', encodeURIComponent(d.slug));
        if (this.puedeEditar && d.tipo === 'muestra') url = this.e.urls.editorMuestra.replace('__SLUG__', encodeURIComponent(d.slug));
        a.hidden = !url || this.sucio;
        if (url) a.href = url;
    }

    // ------------------------------------------------------------------ cambios

    _cambiar(nuevo, { repintar = true } = {}) {
        if (!nuevo) return false;
        this.historia.push(this.score);
        if (this.historia.length > MAX_HISTORIA) this.historia.shift();
        this.futuro = [];
        this.score = nuevo;
        this.sucio = true;
        this._guardarBorrador();
        this._refrescarSonando();
        if (repintar) {
            this._pintarMatriz();
            this._pintarEstado();
            this._linkCompleto();
        }
        return true;
    }

    deshacer() {
        if (!this.historia.length) return;
        this.futuro.push(this.score);
        this.score = this.historia.pop();
        this.sucio = true;
        this._despuesDeHistoria();
    }

    rehacer() {
        if (!this.futuro.length) return;
        this.historia.push(this.score);
        this.score = this.futuro.pop();
        this.sucio = true;
        this._despuesDeHistoria();
    }

    _despuesDeHistoria() {
        this._guardarBorrador();
        this._refrescarSonando();
        this._asegurarSel();
        this.render();
    }

    _asegurarSel() {
        const sec = this.score.sections[this.sel.sectionIdx];
        if (!sec) this.sel = { sectionIdx: 0, measureIdx: 0, k: 0 };
        else if (!sec.measures[this.sel.measureIdx]) this.sel = { ...this.sel, measureIdx: sec.measures.length - 1 };
        const n = pasosPorCompas(this.score.timeSignature, this.paso);
        if (this.sel.k >= n) this.sel.k = n - 1;
        if (!this.score.instruments.some((i) => i.id === this.activo)) this.activo = this.score.instruments.find((i) => i.id !== 'todos')?.id || 'repique';
    }

    /** Pone (o saca) el golpe elegido en una celda. */
    _celda(si, mi, instId, k, { forzarPoner = false, stroke = null, preescucha = true } = {}) {
        const paso = this.paso;
        const c = celdas(this.score, si, mi, instId, paso)[k];
        if (!c) return;
        if (c.tipo === 'fuera') {
            this.e._toast('Ese pulso tiene tresillos o figuras que no caen en la grilla: editalo en el editor completo.');
            return;
        }
        const elegido = stroke || this.golpe[instId] || golpesEscribibles(instId)[0];
        const pos = { sectionIdx: si, measureIdx: mi, instId, k, paso };
        if (elegido === '__borrar' || (!forzarPoner && c.tipo === 'golpe' && c.stroke === elegido)) {
            if (c.tipo === 'golpe') this._cambiar(borrar(this.score, pos));
            return;
        }
        let mano = this.mano === 'auto' ? manoAuto(this.score, si, mi, instId, k, paso) : (this.mano || null);
        if (c.tipo === 'golpe' && !forzarPoner && this.mano === 'auto') mano = c.mano;
        this._cambiar(escribir(this.score, { ...pos, stroke: elegido, mano }));
        if (preescucha) this.audio.golpe(instId, elegido, 0.8);
    }

    _mover(dk) {
        const planos = compasesPlanos(this.score);
        const n = pasosPorCompas(this.score.timeSignature, this.paso);
        let idx = planos.findIndex((p) => p.sectionIdx === this.sel.sectionIdx && p.measureIdx === this.sel.measureIdx);
        let k = this.sel.k + dk;
        if (k >= n) { k = 0; idx = (idx + 1) % planos.length; }
        if (k < 0) { k = n - 1; idx = (idx - 1 + planos.length) % planos.length; }
        const p = planos[Math.max(0, idx)];
        this.sel = { sectionIdx: p.sectionIdx, measureIdx: p.measureIdx, k };
        this._pintarMatriz();
    }

    // ------------------------------------------------------------------ eventos (los llama Estudio)

    async clic(b) {
        const a = b.dataset.ea;
        const si = Number(b.dataset.si);
        const mi = Number(b.dataset.mi);
        if (a === 'celda') {
            this.activo = b.dataset.inst;
            this.sel = { sectionIdx: si, measureIdx: mi, k: Number(b.dataset.k) };
            this._celda(si, mi, b.dataset.inst, Number(b.dataset.k));
            this._pintarHerramientas();
            this._pintarMatriz();
            return;
        }
        if (a === 'mute') {
            const out = clonar(this.score);
            const ins = out.instruments.find((i) => i.id === b.dataset.inst);
            if (ins) ins.mute = !ins.mute;
            this.score = out;
            this._refrescarSonando();
            this._pintarMatriz();
            return;
        }
        if (a === 'activo') { this.activo = b.dataset.inst; this._pintarHerramientas(); this._pintarMatriz(); return; }
        if (a === 'compas') { this.sel = { sectionIdx: si, measureIdx: mi, k: 0 }; this._pintarHerramientas(); this._pintarMatriz(); return; }
        if (a === 'golpe') { this.golpe[this.activo] = b.dataset.golpe; this._pintarHerramientas(); if (b.dataset.golpe !== '__borrar') this.audio.golpe(this.activo, b.dataset.golpe, 0.8); return; }
        if (a === 'mano') { this.mano = b.dataset.mano; this._pintarHerramientas(); return; }
        if (a === 'invertir') { this._cambiar(invertirManos(this.score, { ...this.sel, instId: this.activo })); return; }
        if (a === 'figura') {
            const g = this.golpe[this.activo];
            this._cambiar(aplicarFigura(this.score, {
                ...this.sel, instId: this.activo, paso: this.paso, tipo: b.dataset.figura,
                stroke: !g || g === '__borrar' ? golpesEscribibles(this.activo)[0] : g,
                manos: this.mano === 'auto' ? 'auto' : (this.mano || null),
            }));
            return;
        }
        if (a === 'compas-mas') {
            const out = clonar(this.score);
            if (ops.insertarCompas(out, this.sel.sectionIdx, this.sel.measureIdx)) {
                this.sel = { ...this.sel, measureIdx: this.sel.measureIdx + 1, k: 0 };
                this._cambiar(out);
                this._pintarHerramientas();
            }
            return;
        }
        if (a === 'compas-dup') { this._cambiar(duplicarCompas(this.score, this.sel)); this.sel = { ...this.sel, measureIdx: this.sel.measureIdx + 1 }; this._pintarHerramientas(); this._pintarMatriz(); return; }
        if (a === 'compas-limpiar') { this._cambiar(limpiarCompasTodo(this.score, this.sel)); return; }
        if (a === 'compas-quitar') {
            const out = clonar(this.score);
            const sec = out.sections[this.sel.sectionIdx];
            if (sec.measures.length > 1) ops.borrarCompas(out, this.sel.sectionIdx, this.sel.measureIdx);
            else if (out.sections.length > 1) ops.borrarSeccion(out, this.sel.sectionIdx);
            else { this.e._toast('Tiene que quedar al menos un compás.'); return; }
            this._cambiar(out, { repintar: false });
            this._asegurarSel();
            this._pintarHerramientas();
            this._pintarMatriz();
            this._pintarEstado();
            return;
        }
        if (a === 'parte-mas') {
            const nombre = (window.prompt('Nombre de la parte (Llamada, Base, Corte 1…)', 'Corte 1') || '').trim().slice(0, 40);
            if (!nombre) return;
            const out = clonar(this.score);
            ops.agregarSeccion(out, nombre);
            this.sel = { sectionIdx: out.sections.length - 1, measureIdx: 0, k: 0 };
            this._cambiar(out);
            this._pintarHerramientas();
            return;
        }
        if (a === 'tambor') return this._toggleTambor(b.dataset.inst);
        if (a === 'play') return this.tocando ? this.parar() : this.tocar();
        if (a === 'vivo') return this._toggleVivo();
        if (a === 'deshacer') return this.deshacer();
        if (a === 'rehacer') return this.rehacer();
        if (a === 'guardar') return this.guardar();
        if (a === 'menu-descargar') { const m = this.host.querySelector('[data-e-menu]'); m.hidden = !m.hidden; return; }
        if (a === 'midi') { this._menu(false); exportarMIDI(normalizarPartitura(this._conTitulo())); return; }
        if (a === 'json') {
            this._menu(false);
            const s = normalizarPartitura(this._conTitulo());
            descargarBlob(new Blob([JSON.stringify(s, null, 2)], { type: 'application/json' }), `${(s.title || 'ritmo').replace(/[^\p{L}\p{N}]+/gu, '-').toLowerCase()}.json`);
        }
    }

    async cambio(t, final) {
        const k = t.dataset.e;
        if (!k) return;
        if (k === 'abrir' && final) {
            const [tipo, slug] = t.value.split(':');
            if (this.sucio && !window.confirm('Hay cambios sin guardar. Quedan como borrador en este navegador. ¿Abrir otro ritmo igual?')) {
                t.innerHTML = this._opcionesAbrir();
                return;
            }
            return this.abrir(tipo, slug || null);
        }
        if (k === 'titulo' && final) {
            const out = clonar(this.score);
            out.title = t.value.trim().slice(0, 160) || 'Ritmo nuevo';
            this._cambiar(out, { repintar: false });
            this._pintarEstado();
            return;
        }
        if (k === 'tempo' && final) {
            const out = clonar(this.score);
            out.tempo = Math.max(40, Math.min(240, Math.round(Number(t.value) || 100)));
            t.value = out.tempo;
            this._cambiar(out, { repintar: false });
            this._pintarEstado();
            if (this.tocando) this.tocar();
            return;
        }
        if (k === 'compas' && final) {
            const [num, den] = t.value.split('/').map(Number);
            const tiene = this.score.sections.some((s) => s.measures.some((m) => Object.values(m.voces).some((v) => v.some((n) => !n.rest))));
            if (tiene && !window.confirm('Cambiar el compás puede recortar o mover golpes de cada compás. ¿Seguir? (Se puede deshacer)')) {
                t.value = `${this.score.timeSignature.num}/${this.score.timeSignature.den}`;
                return;
            }
            const out = clonar(this.score);
            ops.setCompasMetrico(out, num, den);
            this.resol = resoluciones(out.timeSignature).some((r) => r.id === this.resol) ? this.resol : '8';
            this._cambiar(out, { repintar: false });
            this._asegurarSel();
            this.render();
            return;
        }
        if (k === 'resol' && final) { this.resol = t.value; this._asegurarSel(); this._pintarMatriz(); return; }
        if (k === 'parte' && final) {
            let nombre = t.value;
            if (nombre === '__otro') nombre = (window.prompt('Nombre de la parte') || '').trim().slice(0, 40);
            if (!nombre) { this._pintarHerramientas(); return; }
            const out = clonar(this.score);
            out.sections[this.sel.sectionIdx].name = nombre;
            this._cambiar(out);
            this._pintarHerramientas();
            return;
        }
        if (k === 'importar' && final) return this._importar(t);
    }

    /** Teclas en la pestaña Escribir. Devuelve true si la usó. */
    tecla(e) {
        if ((e.ctrlKey || e.metaKey) && e.code === 'KeyZ') { e.preventDefault(); if (e.shiftKey) this.rehacer(); else this.deshacer(); return true; }
        if ((e.ctrlKey || e.metaKey) && e.code === 'KeyY') { e.preventDefault(); this.rehacer(); return true; }
        if (e.ctrlKey || e.metaKey || e.altKey) return false;
        if (e.code === 'Space') {
            e.preventDefault();
            if (document.activeElement && document.activeElement !== document.body) document.activeElement.blur();
            if (this.tocando) this.parar(); else this.tocar();
            return true;
        }
        if (e.code === 'ArrowRight' || e.code === 'ArrowLeft') { e.preventDefault(); this._mover(e.code === 'ArrowRight' ? 1 : -1); return true; }
        const golpes = golpesEscribibles(this.activo);
        const d = /^Digit(\d)$/.exec(e.code);
        if (d) {
            e.preventDefault();
            const n = Number(d[1]);
            if (n === 0) {
                this._cambiar(borrar(this.score, { ...this.sel, instId: this.activo, paso: this.paso }));
            } else if (golpes[n - 1]) {
                this.golpe[this.activo] = golpes[n - 1];
                this._celda(this.sel.sectionIdx, this.sel.measureIdx, this.activo, this.sel.k, { forzarPoner: true });
                this._pintarHerramientas();
            }
            return true;
        }
        if (e.code === 'Delete' || e.code === 'Backspace') {
            e.preventDefault();
            this._cambiar(borrar(this.score, { ...this.sel, instId: this.activo, paso: this.paso }));
            return true;
        }
        return false;
    }

    /**
     * Golpe tocado (pad, teclado o MIDI). Con «Escribir tocando» queda escrito:
     * sonando → en el pulso donde cayó; parado → en la celda elegida, y avanza.
     */
    alGolpe({ instId, stroke, t }) {
        if (!this.enVivo) return;
        if (!this.score.instruments.some((i) => i.id === instId)) {
            const out = clonar(this.score);
            ops.setInstrumentos(out, [...out.instruments.map((i) => i.id), instId]);
            this._cambiar(out, { repintar: false });
        }
        const golpes = golpesEscribibles(instId);
        const g = golpes.includes(stroke) ? stroke : golpes[0];
        const motor = this.audio.toque;
        if (this.tocando && motor.playing) {
            const lat = (this.audio.latenciaMs() || 0) / 1000;
            const musical = t - lat - motor._t0;
            const p = cuantizar(musical, motor._measureStarts || [], ticksDeCompas(this.score.timeSignature), this.paso);
            if (!p || musical < (motor._countInSec || 0) - 0.15) return;
            const c = celdas(this.score, p.sectionIdx, p.measureIdx, instId, this.paso)[p.k];
            if (c?.tipo === 'golpe' && c.stroke === g) return;
            const mano = this.mano === 'auto' ? manoAuto(this.score, p.sectionIdx, p.measureIdx, instId, p.k, this.paso) : (this.mano || null);
            this._cambiar(escribir(this.score, { ...p, instId, paso: this.paso, stroke: g, mano }));
            return;
        }
        this.activo = instId;
        this.golpe[instId] = g;
        this._celda(this.sel.sectionIdx, this.sel.measureIdx, instId, this.sel.k, { forzarPoner: true, stroke: g, preescucha: false });
        this._mover(1);
        this._pintarHerramientas();
    }

    _toggleVivo() {
        this.enVivo = !this.enVivo;
        const b = this.host.querySelector('[data-ea="vivo"]');
        b.setAttribute('aria-pressed', String(this.enVivo));
        const ayuda = this.host.querySelector('[data-e-vivo-ayuda]');
        ayuda.hidden = !this.enVivo;
        if (this.enVivo) this.host.querySelector('.esc-pads').open = true;
        ayuda.innerHTML = '<i class="bi bi-record-fill"></i> <strong>Escribiendo.</strong> Con la partitura sonando (Tocar), lo que toques en los pads, el teclado o la batería MIDI queda en el pulso más cercano de la grilla, vuelta tras vuelta: podés grabar un tambor y después otro encima. Parado, cada golpe va en la celda elegida y avanza un paso.';
    }

    _toggleTambor(id) {
        const ids = this.score.instruments.map((i) => i.id);
        const on = ids.includes(id);
        if (on && ids.filter((x) => x !== 'todos').length <= 1) return;
        if (on) {
            const tiene = this.score.sections.some((s) => s.measures.some((m) => (m.voces[id] || []).some((n) => !n.rest)));
            if (tiene && !window.confirm(`¿Sacar ${NOMBRE_TAMBOR[id]} de la partitura? Se borra lo que tiene escrito (se puede deshacer).`)) return;
        }
        const out = clonar(this.score);
        ops.setInstrumentos(out, on ? ids.filter((x) => x !== id) : [...ids, id]);
        this._cambiar(out, { repintar: false });
        this._asegurarSel();
        this.render();
    }

    _menu(abierto) {
        const m = this.host.querySelector('[data-e-menu]');
        if (m) m.hidden = !abierto;
    }

    _conTitulo() {
        const s = clonar(this.score);
        const t = this.host.querySelector('[data-e="titulo"]')?.value.trim();
        if (t) s.title = t;
        return s;
    }

    // ------------------------------------------------------------------ sonar

    async tocar() {
        await this.e._encender();
        this.e._stopToque?.();
        const motor = this.audio.toque;
        motor.stop();
        motor.metronomo = this.host.querySelector('[data-e="click"]').checked;
        motor.metroGain = this.e.s.mezcla.metronomo;
        const n = pasosPorCompas(this.score.timeSignature, this.paso);
        motor.onClock = ({ sectionIdx, measureIdx, frac, countIn }) => {
            this.host.querySelectorAll('.esc-compas.is-sonando').forEach((x) => x.classList.remove('is-sonando'));
            this.host.querySelectorAll('.esc-celda.is-cursor').forEach((x) => x.classList.remove('is-cursor'));
            if (countIn) return;
            const c = this.host.querySelector(`.esc-compas[data-si="${sectionIdx}"][data-mi="${measureIdx}"]`);
            if (!c) return;
            c.classList.add('is-sonando');
            const k = Math.min(n - 1, Math.floor(frac * n));
            c.querySelectorAll(`.esc-celda[data-k="${k}"]`).forEach((x) => x.classList.add('is-cursor'));
        };
        motor.onStop = () => this._marcarParado();
        this.tocando = true;
        const b = this.host.querySelector('[data-ea="play"]');
        b.setAttribute('aria-pressed', 'true');
        b.innerHTML = '<i class="bi bi-stop-fill"></i> Parar';
        await motor.play(normalizarPartitura(this.score), {
            loop: this.host.querySelector('[data-e="loop"]').checked,
            countIn: this.host.querySelector('[data-e="cuenta"]').checked,
        });
    }

    parar() {
        this.audio.toque.stop();
        this._marcarParado();
    }

    _marcarParado() {
        this.tocando = false;
        const b = this.host.querySelector('[data-ea="play"]');
        if (b) { b.setAttribute('aria-pressed', 'false'); b.innerHTML = '<i class="bi bi-play-fill"></i> Tocar'; }
        this.host.querySelectorAll('.is-sonando, .is-cursor').forEach((x) => x.classList.remove('is-sonando', 'is-cursor'));
    }

    /** Lo editado suena desde la próxima vuelta del loop (sin cortar lo que está sonando). */
    _refrescarSonando() {
        const motor = this.audio.toque;
        if (!this.tocando || !motor.playing) return;
        const s = normalizarPartitura(this.score);
        motor._score = s;
        motor._scoreBase = s;
    }

    // ------------------------------------------------------------------ abrir y guardar

    async abrir(tipo, slug, { silencioso = false } = {}) {
        this.parar();
        try {
            let score;
            let nombre;
            if (tipo === 'toque' || tipo === 'muestra') {
                const url = (tipo === 'toque' ? this.e.urls.toque : this.e.urls.muestra).replace('__SLUG__', encodeURIComponent(slug));
                const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!r.ok) throw new Error(r.status === 403 ? 'Ese toque es de un año que todavía no cursás.' : r.status === 401 ? 'Entrá con tu cuenta para abrir los toques.' : 'No se pudo abrir.');
                const data = await r.json();
                nombre = data.nombre;
                score = data.score ? normalizarPartitura(data.score) : null;
                if (!score) {
                    score = partituraNueva({ titulo: nombre });
                    if (!silencioso) this.e._toast(`«${nombre}» todavía no tiene partitura: arrancás de una en blanco.`);
                }
                score.title = nombre;
            } else {
                nombre = 'Ritmo nuevo';
                score = partituraNueva();
            }
            this.destino = { tipo, slug, nombre };
            this.score = score;
            this.resol = esCompuesto(score.timeSignature) ? '8' : '16';
            this.historia = [];
            this.futuro = [];
            this.sucio = false;
            this.sel = { sectionIdx: 0, measureIdx: 0, k: 0 };
            this._asegurarSel();
            this.render();
            this._restaurarBorrador();
        } catch (err) {
            this.e._toast(err.message);
            this.render();
        }
    }

    async guardar() {
        if (!this.puedeEditar) return;
        const score = normalizarPartitura(this._conTitulo());
        const d = this.destino;
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const enviar = async (url, body) => {
            const r = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ editor_nombre: 'Estudio', ...body }),
            });
            const data = await r.json().catch(() => ({}));
            if (!r.ok || data.ok === false) {
                const msg = data.error || data.message || (r.status === 419 ? 'La sesión venció: recargá la página (el borrador queda guardado).' : 'No se pudo guardar.');
                throw new Error(msg);
            }
            return data;
        };
        const b = this.host.querySelector('[data-ea="guardar"]');
        b.disabled = true;
        try {
            if (d.tipo === 'toque') {
                const data = await enviar(this.e.urls.guardarToque.replace('__SLUG__', encodeURIComponent(d.slug)), { score, nota: 'Desde el Estudio' });
                const t = this.e.toques.find((x) => x.slug === d.slug);
                if (t) { t.digital = true; t.tempo = score.tempo; }
                this.e._toast(`Partitura de «${d.nombre}» guardada${data.version ? ` (versión ${data.version})` : ''}.`);
            } else if (d.tipo === 'muestra') {
                await enviar(this.e.urls.guardarMuestra.replace('__SLUG__', encodeURIComponent(d.slug)), { score });
                this.e._toast(`Muestra «${d.nombre}» guardada.`);
            } else {
                const nombre = (window.prompt('Nombre de la muestra', score.title || 'Ritmo nuevo') || '').trim();
                if (nombre.length < 2) return;
                const data = await enviar(this.e.urls.crearMuestra, { nombre, score });
                this._borrarBorrador();
                this.e.muestras.push({ slug: data.slug, nombre: data.nombre, tempo: score.tempo });
                this.e.muestras.sort((a, x) => a.nombre.localeCompare(x.nombre, 'es'));
                this.destino = { tipo: 'muestra', slug: data.slug, nombre: data.nombre };
                this.score.title = data.nombre;
                this.e._toast(`Guardado como muestra «${data.nombre}».`);
            }
            this._borrarBorrador();
            this.sucio = false;
            this.render();
            this.e._pintarToques?.();
        } catch (err) {
            this.e._toast(err.message);
        } finally {
            b.disabled = false;
        }
    }

    async _importar(input) {
        const f = input.files?.[0];
        input.value = '';
        this._menu(false);
        if (!f) return;
        try {
            let score;
            if (/\.midi?$/i.test(f.name)) {
                const { scoreDesdeMIDI } = await import('../partitura/midi.js');
                score = scoreDesdeMIDI(await f.arrayBuffer(), { titulo: f.name.replace(/\.[^.]+$/, ''), preferidos: TAMBORES.map((t) => t.id) });
            } else {
                score = normalizarPartitura(JSON.parse(await f.text()));
            }
            if (!score) throw new Error('El archivo no tiene una partitura válida.');
            this.parar();
            this.historia.push(this.score);
            this.score = score;
            this.sucio = true;
            this.resol = esCompuesto(score.timeSignature) ? '8' : '16';
            this._asegurarSel();
            this._guardarBorrador();
            this.render();
            this.e._toast(`«${f.name}» abierto${this.destino.tipo === 'nuevo' ? '' : ' sobre el ritmo actual: al guardar lo reemplaza'}.`);
        } catch (err) {
            this.e._toast(err.message || 'No se pudo leer el archivo.');
        }
    }

    // ------------------------------------------------------------------ borrador local

    _guardarBorrador() {
        try {
            localStorage.setItem(claveBorrador(this.destino), JSON.stringify({ t: Date.now(), destino: this.destino, score: this.score }));
        } catch { /* sin espacio */ }
    }

    _borrarBorrador() {
        try { localStorage.removeItem(claveBorrador(this.destino)); } catch { /* nada */ }
    }

    _restaurarBorrador(alArrancar = false) {
        let b = null;
        try { b = JSON.parse(localStorage.getItem(claveBorrador(this.destino)) || 'null'); } catch { b = null; }
        if (!b?.score) return;
        const score = normalizarPartitura(b.score);
        if (!score) return;
        const cuando = new Date(b.t).toLocaleString('es-AR', { dateStyle: 'short', timeStyle: 'short' });
        if (!alArrancar && !window.confirm(`Tenés un borrador de este ritmo sin guardar (${cuando}). ¿Lo recupero?`)) {
            this._borrarBorrador();
            return;
        }
        this.score = score;
        this.sucio = true;
        this.resol = esCompuesto(score.timeSignature) ? '8' : '16';
        this._asegurarSel();
        this.render();
    }
}
