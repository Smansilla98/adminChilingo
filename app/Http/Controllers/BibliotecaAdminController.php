<?php

namespace App\Http\Controllers;

use App\Domain\Biblioteca\BibliotecaService;
use App\Models\BibliotecaItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class BibliotecaAdminController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAdmin();

        if (! Schema::hasTable('biblioteca_items')) {
            return view('biblioteca.admin-index', [
                'items' => collect(),
                'sinTabla' => true,
                'q' => '',
                'estado' => '',
                'pendientes' => 0,
            ]);
        }

        $q = trim((string) $request->query('q', ''));
        $estado = trim((string) $request->query('estado', ''));

        // Los aportes en revisión van primero.
        $query = BibliotecaItem::query()->with(['tags', 'toque'])
            ->orderByRaw('CASE WHEN estado = ? THEN 0 ELSE 1 END', [BibliotecaItem::PENDIENTE])
            ->latest();
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('titulo', 'like', '%'.$q.'%')
                    ->orWhere('autor_nombre', 'like', '%'.$q.'%')
                    ->orWhereHas('toque', fn ($t) => $t->where('nombre', 'like', '%'.$q.'%'));
            });
        }
        if (array_key_exists($estado, BibliotecaItem::ESTADOS)) {
            $query->where('estado', $estado);
        }

        $items = $query->paginate(30)->withQueryString();
        $pendientes = BibliotecaItem::query()->where('estado', BibliotecaItem::PENDIENTE)->count();

        return view('biblioteca.admin-index', compact('items', 'q', 'estado', 'pendientes') + ['sinTabla' => false]);
    }

    public function toggle(BibliotecaItem $bibliotecaItem)
    {
        $this->authorizeAdmin();
        app(BibliotecaService::class)->alternarVisibilidad($bibliotecaItem);

        return back()->with('success', 'Estado actualizado: '.(BibliotecaItem::ESTADOS[$bibliotecaItem->estado] ?? $bibliotecaItem->estado));
    }

    public function destroy(BibliotecaItem $bibliotecaItem)
    {
        $this->authorizeAdmin();

        app(BibliotecaService::class)->eliminar($bibliotecaItem);

        return back()->with('success', 'Material eliminado.');
    }

    private function authorizeAdmin(): void
    {
        if (! auth()->user()?->isAdmin()) {
            abort(403);
        }
    }
}
