<?php

namespace App\Http\Controllers;

use App\Domain\Acceso\EdicionPrograma;
use App\Models\Muestra;
use App\Models\ProgramaRitmo;
use App\Support\AccesoMaterial;
use App\Support\PartituraScore;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Estudio: kit de batucada para tocar con el teclado, la pantalla o una batería/pad MIDI,
 * con mezclador, efectos, metrónomo, reproductor y escritura de partituras.
 *
 * Tocar y escribir es abierto (lo escrito se puede descargar). Los toques del programa son
 * material: solo con cuenta y hasta el año que cursa cada alumno. Guardar en la escuela
 * (toques y muestras) pide permiso de edición, igual que el editor completo.
 */
class EstudioController extends Controller
{
    public function index(Request $request): View
    {
        $puedeEditar = EdicionPrograma::puedeEditar($request->user());

        return view('programa.estudio', [
            'toques' => $this->toquesDisponibles($request, $puedeEditar),
            'muestras' => $this->muestras(),
            'conCuenta' => (bool) $request->user(),
            'puedeEditar' => $puedeEditar,
        ]);
    }

    /** Partitura de una muestra para tocar o editar en el estudio (las muestras son abiertas). */
    public function muestra(Muestra $muestra): JsonResponse
    {
        return response()->json([
            'slug' => $muestra->slug,
            'nombre' => $muestra->nombre,
            'score' => $muestra->scoreNormalizado(),
        ]);
    }

    /** Ritmo nuevo escrito en el estudio: se guarda como muestra (la ruta pide permiso de edición). */
    public function crearMuestra(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre' => 'required|string|min:2|max:160',
            'score' => 'required|array',
            'editor_nombre' => 'required|string|min:2|max:80',
        ]);
        $score = PartituraScore::normalizar($data['score']);
        if ($score === null || ! PartituraScore::tieneGolpes($score)) {
            return response()->json(['ok' => false, 'error' => 'Escribí al menos un golpe antes de guardar.'], 422);
        }
        $nombre = trim($data['nombre']);
        $score['title'] = $nombre;

        $muestra = Muestra::query()->create([
            'nombre' => $nombre,
            'tempo' => max(40, min(240, (int) ($score['tempo'] ?? 100))),
            'score' => $score,
            'creado_por' => $request->user()?->id,
            'editado_por' => trim($data['editor_nombre']),
            'editado_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'slug' => $muestra->slug,
            'nombre' => $muestra->nombre,
            'url' => route('muestras.show', $muestra),
        ], 201);
    }

    /** Partitura del toque para tocar encima (la ruta ya pasó por el middleware de material). */
    public function toque(ProgramaRitmo $programaRitmo): JsonResponse
    {
        if (Schema::hasColumn('programa_ritmos', 'publicado')
            && ! $programaRitmo->publicado
            && ! auth()->user()?->isAdmin()) {
            abort(404);
        }

        $score = $programaRitmo->mediosNormalizados()['partitura_score'] ?? null;
        $digital = PartituraScore::tieneGolpes($score);
        // Sin partitura digital solo se abre para crearla (quien puede editar el programa).
        if (! $digital && ! EdicionPrograma::puedeEditar(auth()->user())) {
            abort(404);
        }

        return response()->json([
            'slug' => $programaRitmo->slug,
            'nombre' => $programaRitmo->nombre,
            'año' => (int) $programaRitmo->año,
            'score' => $digital ? $score : null,
        ]);
    }

    /**
     * Toques que esta persona puede ver. Con partitura digital, para tocar y editar; sin ella,
     * solo aparecen para quien puede crearla.
     *
     * @return array<int, array{slug: string, nombre: string, año: int, tempo: int|null, digital: bool}>
     */
    private function toquesDisponibles(Request $request, bool $puedeEditar): array
    {
        $user = $request->user();
        if (! $user || ! Schema::hasTable('programa_ritmos')) {
            return [];
        }

        $max = AccesoMaterial::anioMaximo($user);
        if ($max === 0) {
            return [];
        }

        try {
            $q = ProgramaRitmo::soloEnPrograma(ProgramaRitmo::query());
            if (Schema::hasColumn('programa_ritmos', 'publicado') && ! $user->isAdmin()) {
                $q->where('publicado', true);
            }
            if ($max !== AccesoMaterial::SIN_LIMITE) {
                $q->where('año', '<=', $max);
            }

            return ProgramaRitmo::traerOrdenados($q)
                ->map(function (ProgramaRitmo $r) use ($puedeEditar) {
                    $score = $r->mediosNormalizados()['partitura_score'] ?? null;
                    $digital = PartituraScore::tieneGolpes($score);
                    if (! $digital && ! $puedeEditar) {
                        return null;
                    }

                    return [
                        'slug' => $r->slug,
                        'nombre' => $r->nombre,
                        'año' => (int) $r->año,
                        'tempo' => $digital && isset($score['tempo']) ? (int) $score['tempo'] : null,
                        'digital' => $digital,
                    ];
                })
                ->filter()
                ->values()
                ->all();
        } catch (QueryException $e) {
            report($e);

            return [];
        }
    }

    /** @return array<int, array{slug: string, nombre: string, tempo: int|null}> */
    private function muestras(): array
    {
        if (! Schema::hasTable('muestras')) {
            return [];
        }

        return Muestra::query()->orderBy('nombre')->get(['slug', 'nombre', 'tempo'])
            ->map(fn (Muestra $m) => ['slug' => $m->slug, 'nombre' => $m->nombre, 'tempo' => $m->tempo ? (int) $m->tempo : null])
            ->all();
    }
}
