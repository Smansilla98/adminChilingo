<!DOCTYPE html>
<html lang="es">
<head>
    @include('layouts.partials.head-ito')
    @stack('styles')
</head>
<body class="auth-page-ito">
<a class="ito-skip" href="#contenido-principal">Ir al contenido</a>
<div class="auth-shell py-4">
    <div class="auth-card auth-card--ito auth-card--ito-wide">
        <a href="{{ route('home') }}" class="auth-card-ito__logo-ring">
            <img src="{{ asset('images/brand/v3/sello-tricolor.png') }}" alt="La Chilinga, ir al inicio" width="56" height="56">
        </a>
        <div class="auth-card-ito__head">
            <h1 class="auth-card-ito__title">@yield('guest-title', 'La Chilinga')</h1>
            <p class="auth-card-ito__sub">@yield('guest-subtitle', '')</p>
        </div>
        <div class="auth-card-ito__body" id="contenido-principal" tabindex="-1">
            @if(session('success'))
                <div class="auth-alerts"><div class="alert alert-success mb-0 py-2" role="status">{{ session('success') }}</div></div>
            @endif
            {{-- Único bloque de errores de las vistas guest: las vistas no repiten el suyo. --}}
            @if($errors->any())
                <div class="auth-alerts">
                    <div class="alert alert-danger mb-0 py-2 px-3" role="alert">
                        <ul class="mb-0 ps-3 small">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif
            @yield('content')
        </div>
        <div class="auth-card-ito__foot">
            <span>¿Ya tenés cuenta? <a href="{{ route('login') }}">Iniciar sesión</a></span>
            <span class="mx-1">·</span>
            <a href="{{ route('programa.index') }}">Programa</a>
            <span class="mx-1">·</span>
            <a href="{{ route('biblioteca.index') }}">Biblioteca</a>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
@vite('resources/js/legacy/ito-a11y.js')
@stack('scripts')
</body>
</html>
