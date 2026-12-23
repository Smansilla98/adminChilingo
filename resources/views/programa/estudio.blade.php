@extends('layouts.publico')

@section('title', 'Estudio de batucada')
@section('publico-brand', 'Estudio')

@push('vite')
    @vite('resources/js/estudio.js')
@endpush

@section('content')
<div class="biblio-hero">
    <div>
        <p class="biblio-eyebrow">Tocá · mezclá · practicá</p>
        <h1>Estudio de batucada</h1>
        <p class="biblio-lead">Los tambores de La Chilinga con los sonidos grabados en la escuela: fondo grave, fondo agudo, surdo medio, redoblante, repique y timbal bahiano. Tocalos con el teclado, la pantalla o tu batería electrónica por MIDI, armá tu mezcla, practicá con metrónomo y tocá encima de los toques del programa o de tus canciones.</p>
    </div>
</div>

<div class="est"
     data-estudio
     data-toques='@json($toques)'
     data-con-cuenta="{{ $conCuenta ? '1' : '0' }}"
     data-url-toque="{{ route('programa.toque.estudio', ['programaRitmo' => '__SLUG__']) }}"
     data-url-login="{{ route('login') }}">
    <noscript>El estudio necesita JavaScript activado.</noscript>
</div>

<p class="est-nota mt-3" style="color: var(--muted)">Es gratis y no pide cuenta para tocar. Tus ajustes, mapas MIDI, sonidos propios y canciones quedan guardados en este navegador. Funciona mejor en Chrome o Edge en la compu (el MIDI por USB no anda en Safari ni en iPhone).</p>
@endsection
