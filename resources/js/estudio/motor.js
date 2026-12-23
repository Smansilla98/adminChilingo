/**
 * Audio del estudio: un canal por tambor (EQ de 3 bandas → compresor → volumen → paneo,
 * con envío a reverb), canales de música y de toque, metrónomo y grabación de la toma.
 * Los golpes usan los mismos samples grabados que las partituras (BancoSamples).
 */
import { bancoSamples } from '../partitura/samples.js';
import { MotorAudio } from '../partitura/audio.js';
import { TAMBORES, audible, rateDe, clicksDeCompas, COMPASES } from './kit.js';

export class AudioEstudio {
    constructor() {
        this.ctx = null;
        this.canales = {};
        /** Sonidos propios por pad (AudioBuffer). */
        this.propios = new Map();
        /** Sonidos propios leídos antes de encender el audio: se decodifican al iniciar. */
        this.pendientes = new Map();
        this.mezcla = null;
        this.onGolpe = null;
        this.onClick = null;
        this.metro = { activo: false, bpm: 90, compas: '4/4', subdividir: false, t0: 0, proximo: 0, timer: 0 };
        this.toque = new MotorAudio();
    }

    get listo() {
        return !!this.ctx;
    }

    async iniciar() {
        if (this.ctx) {
            if (this.ctx.state === 'suspended') await this.ctx.resume();
            return this.ctx;
        }
        const AC = window.AudioContext || window.webkitAudioContext;
        // «interactive» pide el buffer más chico que dé el sistema: menos latencia al tocar.
        const ctx = new AC({ latencyHint: 'interactive' });
        this.ctx = ctx;

        this.limiter = ctx.createDynamicsCompressor();
        this.limiter.threshold.value = -3;
        this.limiter.knee.value = 0;
        this.limiter.ratio.value = 20;
        this.limiter.attack.value = 0.002;
        this.limiter.release.value = 0.08;
        this.limiter.connect(ctx.destination);

        this.glue = ctx.createDynamicsCompressor();
        this.master = ctx.createGain();
        this.bus = ctx.createGain();
        this.bus.connect(this.glue).connect(this.master).connect(this.limiter);

        this.grabacion = ctx.createMediaStreamDestination();
        this.limiter.connect(this.grabacion);

        this.reverb = ctx.createConvolver();
        this.reverbRet = ctx.createGain();
        this.reverbRet.gain.value = 1;
        this.reverb.connect(this.reverbRet).connect(this.bus);

        TAMBORES.forEach((t) => { this.canales[t.id] = this._canal(); });

        this.musica = ctx.createGain();
        this.musica.connect(this.master);
        this.toqueBus = ctx.createGain();
        this.toqueBus.connect(this.bus);
        this.metroBus = ctx.createGain();
        this.metroBus.connect(this.master);

        // El toque de fondo usa el motor de las partituras sobre este mismo contexto.
        this.toque.ctx = ctx;
        this.toque.master = this.toqueBus;

        if (this.mezcla) this.aplicar(this.mezcla);
        for (const [id, ab] of this.pendientes) {
            try { this.propios.set(id, await ctx.decodeAudioData(ab.slice(0))); } catch { /* archivo roto */ }
        }
        this.pendientes.clear();
        if (ctx.state === 'suspended') await ctx.resume();
        await bancoSamples.precargar(ctx, TAMBORES.map((t) => t.id));
        return ctx;
    }

    _canal() {
        const ctx = this.ctx;
        const entrada = ctx.createGain();
        const grave = ctx.createBiquadFilter();
        grave.type = 'lowshelf';
        grave.frequency.value = 160;
        const medio = ctx.createBiquadFilter();
        medio.type = 'peaking';
        medio.frequency.value = 1000;
        medio.Q.value = 0.9;
        const agudo = ctx.createBiquadFilter();
        agudo.type = 'highshelf';
        agudo.frequency.value = 5000;
        const comp = ctx.createDynamicsCompressor();
        const fader = ctx.createGain();
        const pan = ctx.createStereoPanner ? ctx.createStereoPanner() : null;
        const envio = ctx.createGain();
        entrada.connect(grave).connect(medio).connect(agudo).connect(comp).connect(fader);
        if (pan) fader.connect(pan).connect(this.bus); else fader.connect(this.bus);
        fader.connect(envio).connect(this.reverb);
        // Medidor: cuánto pega este canal (para el vúmetro del mezclador).
        const medidor = ctx.createAnalyser();
        medidor.fftSize = 256;
        fader.connect(medidor);
        return { entrada, grave, medio, agudo, comp, fader, pan, envio, medidor, rate: 1 };
    }

    /** Respuesta al impulso sintética: ruido estéreo que se apaga en `seg` segundos. */
    _impulso(seg) {
        const ctx = this.ctx;
        const largo = Math.max(1, Math.floor(ctx.sampleRate * Math.max(0.2, seg)));
        const ir = ctx.createBuffer(2, largo, ctx.sampleRate);
        for (let c = 0; c < 2; c++) {
            const d = ir.getChannelData(c);
            for (let i = 0; i < largo; i++) d[i] = (Math.random() * 2 - 1) * (1 - i / largo) ** 3;
        }
        return ir;
    }

    /** Lleva la mezcla (estado del mezclador) al grafo de audio. */
    aplicar(mezcla) {
        this.mezcla = mezcla;
        if (!this.ctx) return;
        const t = this.ctx.currentTime;
        const suave = (param, v) => param.setTargetAtTime(v, t, 0.015);

        TAMBORES.forEach(({ id }) => {
            const c = mezcla.canales[id];
            const n = this.canales[id];
            if (!c || !n) return;
            suave(n.fader.gain, audible(mezcla, id) ? c.vol : 0);
            if (n.pan) suave(n.pan.pan, c.pan);
            suave(n.grave.gain, c.eq.grave);
            suave(n.medio.gain, c.eq.medio);
            suave(n.agudo.gain, c.eq.agudo);
            n.comp.threshold.value = c.comp ? -22 : 0;
            n.comp.ratio.value = c.comp ? 4 : 1;
            n.comp.attack.value = 0.004;
            n.comp.release.value = 0.15;
            suave(n.envio.gain, c.reverb);
            n.rate = rateDe(c.afinacion);
        });

        if (this._reverbSeg !== mezcla.reverbTamaño) {
            this._reverbSeg = mezcla.reverbTamaño;
            this.reverb.buffer = this._impulso(mezcla.reverbTamaño);
        }
        this.glue.threshold.value = mezcla.compGeneral ? -14 : 0;
        this.glue.ratio.value = mezcla.compGeneral ? 2.5 : 1;
        this.glue.attack.value = 0.01;
        this.glue.release.value = 0.2;
        suave(this.master.gain, mezcla.master);
        suave(this.musica.gain, mezcla.musica);
        suave(this.toqueBus.gain, mezcla.toque);
        suave(this.metroBus.gain, mezcla.metronomo);
    }

    /** Dispara un golpe ya mismo. `fuerza` 0..1 (velocidad MIDI o fija desde teclado/pantalla). */
    golpe(instId, stroke, fuerza = 0.8, tReal = null) {
        if (!this.ctx) return;
        const n = this.canales[instId];
        if (!n) return;
        const t = this.ctx.currentTime;
        const propio = this.propios.get(`${instId}:${stroke}`);
        if (propio) {
            const src = this.ctx.createBufferSource();
            src.buffer = propio;
            src.playbackRate.value = n.rate;
            const g = this.ctx.createGain();
            g.gain.value = Math.min(1, 0.9 * fuerza);
            src.connect(g).connect(n.entrada);
            src.start(t);
        } else {
            bancoSamples.disparar(this.ctx, n.entrada, instId, stroke, t, fuerza * 1.25, n.rate);
        }
        if (this.onGolpe) this.onGolpe({ instId, stroke, t: Number.isFinite(tReal) ? tReal : t, fuerza });
    }

    /** Sonido propio para un pad. Sin audio encendido queda pendiente (no se puede decodificar sin gesto). */
    async cargarPropio(id, arrayBuffer) {
        if (!this.ctx) {
            this.pendientes.set(id, arrayBuffer);
            return null;
        }
        const buf = await this.ctx.decodeAudioData(arrayBuffer.slice(0));
        this.propios.set(id, buf);
        return buf;
    }

    tienePropio(id) {
        return this.propios.has(id) || this.pendientes.has(id);
    }

    quitarPropio(id) {
        this.propios.delete(id);
        this.pendientes.delete(id);
    }

    /** Nivel 0..1 de un canal (pico reciente). */
    nivel(instId) {
        const n = this.canales[instId];
        if (!n) return 0;
        const d = new Uint8Array(n.medidor.fftSize);
        n.medidor.getByteTimeDomainData(d);
        let pico = 0;
        for (let i = 0; i < d.length; i++) pico = Math.max(pico, Math.abs(d[i] - 128));
        return Math.min(1, pico / 100);
    }

    latenciaMs() {
        if (!this.ctx) return null;
        return Math.round(((this.ctx.baseLatency || 0) + (this.ctx.outputLatency || 0)) * 1000);
    }

    // --- Metrónomo -------------------------------------------------------------------

    _click(t, fuerte, sub) {
        const ctx = this.ctx;
        const osc = ctx.createOscillator();
        const g = ctx.createGain();
        osc.type = 'square';
        osc.frequency.value = fuerte ? 1600 : sub ? 880 : 1150;
        const nivel = fuerte ? 0.3 : sub ? 0.08 : 0.17;
        g.gain.setValueAtTime(0, t);
        g.gain.linearRampToValueAtTime(nivel, t + 0.001);
        g.gain.exponentialRampToValueAtTime(0.0004, t + 0.04);
        osc.connect(g).connect(this.metroBus);
        osc.start(t);
        osc.stop(t + 0.05);
    }

    /**
     * Arranca el metrónomo. Con `cuenta` compases de cuenta antes (se avisa por onClick con
     * cuenta: true). Devuelve el instante (ctx) en que empieza el primer compás real.
     */
    async metronomo({ bpm, compas, subdividir, cuenta = 0 }) {
        await this.iniciar();
        this.pararMetronomo();
        const m = this.metro;
        Object.assign(m, { activo: true, bpm, compas, subdividir });
        const { duracion } = clicksDeCompas(bpm, compas, subdividir);
        m.inicioCuenta = this.ctx.currentTime + 0.1;
        m.t0 = m.inicioCuenta + cuenta * duracion;
        m.cuenta = cuenta;
        m.proximo = m.inicioCuenta;
        m.compasN = 0;
        const programar = () => {
            if (!m.activo) return;
            const { clicks, duracion: dur } = clicksDeCompas(m.bpm, m.compas, m.subdividir);
            while (m.proximo < this.ctx.currentTime + 0.25) {
                const enCuenta = m.compasN < m.cuenta;
                const inicio = m.proximo;
                clicks.forEach((c) => {
                    if (enCuenta && c.sub) return;
                    this._click(inicio + c.t, c.fuerte, c.sub);
                    if (this.onClick && !c.sub) {
                        const pulsos = (COMPASES[m.compas] || COMPASES['4/4']).pulsos;
                        const pulso = Math.round(c.t / (60 / m.bpm));
                        const resta = enCuenta ? (m.cuenta - m.compasN) * pulsos - pulso : 0;
                        const espera = Math.max(0, (inicio + c.t - this.ctx.currentTime) * 1000);
                        setTimeout(() => this.onClick?.({ pulso, fuerte: c.fuerte, cuenta: enCuenta, resta }), espera);
                    }
                });
                m.proximo += dur;
                m.compasN++;
            }
            m.timer = setTimeout(programar, 40);
        };
        programar();
        return m.t0;
    }

    pararMetronomo() {
        this.metro.activo = false;
        clearTimeout(this.metro.timer);
    }

    // --- Grabación de la toma ------------------------------------------------------

    grabar() {
        if (!this.ctx || typeof MediaRecorder === 'undefined') throw new Error('Este navegador no puede grabar audio.');
        const tipos = ['audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/mp4', 'audio/webm'];
        const mimeType = tipos.find((t) => MediaRecorder.isTypeSupported?.(t));
        const rec = new MediaRecorder(this.grabacion.stream, mimeType ? { mimeType } : undefined);
        const partes = [];
        rec.ondataavailable = (e) => { if (e.data.size) partes.push(e.data); };
        const fin = new Promise((resolve) => {
            rec.onstop = () => resolve(new Blob(partes, { type: rec.mimeType || 'audio/webm' }));
        });
        rec.start(250);
        return { detener: () => { rec.stop(); return fin; } };
    }

    /** Conecta un <audio> al canal de música (una sola vez por elemento). */
    conectarMusica(audioEl) {
        if (!this.ctx || audioEl._estudio) return;
        const src = this.ctx.createMediaElementSource(audioEl);
        src.connect(this.musica);
        audioEl._estudio = true;
    }
}

