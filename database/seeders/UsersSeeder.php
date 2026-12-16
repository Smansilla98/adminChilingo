<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Cuentas de arranque: administración y perfiles de ejemplo para probar.
 *
 * Solo se crean si no existen (no pisa contraseñas cambiadas). Las contraseñas no son
 * fijas: salen de SEED_PASSWORD o, si no está, se generan al azar. Nunca se imprimen (quedarían
 * en los logs): se avisa que se generó y cómo cambiarla. En producción solo se crea la cuenta de administración.
 */
class UsersSeeder extends Seeder
{
    public function run(): void
    {
        $cuentas = [
            ['admin', 'Administrador', 'admin', ['admin']],
            ['direccion', 'Dirección', 'direccion', ['direccion']],
            ['profesor', 'Profesor Ejemplo', 'profesor', ['profesor']],
            ['coord.sede', 'Coordinador Sede', 'profesor', ['profesor', 'coordinador_sede']],
            ['coord.area', 'Coordinador Área', 'profesor', ['profesor', 'coordinador_area']],
        ];
        if (app()->environment('production')) {
            $cuentas = array_slice($cuentas, 0, 1);
        }

        foreach ($cuentas as [$username, $nombre, $rol, $roles]) {
            if (User::query()->where('username', $username)->exists()) {
                continue;
            }
            $semilla = (string) env('SEED_PASSWORD');
            $password = $semilla !== '' ? $semilla : Str::password(16, symbols: false);
            $user = User::query()->create([
                'username' => $username,
                'name' => $nombre,
                'email' => str_replace('.', '', $username).'@chilinga.local',
                'password' => Hash::make($password),
                'role' => $rol,
            ]);
            foreach ($roles as $r) {
                $user->assignRole($r);
            }
            // La contraseña no se imprime: quedaría en los logs del despliegue.
            $this->command?->warn("Usuario «{$username}» creado con una contraseña "
                .($semilla !== '' ? 'tomada de SEED_PASSWORD.' : 'generada al azar (no se muestra).')
                .' Para cambiarla: Usuarios > Reemplazar contraseña, o php artisan tinker con '
                ."User::where('username', '{$username}')->first()->update(['password' => '...']).");
        }
    }
}
