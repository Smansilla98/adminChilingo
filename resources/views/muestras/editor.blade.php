@extends('layouts.publico')

@section('title', 'Editor · '.$muestra->nombre)
@section('publico-brand', 'Muestras')
@section('body-class', 'pt-shell')
@section('main-class', 'biblio-main--flush')

@section('content')
{{-- Mismo editor de ritmos que las partituras del programa, con todas las cuerdas. --}}
<div
    data-partitura-editor
    data-samples-base="{{ parse_url(asset('sounds/perc'), PHP_URL_PATH) ?: '/sounds/perc' }}"
    data-score="{{ json_encode($score, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
    data-save-url="{{ route('muestras.guardar', $muestra) }}"
    data-back-url="{{ route('muestras.show', $muestra) }}"
    data-readonly="0"
    data-editor-nombre="{{ $autor }}"
    data-slug="muestra-{{ $muestra->slug }}"
></div>
@endsection

@push('vite')
@vite(['resources/js/partitura.js'])
@endpush
