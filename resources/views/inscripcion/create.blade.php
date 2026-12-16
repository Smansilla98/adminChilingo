@extends('layouts.guest')

@section('title', 'Preinscripción')
@section('guest-title', 'Quiero inscribirme')
@section('guest-subtitle', 'Son cuatro pasos. Podés volver a este mismo link para seguir donde quedaste.')

@push('styles')
<style>
    .ins-progreso { display: flex; gap: 6px; margin-bottom: 18px; }
    .ins-progreso span { flex: 1; height: 6px; border-radius: 3px; background: #e3e3e0; }
    .ins-progreso span.on { background: var(--accent); }
    .ins-acciones { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
    .ins-acciones .btn-primary { margin-left: auto; }
    @media (max-width: 576px) {
        .ins-acciones { flex-direction: column-reverse; align-items: stretch; }
        .ins-acciones .btn { width: 100%; margin-left: 0; }
    }
</style>
@endpush

@section('content')

@php
    $totalPasos = \App\Models\Preinscripcion::PASOS;
    $nombrePaso = \App\Models\Preinscripcion::NOMBRES_PASOS[$paso] ?? '';
    $corrigiendo = $pre && $paso <= $pre->paso;
    // En una corrección se muestra lo ya cargado; old() manda si hubo un error de validación.
    $valor = fn (string $campo) => old($campo, $corrigiendo ? ($campo === 'fecha_nacimiento' ? $pre->fecha_nacimiento?->toDateString() : $pre->{$campo}) : null);
@endphp
<div class="ins-progreso" role="progressbar" aria-valuemin="1" aria-valuemax="{{ $totalPasos }}" aria-valuenow="{{ $paso }}" aria-valuetext="Paso {{ $paso }} de {{ $totalPasos }}: {{ $nombrePaso }}">
    @for($i = 1; $i <= $totalPasos; $i++)
        <span class="{{ $i <= $paso ? 'on' : '' }}"></span>
    @endfor
</div>
<p class="small mb-3"><span class="text-muted">Paso {{ $paso }} de {{ $totalPasos }}</span> · <strong>{{ $nombrePaso }}</strong></p>
@if($corrigiendo)
    <p class="small text-muted mb-3">Estás corrigiendo un paso que ya completaste. Al guardar seguís desde el siguiente.</p>
@endif

<form method="POST" action="{{ route('inscripcion.paso', $paso) }}" novalidate>
    @csrf
    @if($pre)
        <input type="hidden" name="p" value="{{ $pre->token }}">
    @endif
    {{-- Trampa para robots: las personas no ven este campo. --}}
    <div class="d-none" aria-hidden="true">
        <label for="sitio_web">No completar</label>
        <input type="text" name="sitio_web" id="sitio_web" value="" tabindex="-1" autocomplete="off">
    </div>

    @if($paso === 1)
        <div class="mb-3">
            <label class="form-label" for="sede_id">Sede</label>
            <select name="sede_id" id="sede_id" class="form-select" required>
                <option value="">Elegí sede</option>
                @foreach($sedes as $s)
                    <option value="{{ $s->id }}" @selected((string) $valor('sede_id') === (string) $s->id)>{{ $s->nombre }}</option>
                @endforeach
            </select>
        </div>
        <div class="mb-3">
            <label class="form-label" for="bloque_id">Bloque o horario (opcional)</label>
            {{-- Sin JS se ven todos los bloques agrupados por sede; con JS, solo los de la sede elegida. --}}
            <select name="bloque_id" id="bloque_id" class="form-select" data-ins-bloques>
                <option value="">Sin preferencia</option>
                @foreach($sedes as $s)
                    <optgroup label="{{ $s->nombre }}" data-sede="{{ $s->id }}">
                        @foreach($s->bloques as $b)
                            <option value="{{ $b->id }}" data-sede="{{ $s->id }}" @selected((string) $valor('bloque_id') === (string) $b->id)>{{ $b->nombre }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <div class="form-text" id="bloque_ayuda" hidden>Elegí primero la sede para ver sus bloques.</div>
        </div>
        <div class="row mb-3">
            <div class="col-md-6"><label class="form-label" for="nombre">Nombre</label><input id="nombre" name="nombre" class="form-control" value="{{ $valor('nombre') }}" required maxlength="120" autocomplete="given-name"></div>
            <div class="col-md-6"><label class="form-label" for="apellido">Apellido</label><input id="apellido" name="apellido" class="form-control" value="{{ $valor('apellido') }}" required maxlength="120" autocomplete="family-name"></div>
        </div>
    @elseif($paso === 2)
        <div class="mb-3">
            <label class="form-label" for="dni">DNI (opcional)</label>
            <input id="dni" name="dni" class="form-control" inputmode="numeric" value="{{ $valor('dni') }}" maxlength="20" autocomplete="off">
        </div>
        <div class="mb-3">
            <label class="form-label" for="fecha_nacimiento">Fecha de nacimiento</label>
            <input id="fecha_nacimiento" type="date" name="fecha_nacimiento" class="form-control" value="{{ $valor('fecha_nacimiento') }}" required autocomplete="bday" max="{{ now()->subDay()->toDateString() }}">
        </div>
    @elseif($paso === 3)
        <div class="row mb-3">
            <div class="col-md-6"><label class="form-label" for="telefono">Teléfono (WhatsApp)</label><input id="telefono" type="tel" name="telefono" class="form-control" value="{{ $valor('telefono') }}" required maxlength="30" autocomplete="tel"></div>
            <div class="col-md-6"><label class="form-label" for="email">Correo (opcional)</label><input id="email" type="email" name="email" class="form-control" value="{{ $valor('email') }}" maxlength="255" autocomplete="email"></div>
        </div>
        @if($pre?->esMenor())
            <fieldset class="border rounded p-3 mb-3">
                <legend class="fs-6 fw-semibold">Como sos menor de 18: datos del tutor</legend>
                <div class="row">
                    <div class="col-md-6 mb-2"><label class="form-label" for="tutor_nombre">Nombre y apellido del tutor</label><input id="tutor_nombre" name="tutor_nombre" class="form-control" value="{{ $valor('tutor_nombre') }}" maxlength="120" required autocomplete="off"></div>
                    <div class="col-md-6 mb-2"><label class="form-label" for="tutor_vinculo">Vínculo</label><input id="tutor_vinculo" name="tutor_vinculo" class="form-control" value="{{ $valor('tutor_vinculo') }}" maxlength="40" placeholder="Madre, padre, tutor…" required></div>
                    <div class="col-md-6 mb-2"><label class="form-label" for="tutor_telefono">Teléfono del tutor</label><input id="tutor_telefono" type="tel" name="tutor_telefono" class="form-control" value="{{ $valor('tutor_telefono') }}" maxlength="30" required autocomplete="off"></div>
                    <div class="col-md-6 mb-2"><label class="form-label" for="tutor_dni">DNI del tutor (opcional)</label><input id="tutor_dni" name="tutor_dni" class="form-control" value="{{ $valor('tutor_dni') }}" maxlength="20" inputmode="numeric" autocomplete="off"></div>
                </div>
            </fieldset>
        @endif
    @else
        <div class="mb-3">
            <label class="form-label" for="notas">¿Algo que quieras contarnos? (opcional)</label>
            <textarea id="notas" name="notas" class="form-control" rows="3" maxlength="1000">{{ $valor('notas') }}</textarea>
        </div>
        <p class="small text-muted">Al enviar, la sede recibe tu preinscripción y queda en lista de espera hasta que te confirmen.</p>
    @endif

    <div class="ins-acciones">
        @if($pre && $paso > 1)
            <a href="{{ route('inscripcion.create', ['p' => $pre->token, 'paso' => $paso - 1]) }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Volver
            </a>
        @endif
        <button type="submit" class="btn btn-primary">{{ $paso === $totalPasos ? 'Enviar preinscripción' : ($corrigiendo ? 'Guardar y seguir' : 'Continuar') }}</button>
    </div>
</form>
@endsection

@push('scripts')
<script>
// Paso 1: el select de bloque muestra solo los bloques de la sede elegida.
(function () {
    var sede = document.getElementById('sede_id');
    var bloque = document.querySelector('[data-ins-bloques]');
    if (!sede || !bloque) return;
    var ayuda = document.getElementById('bloque_ayuda');
    var grupos = Array.prototype.slice.call(bloque.querySelectorAll('optgroup')).map(function (g) { return g.cloneNode(true); });
    var vacia = bloque.querySelector('option[value=""]').cloneNode(true);
    function filtrar() {
        var elegido = bloque.value;
        bloque.innerHTML = '';
        bloque.appendChild(vacia.cloneNode(true));
        var hay = false;
        grupos.forEach(function (g) {
            if (g.getAttribute('data-sede') !== sede.value) return;
            Array.prototype.forEach.call(g.children, function (o) { bloque.appendChild(o.cloneNode(true)); hay = true; });
        });
        bloque.value = bloque.querySelector('option[value="' + elegido + '"]') ? elegido : '';
        bloque.disabled = !sede.value || !hay;
        if (ayuda) {
            ayuda.hidden = !!(sede.value && hay);
            ayuda.textContent = sede.value ? 'Esta sede no tiene bloques cargados: dejalo en «Sin preferencia».' : 'Elegí primero la sede para ver sus bloques.';
        }
    }
    sede.addEventListener('change', filtrar);
    filtrar();
})();
</script>
<script>
// Embebido en otra web (iframe): avisa la altura al sitio que lo contiene para que el marco no tenga barra.
(function () {
    if (window.parent === window) return;
    function avisarAltura() {
        window.parent.postMessage({ tipo: 'chilinga:inscripcion:altura', altura: document.documentElement.scrollHeight }, '*');
    }
    window.addEventListener('load', avisarAltura);
    window.addEventListener('resize', avisarAltura);
    if ('ResizeObserver' in window) new ResizeObserver(avisarAltura).observe(document.body);
})();
</script>
@endpush
