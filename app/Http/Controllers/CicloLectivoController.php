<?php

namespace App\Http\Controllers;

use App\Domain\Academico\CalendarioAcademico;
use App\Domain\Academico\CuotasDelCicloService;
use App\Domain\Personas\CicloLectivoService;
use App\Models\Alumno;
use App\Models\Bloque;
use App\Models\CicloLectivo;
use App\Models\Reinscripcion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Ciclo lectivo y reinscripción (web): abrir el ciclo, ver quién se reinscribió y dar de baja. */
class CicloLectivoController extends Controller
{
    public function index(Request $request, CicloLectivoService $servicio): View
    {
        return view('ciclos.index', [
            'ciclos' => CicloLectivo::query()->orderByDesc('anio')->get(),
            'anioSugerido' => (int) now()->year + 1,
            'puedeAbrir' => $servicio->puedeAbrir($request->user()),
        ]);
    }

    public function store(Request $request, CicloLectivoService $servicio): RedirectResponse
    {
        abort_unless($servicio->puedeAbrir($request->user()), 403);
        $datos = $request->validate([
            'anio' => ['required', 'integer', 'between:2000,2100', 'unique:ciclos_lectivos,anio'],
            'nombre' => ['nullable', 'string', 'max:80'],
        ]);
        $ciclo = $servicio->abrir($datos, $request->user());
        $avisos = $servicio->avisar($ciclo);

        return redirect()->route('ciclos.show', $ciclo)
            ->with('success', 'Ciclo '.$ciclo->anio.' abierto. Se avisó a '.$avisos.' alumnos con cuenta.');
    }

    public function show(Request $request, CicloLectivo $ciclo, CicloLectivoService $servicio): View
    {
        $acceso = $request->user()->acceso();
        $estado = in_array($request->query('estado'), [Reinscripcion::PENDIENTE, Reinscripcion::CONFIRMADA, Reinscripcion::BAJA], true)
            ? $request->query('estado') : null;

        $reinscripciones = $servicio->reinscripcionesVisibles($ciclo, $request->user())->with('alumno')
            ->when($estado, fn ($q) => $q->where('estado', $estado))
            ->orderBy('estado')->get()
            ->sortBy(fn (Reinscripcion $r) => mb_strtolower((string) $r->alumno?->nombre_apellido));

        return view('ciclos.show', [
            'ciclo' => $ciclo,
            'reinscripciones' => $reinscripciones,
            'resumen' => $servicio->resumen($ciclo, $request->user()),
            'estado' => $estado,
            'calendario' => CalendarioAcademico::para($ciclo),
            'modulos' => $ciclo->modulos()->orderBy('id')->get(),
            // Sólo los bloques dentro de su alcance (el servidor igual exige alcance global para tocar montos).
            'bloques' => $acceso->alcance('cuotas.update')->aplicarBloques(Bloque::query()->where('activo', true))
                ->with('sede:id,nombre')->orderBy('nombre')->get(['id', 'nombre', 'sede_id']),
            // Mismas reglas que CuotasDelCicloService::generar / actualizarMonto.
            'puedeGenerarCuotas' => $acceso->puedeGlobal('cuotas.create'),
            'puedeCambiarMontos' => $acceso->puedeGlobal('cuotas.update'),
        ]);
    }

    /** Genera las cuotas mensuales marzo–febrero de cada bloque activo (no toca las que ya existen). */
    public function generarCuotas(Request $request, CicloLectivo $ciclo, CuotasDelCicloService $cuotas): RedirectResponse
    {
        $datos = $request->validate([
            'monto' => ['required', 'numeric', 'min:0'],
            'montos' => ['nullable', 'array'],
            'montos.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $r = $cuotas->generar($ciclo, (float) $datos['monto'], array_filter((array) ($datos['montos'] ?? []), fn ($v) => $v !== null && $v !== ''), $request->user());

        return back()->with('success', 'Cuotas del ciclo: se crearon '.$r['creadas'].' y ya había '.$r['existentes'].' (no se tocaron).');
    }

    /** Cambia el valor de las cuotas del ciclo por bloque: primero vista previa, después aplicar. */
    public function montos(Request $request, CicloLectivo $ciclo, CuotasDelCicloService $cuotas): RedirectResponse
    {
        $datos = $request->validate([
            'accion' => ['required', 'in:previa,aplicar'],
            'monto' => ['required', 'numeric', 'min:0'],
            'montos' => ['nullable', 'array'],
            'montos.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $montos = array_filter((array) ($datos['montos'] ?? []), fn ($v) => $v !== null && $v !== '');

        if ($datos['accion'] === 'previa') {
            return back()->withInput()->with('previa_montos', $cuotas->vistaPreviaMonto($ciclo, (float) $datos['monto'], $montos));
        }
        $r = $cuotas->actualizarMonto($ciclo, (float) $datos['monto'], $montos, $request->user());

        return back()->with('success', "Valor de las cuotas actualizado: cambiaron {$r['actualizadas']} y {$r['sin_cambio']} ya tenían ese valor. Los pagos registrados no se tocaron.");
    }

    public function baja(Reinscripcion $reinscripcion, Request $request, CicloLectivoService $servicio): RedirectResponse
    {
        $servicio->darDeBaja($reinscripcion, $request->user());

        return back()->with('success', 'Alumno dado de baja del ciclo. Sus cuotas y asistencias quedan como están.');
    }

    /** El alumno ve el ciclo vigente y si ya se reinscribió. */
    public function miReinscripcion(Request $request): View
    {
        $ciclo = CicloLectivo::vigente();
        $alumnos = Alumno::query()->where('user_id', $request->user()->id)->where('activo', true)->get();
        $estados = $ciclo ? Reinscripcion::query()->where('ciclo_lectivo_id', $ciclo->id)
            ->whereIn('alumno_id', $alumnos->pluck('id'))->pluck('estado', 'alumno_id') : collect();

        return view('ciclos.mi-reinscripcion', ['ciclo' => $ciclo, 'alumnos' => $alumnos, 'estados' => $estados]);
    }

    public function confirmar(Request $request, CicloLectivoService $servicio): RedirectResponse
    {
        $n = $servicio->confirmar($request->user());

        return redirect()->route('mi-reinscripcion.show')
            ->with('success', $n > 0 ? '¡Listo! Quedaste reinscripto.' : 'Ya estabas reinscripto.');
    }
}
