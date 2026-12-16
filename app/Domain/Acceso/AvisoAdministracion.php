<?php

namespace App\Domain\Acceso;

use App\Domain\Notificaciones\NotificacionService;
use App\Models\User;

/**
 * Avisos internos, push a la app y correo a los administradores activos: pedidos de recuperar clave,
 * autoregistros de menores, DNIs bloqueados por intentos.
 */
final class AvisoAdministracion
{
    /**
     * @param  array{tipo?: string, titulo: string, mensaje: string, enlace?: string|null, datos?: array<string, mixed>}  $contenido
     */
    public static function enviar(string $clave, array $contenido): void
    {
        $contenido += ['tipo' => 'aviso'];
        $notificaciones = app(NotificacionService::class);
        foreach (self::administradores() as $admin) {
            $notificaciones->enviar($admin, $clave.':'.$admin->id, $contenido, ['interna', 'push', 'mail']);
        }
    }

    /** @return list<User> */
    public static function administradores(): array
    {
        return User::query()->where('activo', true)->get()
            ->filter(fn (User $u) => $u->acceso()->esAdministrador())
            ->values()->all();
    }
}
