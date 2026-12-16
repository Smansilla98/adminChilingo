@extends('layouts.publico')

@section('publico-brand', 'Biblioteca')

@section('title', 'Subir material')

@section('content')
@php
    $años = \App\Models\ProgramaRitmo::años();
@endphp
<div class="biblio-hero biblio-hero--compact">
    <div>
        <p class="biblio-eyebrow">Aporte abierto</p>
        <h1>Subir a la biblioteca</h1>
        <p class="biblio-lead">No necesitás cuenta. Asociá el material a un toque del programa (ej. Sacateca · Timbal) para que quede vinculado.</p>
    </div>
    <a href="{{ route('biblioteca.index') }}" class="btn btn-secondary btn-sm">← Volver a explorar</a>
</div>

@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $e)
                <li>{{ $e }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form action="{{ route('biblioteca.store') }}" method="POST" enctype="multipart/form-data" class="biblio-form">
    @csrf
    {{-- honeypot --}}
    <div class="biblio-hp" aria-hidden="true">
        <label for="website">Website</label>
        <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
    </div>

    <div class="biblio-form-grid">
        <div class="biblio-form-main">
            <div class="mb-3">
                <label class="form-label" for="titulo">Título *</label>
                <input type="text" name="titulo" id="titulo" class="form-control" required maxlength="180" value="{{ old('titulo') }}" placeholder="Ej. Timbal — Sacateca, ensayo">
            </div>
            <div class="mb-3">
                <label class="form-label" for="descripcion">Descripción</label>
                <textarea name="descripcion" id="descripcion" class="form-control" rows="3" maxlength="2000" placeholder="Contexto opcional…">{{ old('descripcion') }}</textarea>
            </div>

            <div class="biblio-form-assoc mb-3">
                <div class="form-label mb-2">Asociación al programa</div>
                <div class="row g-2">
                    <div class="col-md-7">
                        <label class="form-label" for="toque">Toque</label>
                        <select name="toque" id="toque" class="form-select">
                            <option value="">Sin asociar a un toque</option>
                            @foreach($toques->groupBy('año') as $anio => $grupo)
                                <optgroup label="{{ $años[$anio] ?? ($anio.'° Año') }}">
                                    @foreach($grupo as $t)
                                        <option value="{{ $t->slug }}" @selected($toquePre === $t->slug)>
                                            {{ $t->orden }}. {{ $t->nombre }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <div class="form-text">Opcional, pero recomendado para encontrar el material después.</div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="instrumento">Instrumento / rol</label>
                        <select name="instrumento" id="instrumento" class="form-select">
                            <option value="">Cualquiera / no aplica</option>
                            @foreach($instrumentos as $clave => $etiqueta)
                                <option value="{{ $clave }}" @selected($instrumentoPre === $clave)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label" for="archivo">Archivo</label>
                <input type="file" name="archivo" id="archivo" class="form-control" accept=".jpg,.jpeg,.png,.webp,.gif,.mp4,.m4v,.webm,.mov,.mp3,.wav,.ogg,.m4a,.pdf,image/png,image/jpeg,image/webp,video/mp4,video/webm,audio/*,application/pdf">
                <div class="form-text">PNG, JPG, video MP4/WebM/MOV, audio o PDF · máx. {{ $maxMb ?? 100 }} MB. Si el video pesa más, pegá un enlace abajo.</div>
                @if(!empty($anonimo))
                    <div class="form-text">Como no entraste con tu cuenta, revisamos tu aporte antes de publicarlo.</div>
                @endif
                <div id="archivo-feedback" class="form-text text-danger d-none"></div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="url">O un enlace</label>
                <input type="url" name="url" id="url" class="form-control" value="{{ old('url') }}" placeholder="https://…">
            </div>
        </div>
        <aside class="biblio-form-side">
            <div class="mb-3">
                <label class="form-label" for="hashtags">Hashtags</label>
                <input type="text" name="hashtags" id="hashtags" class="form-control" value="{{ old('hashtags') }}" placeholder="#ensayo #show">
                <div class="form-text">Separá con espacios. Máx. 12 tags. El toque ya se elige arriba.</div>
            </div>
            @if($tagsPopulares->isNotEmpty())
            <div class="mb-3">
                <div class="form-label">Sugeridos</div>
                <div class="biblio-tags">
                    @foreach($tagsPopulares as $t)
                        <button type="button" class="biblio-tag" data-tag-suggest="#{{ $t->nombre }}">#{{ $t->nombre }}</button>
                    @endforeach
                </div>
            </div>
            @endif
            <div class="mb-3">
                <label class="form-label" for="autor_nombre">Tu nombre (opcional)</label>
                <input type="text" name="autor_nombre" id="autor_nombre" class="form-control" maxlength="120" value="{{ old('autor_nombre') }}">
            </div>
            <button type="submit" class="btn btn-primary w-100" id="biblio-submit">
                <i class="bi bi-check-lg"></i> Publicar
            </button>
        </aside>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
    const tags = document.getElementById('hashtags');
    if (tags) {
        document.querySelectorAll('[data-tag-suggest]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const tag = btn.getAttribute('data-tag-suggest');
                const cur = (tags.value || '').trim();
                if (cur.toLowerCase().indexOf(tag.toLowerCase()) !== -1) return;
                tags.value = cur ? (cur + ' ' + tag) : tag;
                tags.focus();
            });
        });
    }

    const MAX_MB = {{ (int) ($maxMb ?? 100) }};
    const MAX_BYTES = MAX_MB * 1024 * 1024;
    const archivo = document.getElementById('archivo');
    const feedback = document.getElementById('archivo-feedback');
    const form = document.querySelector('.biblio-form');
    const submit = document.getElementById('biblio-submit');

    function validarArchivo() {
        if (!archivo || !feedback) return true;
        const file = archivo.files && archivo.files[0];
        feedback.classList.add('d-none');
        feedback.textContent = '';
        if (!file) return true;
        if (file.size > MAX_BYTES) {
            feedback.textContent = 'Este archivo pesa ' + (file.size / (1024 * 1024)).toFixed(1) + ' MB. El máximo es 100 MB: comprimí el video o pegá un enlace.';
            feedback.classList.remove('d-none');
            return false;
        }
        return true;
    }

    if (archivo) {
        archivo.addEventListener('change', validarArchivo);
    }
    if (form) {
        form.addEventListener('submit', function (e) {
            if (!validarArchivo()) {
                e.preventDefault();
                return;
            }
            if (submit) {
                submit.disabled = true;
                submit.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span> Subiendo…';
            }
        });
    }
})();
</script>
@endpush
