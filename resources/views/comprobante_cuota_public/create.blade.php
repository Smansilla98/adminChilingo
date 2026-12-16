@extends('layouts.guest')

@section('title', 'Cargar comprobante de cuota')
@section('guest-title', 'Cargar comprobante de cuota')
@section('guest-subtitle', 'No hace falta iniciar sesión. Buscá al alumno por DNI (no se muestra el padrón).')

@push('styles')
<style>
    /* Bloques como casillas táctiles (antes un select múltiple con Ctrl + clic). */
    .cmp-checks { display: grid; gap: 8px; }
    .cmp-checks .form-check { display: flex; align-items: center; gap: 10px; min-height: 44px; margin: 0; padding: 8px 12px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface); cursor: pointer; }
    .cmp-checks .form-check:has(.form-check-input:checked) { border-color: var(--accent); background: var(--accent-soft); }
    .cmp-checks .form-check-input { float: none; margin: 0; flex: none; width: 1.25em; height: 1.25em; }
    .cmp-checks .form-check-label { flex: 1; cursor: pointer; }
</style>
@endpush

@section('content')
<form id="form-comprobante" action="{{ route('comprobante-cuota-public.store') }}" method="POST" enctype="multipart/form-data">
    @csrf
    {{-- Trampa para robots: las personas no ven este campo y lo dejan vacío. --}}
    <div class="d-none" aria-hidden="true">
        <label for="sitio_web">No completar</label>
        <input type="text" name="sitio_web" id="sitio_web" value="" tabindex="-1" autocomplete="off">
    </div>
    {{-- El DNI va primero: es lo que la persona tiene a mano. La búsqueda sigue necesitando sede, mes
         y bloque (el backend busca dentro de esos bloques), así que se dispara cuando están completos. --}}
    <div class="mb-3">
        <label class="form-label" for="dni">DNI del alumno</label>
        <input type="text" name="dni" id="dni" class="form-control" inputmode="numeric" autocomplete="off" required minlength="6" maxlength="20" placeholder="Solo números" value="{{ $prefill['dni'] ?? old('dni') }}">
    </div>
    <div class="mb-3">
        <label class="form-label" for="sede_id">Sede</label>
        <select name="sede_id" id="sede_id" class="form-select" required>
            <option value="">Elegí sede</option>
            @foreach($sedes as $s)
                <option value="{{ $s->id }}" {{ (string) ($prefill['sede_id'] ?? old('sede_id')) === (string) $s->id ? 'selected' : '' }}>{{ $s->nombre }}</option>
            @endforeach
        </select>
    </div>
    <div class="mb-3">
        <label class="form-label" for="periodo">Mes a pagar</label>
        <select id="periodo" class="form-select" required disabled>
            <option value="">Primero elegí sede</option>
        </select>
        <input type="hidden" name="año" id="año" value="{{ old('año') }}">
        <input type="hidden" name="mes" id="mes" value="{{ old('mes') }}">
    </div>
    <fieldset class="mb-3" id="wrap-bloques" aria-describedby="bloques-ayuda">
        <legend class="form-label fs-6 mb-1">Bloque(s)</legend>
        <div class="form-text mb-2" id="bloques-ayuda">Tildá el bloque donde cursa. Si va a más de uno, tildalos todos.</div>
        <div id="bloques-checks" class="cmp-checks">
            <p class="text-muted small mb-0" data-vacio>Primero elegí sede y mes.</p>
        </div>
    </fieldset>
    <div class="mb-3">
        <button type="button" class="btn btn-outline-primary" id="btn-buscar-alumno">
            <i class="bi bi-search" aria-hidden="true"></i> Buscar alumno
        </button>
        <div id="hint-alumnos" class="form-text" role="status" aria-live="polite"></div>
    </div>
    <div class="mb-3" id="wrap-alumno">
        <label class="form-label" for="alumno_id">Confirmá las iniciales</label>
        <div class="form-text mb-1">Por privacidad mostramos solo las iniciales. Con tu cuenta (app o web) lo mandás sin buscar.</div>
        <select name="alumno_id" id="alumno_id" class="form-select" required disabled>
            <option value="">Buscá con el DNI</option>
        </select>
        <input type="hidden" name="lookup_token" id="lookup_token" value="">
    </div>
    <div class="mb-3 border rounded p-3 d-none" id="panel-extra-bloques">
        <div class="fw-semibold mb-2">También podés sumar otros bloques de la misma sede</div>
        <div class="form-text">Si cursa en otro bloque del mismo mes, tildalo para mandar todo junto.</div>
        <div id="extra-bloques-checks" class="cmp-checks mt-2"></div>
    </div>
    <div class="row mb-3">
        <div class="col-md-6">
            <label class="form-label" for="fecha_pago">Fecha en que pagaste</label>
            <input id="fecha_pago" type="date" name="fecha_pago" class="form-control" value="{{ old('fecha_pago', date('Y-m-d')) }}" required>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="comprobante">Comprobante (PDF o imagen)</label>
            <input id="comprobante" type="file" name="comprobante" class="form-control" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label" for="notas">Notas (opcional)</label>
        <textarea id="notas" name="notas" class="form-control" rows="2" placeholder="Ej.: transferencia, alias, a nombre de…">{{ old('notas') }}</textarea>
    </div>
    <button type="submit" class="btn btn-primary" id="btn-enviar">Enviar comprobante</button>
</form>
@endsection

@push('scripts')
<script>
(function () {
    const sede = document.getElementById('sede_id');
    const periodo = document.getElementById('periodo');
    const año = document.getElementById('año');
    const mes = document.getElementById('mes');
    const bloquesBox = document.getElementById('bloques-checks');
    const form = document.getElementById('form-comprobante');
    const alumno = document.getElementById('alumno_id');
    const dni = document.getElementById('dni');
    const hintAlumnos = document.getElementById('hint-alumnos');
    const panelExtra = document.getElementById('panel-extra-bloques');
    const extraChecks = document.getElementById('extra-bloques-checks');
    const btnBuscar = document.getElementById('btn-buscar-alumno');
    const lookupToken = document.getElementById('lookup_token');

    async function getJson(url) {
        const r = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        const data = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(data.error || 'No se pudo completar la búsqueda');
        return data;
    }

    function resetPeriodo() {
        periodo.innerHTML = '<option value="">Cargando…</option>';
        periodo.disabled = true;
        año.value = '';
        mes.value = '';
    }
    // Una sola forma de mostrar bloques: casilla con nombre, cuota y monto (lista principal y «otros bloques»).
    function checkBloque(container, prefijo, bloqueId, texto) {
        const id = prefijo + bloqueId;
        const wrap = document.createElement('label');
        wrap.className = 'form-check';
        wrap.htmlFor = id;
        const input = document.createElement('input');
        input.className = 'form-check-input';
        input.type = 'checkbox';
        input.name = 'bloque_ids[]';
        input.id = id;
        input.value = bloqueId;
        const span = document.createElement('span');
        span.className = 'form-check-label';
        span.textContent = texto;
        wrap.appendChild(input);
        wrap.appendChild(span);
        container.appendChild(wrap);
        return input;
    }
    function monto(n) { return n != null ? '$ ' + Number(n).toLocaleString('es-AR') : ''; }
    function bloquesElegidos() {
        return Array.from(bloquesBox.querySelectorAll('input[type=checkbox]:checked')).map(i => i.value);
    }
    function mensajeBloques(texto) {
        bloquesBox.innerHTML = '';
        const p = document.createElement('p');
        p.className = 'text-muted small mb-0';
        p.textContent = texto;
        bloquesBox.appendChild(p);
    }
    function resetBloques() {
        mensajeBloques('Primero elegí sede y mes.');
    }
    function dniValido() {
        return (dni.value || '').replace(/\D/g, '').length >= 6;
    }
    function resetAlumno() {
        alumno.innerHTML = '<option value="">Buscá con el DNI</option>';
        alumno.disabled = true;
        if (lookupToken) lookupToken.value = '';
        hintAlumnos.textContent = '';
        panelExtra.classList.add('d-none');
        extraChecks.innerHTML = '';
    }

    sede.addEventListener('change', async () => {
        resetBloques();
        resetAlumno();
        if (!sede.value) {
            periodo.innerHTML = '<option value="">Primero elegí sede</option>';
            periodo.disabled = true;
            return;
        }
        resetPeriodo();
        try {
            const data = await getJson('{{ url('/pagar-cuota/api/periodos') }}?sede_id=' + encodeURIComponent(sede.value));
            periodo.innerHTML = '<option value="">Elegí mes</option>';
            (data.periodos || []).forEach(p => {
                const opt = document.createElement('option');
                opt.value = p.año + '-' + p.mes;
                opt.textContent = p.label;
                periodo.appendChild(opt);
            });
            periodo.disabled = false;
        } catch (e) {
            periodo.innerHTML = '<option value="">No se pudieron cargar períodos</option>';
        }
    });

    periodo.addEventListener('change', async () => {
        resetBloques();
        resetAlumno();
        const v = periodo.value;
        if (!v || !sede.value) return;
        const [y, m] = v.split('-');
        año.value = y;
        mes.value = m;
        try {
            const u = new URL('{{ url('/pagar-cuota/api/bloques') }}', window.location.origin);
            u.searchParams.set('sede_id', sede.value);
            u.searchParams.set('año', y);
            u.searchParams.set('mes', m);
            const data = await getJson(u.toString());
            const lista = data.bloques || [];
            if (lista.length === 0) {
                mensajeBloques('No hay bloques con cuota cargada para ese mes.');
                return;
            }
            bloquesBox.innerHTML = '';
            lista.forEach(b => {
                const input = checkBloque(bloquesBox, 'b_', b.id, b.nombre + ' — ' + monto(b.monto));
                input.addEventListener('change', () => {
                    resetAlumno();
                    // Con el DNI ya cargado, la búsqueda sale sola al tildar.
                    if (dniValido() && bloquesElegidos().length) buscarAlumno();
                });
            });
            if (lista.length === 1) {
                bloquesBox.querySelector('input').checked = true;
                if (dniValido()) buscarAlumno();
            }
        } catch (e) {
            mensajeBloques('No se pudieron cargar los bloques. Probá de nuevo.');
        }
    });

    async function buscarAlumno() {
        resetAlumno();
        const selected = bloquesElegidos();
        if ((dni.value || '').replace(/\D/g, '').length < 6) {
            hintAlumnos.textContent = 'Ingresá el DNI completo.';
            dni.focus();
            return;
        }
        if (!sede.value || !año.value || !mes.value || selected.length === 0) {
            hintAlumnos.textContent = 'Elegí sede, mes y al menos un bloque.';
            return;
        }
        try {
            const u = new URL('{{ url('/pagar-cuota/api/alumnos') }}', window.location.origin);
            u.searchParams.set('sede_id', sede.value);
            u.searchParams.set('año', año.value);
            u.searchParams.set('mes', mes.value);
            u.searchParams.set('dni', dni.value);
            u.searchParams.set('sitio_web', document.getElementById('sitio_web')?.value || '');
            selected.forEach(id => u.searchParams.append('bloque_ids[]', id));
            const data = await getJson(u.toString());
            alumno.innerHTML = '<option value="">Confirmá las iniciales</option>';
            (data.alumnos || []).forEach(a => {
                const opt = document.createElement('option');
                opt.value = a.id;
                opt.textContent = a.nombre_apellido;
                if (a.lookup_token) opt.dataset.token = a.lookup_token;
                alumno.appendChild(opt);
            });
            alumno.disabled = (data.alumnos || []).length === 0;
            if ((data.alumnos || []).length === 1) {
                alumno.value = data.alumnos[0].id;
                alumno.dispatchEvent(new Event('change'));
            }
            hintAlumnos.textContent = data.nota_multibloque || ((data.alumnos || []).length ? 'Confirmá que las iniciales son las del alumno.' : '');
        } catch (e) {
            hintAlumnos.textContent = e.message || 'No se pudo buscar.';
        }
    }

    btnBuscar.addEventListener('click', buscarAlumno);
    dni.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') {
            ev.preventDefault();
            buscarAlumno();
        }
    });

    form.addEventListener('submit', (ev) => {
        if (bloquesElegidos().length === 0) {
            ev.preventDefault();
            hintAlumnos.textContent = 'Tildá al menos un bloque.';
            bloquesBox.querySelector('input')?.focus();
        }
    });

    alumno.addEventListener('change', async () => {
        extraChecks.innerHTML = '';
        const opt = alumno.selectedOptions[0];
        if (lookupToken) lookupToken.value = opt?.dataset?.token || '';
        if (!alumno.value || !sede.value || !año.value || !mes.value) {
            panelExtra.classList.add('d-none');
            return;
        }
        const selected = bloquesElegidos().map(v => parseInt(v, 10));
        try {
            const u = new URL('{{ url('/pagar-cuota/api/alumno-otros-bloques') }}', window.location.origin);
            u.searchParams.set('alumno_id', alumno.value);
            u.searchParams.set('lookup_token', lookupToken?.value || '');
            u.searchParams.set('sede_id', sede.value);
            u.searchParams.set('año', año.value);
            u.searchParams.set('mes', mes.value);
            const data = await getJson(u.toString());
            const rows = (data.bloques_cuotas || []).filter(x => !selected.includes(x.bloque_id));
            if (rows.length === 0) {
                panelExtra.classList.add('d-none');
                return;
            }
            rows.forEach(x => {
                checkBloque(extraChecks, 'xb_', x.bloque_id, x.bloque_nombre + ' — ' + x.cuota_nombre + ' (' + monto(x.monto) + ')');
            });
            panelExtra.classList.remove('d-none');
        } catch (e) {
            panelExtra.classList.add('d-none');
        }
    });
    // Sede precargada (link con ?sede_id= o alumno con sesión): cargar sus meses de una.
    if (sede.value) sede.dispatchEvent(new Event('change'));
})();
</script>
@endpush
