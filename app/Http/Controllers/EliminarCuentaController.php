<?php

namespace App\Http\Controllers;

use App\Domain\Acceso\AvisoAdministracion;
use App\Domain\Acceso\EliminacionCuentaService;
use App\Models\Persona;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Eliminación de la cuenta propia.
 *  - /eliminar-cuenta (pública): explica cómo hacerlo, qué se borra y qué se conserva, y deja pedirlo
 *    a administración si no se puede entrar. Es la URL que va en la ficha de Google Play.
 *  - DELETE /mi-cuenta (con sesión): la persona la elimina desde la web con su contraseña.
 */
class EliminarCuentaController extends Controller
{
    public const RESPUESTA_SOLICITUD = 'Recibimos tu pedido. Administración lo revisa y te contacta por el medio que dejaste para confirmar tu identidad antes de eliminar la cuenta.';

    public function info(): View
    {
        return view('legal.eliminar-cuenta');
    }

    /** Pedido sin sesión: genera un aviso a administración. Responde igual exista o no la cuenta. */
    public function solicitar(Request $request): RedirectResponse
    {
        // Honeypot: los bots completan el campo oculto. Se responde como si nada.
        if (filled($request->input('website'))) {
            return redirect()->route('cuenta.eliminar.info')->with('success', self::RESPUESTA_SOLICITUD);
        }

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'dni' => ['nullable', 'string', 'max:20'],
            'contacto' => ['required', 'string', 'max:160'],
            'mensaje' => ['nullable', 'string', 'max:1000'],
        ], [
            'nombre.required' => 'Escribí tu nombre y apellido.',
            'contacto.required' => 'Dejanos un correo o un teléfono para contactarte.',
        ]);

        $dni = Persona::normalizarDni($datos['dni'] ?? null);
        $persona = $dni ? Persona::query()->where('dni', $dni)->first() : null;

        AvisoAdministracion::enviar('solicitud-eliminacion:'.Str::uuid(), [
            'tipo' => 'aviso',
            'titulo' => 'Pedido de eliminación de cuenta: '.$datos['nombre'],
            'mensaje' => $datos['nombre'].($dni ? ' (DNI '.$dni.')' : '').' pidió eliminar su cuenta desde la página pública. '
                .'Contacto: '.$datos['contacto'].'.'
                .(filled($datos['mensaje'] ?? null) ? ' Mensaje: '.$datos['mensaje'] : '')
                .' Confirmá la identidad antes de dar de baja el acceso (Usuarios → desactivar) y avisale a la persona.',
            'enlace' => $persona ? '/personas/'.$persona->id : null,
            'datos' => ['persona_id' => $persona?->id],
        ]);

        return redirect()->route('cuenta.eliminar.info')->with('success', self::RESPUESTA_SOLICITUD);
    }

    /** La persona elimina su cuenta desde la web (pide contraseña y escribir ELIMINAR). */
    public function destroy(Request $request, EliminacionCuentaService $eliminacion): RedirectResponse
    {
        $datos = $request->validateWithBag('eliminarCuenta', [
            'password' => ['required', 'string', 'max:255'],
            'confirmacion' => ['required', 'string', 'max:40'],
        ], EliminacionCuentaService::mensajes() + ['confirmacion.required' => 'Escribí '.EliminacionCuentaService::CONFIRMACION.' para confirmar.']);

        try {
            $eliminacion->eliminar($request->user(), $datos['password'], $datos['confirmacion'], 'web');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $e->errorBag = 'eliminarCuenta';

            throw $e;
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('cuenta.eliminar.info')->with('success', 'Tu cuenta fue eliminada. Ya no podés entrar con ese usuario. Tu ficha y los registros de la escuela se conservan como se explica abajo.');
    }
}
