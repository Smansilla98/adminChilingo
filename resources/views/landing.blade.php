<!DOCTYPE html>
<html lang="es">
<head>
    @include('layouts.partials.head-ito', ['headTitle' => 'ITO · Sistema de gestión de escuelas'])
    <meta name="description" content="ITO es el sistema de gestión de escuelas: alumnos, bloques, asistencias, cuotas, eventos, inventario, programa y partituras en un mismo lugar. Pensado por chilingos para chilingos; La Chilinga es su caso de éxito.">
    @vite('resources/css/landing.css')
</head>
<body class="landing-body">
<a class="ito-skip" href="#contenido-principal">Ir al contenido</a>

<header class="landing-nav">
    <a href="{{ route('home') }}" class="landing-nav__brand" aria-label="ITO, inicio">
        <img src="{{ asset('images/brand/ito-marca.png') }}" alt="ITO" height="30">
    </a>
    <nav class="landing-nav__links" aria-label="Secciones">
        <a href="#que-es">Qué es</a>
        <a href="#para-quien">Para quién</a>
        <a href="#abierto">Sin cuenta</a>
        <a href="{{ route('inscripcion.create') }}" class="landing-nav__inscribirme">Inscribirme</a>
    </nav>
    <a href="{{ route('login') }}" class="btn btn-outline-primary landing-nav__cta">Iniciar sesión</a>
</header>

<main id="contenido-principal" tabindex="-1">
    <section class="landing-hero">
        <div>
            <p class="landing-kicker">ITO · sistema de gestión de escuelas</p>
            <h1>Gestión de la escuela, <span>pensada por chilingos para chilingos</span>.</h1>
            <p class="landing-lead">
                ITO organiza alumnos, bloques, asistencias, cuotas, eventos e inventario de todas las sedes,
                y abre el programa, las partituras y la biblioteca a toda la comunidad.
            </p>
            <p class="landing-caso">
                <span class="landing-caso__etiqueta">Caso de éxito</span>
                <span><strong>La Chilinga</strong>, escuela de percusión fundada por Dani Buira, funciona con ITO en todas sus sedes.</span>
            </p>
            <div class="landing-hero__actions">
                <a href="{{ route('inscripcion.create') }}" class="btn btn-primary btn-lg">Quiero inscribirme</a>
                <a href="{{ route('login') }}" class="btn btn-outline-secondary btn-lg">Iniciar sesión</a>
            </div>
            <ul class="landing-sedes" aria-label="Sedes">
                @foreach (\App\Support\MarcaChilinga::SEDES as $sedeMarca)
                    <li><span class="landing-sedes__punto" style="background: {{ $sedeMarca['fondo'] }}" aria-hidden="true"></span>{{ $sedeMarca['sede'] }}</li>
                @endforeach
            </ul>
        </div>
        <div class="landing-hero__art">
            <img src="{{ asset('images/brand/v3/sello-tricolor.png') }}" alt="Sello de La Chilinga, caso de éxito de ITO" width="360" height="360">
        </div>
    </section>

    <section id="que-es" class="landing-section">
        <p class="landing-kicker">Qué es</p>
        <h2>Una persona, una cuenta, todas sus funciones</h2>
        <p class="landing-intro">
            En la escuela una misma persona puede ser alumna en Banfield, profe en Palomar y coordinar en Quilmes.
            El sistema le da <strong>una sola cuenta</strong> y le muestra solo lo que le toca, según sus funciones y sus sedes.
        </p>
        <div class="landing-grid">
            <article class="landing-card">
                <i class="bi bi-people" aria-hidden="true"></i>
                <h3>Alumnos y bloques</h3>
                <p>Inscripciones por año (1° a 6°), bloques con su profe, sede y horarios, y becas.</p>
            </article>
            <article class="landing-card">
                <i class="bi bi-check2-square" aria-hidden="true"></i>
                <h3>Asistencias</h3>
                <p>Toma rápida por bloque, también desde el celular y sin conexión.</p>
            </article>
            <article class="landing-card">
                <i class="bi bi-wallet2" aria-hidden="true"></i>
                <h3>Cuotas y pagos</h3>
                <p>Estado de cuenta, pago con Mercado Pago o transferencia, comprobantes y recordatorios.</p>
            </article>
            <article class="landing-card">
                <i class="bi bi-calendar-event" aria-hidden="true"></i>
                <h3>Eventos y shows</h3>
                <p>Calendario de shows, talleres, muestras y giras, con convocatorias por bloque.</p>
            </article>
            <article class="landing-card">
                <i class="bi bi-box-seam" aria-hidden="true"></i>
                <h3>Inventario</h3>
                <p>Tambores, parches y herramientas por sede, con QR, plan y órdenes de compra.</p>
            </article>
            <article class="landing-card">
                <i class="bi bi-music-note-beamed" aria-hidden="true"></i>
                <h3>Programa y partituras</h3>
                <p>Los toques de cada año con su partitura, sus videos y su material.</p>
            </article>
            <article class="landing-card">
                <i class="bi bi-graph-up" aria-hidden="true"></i>
                <h3>Administración</h3>
                <p>Facturación mensual, gastos, aprobaciones y auditoría de cada movimiento.</p>
            </article>
            <article class="landing-card">
                <i class="bi bi-palette" aria-hidden="true"></i>
                <h3>Diseño</h3>
                <p>Editor de piezas con las plantillas y el manual de marca de la escuela.</p>
            </article>
        </div>
    </section>

    <section id="para-quien" class="landing-section">
        <p class="landing-kicker">Para quién</p>
        <h2>Cada uno entra a lo suyo</h2>
        <div class="landing-roles">
            <article>
                <h3>Alumnos</h3>
                <p>Ven sus cuotas y las pagan, consultan su asistencia, la agenda y el material de los toques del año que cursan.</p>
            </article>
            <article>
                <h3>Profes</h3>
                <p>Toman asistencia de sus bloques, siguen a sus alumnos, arman convocatorias y ven su parte de las cuotas.</p>
            </article>
            <article>
                <h3>Coordinación y administración</h3>
                <p>Gestionan sedes, bloques, pagos, gastos, inventario y permisos, con alcance global, por sede o por bloque.</p>
            </article>
        </div>
        <p class="landing-note"><i class="bi bi-phone" aria-hidden="true"></i> También hay app móvil para Android y iOS con la misma cuenta.</p>
    </section>

    <section id="abierto" class="landing-section">
        <p class="landing-kicker">Sin cuenta</p>
        <h2>Abierto a toda la comunidad</h2>
        <div class="landing-links">
            <a href="{{ route('programa.index') }}"><i class="bi bi-journal-text" aria-hidden="true"></i><span><strong>Programa</strong>Toques por año y textos de la escuela</span></a>
            <a href="{{ route('programa.partituras.index') }}"><i class="bi bi-music-note-list" aria-hidden="true"></i><span><strong>Partituras</strong>El índice de partituras del programa</span></a>
            <a href="{{ route('comunidad.agenda') }}"><i class="bi bi-calendar3" aria-hidden="true"></i><span><strong>Agenda</strong>Próximos shows y actividades</span></a>
            <a href="{{ route('biblioteca.index') }}"><i class="bi bi-images" aria-hidden="true"></i><span><strong>Biblioteca</strong>Fotos, videos y material compartido</span></a>
            <a href="{{ route('archivo.index') }}"><i class="bi bi-archive" aria-hidden="true"></i><span><strong>Archivo histórico</strong>La memoria de la escuela</span></a>
            <a href="{{ route('programa.sedes') }}"><i class="bi bi-geo-alt" aria-hidden="true"></i><span><strong>Sedes</strong>Dónde estamos, en el mapa</span></a>
            <a href="{{ route('comprobante-cuota-public.create') }}"><i class="bi bi-receipt" aria-hidden="true"></i><span><strong>Cargar comprobante</strong>Informá el pago de una cuota</span></a>
            <a href="{{ route('registro.alumno') }}"><i class="bi bi-person-plus" aria-hidden="true"></i><span><strong>Crear cuenta de alumno</strong>Con tu DNI, en un minuto</span></a>
        </div>
    </section>

    <section class="landing-cta">
        <h2>¿Querés tocar con nosotros?</h2>
        <p>Elegí tu sede y tu bloque, y te avisamos cuando tu lugar esté confirmado.</p>
        <div class="landing-cta__acciones">
            <a href="{{ route('inscripcion.create') }}" class="btn btn-primary btn-lg">Quiero inscribirme</a>
            <a href="{{ route('login') }}" class="btn btn-outline-secondary btn-lg">Ya tengo cuenta: iniciar sesión</a>
        </div>
        <p class="landing-cta__nota">Si sos alumno, tu usuario es tu DNI.</p>
    </section>
</main>

<footer class="landing-footer">
    © {{ date('Y') }} ITO · Sistema de gestión de escuelas · Caso de éxito: La Chilinga · <a href="{{ route('privacy') }}">Privacidad</a>
</footer>
@vite('resources/js/legacy/ito-a11y.js')
</body>
</html>
