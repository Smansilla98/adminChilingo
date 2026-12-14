@extends('layouts.publico')

@section('title', 'Muestras')
@section('publico-brand', 'Muestras')

@section('content')
@php
    use App\Support\PartituraScore;
    $hayFiltro = $busqueda !== '' || $genero !== '' || $compas !== '';
    $filtro = fn (array $cambios) => route('muestras.index', array_filter(array_merge(['q' => $busqueda, 'genero' => $genero, 'compas' => $compas], $cambios)));
@endphp

<div class="biblio-hero">
    <div>
        <p class="biblio-eyebrow">Escuchá · tocá · bajá el MIDI</p>
        <h1>Muestras</h1>
        <p class="biblio-lead">Ritmos de otros géneros pasados a las cuerdas de La Chilinga: surdos, redoblante, repique, timbal, agogó y palmas. Escuchalos, silenciá lo que no es tuyo y bajalos en MIDI para usarlos donde quieras.</p>
    </div>
    <div class="prog-hero-actions">
        <a href="{{ route('programa.partituras.index') }}" class="btn btn-outline-secondary">Partituras</a>
    </div>
</div>

@if($puedeEditar)
<form action="{{ route('muestras.store') }}" method="POST" class="ito-card p-3 mb-3">
    @csrf
    <p class="fw-semibold mb-2">Nueva muestra</p>
    <p class="small text-muted mb-3">Abre el editor con todas las cuerdas en silencio (2 compases del compás que elijas). Escribí en la grilla o importá un MIDI o MusicXML.</p>
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label" for="muestra-nombre">Nombre</label>
            <input id="muestra-nombre" class="form-control" type="text" name="nombre" required minlength="2" maxlength="160" placeholder="Ej. Funk carioca">
        </div>
        <div class="col-md-2">
            <label class="form-label" for="muestra-genero">Género</label>
            <input id="muestra-genero" class="form-control" type="text" name="genero" maxlength="80" list="muestra-generos" placeholder="Opcional">
            <datalist id="muestra-generos">
                @foreach($generos as $g)<option value="{{ $g }}">@endforeach
            </datalist>
        </div>
        <div class="col-md-2">
            <label class="form-label" for="muestra-tempo">BPM</label>
            <input id="muestra-tempo" class="form-control" type="number" name="tempo" min="40" max="240" value="100">
        </div>
        <div class="col-md-2">
            <label class="form-label" for="muestra-compas">Compás</label>
            <select id="muestra-compas" class="form-select" name="compas">
                @foreach($compasesNuevos as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-outline-primary w-100">Crear y editar</button>
        </div>
    </div>
</form>
@endif

<form method="GET" action="{{ route('muestras.index') }}" class="biblio-search" role="search">
    <div class="biblio-search-field">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input type="search" name="q" value="{{ $busqueda }}" placeholder="Buscar muestra o género…" aria-label="Buscar muestra">
    </div>
    @if($genero !== '')<input type="hidden" name="genero" value="{{ $genero }}">@endif
    @if($compas !== '')<input type="hidden" name="compas" value="{{ $compas }}">@endif
    @foreach($generos as $g)
        <a class="prog-chip {{ $genero === $g ? 'is-on' : '' }}" href="{{ $filtro(['genero' => $genero === $g ? null : $g]) }}">{{ $g }}</a>
    @endforeach
    @if($compases->count() > 1 || $compas !== '')
        @foreach($compases as $c)
            <a class="prog-chip {{ $compas === $c ? 'is-on' : '' }}" href="{{ $filtro(['compas' => $compas === $c ? null : $c]) }}" aria-label="Compás {{ $c }}">{{ $c }}</a>
        @endforeach
    @endif
    <button type="submit" class="btn btn-sm btn-outline-secondary">Buscar</button>
    @if($hayFiltro)
        <a href="{{ route('muestras.index') }}" class="btn btn-sm btn-link">Limpiar</a>
    @endif
</form>

@if($muestras->isEmpty())
    <div class="alert alert-secondary">{{ $hayFiltro ? 'No hay muestras que coincidan. Probá limpiar el filtro.' : 'Todavía no hay muestras cargadas.' }}</div>
@else
    <div class="prog-toque-grid">
        @foreach($muestras as $m)
            @php $cuerdas = $m->cuerdasQueSuenan(); @endphp
            <article class="prog-toque-tile" style="cursor: default;">
                <div class="prog-toque-tile__top">
                    <span class="prog-toque-tile__n">{{ $m->genero ?: 'Muestra' }} · {{ $m->compas() }} · {{ $m->tempo }} BPM</span>
                </div>
                <h3>{{ $m->nombre }}</h3>
                <div class="prog-pills">
                    @forelse($cuerdas as $c)
                        <span class="prog-pill">{{ PartituraScore::INSTRUMENTOS[$c] ?? $c }}</span>
                    @empty
                        <span class="prog-pill">Sin golpes todavía</span>
                    @endforelse
                </div>
                <div class="prog-cta-row mt-1">
                    <a href="{{ route('muestras.show', $m) }}" class="btn btn-sm btn-primary">
                        <i class="bi bi-play-fill" aria-hidden="true"></i> Escuchar
                    </a>
                    @if($cuerdas)
                        <a href="{{ route('muestras.exportar', [$m, 'midi']) }}" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-download" aria-hidden="true"></i> MIDI
                        </a>
                    @endif
                    @if($puedeEditar)
                        <a href="{{ route('muestras.editor', $m) }}" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-pencil-square" aria-hidden="true"></i> Editar
                        </a>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
@endif
@endsection
