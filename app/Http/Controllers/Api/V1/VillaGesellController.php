<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\VillaGesell\GiraPresentador;
use App\Domain\VillaGesell\VillaGesellAdmin;
use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Bloque;
use App\Models\Profesor;
use App\Models\Sede;
use App\Models\VillaGesellDia;
use App\Models\VillaGesellGasto;
use App\Models\VillaGesellInscripto;
use App\Models\VillaGesellInsumo;
use App\Models\VillaGesellTocada;
use App\Services\VillaGesellGiraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Gira a Villa Gesell: datos y plan económico, inscriptos (plaza / lista de espera,
 * aporte, remera, tambores), calendario de tocadas, gastos e insumos. Mismas reglas
 * que el panel web (VillaGesellAdmin + VillaGesellGiraService).
 */
class VillaGesellController extends Controller
{
    public function __construct(private VillaGesellGiraService $gira, private VillaGesellAdmin $admin, private GiraPresentador $presentador) {}

    public function resumen(): JsonResponse
    {
        $this->gira->asegurarDias();

        return response()->json(['config' => $this->presentador->config($this->gira->config()), 'plan' => $this->gira->plan()]);
    }

    public function actualizarConfig(Request $request): JsonResponse
    {
        $this->admin->actualizarConfig($request->validate($this->admin->reglasConfig()));

        return response()->json(['config' => $this->presentador->config($this->gira->config()), 'plan' => $this->gira->plan()]);
    }

    public function catalogo(Request $request): JsonResponse
    {
        // Mismas opciones acotadas que el alta rápida web.
        ['sedes' => $sedes, 'bloques' => $bloques, 'profesores' => $profesores] = $this->admin->opcionesAltaRapida($request->user());

        return response()->json([
            'estados_pago' => VillaGesellInscripto::ESTADOS_PAGO,
            'talles' => array_keys(VillaGesellInscripto::TALLES),
            'tambores' => VillaGesellInscripto::TAMBORES,
            'origenes_tambor' => VillaGesellInscripto::ORIGENES_TAMBOR,
            'categorias_insumo' => VillaGesellInsumo::CATEGORIAS,
            'tipos_gasto' => VillaGesellGasto::TIPOS,
            'modos_gasto' => VillaGesellGasto::MODOS,
            'sedes' => $sedes->map(fn (Sede $s) => ['id' => $s->id, 'nombre' => $s->nombre])->values(),
            'bloques' => $bloques
                ->map(fn (Bloque $b) => ['id' => $b->id, 'nombre' => $b->nombre, 'sede' => $b->sede?->nombre, 'profesor' => $b->profesor?->nombre])->values(),
            'profesores' => $profesores->map(fn (Profesor $p) => ['id' => $p->id, 'nombre' => $p->nombre])->values(),
        ]);
    }

    // ───────── Inscriptos ─────────

    public function inscriptos(Request $request): JsonResponse
    {
        $estado = (string) $request->input('estado', '');
        $lista = VillaGesellInscripto::query()->with('alumno.sede')
            ->when($estado !== '' && array_key_exists($estado, VillaGesellInscripto::ESTADOS_PAGO), fn ($q) => $q->where('estado_pago', $estado))
            ->when($request->filled('q'), fn ($q) => $q->whereHas('alumno', fn ($a) => $a->where('nombre_apellido', 'like', '%'.trim((string) $request->input('q')).'%')))
            ->when($request->input('lista') === 'espera', fn ($q) => $q->where('lista_espera', true))
            ->when($request->input('lista') === 'plaza', fn ($q) => $q->where('lista_espera', false))
            ->orderByRaw('lista_espera asc')->orderByRaw('plaza is null')->orderBy('plaza')->get();

        return response()->json(['data' => $lista->map(fn (VillaGesellInscripto $i) => $this->presentador->inscripto($i))->values()]);
    }

    public function verInscripto(VillaGesellInscripto $inscripto): JsonResponse
    {
        return response()->json(['data' => $this->presentador->inscripto($inscripto)]);
    }

    /** Valores sugeridos para una inscripción nueva (plaza libre, fechas y aporte). */
    public function nuevaInscripcion(): JsonResponse
    {
        $i = $this->admin->nuevaInscripcion();

        return response()->json(['data' => [
            'plaza' => $i->plaza,
            'fecha_desde' => $i->fecha_desde?->toDateString(),
            'fecha_hasta' => $i->fecha_hasta?->toDateString(),
            'monto_esperado' => (float) $i->monto_esperado,
            'valor_por_dia' => $this->gira->config()->valorPorDia(),
        ]]);
    }

    public function inscribir(Request $request): JsonResponse
    {
        $i = $this->admin->guardarInscripcion(null, $request->validate($this->admin->reglasInscripcion()), $request->boolean('lista_espera'), $request->boolean('calcular_aporte'));

        return response()->json(['data' => $this->presentador->inscripto($i)], 201);
    }

    public function actualizarInscripcion(Request $request, VillaGesellInscripto $inscripto): JsonResponse
    {
        $this->admin->guardarInscripcion($inscripto, $request->validate($this->admin->reglasInscripcion($inscripto->id)), $request->boolean('lista_espera'), $request->boolean('calcular_aporte'));

        return response()->json(['data' => $this->presentador->inscripto($inscripto->fresh())]);
    }

    public function eliminarInscripcion(VillaGesellInscripto $inscripto): JsonResponse
    {
        $inscripto->delete();

        return response()->json(['ok' => true]);
    }

    /** Alumnos activos que todavía no están inscriptos (para elegir). */
    public function alumnosDisponibles(Request $request): JsonResponse
    {
        $ocupados = VillaGesellInscripto::query()->when($request->filled('excepto'), fn ($q) => $q->where('alumno_id', '!=', $request->integer('excepto')))->pluck('alumno_id');
        $q = Alumno::query()->with('sede:id,nombre')->whereNotIn('id', $ocupados)->where('activo', true)->orderBy('nombre_apellido');
        if ($request->filled('q')) {
            $t = '%'.trim((string) $request->input('q')).'%';
            $q->where(fn ($w) => $w->where('nombre_apellido', 'like', $t)->orWhere('dni', 'like', $t));
        }

        return response()->json(['data' => $q->limit(40)->get()->map(fn (Alumno $a) => ['id' => $a->id, 'nombre' => $a->nombre_apellido, 'sede' => $a->sede?->nombre])->values()]);
    }

    public function alumnoRapido(Request $request): JsonResponse
    {
        $data = $request->validate($this->admin->reglasAlumnoRapido(), ['dni.unique' => 'Ese DNI ya está cargado en el padrón.']);
        ['alumno' => $a, 'bloque' => $b, 'profesor' => $p] = $this->admin->altaRapidaAlumno($data, $request->user());

        return response()->json(['data' => ['id' => $a->id, 'nombre' => $a->nombre_apellido, 'dni' => $a->dni, 'bloque' => $b?->nombre, 'profesor' => $p]], 201);
    }

    public function profesorRapido(Request $request): JsonResponse
    {
        $data = $request->validate(['nombre' => ['required', 'string', 'max:255'], 'telefono' => ['nullable', 'string', 'max:20']]);
        $p = $this->admin->altaRapidaProfesor($data['nombre'], $data['telefono'] ?? null, $request->user());

        return response()->json(['data' => ['id' => $p->id, 'nombre' => $p->nombre]], 201);
    }

    public function bloqueRapido(Request $request): JsonResponse
    {
        $data = $request->validate(['nombre' => ['required', 'string', 'max:255'], 'sede_id' => ['nullable', 'exists:sedes,id'], 'profesor_id' => ['nullable', 'exists:profesores,id']]);
        $b = $this->admin->altaRapidaBloque($data['nombre'], isset($data['sede_id']) ? (int) $data['sede_id'] : null, isset($data['profesor_id']) ? (int) $data['profesor_id'] : null, $request->user());

        return response()->json(['data' => ['id' => $b->id, 'nombre' => $b->nombre, 'sede' => $b->sede?->nombre, 'profesor' => $b->profesor?->nombre]], 201);
    }

    // ───────── Calendario ─────────

    public function calendario(): JsonResponse
    {
        $this->gira->asegurarDias();
        $config = $this->gira->config();
        $dias = VillaGesellDia::query()->with(['tocadas' => fn ($q) => $q->orderBy('orden')])->whereBetween('fecha', [$config->fecha_inicio, $config->fecha_fin])->orderBy('fecha')->get();

        return response()->json(['data' => $dias->map(fn (VillaGesellDia $d) => [
            'id' => $d->id,
            'fecha' => $d->fecha?->toDateString(),
            'notas' => $d->notas,
            'tocadas' => $d->tocadas->map(fn (VillaGesellTocada $t) => $this->presentador->tocada($t))->values(),
        ])->values()]);
    }

    public function generarDias(): JsonResponse
    {
        return response()->json(['agregados' => $this->gira->asegurarDias()]);
    }

    public function actualizarDia(Request $request, VillaGesellDia $dia): JsonResponse
    {
        $dia->update($request->validate(['notas' => ['nullable', 'string', 'max:400']]));

        return response()->json(['ok' => true]);
    }

    public function generarTocadas(Request $request, VillaGesellDia $dia): JsonResponse
    {
        $data = $request->validate(['cantidad' => ['required', 'integer', 'min:1', 'max:12']]);

        return response()->json(['generadas' => $this->admin->generarTocadas($dia, (int) $data['cantidad'])], 201);
    }

    public function agregarTocada(Request $request, VillaGesellDia $dia): JsonResponse
    {
        return response()->json(['data' => $this->presentador->tocada($this->admin->agregarTocada($dia, $request->validate($this->admin->reglasTocada())))], 201);
    }

    public function actualizarTocada(Request $request, VillaGesellTocada $tocada): JsonResponse
    {
        $data = $request->validate($this->admin->reglasTocada());
        $data['orden'] = isset($data['orden']) ? (int) $data['orden'] : $tocada->orden;
        $tocada->update($data);

        return response()->json(['data' => $this->presentador->tocada($tocada->fresh())]);
    }

    public function eliminarTocada(VillaGesellTocada $tocada): JsonResponse
    {
        $tocada->delete();

        return response()->json(['ok' => true]);
    }

    // ───────── Gastos e insumos ─────────

    public function gastos(): JsonResponse
    {
        $dias = $this->gira->config()->cantidadDias();

        return response()->json([
            'data' => VillaGesellGasto::query()->orderBy('tipo')->orderBy('concepto')->get()->map(fn (VillaGesellGasto $g) => $this->presentador->gasto($g, $dias))->values(),
            'plan' => $this->gira->plan(),
        ]);
    }

    public function guardarGasto(Request $request, ?VillaGesellGasto $gasto = null): JsonResponse
    {
        $datos = $this->admin->normalizarGasto($request->validate($this->admin->reglasGasto()));
        if ($gasto?->exists) {
            $gasto->update($datos);
        } else {
            $gasto = VillaGesellGasto::query()->create($datos);
        }

        return response()->json(['data' => $this->presentador->gasto($gasto->fresh(), $this->gira->config()->cantidadDias())], $gasto->wasRecentlyCreated ? 201 : 200);
    }

    public function eliminarGasto(Request $request, VillaGesellGasto $gasto, \App\Domain\Finanzas\Papelera $papelera): JsonResponse
    {
        $motivo = $request->validate(['motivo' => 'nullable|string|max:500'])['motivo'] ?? null;
        $papelera->eliminar($gasto, $request->user(), $motivo);

        return response()->json(['ok' => true]);
    }

    /** Gastos de la gira en la papelera (con quién y por qué) y restaurar. */
    public function papeleraGastos(): JsonResponse
    {
        $dias = $this->gira->config()->cantidadDias();

        return response()->json([
            'data' => VillaGesellGasto::query()->onlyTrashed()->with('eliminadoPor:id,name')->orderByDesc('deleted_at')->get()
                ->map(fn (VillaGesellGasto $g) => $this->presentador->gasto($g, $dias) + [
                    'eliminado_at' => $g->deleted_at?->toIso8601String(),
                    'eliminado_por' => $g->eliminadoPor?->name,
                    'motivo_eliminacion' => $g->motivo_eliminacion,
                ])->values(),
        ]);
    }

    public function restaurarGasto(VillaGesellGasto $gasto, \App\Domain\Finanzas\Papelera $papelera): JsonResponse
    {
        $papelera->restaurar($gasto);

        return response()->json(['data' => $this->presentador->gasto($gasto->fresh(), $this->gira->config()->cantidadDias())]);
    }

    public function insumos(): JsonResponse
    {
        $insumos = VillaGesellInsumo::query()->orderBy('categoria')->orderBy('nombre')->get();

        return response()->json([
            'data' => $insumos->map(fn (VillaGesellInsumo $i) => $this->presentador->insumo($i))->values(),
            'total' => round((float) $insumos->sum(fn (VillaGesellInsumo $i) => $i->costoTotal()), 2),
        ]);
    }

    public function guardarInsumo(Request $request, ?VillaGesellInsumo $insumo = null): JsonResponse
    {
        $datos = $request->validate($this->admin->reglasInsumo());
        if ($insumo?->exists) {
            $insumo->update($datos);
        } else {
            $insumo = VillaGesellInsumo::query()->create($datos);
        }

        return response()->json(['data' => $this->presentador->insumo($insumo->fresh())], $insumo->wasRecentlyCreated ? 201 : 200);
    }

    public function eliminarInsumo(VillaGesellInsumo $insumo): JsonResponse
    {
        $insumo->delete();

        return response()->json(['ok' => true]);
    }
}
