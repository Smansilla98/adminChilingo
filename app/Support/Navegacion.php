<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Estructura del menú lateral y de las migas de la barra superior.
 *
 * Solo presentación: cada enlace conserva la misma condición de acceso que
 * tenía el menú anterior (tieneAccesoModulo / can). Se calcula una vez por
 * request y se comparte entre el menú y la barra superior.
 */
class Navegacion
{
    /**
     * @return array{
     *     top: list<array<string, mixed>>,
     *     grupos: list<array{clave: string, label: string, abierto: bool, links: list<array<string, mixed>>}>,
     *     migas: list<array{label: string, href: string|null}>
     * }
     */
    public static function para(User $user, Request $request): array
    {
        return self::cacheado($user, $request, 'menu', fn () => self::construir($user, $request, true));
    }

    /**
     * Todas las secciones y todos los accesos del usuario (para la cuadrícula del inicio).
     *
     * @return list<array{clave: string, label: string, links: list<array<string, mixed>>}>
     */
    public static function secciones(User $user, Request $request): array
    {
        $datos = self::cacheado($user, $request, 'todas', fn () => self::construir($user, $request, false));

        return $datos['grupos'];
    }

    /** Accesos que se ven en el menú lateral. El resto sigue accesible desde el inicio. */
    public const DESTACADOS = [
        'personas.index', 'alumnos.index', 'profesores.index',
        'sedes.index', 'bloques.index', 'asistencias.index', 'progreso.index',
        'cuotas.index', 'pagos.index', 'comprobantes-cuota-alumnos.index', 'morosos.index',
        'facturacion-mensual.index', 'gastos.index', 'liquidaciones.index', 'reportes.index', 'operativo.cierre-mes',
        'inventarios.index',
        'programa.index', 'archivo.gestion.tablero', 'biblioteca.admin.index',
        'usuarios.index', 'configuracion.avisos.edit', 'auditoria.index', 'estado-sistema', 'apariencia.edit', 'ayuda',
        'eventos.index', 'shows.index', 'villa-gesell.index',
    ];

    /** @return array<string, mixed> */
    private static function cacheado(User $user, Request $request, string $modo, \Closure $construir): array
    {
        $clave = 'ito.navegacion.'.$modo;
        $cache = $request->attributes->get($clave);
        if (is_array($cache) && ($cache['user'] ?? null) === $user->id) {
            return $cache['data'];
        }

        $data = $construir();
        $request->attributes->set($clave, ['user' => $user->id, 'data' => $data]);

        return $data;
    }

    private static function construir(User $u, Request $request, bool $soloDestacados): array
    {
        $mod = fn (string $m) => $u->tieneAccesoModulo($m);
        $gestion = $u->puedeGestionarOperativo();

        $profesorLinks = [
            self::link('dashboard', 'Hoy en clase', 'bi-house', 'dashboard'),
            $mod('profesor.asistencia') ? self::link('profesor.asistencias.create', 'Asistencia de hoy', 'bi-check2-square', 'profesor.asistencias.create') : null,
            $mod('profesor.mis_bloques') ? self::link('profesor.bloques', 'Mis bloques', 'bi-collection-play', 'profesor.bloques*') : null,
            $mod('profesor.asistencia') ? self::link('profesor.asistencias.matrix', 'Planilla del mes', 'bi-grid-3x3', 'profesor.asistencias.matrix*') : null,
            $mod('profesor.mis_alumnos') ? self::link('profesor.alumnos', 'Mis alumnos', 'bi-people', 'profesor.alumnos*') : null,
            $u->can('seguimiento.view') ? self::link('progreso.index', 'Progreso por toque', 'bi-graph-up-arrow', 'progreso.*') : null,
            $mod('profesor.pagos_cuotas') ? self::link('profesor.pagos-cuotas.index', 'Pagos de cuotas', 'bi-cash-stack', 'profesor.pagos-cuotas.*') : null,
            $u->isProfesor() ? self::link('liquidaciones.mias', 'Mis liquidaciones', 'bi-receipt-cutoff', 'liquidaciones.mias') : null,
            $mod('comprobantes') ? self::link('comprobantes-cuota-alumnos.create', 'Cargar comprobante', 'bi-upload', 'comprobantes-cuota-alumnos.create') : null,
            $mod('comprobantes') ? self::link('comprobantes-cuota-alumnos.index', 'Comprobantes', 'bi-receipt', 'comprobantes-cuota-alumnos.*') : null,
            $mod('profesor.mis_eventos') ? self::link('profesor.eventos', 'Mis eventos', 'bi-calendar-event', 'profesor.eventos*') : null,
            $mod('programa') ? self::link('programa.index', 'Programa', 'bi-journal-text', 'programa.index') : null,
            $mod('programa') ? self::link('programa.partituras.index', 'Partituras', 'bi-file-earmark-music', 'programa.partituras.*') : null,
            self::link('muestras.index', 'Muestras', 'bi-soundwave', 'muestras.*'),
            $mod('calendario') ? self::link('calendario.index', 'Calendario', 'bi-calendar3', 'calendario.*') : null,
        ];

        $alumnoLinks = [
            self::link('dashboard', 'Portal familia', 'bi-house', 'dashboard'),
            $mod('programa') ? self::link('programa.index', 'Programa', 'bi-journal-text', 'programa.index') : null,
            $mod('programa') ? self::link('programa.partituras.index', 'Partituras', 'bi-file-earmark-music', 'programa.partituras.*') : null,
            self::link('muestras.index', 'Muestras', 'bi-soundwave', 'muestras.*'),
            self::link('biblioteca.index', 'Biblioteca', 'bi-images', 'biblioteca.*'),
            self::link('archivo.index', 'Archivo histórico', 'bi-camera', 'archivo.*'),
            self::link('alumno.cuota', 'Pagar mi cuota', 'bi-credit-card', 'alumno.cuota*'),
            self::link('alumno.shows', 'Mis shows', 'bi-mic', 'alumno.shows*'),
            $mod('calendario') ? self::link('calendario.index', 'Calendario', 'bi-calendar3', 'calendario.*') : null,
        ];

        $configEspacio = [
            self::link('apariencia.edit', 'Apariencia', 'bi-palette2', 'apariencia.*'),
            $mod('ayuda') ? self::link('roles', 'Perfiles y roles', 'bi-person-badge', 'roles') : null,
            $mod('ayuda') ? self::link('ayuda', 'Ayuda', 'bi-question-circle', 'ayuda') : null,
            ($mod('ayuda') && auth()->user() && (auth()->user()->isAdmin() || auth()->user()->puedeGestionarOperativo())) ? self::link('ayuda.direccion', 'Guía para dirección', 'bi-signpost-split', 'ayuda.direccion') : null,
        ];

        $top = [];
        $grupos = [];

        if ($gestion) {
            $top[] = self::link('dashboard', 'Inicio', 'bi-house', 'dashboard');
            $top[] = self::link('operativo.pendientes', 'Pendientes', 'bi-lightning-charge', 'operativo.pendientes');
            if ($mod('calendario')) {
                $top[] = self::link('calendario.index', 'Calendario', 'bi-calendar3', 'calendario.*');
            }

            if ($u->isProfesor()) {
                $grupos[] = self::grupo('docente', 'Docente', array_filter($profesorLinks, fn ($l) => $l && ! in_array($l['route'], ['dashboard', 'calendario.index'], true)), ['profesor.*']);
            }
            if ($u->isAlumno()) {
                $grupos[] = self::grupo('familia', 'Mi espacio (alumno)', array_filter($alumnoLinks, fn ($l) => $l && ! in_array($l['route'], ['dashboard', 'calendario.index'], true)), ['alumno.cuota*']);
            }

            $grupos[] = self::grupo('personas', 'Personas', [
                $mod('admin.personas') ? self::link('personas.index', 'Personas', 'bi-person-vcard', 'personas.*') : null,
                $mod('admin.alumnos') ? self::link('alumnos.index', 'Alumnos', 'bi-people', 'alumnos.*') : null,
                $u->can('alumnos.view') ? self::link('preinscripciones.index', 'Preinscripciones', 'bi-person-plus', 'preinscripciones.*') : null,
                $mod('admin.profesores') ? self::link('profesores.index', 'Profesores', 'bi-person-badge', 'profesores.*') : null,
                $u->can('usuarios.view') ? self::link('usuarios.index', 'Usuarios y permisos', 'bi-shield-lock', 'usuarios.*') : null,
            ]);
            $grupos[] = self::grupo('escuela', 'Escuela', [
                $mod('admin.sedes') ? self::link('sedes.index', 'Sedes', 'bi-geo-alt', 'sedes.*') : null,
                $mod('admin.bloques') ? self::link('bloques.index', 'Bloques', 'bi-collection', 'bloques.*') : null,
                $mod('admin.asistencias') ? self::link('asistencias.index', 'Asistencias', 'bi-check2-square', 'asistencias.*') : null,
                $u->can('seguimiento.view') ? self::link('progreso.index', 'Progreso por toque', 'bi-graph-up-arrow', 'progreso.*') : null,
            ]);
            // Cobranza (lo del día a día) separada de la administración (cierres, gastos, reportes).
            $grupos[] = self::grupo('cobranza', 'Cobranza', [
                $mod('admin.cuotas') ? self::link('cuotas.index', 'Cuotas', 'bi-cash-stack', 'cuotas.*') : null,
                $mod('admin.pagos') ? self::link('pagos.index', 'Pagos', 'bi-credit-card-2-front', 'pagos.*') : null,
                $mod('comprobantes') ? self::link('comprobantes-cuota-alumnos.index', 'Comprobantes', 'bi-upload', 'comprobantes-cuota-alumnos.*') : null,
                $mod('morosos') ? self::link('morosos.index', 'Morosos', 'bi-exclamation-triangle', 'morosos.*') : null,
                $mod('cuotas_lote') ? self::link('cuotas.lote.create', 'Cuotas por lote', 'bi-calendar-range', 'cuotas.lote.*') : null,
            ]);
            $grupos[] = self::grupo('finanzas', 'Administración', [
                $mod('admin.facturacion_mensual') ? self::link('facturacion-mensual.index', 'Facturación mensual', 'bi-file-earmark-text', 'facturacion-mensual.*') : null,
                $mod('admin.gastos') ? self::link('gastos.index', 'Gastos', 'bi-wallet2', 'gastos.*') : null,
                $u->can('liquidaciones.view') ? self::link('liquidaciones.index', 'Liquidación docente', 'bi-person-workspace', 'liquidaciones.index') : null,
                $mod('admin.reportes') ? self::link('reportes.index', 'Reportes', 'bi-graph-up', 'reportes.*') : null,
                $u->can('reportes.direccion') ? self::link('direccion.index', 'Tablero de dirección', 'bi-speedometer2', 'direccion.*') : null,
                $u->can('facturacion.view') ? self::link('operativo.cierre-mes', 'Cierre de mes', 'bi-calendar-check', 'operativo.cierre-mes') : null,
            ]);
            $grupos[] = self::grupo('actividades', 'Actividades', [
                $mod('admin.eventos') ? self::link('eventos.index', 'Eventos', 'bi-calendar-event', 'eventos.*') : null,
                $mod('admin.shows') ? self::link('shows.index', 'Shows', 'bi-mic', 'shows.*') : null,
                $u->can('difusion.send') ? self::link('difusion.index', 'Mensajes a grupos', 'bi-megaphone', 'difusion.*') : null,
            ]);
            if ($mod('admin.villa_gesell')) {
                $grupos[] = self::grupo('villa_gesell', 'Villa Gesell', [
                    self::link('villa-gesell.index', 'Resumen', 'bi-sun', 'villa-gesell.index'),
                    self::link('villa-gesell.inscriptos.index', 'Inscriptos', 'bi-person-lines-fill', 'villa-gesell.inscriptos.*', inactiveQuery: ['estado' => 'sena']),
                    self::link('villa-gesell.inscriptos.index', 'Seña', 'bi-cash-coin', 'villa-gesell.inscriptos.index', query: ['estado' => 'sena'], activeQuery: ['estado' => 'sena']),
                    self::link('villa-gesell.calendario', 'Calendario', 'bi-calendar-week', 'villa-gesell.calendario'),
                    self::link('villa-gesell.insumos.index', 'Insumos', 'bi-basket', 'villa-gesell.insumos.*'),
                    self::link('villa-gesell.gastos.index', 'Gastos', 'bi-wallet2', 'villa-gesell.gastos.*'),
                    self::link('villa-gesell.plan', 'Plan de gastos', 'bi-clipboard-data', 'villa-gesell.plan'),
                ], ['villa-gesell.*']);
            }
            $grupos[] = self::grupo('inventario', 'Inventario', [
                $mod('admin.inventarios') ? self::link('inventarios.index', 'Inventarios', 'bi-box-seam', 'inventarios.*') : null,
                $mod('admin.plan_compras') ? self::link('plan-compras.index', 'Plan de compras', 'bi-clipboard-check', 'plan-compras.*') : null,
                $mod('admin.ordenes_compra') ? self::link('ordenes-compra.index', 'Órdenes de compra', 'bi-cart', 'ordenes-compra.*') : null,
            ]);
            $grupos[] = self::grupo('contenido', 'Contenido', [
                $mod('programa') ? self::link('programa.index', 'Programa', 'bi-journal-text', 'programa.index') : null,
                $mod('programa') ? self::link('programa.partituras.index', 'Partituras', 'bi-file-earmark-music', 'programa.partituras.*') : null,
                self::link('muestras.index', 'Muestras', 'bi-soundwave', 'muestras.*'),
                $mod('admin.disenos') ? self::link('disenos.index', 'Diseño', 'bi-palette', 'disenos.*') : null,
                $u->can('biblioteca.admin') ? self::link('biblioteca.admin.index', 'Biblioteca', 'bi-images', 'biblioteca.admin.*') : null,
                $u->acceso()->puedeAlguno(['archivo.view', 'archivo.manage', 'archivo.moderate'])
                    ? self::link('archivo.gestion.tablero', 'Archivo histórico', 'bi-camera', 'archivo.gestion.*')
                    : self::link('archivo.aportes.index', 'Mis aportes al archivo', 'bi-camera', 'archivo.aportes.*'),
            ], ['programa.seccion.*', 'programa.toque.*']);
            $grupos[] = self::grupo('config', 'Configuración', [
                $u->isAdmin() ? self::link('estado-sistema', 'Estado del sistema', 'bi-heart-pulse', 'estado-sistema') : null,
                $u->can('notificaciones.send') ? self::link('configuracion.avisos.edit', 'Avisos y cobro', 'bi-bell', 'configuracion.avisos.*') : null,
                $u->can('auditoria.view') ? self::link('auditoria.index', 'Auditoría', 'bi-clock-history', 'auditoria.*') : null,
                $u->can('usuarios.permissions') ? self::link('configuracion.cuentas.edit', 'Cuentas de alumnos', 'bi-person-lock', 'configuracion.cuentas.*') : null,
                self::link('apariencia.edit', 'Apariencia', 'bi-palette2', 'apariencia.*'),
                $mod('ayuda') ? self::link('roles', 'Perfiles y roles', 'bi-person-badge', 'roles') : null,
                $mod('ayuda') ? self::link('ayuda', 'Ayuda', 'bi-question-circle', 'ayuda') : null,
            ]);
        } else {
            $esAlumno = $u->isAlumno();
            $esProfesor = $u->isProfesor();
            if ($esProfesor && $esAlumno) {
                // Docente que además cursa en un bloque: su espacio docente y su espacio de alumno.
                $top[] = self::link('dashboard', 'Hoy en clase', 'bi-house', 'dashboard');
                $top[] = self::link('operativo.pendientes', 'Pendientes', 'bi-lightning-charge', 'operativo.pendientes');
                $grupos[] = self::grupo('docente', 'Docente', array_filter($profesorLinks, fn ($l) => $l && $l['route'] !== 'dashboard'));
                $grupos[] = self::grupo('familia', 'Mi espacio (alumno)', array_filter($alumnoLinks, fn ($l) => $l && ! in_array($l['route'], ['dashboard', 'calendario.index', 'programa.index', 'programa.partituras.index', 'muestras.index'], true)), ['alumno.cuota*']);
            } else {
                $links = array_values(array_filter($esAlumno ? $alumnoLinks : $profesorLinks));
                $top[] = array_shift($links);
                if ($esProfesor) {
                    $top[] = self::link('operativo.pendientes', 'Pendientes', 'bi-lightning-charge', 'operativo.pendientes');
                }
                $grupos[] = self::grupo($esAlumno ? 'familia' : 'docente', $esAlumno ? 'Familia' : 'Docente', $links);
            }
            $grupos[] = self::grupo('config', 'Configuración', $configEspacio);
        }

        // Resolver URLs y estado activo.
        $top = array_map(fn ($l) => self::resolver($l, $request), $top);
        $migas = [];
        $activo = collect($top)->firstWhere('active', true);
        if ($activo) {
            $migas = [['label' => $activo['label'], 'href' => $activo['href']]];
        }

        $salida = [];
        foreach ($grupos as $g) {
            $links = array_map(fn ($l) => self::resolver($l, $request), array_values(array_filter($g['links'])));
            // Sólo el menú de gestión se recorta a destacados: los menús cortos (docente, alumno) se muestran completos.
            if ($soloDestacados && $gestion) {
                $links = array_values(array_filter($links, fn ($l) => $l['active'] || in_array($l['route'], self::DESTACADOS, true)));
            }
            if ($links === []) {
                continue;
            }
            $linkActivo = collect($links)->firstWhere('active', true);
            $abierto = $linkActivo !== null;
            foreach ($g['patterns'] as $p) {
                $abierto = $abierto || $request->routeIs($p);
            }
            if ($linkActivo && $migas === []) {
                $migas = [
                    ['label' => $g['label'], 'href' => null],
                    ['label' => $linkActivo['label'], 'href' => $linkActivo['href']],
                ];
            } elseif ($abierto && $migas === []) {
                $migas = [['label' => $g['label'], 'href' => null]];
            }
            $salida[] = ['clave' => $g['clave'], 'label' => $g['label'], 'abierto' => $abierto, 'links' => $links];
        }

        // Menús cortos (docente, alumno): todo a la vista. Un grupo plegado esconde
        // opciones a quien recién empieza y no sabe que existen.
        if (count($salida) <= 3) {
            $salida = array_map(fn ($g) => ['abierto' => true] + $g, $salida);
        }

        return ['top' => $top, 'grupos' => $salida, 'migas' => $migas];
    }

    private static function link(string $route, string $label, string $icon, string $pattern, array $query = [], array $activeQuery = [], array $inactiveQuery = []): array
    {
        return compact('route', 'label', 'icon', 'pattern', 'query') + ['active_query' => $activeQuery, 'inactive_query' => $inactiveQuery];
    }

    private static function grupo(string $clave, string $label, array $links, array $patterns = []): array
    {
        return ['clave' => $clave, 'label' => $label, 'links' => array_values(array_filter($links)), 'patterns' => $patterns];
    }

    private static function resolver(array $l, Request $request): array
    {
        $activo = $request->routeIs($l['pattern']);
        foreach ($l['active_query'] as $k => $v) {
            $activo = $activo && (string) $request->query($k) === (string) $v;
        }
        foreach ($l['inactive_query'] as $k => $v) {
            $activo = $activo && (string) $request->query($k) !== (string) $v;
        }

        return [
            'label' => $l['label'],
            'icon' => $l['icon'],
            'route' => $l['route'],
            'href' => route($l['route'], $l['query']),
            'active' => $activo,
        ];
    }
}
