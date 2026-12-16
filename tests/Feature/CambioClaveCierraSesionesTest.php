<?php

namespace Tests\Feature;

use App\Domain\Acceso\RecuperacionClaveService;
use App\Domain\Acceso\UsuarioService;
use App\Domain\Personas\AccesoAlumnoService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Cambiar o recuperar la contraseña cierra sesiones web, «recordarme» y tokens de la app. */
class CambioClaveCierraSesionesTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function cuenta(): User
    {
        $user = $this->usuario('Ana');
        $user->forceFill(['password' => Hash::make('vieja-clave'), 'remember_token' => 'recordarme-viejo'])->save();
        foreach (['sesion-actual', 'sesion-celu', 'sesion-compu'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
        }
        DB::table('sessions')->insert(['id' => 'de-otro', 'user_id' => $this->usuario('Otro')->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        return $user->fresh();
    }

    /** @return list<string> */
    private function sesiones(User $user): array
    {
        return DB::table('sessions')->where('user_id', $user->id)->orderBy('id')->pluck('id')->all();
    }

    public function test_recuperar_la_clave_cierra_todo(): void
    {
        $user = $this->cuenta();
        $user->createToken('celu');
        $user->recuperacionesClave()->create([
            'canal' => 'email', 'codigo_hash' => RecuperacionClaveService::hash('123456'), 'vence_at' => now()->addMinutes(10),
        ]);

        $this->postJson('/api/v1/auth/recuperar/confirmar', [
            'usuario' => $user->username, 'codigo' => '123456', 'password' => 'nueva-clave-1', 'password_confirmation' => 'nueva-clave-1',
        ])->assertOk();

        $user->refresh();
        $this->assertSame([], $this->sesiones($user));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotSame('recordarme-viejo', $user->remember_token);
        $this->assertSame(60, strlen((string) $user->remember_token));
        $this->assertSame(1, DB::table('sessions')->where('id', 'de-otro')->count());
    }

    public function test_cambiar_la_propia_desde_la_web_conserva_solo_la_sesion_actual(): void
    {
        $user = $this->cuenta();
        $user->createToken('celu');

        app(AccesoAlumnoService::class)->cambiarPropia($user, 'vieja-clave', 'nueva-clave-1', null, 'sesion-actual');

        $user->refresh();
        $this->assertSame(['sesion-actual'], $this->sesiones($user));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotSame('recordarme-viejo', $user->remember_token);
    }

    public function test_cambiar_la_propia_por_la_web_responde_bien_y_rota_el_recordarme(): void
    {
        $user = $this->cuenta();

        $this->actingAs($user)->put(route('mi-clave.update'), [
            'actual' => 'vieja-clave', 'password' => 'nueva-clave-1', 'password_confirmation' => 'nueva-clave-1',
        ])->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertTrue(Hash::check('nueva-clave-1', $user->password));
        $this->assertNotSame('recordarme-viejo', $user->remember_token);
        $this->assertSame([], array_intersect(['sesion-celu', 'sesion-compu'], $this->sesiones($user)));
    }

    public function test_cambiar_la_propia_desde_la_app_conserva_solo_el_token_actual(): void
    {
        $user = $this->cuenta();
        $actual = $user->createToken('este-celu')->plainTextToken;
        $user->createToken('otro-celu');

        $this->withToken($actual)->postJson('/api/v1/auth/clave', [
            'actual' => 'vieja-clave', 'password' => 'nueva-clave-1', 'password_confirmation' => 'nueva-clave-1',
        ])->assertOk();

        $user->refresh();
        $this->assertSame(['este-celu'], $user->tokens()->pluck('name')->all());
        $this->assertSame([], $this->sesiones($user));
        $this->assertNotSame('recordarme-viejo', $user->remember_token);
    }

    public function test_administracion_reemplaza_la_clave_y_cierra_todo(): void
    {
        $user = $this->cuenta();
        $user->createToken('celu');

        app(UsuarioService::class)->resetearContrasena($user, 'provisoria-1');

        $user->refresh();
        $this->assertSame([], $this->sesiones($user));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotSame('recordarme-viejo', $user->remember_token);
    }
}
