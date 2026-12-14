<?php

namespace App\Http\Controllers;

use App\Domain\Acceso\EdicionPrograma;
use App\Models\Muestra;
use App\Services\PartituraExportador;
use App\Support\MuestraGrilla;
use App\Support\PartituraScore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Muestras: ritmos de referencia pasados a las cuerdas de La Chilinga.
 * Ver, escuchar y bajar en MIDI es público; crear y editar usa el permiso de edición
 * del programa (middleware edicion.programa). Borrar, solo administración.
 */
class MuestraController extends Controller
{
    public function index(Request $request): View
    {
        $busqueda = trim((string) $request->query('q', ''));
        $genero = trim((string) $request->query('genero', ''));
        $compas = trim((string) $request->query('compas', ''));

        $todas = Muestra::query()
            ->buscar($busqueda)
            ->when($genero !== '', fn ($q) => $q->where('genero', $genero))
            ->orderBy('nombre')
            ->get();
        // El compás vive dentro de la partitura (JSON): se filtra acá, son pocas muestras.
        $muestras = $compas === '' ? $todas : $todas->filter(fn (Muestra $m) => $m->compas() === $compas)->values();

        return view('muestras.index', [
            'muestras' => $muestras,
            'generos' => Muestra::query()->whereNotNull('genero')->distinct()->orderBy('genero')->pluck('genero'),
            'busqueda' => $busqueda,
            'genero' => $genero,
            'compas' => $compas,
            'compases' => Muestra::query()->get(['id', 'score'])->map(fn (Muestra $m) => $m->compas())->unique()->sort()->values(),
            'compasesNuevos' => MuestraGrilla::COMPASES,
            'puedeEditar' => EdicionPrograma::puedeEditar($request->user()),
        ]);
    }

    public function show(Request $request, Muestra $muestra): View
    {
        return view('muestras.show', [
            'muestra' => $muestra,
            'score' => $muestra->scoreNormalizado(),
            'cuerdas' => $muestra->cuerdasQueSuenan(),
            'puedeEditar' => EdicionPrograma::puedeEditar($request->user()),
        ]);
    }

    public function exportar(Muestra $muestra, string $formato, PartituraExportador $exportador): Response
    {
        abort_unless(in_array($formato, PartituraExportador::FORMATOS, true), 404);
        $score = $muestra->scoreNormalizado();
        abort_unless($score !== null, 404, 'Esta muestra todavía no tiene golpes.');

        $midi = $formato === 'midi';

        return response($midi ? $exportador->midi($score) : $exportador->musicXml($score), 200, [
            'Content-Type' => $midi ? 'audio/midi' : 'application/vnd.recordare.musicxml+xml',
            'Content-Disposition' => 'attachment; filename="'.PartituraExportador::nombreArchivo($muestra->nombre, $formato).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nombre' => 'required|string|min:2|max:160',
            'genero' => 'nullable|string|max:80',
            'tempo' => 'nullable|integer|min:40|max:240',
            'compas' => 'nullable|in:'.implode(',', MuestraGrilla::COMPASES),
        ]);

        $muestra = Muestra::query()->create([
            'nombre' => trim($data['nombre']),
            'genero' => trim((string) ($data['genero'] ?? '')) ?: null,
            'tempo' => (int) ($data['tempo'] ?? 100),
            'score' => MuestraGrilla::vacia(trim($data['nombre']), (int) ($data['tempo'] ?? 100), $data['compas'] ?? '4/4'),
            'creado_por' => $request->user()?->id,
            'editado_por' => EdicionPrograma::autor($request->user()),
            'editado_at' => now(),
        ]);

        return redirect()->route('muestras.editor', $muestra);
    }

    public function editor(Request $request, Muestra $muestra): View
    {
        $score = PartituraScore::normalizar($muestra->score)
            ?? MuestraGrilla::vacia($muestra->nombre, $muestra->tempo);

        return view('muestras.editor', [
            'muestra' => $muestra,
            'score' => $score,
            'autor' => EdicionPrograma::autor($request->user()),
        ]);
    }

    /** Guardado del editor (JSON). El autor lo pone el middleware con el nombre de la cuenta. */
    public function guardar(Request $request, Muestra $muestra): JsonResponse
    {
        $data = $request->validate([
            'score' => 'required|array',
            'editor_nombre' => 'required|string|min:2|max:80',
        ]);
        $score = PartituraScore::normalizar($data['score']);
        if ($score === null) {
            return response()->json(['ok' => false, 'error' => 'La muestra está vacía o es inválida.'], 422);
        }

        $muestra->update([
            'score' => $score,
            'tempo' => max(40, min(240, (int) ($score['tempo'] ?? $muestra->tempo))),
            'editado_por' => trim($data['editor_nombre']),
            'editado_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'score' => $score,
            'resumen' => PartituraScore::resumen($score),
            'editado_por' => $muestra->editado_por,
        ]);
    }

    public function destroy(Request $request, Muestra $muestra): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403, 'Solo administración puede borrar muestras.');
        $muestra->delete();

        return redirect()->route('muestras.index')->with('success', "Se borró la muestra «{$muestra->nombre}».");
    }
}
