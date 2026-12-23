@extends('layouts.publico')

@section('title', $muestra->nombre.' · Muestras')
@section('publico-brand', 'Muestras')

@section('content')
@php use App\Support\PartituraScore; @endphp

<div class="biblio-hero">
    <div>
        <p class="biblio-eyebrow"><a href="{{ route('muestras.index') }}">Muestras</a>@if($muestra->genero) · {{ $muestra->genero }}@endif · {{ $muestra->compas() }} · {{ $muestra->tempo }} BPM</p>
        <h1>{{ $muestra->nombre }}</h1>
        @if($muestra->descripcion)
            <p class="biblio-lead">{{ $muestra->descripcion }}</p>
        @endif
        @if($muestra->fuente)
            <p class="small text-muted mb-0">Fuente: {{ $muestra->fuente }}</p>
        @endif
        @if($muestra->editado_por)
            <p class="small text-muted mb-0">Última edición: {{ $muestra->editado_por }}@if($muestra->editado_at) · {{ $muestra->editado_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}@endif</p>
        @endif
    </div>
    <div class="prog-hero-actions">
        @if($score)
            <a href="{{ route('muestras.exportar', [$muestra, 'midi']) }}" class="btn btn-primary"><i class="bi bi-download" aria-hidden="true"></i> Bajar MIDI</a>
            <a href="{{ route('muestras.exportar', [$muestra, 'musicxml']) }}" class="btn btn-outline-secondary">MusicXML</a>
        @endif
        <a href="{{ route('programa.estudio', ['muestra' => $muestra->slug]) }}" class="btn btn-outline-primary"><i class="bi bi-grid-3x3-gap" aria-hidden="true"></i> Abrir en el Estudio</a>
        @if($puedeEditar)
            <a href="{{ route('muestras.editor', $muestra) }}" class="btn btn-outline-primary"><i class="bi bi-pencil-square" aria-hidden="true"></i> Editor completo</a>
        @endif
        @if(auth()->user()?->isAdmin())
            <form action="{{ route('muestras.destroy', $muestra) }}" method="POST" class="d-inline" data-confirm="¿Borrar la muestra «{{ $muestra->nombre }}»? No se puede deshacer.">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash" aria-hidden="true"></i> Borrar</button>
            </form>
        @endif
    </div>
</div>

@if($score)
    <section class="prog-score-card" id="partitura">
        <div class="prog-score-card__body">
            <p class="small text-muted mb-2">
                Suenan: {{ collect($cuerdas)->map(fn ($c) => PartituraScore::INSTRUMENTOS[$c] ?? $c)->join(', ', ' y ') }}.
                Silenciá o dejá sola cada cuerda desde los controles para estudiar tu parte.
            </p>
            <div
                data-partitura-viewer
                data-samples-base="{{ parse_url(asset('sounds/perc'), PHP_URL_PATH) ?: '/sounds/perc' }}"
                data-score="{{ json_encode($score, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
                data-controles="1"
                data-exportar-midi="{{ route('muestras.exportar', [$muestra, 'midi']) }}"
                data-exportar-xml="{{ route('muestras.exportar', [$muestra, 'musicxml']) }}"
            ></div>
        </div>
    </section>
@else
    <div class="alert alert-secondary">
        Esta muestra todavía no tiene golpes.
        @if($puedeEditar)<a href="{{ route('muestras.editor', $muestra) }}">Abrila en el editor</a> para escribirla.@endif
    </div>
@endif
@endsection

@push('vite')
@vite(['resources/js/partitura.js'])
@endpush
