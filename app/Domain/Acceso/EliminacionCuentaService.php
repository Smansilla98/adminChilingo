<?php

namespace App\Domain\Acceso;

use App\Models\Alumno;
use App\Models\Auditoria;
use App\Models\Profesor;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * El propio usuario elimina su cuenta (web o app; requisito de las tiendas).
 *
 * Es una escuela: los pagos, cuotas, asistencias, comprobantes y la ficha de la persona o del
 * alumno se conservan (obligaciones contables y legajo escolar de menores). Lo que se elimina es
 * la cuenta de acceso: la fila de `users` queda desactivada y anonimizada (no se borra, para que
 * los registros que la nombran —«registrado por»— sigan íntegros), sin sesiones, tokens,
 * dispositivos push, avisos internos ni códigos de recuperación, y desvinculada de la persona,
 * del alumno y del profesor. Más adelante la persona puede volver a crear una cuenta nueva.
 */
final class EliminacionCuentaService
{
    public const NOMBRE_ANONIMO = 'Cuenta eliminada';

    public const DOMINIO_ANONIMO = 'invalid';

    public const CONFIRMACION = 'ELIMINAR';

    public function __construct(private readonly UsuarioService $usuarios) {}

    /** @return array<string, mixed> */
    public static function reglas(): array
    {
        return [
            'password' => ['required', 'string', 'max:255'],
            // Opcional: si se manda, tiene que ser la palabra exacta (la web la pide; la app confirma con un diálogo).
            'confirmacion' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** @return array<string, string> */
    public static function mensajes(): array
    {
        return ['password.required' => 'Escribí tu contraseña para confirmar.'];
    }

    /** Si es el único administrador activo, no puede irse: la escuela se quedaría sin quien administre. */
    public function esUltimoAdministrador(User $user): bool
    {
        if (! $user->acceso()->esAdministrador()) {
            return false;
        }
        foreach (AvisoAdministracion::administradores() as $admin) {
            if ((int) $admin->id !== (int) $user->id) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  'api'|'web'  $canal
     *
     * @throws ValidationException
     */
    public function eliminar(User $user, string $password, ?string $confirmacion = null, string $canal = 'api'): void
    {
        if (! Hash::check($password, (string) $user->password)) {
            throw ValidationException::withMessages(['password' => 'La contraseña no es correcta.']);
        }
        if ($confirmacion !== null && $confirmacion !== '' && mb_strtoupper(trim($confirmacion)) !== self::CONFIRMACION) {
            throw ValidationException::withMessages(['confirmacion' => 'Escribí '.self::CONFIRMACION.' para confirmar.']);
        }
        if ($this->esUltimoAdministrador($user)) {
            throw ValidationException::withMessages([
                'cuenta' => 'Sos la única persona que administra el sistema. Antes de eliminar tu cuenta, dale el rol de administración a otra persona.',
            ]);
        }

        $nombre = (string) $user->name;
        $personaId = $user->persona_id ? (int) $user->persona_id : null;
        $roles = array_values(array_unique(array_map(fn ($r) => $r->rol, $user->acceso()->roles())));

        $desvinculados = DB::transaction(function () use ($user) {
            $alumnos = Alumno::query()->where('user_id', $user->id)->pluck('id')->all();
            $profesores = Profesor::query()->where('user_id', $user->id)->pluck('id')->all();
            // Las fichas se conservan; solo se corta el vínculo con la cuenta.
            Alumno::query()->whereKey($alumnos)->update(['user_id' => null]);
            Profesor::query()->whereKey($profesores)->update(['user_id' => null]);

            $user->dispositivos()->delete();
            $user->recuperacionesClave()->delete();
            $user->notifications()->delete();
            if (method_exists($user, 'syncRoles')) {
                $user->syncRoles([]);
            }
            if (Schema::hasTable('password_reset_tokens') && $user->email) {
                DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            }
            // Tokens de la app, sesiones web y «recordarme».
            $this->usuarios->cerrarSesiones($user);

            // Sin eventos del modelo: la auditoría genérica guardaría de nuevo el usuario y el correo.
            $user->forceFill([
                'username' => 'eliminado-'.$user->id,
                'email' => 'eliminado-'.$user->id.'@'.self::DOMINIO_ANONIMO,
                'name' => self::NOMBRE_ANONIMO,
                'telefono' => null,
                'password' => Hash::make(Str::random(64)),
                'remember_token' => Str::random(60),
                'email_verified_at' => null,
                'activo' => false,
                'debe_cambiar_clave' => false,
                'persona_id' => null,
                'role' => 'usuario',
                'modulos_access' => null,
                'apariencia_json' => null,
            ])->saveQuietly();

            return ['alumno_ids' => $alumnos, 'profesor_ids' => $profesores];
        });

        Auditoria::registrar('acceso.cuenta_eliminada', $user, null, [
            'persona_id' => $personaId,
            'roles' => $roles,
            'canal' => $canal,
        ] + $desvinculados);

        AvisoAdministracion::enviar('cuenta-eliminada:'.$user->id, [
            'tipo' => 'aviso',
            'titulo' => 'Una persona eliminó su cuenta: '.$nombre,
            'mensaje' => $nombre.' eliminó su cuenta de acceso desde la '.($canal === 'web' ? 'web' : 'app').'. '
                .'Su ficha, pagos, cuotas y asistencias se conservan. Si quiere volver a entrar, puede registrarse de nuevo o podés darle acceso desde su ficha.',
            'enlace' => $personaId ? '/personas/'.$personaId : null,
            'datos' => ['usuario_id' => $user->id, 'persona_id' => $personaId],
        ]);
    }
}
