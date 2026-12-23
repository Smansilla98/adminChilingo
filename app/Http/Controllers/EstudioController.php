<?php

namespace App\Http\Controllers;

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
 * con mezclador, efectos, metrónomo y reproductor para practicar.
 *
 * Tocar es abierto (los sonidos son de la escuela). Los toques del programa para tocar
 * encima son material: solo con cuenta y hasta el año que cursa cada alumno.
 */
class EstudioController extends Controller
{
    public function index(Request $request): View
    {
        return view('programa.estudio', [
            'toques' => $this->toquesDisponibles($request),
            'conCuenta' => (bool) $request->user(),
        ]);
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
        if (! PartituraScore::tieneGolpes($score)) {
            abort(404);
        }

        return response()->json([
            'slug' => $programaRitmo->slug,
            'nombre' => $programaRitmo->nombre,
            'año' => (int) $programaRitmo->año,
            'score' => $score,
        ]);
    }

    /**
     * Toques con partitura digital que esta persona puede ver.
     *
     * @return array<int, array{slug: string, nombre: string, año: int, tempo: int|null}>
     */
    private function toquesDisponibles(Request $request): array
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
                ->map(function (ProgramaRitmo $r) {
                    $score = $r->mediosNormalizados()['partitura_score'] ?? null;
                    if (! PartituraScore::tieneGolpes($score)) {
                        return null;
                    }

                    return [
                        'slug' => $r->slug,
                        'nombre' => $r->nombre,
                        'año' => (int) $r->año,
                        'tempo' => isset($score['tempo']) ? (int) $score['tempo'] : null,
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
}
