<?php

namespace App\Http\Controllers;

use App\Domain\Personas\AccesoAlumnoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** «Mi contraseña»: cualquiera cambia la suya; quien tiene una provisoria, antes de seguir. */
class MiClaveController extends Controller
{
    public function edit(Request $request): View
    {
        return view('auth.mi-clave', [
            'obligatoria' => (bool) $request->user()->debe_cambiar_clave,
            // La sección «Eliminar mi cuenta» no se ofrece a quien es el único administrador.
            'ultimoAdmin' => app(\App\Domain\Acceso\EliminacionCuentaService::class)->esUltimoAdministrador($request->user()),
        ]);
    }

    public function update(Request $request, AccesoAlumnoService $acceso): RedirectResponse
    {
        $datos = $request->validate(AccesoAlumnoService::reglasCambio(), AccesoAlumnoService::mensajesCambio());
        $user = $request->user();
        $acceso->cambiarPropia($user, $datos['actual'], $datos['password'], null, $request->session()->getId());

        // Se rotó el «recordarme»: si este navegador lo tenía, se le vuelve a dar con el token nuevo.
        $guard = Auth::guard('web');
        if ($request->cookies->has($guard->getRecallerName())) {
            $guard->login($user, true);
        }

        return redirect()->route('dashboard')->with('success', 'Listo, ya tenés tu contraseña nueva.');
    }
}
