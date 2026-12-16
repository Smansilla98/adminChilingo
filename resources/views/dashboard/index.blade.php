@extends('layouts.app')

@section('title', 'Inicio · La Chilinga')
@section('page-title', 'Inicio')

@push('styles')
{{-- Tipografías del inicio (solo esta vista): Plus Jakarta Sans para títulos y cifras, Inter para el texto. --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap">
@endpush
@push('vite')
@vite('resources/css/inicio-bento.css')
@endpush

@section('content')
@php
    use App\Support\MarcaChilinga;

    $user = auth()->user();
    $nombreSaludo = trim($adminNombre ?? '') ?: 'Administrador';
    $primerNombre = explode(' ', $nombreSaludo)[0] ?: 'Administrador';
    $hora = (int) now()->format('G');
    $saludo = $hora < 12 ? 'Buenos días' : ($hora < 19 ? 'Buenas tardes' : 'Buenas noches');

    $semana = $bloquesSemanales ?? collect();
    $clasesPendientesSemana = $semana->filter(fn ($r) => in_array($r['estado'] ?? '', ['Pendiente', 'Incompleta'], true))->count();
    $clasesTomadasSemana = $semana->filter(fn ($r) => ($r['estado'] ?? '') === 'Tomada')->count();
    $clasesSemanaTotal = $clasesTomadasSemana + $clasesPendientesSemana;
    $pctTomadas = $clasesSemanaTotal > 0 ? (int) round($clasesTomadasSemana * 100 / $clasesSemanaTotal) : 0;
    $clasesHoy = $semana->filter(fn ($r) => $r['fecha_clase']->isToday())->count();

    // Pizarra: clases de hasta hoy sin lista completa (una fila por clase, con el color de su sede).
    $clasesSinLista = $semana
        ->filter(fn ($r) => in_array($r['estado'] ?? '', ['Pendiente', 'Incompleta'], true)
            && $r['fecha_clase']->lte(now()->endOfDay()))
        ->values();

    $pizarra = $clasesSinLista->take(6)->map(function ($r) {
        $sede = $r['sede']?->nombre;
        $incompleta = $r['estado'] === 'Incompleta';
        $profe = $r['bloque']?->nombreTitular();
        $total = (int) ($r['total_alumnos'] ?? 0);
        $detalle = array_filter([
            $profe ? 'Prof. '.$profe : null,
            $total.' '.($total === 1 ? 'alumno' : 'alumnos'),
            $incompleta ? ($r['presentes'] ?? 0).' presentes cargados' : null,
        ]);

        return [
            'tipo' => 'clase',
            'href' => route('asistencias.create', ['bloque_id' => $r['bloque']?->id, 'fecha' => $r['fecha_clase']->toDateString()]),
            'dia' => ucfirst($r['fecha_clase']->locale('es')->translatedFormat('l')),
            'hora' => $r['horario']->hora_inicio?->format('H:i') ?? '',
            'titulo' => $r['bloque']?->nombre ?? 'Clase',
            'detalle' => implode(' · ', $detalle),
            'sede' => $sede ?: 'Sin sede',
            'color' => MarcaChilinga::colorSede($sede),
            'estado' => $incompleta ? 'Lista incompleta' : 'Sin lista',
            'accion' => $incompleta ? 'Completar lista' : 'Pasar lista',
            'icono' => null,
        ];
    });

    // Otros pendientes (cobranza, agenda, sistema).
    $porTipo = [
        'comprobantes' => ['icono' => 'bi-file-earmark-arrow-up', 'tono' => 'celeste', 'accion' => 'Revisar'],
        'cuotas' => ['icono' => 'bi-receipt', 'tono' => 'naranja', 'accion' => 'Ver cuotas'],
        'evento' => ['icono' => 'bi-calendar-event', 'tono' => 'verde', 'accion' => 'Ver agenda'],
    ];
    $otros = collect($atencionHoy ?? [])->map(fn ($item) => [
        'tipo' => $item['tipo'] ?? 'otro',
        'href' => $item['href'],
        'titulo' => $item['title'],
        'detalle' => $item['hint'],
        'sede' => null,
        'color' => null,
        'estado' => null,
        'accion' => $porTipo[$item['tipo'] ?? '']['accion'] ?? 'Ver',
        'icono' => $porTipo[$item['tipo'] ?? '']['icono'] ?? 'bi-bell',
        'tono' => $porTipo[$item['tipo'] ?? '']['tono'] ?? 'gris',
    ]);
    if ($clasesSinLista->count() > 6) {
        $otros = $otros->prepend([
            'tipo' => 'clases',
            'href' => route('asistencias.index'),
            'titulo' => '+'.($clasesSinLista->count() - 6).' clases más sin lista',
            'detalle' => 'Asistencia',
            'sede' => null, 'color' => null, 'estado' => null,
            'accion' => 'Ver todas',
            'icono' => 'bi-clipboard-check',
            'tono' => 'naranja',
        ]);
    }
    $fallasConfig = $user->isAdmin() ? \App\Support\EstadoSistema::errores(request()) : 0;
    if ($fallasConfig > 0) {
        $otros = $otros->prepend([
            'tipo' => 'sistema',
            'href' => route('estado-sistema'),
            'titulo' => $fallasConfig.' '.($fallasConfig === 1 ? 'falla' : 'fallas').' de configuración del sistema',
            'detalle' => 'Estado del sistema',
            'sede' => null, 'color' => null, 'estado' => null,
            'accion' => 'Revisar',
            'icono' => 'bi-heart-pulse',
            'tono' => 'naranja',
        ]);
    }
    $pizarra = $pizarra->concat($otros)->values();

    $modulos = \App\Support\ModulosInicio::para($user, request());
    $claves = collect($modulos)->pluck('clave');
    $verFinanzas = $claves->contains('pagos');
    $sedesChart = collect($alumnosPorSedeChart ?? [])->values();
    $verSedes = $claves->contains('escuela') && $sedesChart->isNotEmpty();

    // Resumen en una línea (solo números: se arma como HTML seguro).
    $comprobantes = (int) ($comprobantesPendientesCount ?? 0);
    $partes = [$clasesHoy > 0
        ? 'Hoy hay <strong class="ib-num">'.$clasesHoy.' '.($clasesHoy === 1 ? 'clase' : 'clases').'</strong>'
        : 'Hoy no hay clases'];
    if ($clasesSinLista->isNotEmpty()) {
        $partes[] = '<strong class="ib-num is-alerta">'.$clasesSinLista->count().' sin lista</strong>';
    }
    if ($comprobantes > 0) {
        $partes[] = '<strong class="ib-num">'.$comprobantes.' '.($comprobantes === 1 ? 'comprobante' : 'comprobantes').'</strong> para revisar';
    }
    $ultima = array_pop($partes);
    $resumen = ($partes === [] ? $ultima : implode(', ', $partes).' y '.$ultima).'.';

    $plata = fn ($n) => '$'.number_format((float) $n, 0, ',', '.');
    $plataCorta = function ($n) use ($plata) {
        $n = (float) $n;
        if (abs($n) >= 1_000_000) {
            return '$'.rtrim(rtrim(number_format($n / 1_000_000, 1, ',', '.'), '0'), ',').' M';
        }

        return $plata($n);
    };

    $tonosModulo = [
        'asistencias' => ['celeste', 'bi-clipboard-check'],
        'personas' => ['verde', 'bi-people'],
        'pagos' => ['naranja', 'bi-wallet'],
        'escuela' => ['gris', 'bi-geo-alt'],
        'actividades' => ['celeste', 'bi-calendar-event'],
        'recursos' => ['verde', 'bi-book'],
        'inventario' => ['naranja', 'bi-box-seam'],
        'config' => ['gris', 'bi-gear'],
        'otros' => ['gris', 'bi-grid'],
    ];
@endphp

<div class="inicio-bento">

    {{-- ── Encabezado ── --}}
    <header class="ib-head">
        <div>
            <p class="ib-fecha">
                {{ ucfirst(now()->locale('es')->translatedFormat('l j \d\e F')) }}
                @if(!empty($dashboardAmbito)) · {{ $dashboardAmbito }}@endif
            </p>
            <h1 class="ib-saludo">{{ $saludo }}, {{ $primerNombre }}</h1>
            <p class="ib-resumen">
                {!! $resumen !!}
                <span class="ib-num">{{ number_format($asistenciasMes ?? 0, 0, ',', '.') }}</span> asistencias registradas este mes.
            </p>
        </div>

        <div class="ib-acciones">
            @if(($sedesSelector ?? collect())->count() > 1)
                <form method="GET" action="{{ route('dashboard') }}" class="ib-select" role="search">
                    <label for="hub-sede" class="ib-sr">Ver sede</label>
                    <i class="bi bi-geo-alt" aria-hidden="true"></i>
                    <select id="hub-sede" name="sede" onchange="this.form.submit()">
                        <option value="">Todas las sedes</option>
                        @foreach($sedesSelector as $sede)
                            <option value="{{ $sede->id }}" @selected(($sedeElegida ?? null) === $sede->id)>{{ $sede->nombre }}</option>
                        @endforeach
                    </select>
                    <i class="bi bi-chevron-down ib-select-chev" aria-hidden="true"></i>
                    <noscript><button type="submit" class="ib-btn ib-btn--secundario">Ver</button></noscript>
                </form>
            @endif
            @if($user->tieneAccesoModulo('admin.alumnos'))
                <a href="{{ route('alumnos.create') }}" class="ib-btn ib-btn--lg ib-btn--secundario"><i class="bi bi-person-plus" aria-hidden="true"></i> Nuevo alumno</a>
            @endif
            @if($user->tieneAccesoModulo('admin.pagos'))
                <a href="{{ route('pagos.create') }}" class="ib-btn ib-btn--lg ib-btn--primario"><i class="bi bi-plus-lg" aria-hidden="true"></i> Registrar pago</a>
            @endif
        </div>
    </header>

    {{-- ── KPI ── --}}
    <section class="ib-kpis" aria-label="Resumen">
        <a class="ib-card ib-kpi" href="{{ route('alumnos.index') }}">
            <div class="ib-kpi-top">
                <span class="ib-kpi-label">Alumnos activos</span>
                <span class="ib-icono ib-tono-verde"><i class="bi bi-people" aria-hidden="true"></i></span>
            </div>
            <p class="ib-kpi-valor ib-num">{{ number_format($alumnosActivos ?? 0, 0, ',', '.') }}</p>
            <p class="ib-kpi-nota">
                <strong class="ib-num">{{ $bloquesActivos ?? 0 }}</strong> {{ ($bloquesActivos ?? 0) === 1 ? 'bloque' : 'bloques' }}
                en <strong class="ib-num">{{ $sedesActivasEnBloques ?? 0 }}</strong> {{ ($sedesActivasEnBloques ?? 0) === 1 ? 'sede' : 'sedes' }}
            </p>
            <div class="ib-kpi-pie">
                @if(($alumnosNuevosMes ?? 0) > 0)
                    <span class="ib-badge ib-badge--ok"><i class="bi bi-arrow-up-right" aria-hidden="true"></i><span class="ib-num">+{{ $alumnosNuevosMes }}</span> este mes</span>
                @else
                    <span class="ib-badge ib-badge--neutro">Plantel vigente</span>
                @endif
            </div>
        </a>

        <a class="ib-card ib-kpi" href="{{ route('asistencias.index') }}">
            <div class="ib-kpi-top">
                <span class="ib-kpi-label">Clases de la semana</span>
                <span class="ib-icono ib-tono-celeste"><i class="bi bi-clipboard-check" aria-hidden="true"></i></span>
            </div>
            <p class="ib-kpi-valor ib-num">{{ $clasesTomadasSemana }}<span class="ib-kpi-de">/{{ $clasesSemanaTotal }}</span></p>
            <div class="ib-progreso" role="progressbar" aria-valuenow="{{ $pctTomadas }}" aria-valuemin="0" aria-valuemax="100" aria-label="Listas tomadas: {{ $pctTomadas }}%">
                <div class="ib-progreso-cab"><span>Listas tomadas</span><span class="ib-num">{{ $pctTomadas }}%</span></div>
                <div class="ib-progreso-riel"><div class="ib-progreso-barra" style="width: {{ $pctTomadas }}%"></div></div>
            </div>
            <div class="ib-kpi-pie">
                @if($clasesPendientesSemana > 0)
                    <span class="ib-badge ib-badge--alerta"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><span class="ib-num">{{ $clasesPendientesSemana }}</span> sin lista</span>
                @else
                    <span class="ib-badge ib-badge--ok"><i class="bi bi-check2" aria-hidden="true"></i> Listas al día</span>
                @endif
            </div>
        </a>

        <a class="ib-card ib-kpi" href="{{ route('pagos.index') }}">
            <div class="ib-kpi-top">
                <span class="ib-kpi-label">Cobrado del mes</span>
                <span class="ib-icono ib-tono-verde"><i class="bi bi-cash-stack" aria-hidden="true"></i></span>
            </div>
            <p class="ib-kpi-valor ib-kpi-valor--dinero ib-num">{{ $plata($cobradoMes ?? 0) }}</p>
            <div class="ib-progreso" role="progressbar" aria-valuenow="{{ (int) ($pctAbonadas ?? 0) }}" aria-valuemin="0" aria-valuemax="100" aria-label="Cuotas abonadas: {{ (int) ($pctAbonadas ?? 0) }}%">
                <div class="ib-progreso-cab"><span>Cuotas abonadas</span><span class="ib-num">{{ (int) ($pctAbonadas ?? 0) }}%</span></div>
                <div class="ib-progreso-riel"><div class="ib-progreso-barra is-verde" style="width: {{ min(100, (int) ($pctAbonadas ?? 0)) }}%"></div></div>
            </div>
            <p class="ib-kpi-nota"><strong class="ib-num">{{ $cuotasAbonadas ?? 0 }}</strong> de <span class="ib-num">{{ $cuotasTotal ?? 0 }}</span> cuotas del mes</p>
        </a>

        <a class="ib-card ib-kpi {{ ($cuotasPendientes ?? 0) > 0 ? 'is-alerta' : '' }}" href="{{ route('cuotas.index') }}">
            <div class="ib-kpi-top">
                <span class="ib-kpi-label">Cuotas pendientes</span>
                <span class="ib-icono {{ ($cuotasPendientes ?? 0) > 0 ? 'ib-tono-naranja' : 'ib-tono-verde' }}"><i class="bi bi-hourglass-split" aria-hidden="true"></i></span>
            </div>
            <p class="ib-kpi-valor ib-num">{{ $cuotasPendientes ?? 0 }}</p>
            <div class="ib-progreso" role="progressbar" aria-valuenow="{{ (int) ($pctPendientes ?? 0) }}" aria-valuemin="0" aria-valuemax="100" aria-label="Pendientes del mes: {{ (int) ($pctPendientes ?? 0) }}%">
                <div class="ib-progreso-cab"><span>Del total del mes</span><span class="ib-num">{{ (int) ($pctPendientes ?? 0) }}%</span></div>
                <div class="ib-progreso-riel"><div class="ib-progreso-barra is-naranja" style="width: {{ min(100, (int) ($pctPendientes ?? 0)) }}%"></div></div>
            </div>
            <div class="ib-kpi-pie">
                @if(($cuotasPendientes ?? 0) > 0)
                    <span class="ib-link-alerta">Ver quiénes deben <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
                @else
                    <span class="ib-badge ib-badge--ok"><i class="bi bi-check2" aria-hidden="true"></i> Al día</span>
                @endif
            </div>
        </a>
    </section>

    {{-- ── Pizarra + números ── --}}
    <div class="ib-medio {{ ($verFinanzas || $verSedes) ? 'has-lateral' : '' }}">
        <section class="ib-card ib-card--pad" aria-labelledby="ib-pizarra">
            <div class="ib-seccion-cab">
                <div>
                    <h2 id="ib-pizarra" class="ib-h2">Pizarra del día</h2>
                    <p class="ib-sub">Lo que necesita tu atención hoy</p>
                </div>
                @if($pizarra->isNotEmpty())
                    <span class="ib-badge ib-badge--alerta ib-num">{{ $pizarra->count() }} {{ $pizarra->count() === 1 ? 'pendiente' : 'pendientes' }}</span>
                @endif
            </div>

            @if($pizarra->isEmpty())
                <p class="ib-vacio"><i class="bi bi-check2-circle" aria-hidden="true"></i> Todo al día. No hay nada pendiente para hoy.</p>
            @else
                <ul class="ib-tareas">
                    @foreach($pizarra as $item)
                        <li class="ib-tarea">
                            @if($item['tipo'] === 'clase')
                                <div class="ib-hora ib-num">
                                    <span class="ib-hora-dia">{{ $item['dia'] }}</span>
                                    <span class="ib-hora-hh">{{ $item['hora'] }}</span>
                                </div>
                            @else
                                <div class="ib-hora ib-hora--icono ib-tono-{{ $item['tono'] }}" aria-hidden="true"><i class="bi {{ $item['icono'] }}"></i></div>
                            @endif
                            <div class="ib-tarea-cuerpo">
                                <div class="ib-tarea-chips">
                                    @if($item['color'])
                                        <span class="ib-chip-sede" style="--sede: {{ $item['color'] }}">{{ $item['sede'] }}</span>
                                    @else
                                        <span class="ib-chip-sede ib-chip-sede--general">{{ $item['sede'] ?? 'General' }}</span>
                                    @endif
                                    @if($item['estado'])
                                        <span class="ib-estado"><i class="bi {{ $item['estado'] === 'Sin lista' ? 'bi-dash-circle-dotted' : 'bi-circle-half' }}" aria-hidden="true"></i>{{ $item['estado'] }}</span>
                                    @endif
                                </div>
                                <p class="ib-tarea-titulo">{{ $item['titulo'] }}</p>
                                @if($item['detalle'])
                                    <p class="ib-tarea-detalle">{{ $item['detalle'] }}</p>
                                @endif
                            </div>
                            @if($item['tipo'] === 'clase')
                                <a href="{{ $item['href'] }}" class="ib-btn ib-btn--primario ib-btn--fila">
                                    <i class="bi bi-list-check" aria-hidden="true"></i> {{ $item['accion'] }}
                                    <span class="ib-sr">: {{ $item['titulo'] }}, {{ $item['dia'] }} {{ $item['hora'] }}</span>
                                </a>
                            @else
                                <a href="{{ $item['href'] }}" class="ib-btn ib-btn--secundario ib-btn--fila">
                                    {{ $item['accion'] }} <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                </a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if($verFinanzas || $verSedes)
            <div class="ib-lateral">
                {{-- Números solo para quien ve finanzas / escuela: a los profesores no les aporta. --}}
                @if($verFinanzas)
                    @php
                        $ingresos = array_map('floatval', $chartIngresos ?? []);
                        $gastos = array_map('floatval', $chartGastos ?? []);
                        $etiquetas = $chartLabels ?? [];
                        $tope = max([1.0, ...$ingresos, ...$gastos]);
                        $descripcion = collect($etiquetas)->map(fn ($m, $i) => $m.': ingresos '.$plata($ingresos[$i] ?? 0).', gastos '.$plata($gastos[$i] ?? 0))->implode('; ');
                        $ultimo = count($etiquetas) - 1;
                        $mesActual = $ultimo >= 0 ? explode(' ', (string) $etiquetas[$ultimo])[0] : '';
                    @endphp
                    <section class="ib-card ib-card--pad" aria-labelledby="ib-finanzas">
                        <h2 id="ib-finanzas" class="ib-h2">Ingresos y gastos</h2>
                        <p class="ib-sub">Últimos 6 meses</p>
                        <div class="ib-leyenda" aria-hidden="true">
                            <span><i class="ib-c-ingreso"></i>Ingresos</span>
                            <span><i class="ib-c-gasto"></i>Gastos</span>
                        </div>
                        <div class="ib-barras" role="img" aria-label="Ingresos y gastos de los últimos 6 meses. {{ $descripcion }}.">
                            @foreach($etiquetas as $i => $mes)
                                <div class="ib-barras-mes" title="{{ $mes }} · Ingresos {{ $plata($ingresos[$i] ?? 0) }} · Gastos {{ $plata($gastos[$i] ?? 0) }}">
                                    <span class="ib-c-ingreso" style="height: {{ round(($ingresos[$i] ?? 0) * 100 / $tope, 1) }}%"></span>
                                    <span class="ib-c-gasto" style="height: {{ round(($gastos[$i] ?? 0) * 100 / $tope, 1) }}%"></span>
                                </div>
                            @endforeach
                        </div>
                        <div class="ib-barras-etiquetas" aria-hidden="true">
                            @foreach($etiquetas as $i => $mes)
                                <span class="{{ $i === $ultimo ? 'is-actual' : '' }}">{{ rtrim(explode(' ', (string) $mes)[0], '.') }}</span>
                            @endforeach
                        </div>
                        <dl class="ib-totales">
                            <div class="ib-total-ingreso"><dt>Ingresos {{ $mesActual }}</dt><dd class="ib-num">{{ $plataCorta($ingresos[$ultimo] ?? 0) }}</dd></div>
                            <div class="ib-total-gasto"><dt>Gastos {{ $mesActual }}</dt><dd class="ib-num">{{ $plataCorta($gastos[$ultimo] ?? 0) }}</dd></div>
                        </dl>
                    </section>
                @endif

                @if($verSedes)
                    @php $topeSede = max(1, (int) $sedesChart->max('total')); @endphp
                    <section class="ib-card ib-card--pad" aria-labelledby="ib-sedes">
                        <h2 id="ib-sedes" class="ib-h2">Alumnos por sede</h2>
                        <p class="ib-sub">Plantel actual</p>
                        <ul class="ib-sedes">
                            @foreach($sedesChart as $fila)
                                <li>
                                    <span class="ib-sedes-nombre" title="{{ $fila['nombre'] }}">{{ $fila['nombre'] }}</span>
                                    <span class="ib-sedes-riel" aria-hidden="true"><span class="ib-sedes-barra" style="width: {{ round($fila['total'] * 100 / $topeSede, 1) }}%; @if(MarcaChilinga::colorSede($fila['nombre'])) --sede: {{ MarcaChilinga::colorSede($fila['nombre']) }}; @endif"></span></span>
                                    <span class="ib-sedes-total ib-num">{{ $fila['total'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        @endif
    </div>

    {{-- ── Ir a… ── --}}
    @if($modulos !== [])
        <section aria-labelledby="ib-modulos">
            <h2 id="ib-modulos" class="ib-h2 ib-modulos-cab">Ir a…</h2>
            <div class="ib-modulos">
                @foreach($modulos as $mod)
                    @php [$tono, $icono] = $tonosModulo[$mod['clave']] ?? ['gris', $mod['icono']]; @endphp
                    <a class="ib-card" href="{{ route('modulos.show', $mod['clave']) }}">
                        <span class="ib-duo ib-duo--{{ $tono }}" aria-hidden="true">
                            <i class="bi {{ $icono }}-fill ib-duo-relleno"></i>
                            <i class="bi {{ $icono }}"></i>
                        </span>
                        <h3 class="ib-modulo-titulo">{{ $mod['titulo'] }}</h3>
                        <p class="ib-modulo-texto">{{ $mod['resumen'] }}</p>
                        <span class="ib-modulo-ir">Abrir <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if(Route::has('ayuda.direccion') && ($user->isAdmin() || $user->puedeGestionarOperativo()))
        <a class="ib-card ib-guia" href="{{ route('ayuda.direccion') }}">
            <span class="ib-icono ib-tono-gris" aria-hidden="true"><i class="bi bi-signpost-split"></i></span>
            <span class="ib-guia-texto">
                <strong>Guía paso a paso</strong>
                <span>Para quien está aprendiendo el sistema. La abrís cuando la necesitás, sin mezclarla con el trabajo del día.</span>
            </span>
            <span class="ib-guia-cta">Abrir guía <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
        </a>
    @endif
</div>
@endsection
