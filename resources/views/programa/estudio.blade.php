@extends('layouts.publico')

@section('title', 'Estudio de batucada')
@section('publico-brand', 'Estudio')

@push('vite')
    @vite('resources/js/estudio.js')
@endpush

@section('content')
@php
    $urlsEstudio = [
        'toque' => route('programa.toque.estudio', ['programaRitmo' => '__SLUG__'], false),
        'muestra' => route('muestras.estudio', ['muestra' => '__SLUG__'], false),
        'guardarToque' => route('programa.toque.editor.guardar', ['programaRitmo' => '__SLUG__'], false),
        'guardarMuestra' => route('muestras.guardar', ['muestra' => '__SLUG__'], false),
        'crearMuestra' => route('muestras.estudio.store', [], false),
        'editorToque' => route('programa.toque.editor', ['programaRitmo' => '__SLUG__'], false),
        'editorMuestra' => route('muestras.editor', ['muestra' => '__SLUG__'], false),
    ];
@endphp
<div class="biblio-hero">
    <div>
        <p class="biblio-eyebrow">Tocá · escribí · practicá</p>
        <h1>Estudio de batucada</h1>
        <p class="biblio-lead">Los tambores de La Chilinga con los sonidos grabados en la escuela: fondo grave, fondo agudo, surdo medio, redoblante, repique y timbal bahiano. Tocalos con el teclado, la pantalla o tu batería electrónica por MIDI, escribí o corregí partituras en una grilla simple (también tocando), practicá con metrónomo y tocá encima de los toques del programa o de tus canciones.</p>
    </div>
</div>

<div class="est"
     data-estudio
     data-toques='@json($toques)'
     data-con-cuenta="{{ $conCuenta ? '1' : '0' }}"
     data-url-toque="{{ route('programa.toque.estudio', ['programaRitmo' => '__SLUG__'], false) }}"
     data-url-login="{{ route('login') }}"
     data-muestras='@json($muestras)'
     data-puede-editar="{{ $puedeEditar ? '1' : '0' }}"
     data-urls='@json($urlsEstudio)'>
    <noscript>El estudio necesita JavaScript activado.</noscript>
</div>

<p class="est-nota mt-3" style="color: var(--muted)">Es gratis y no pide cuenta para tocar. Tus ajustes, mapas MIDI, sonidos propios y canciones quedan guardados en este navegador. Funciona mejor en Chrome o Edge en la compu (el MIDI por USB no anda en Safari ni en iPhone).</p>
@endsection
