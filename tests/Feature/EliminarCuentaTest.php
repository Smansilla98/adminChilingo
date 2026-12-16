<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\Auditoria;
use App\Models\Dispositivo;
use App\Models\Pago;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Escenarios;
use Tests\TestCase;

/**
 * Eliminar la propia cuenta (Google Play): la cuenta queda desactivada, anonimizada y sin sesiones;
 * la ficha del alumno y los registros contables se conservan.
 */
class EliminarCuentaTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** Alumno con cuenta, un token de la app, un celular, una sesión web y un pago registrado por él. */
    private function alumnoConCuenta(): array
    {
        $sede = $this->sede('Centro');
        $persona = $this->persona('Ana Pérez', '30123456');
        $alumno = $this->inscribirAlumno($persona, $this->bloque($sede));
        $user = User::query()->create([
            'persona_id' => $persona->id, 'name' => 'Ana Pérez', 'username' => '30123456', 'email' => 'ana@correo.com',
            'telefono' => '1155550000', 'password' => Hash::make('mi-clave-1'), 'role' => 'usuario', 'activo' => true,
        ])->fresh();
        $alumno->forceFill(['user_id' => $user->id])->save();
        $token = $user->createToken('android app')->plainTextToken;
        Dispositivo::query()->forceCreate(['user_id' => $user->id, 'token' => 'ExponentPushToken[ana]', 'plataforma' => 'android']);
        DB::table('sessions')->insert(['id' => 'sesion-ana', 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        return [$user, $alumno, $token, $persona];
    }

    public function test_el_usuario_elimina_su_cuenta_desde_la_app(): void
    {
        $admin = $this->admin('Dirección');
        [$user, $alumno, $token, $persona] = $this->alumnoConCuenta();
        $pago = Pago::query()->forceCreate([
            'monto_total' => 1000, 'fecha_pago' => now()->toDateString(), 'registrado_por' => $user->id,
        ]);

        $this->withToken($token)->deleteJson('/api/v1/auth/cuenta', ['password' => 'mi-clave-1'])
            ->assertOk()->assertJson(['ok' => true]);

        $user->refresh();
        $this->assertFalse($user->activo);
        $this->assertSame('eliminado-'.$user->id, $user->username);
        $this->assertSame('eliminado-'.$user->id.'@invalid', $user->email);
        $this->assertSame('Cuenta eliminada', $user->name);
        $this->assertNull($user->telefono);
        $this->assertNull($user->persona_id);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, Dispositivo::query()->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());

        // Se conserva todo lo de la escuela: ficha, alumno y pago (con su «registrado por» intacto).
        $this->assertNotNull($persona->fresh());
        $this->assertNull(Alumno::query()->find($alumno->id)->user_id);
        $this->assertSame($user->id, (int) $pago->fresh()->registrado_por);
        $this->assertSame(1, User::query()->whereKey($user->id)->count());

        $auditoria = Auditoria::query()->where('accion', 'acceso.cuenta_eliminada')->firstOrFail();
        $this->assertSame($persona->id, $auditoria->datos_nuevos['persona_id']);
        $this->assertSame([$alumno->id], $auditoria->datos_nuevos['alumno_ids']);
        // La anonimización no deja el correo viejo en la auditoría genérica.
        $this->assertSame(0, Auditoria::query()->where('accion', 'updated')->where('entidad_tipo', 'User')->where('entidad_id', $user->id)->count());

        $avisos = $admin->notifications()->get()->map(fn ($n) => $n->data['titulo'] ?? '')->all();
        $this->assertContains('Una persona eliminó su cuenta: Ana Pérez', $avisos);
    }

    public function test_el_token_queda_revocado_y_no_puede_volver_a_entrar(): void
    {
        $this->admin('Dirección');
        [, , $token] = $this->alumnoConCuenta();

        $this->withToken($token)->deleteJson('/api/v1/auth/cuenta', ['password' => 'mi-clave-1'])->assertOk();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['username' => '30123456', 'password' => 'mi-clave-1'])
            ->assertStatus(422)->assertJsonValidationErrors('username');
    }

    public function test_contrasena_incorrecta_no_elimina_nada(): void
    {
        $this->admin('Dirección');
        [$user, , $token] = $this->alumnoConCuenta();

        $this->withToken($token)->deleteJson('/api/v1/auth/cuenta', ['password' => 'otra'])
            ->assertStatus(422)->assertJsonValidationErrors('password');

        $user->refresh();
        $this->assertTrue($user->activo);
        $this->assertSame('30123456', $user->username);
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_confirmacion_textual_equivocada_se_rechaza(): void
    {
        $this->admin('Dirección');
        [$user, , $token] = $this->alumnoConCuenta();

        $this->withToken($token)->deleteJson('/api/v1/auth/cuenta', ['password' => 'mi-clave-1', 'confirmacion' => 'quizas'])
            ->assertStatus(422)->assertJsonValidationErrors('confirmacion');
        $this->assertTrue($user->fresh()->activo);
    }

    public function test_el_ultimo_administrador_no_puede_eliminar_su_cuenta(): void
    {
        $admin = $this->admin('Dirección');
        $admin->forceFill(['password' => Hash::make('clave-admin')])->save();

        $this->actingAs($admin, 'sanctum')->deleteJson('/api/v1/auth/cuenta', ['password' => 'clave-admin'])
            ->assertStatus(422)->assertJsonValidationErrors('cuenta');
        $this->assertTrue($admin->fresh()->activo);
    }

    public function test_un_administrador_puede_irse_si_queda_otro(): void
    {
        $admin = $this->admin('Dirección');
        $this->admin('Otra dirección');
        $admin->forceFill(['password' => Hash::make('clave-admin')])->save();

        $this->actingAs($admin, 'sanctum')->deleteJson('/api/v1/auth/cuenta', ['password' => 'clave-admin'])->assertOk();
        $this->assertFalse($admin->fresh()->activo);
    }

    public function test_la_persona_puede_registrarse_de_nuevo_despues(): void
    {
        $this->admin('Dirección');
        [$user, $alumno, $token, $persona] = $this->alumnoConCuenta();
        $this->withToken($token)->deleteJson('/api/v1/auth/cuenta', ['password' => 'mi-clave-1'])->assertOk();

        $this->assertNull($persona->fresh()->user);
        $this->assertNull($alumno->fresh()->user_id);
        $this->assertNotSame($user->id, User::query()->where('username', '30123456')->value('id'));
    }

    public function test_desde_la_web_con_contrasena_y_palabra_de_confirmacion(): void
    {
        $this->admin('Dirección');
        [$user] = $this->alumnoConCuenta();

        $this->actingAs($user)->from('/mi-clave')->delete('/mi-cuenta', ['password' => 'mi-clave-1', 'confirmacion' => 'nada'])
            ->assertRedirect('/mi-clave')->assertSessionHasErrors('confirmacion', null, 'eliminarCuenta');
        $this->assertTrue($user->fresh()->activo);

        $this->actingAs($user)->delete('/mi-cuenta', ['password' => 'mi-clave-1', 'confirmacion' => 'eliminar'])
            ->assertRedirect(route('cuenta.eliminar.info'));
        $this->assertFalse($user->fresh()->activo);
        $this->assertGuest();
    }

    public function test_mi_clave_muestra_la_seccion_y_avisa_al_ultimo_admin(): void
    {
        $this->admin('Dirección');
        [$user] = $this->alumnoConCuenta();
        $this->actingAs($user)->get('/mi-clave')->assertOk()->assertSee('Eliminar mi cuenta')->assertSee('ELIMINAR');

        $unico = User::query()->whereKeyNot($user->id)->firstOrFail();
        $this->actingAs($unico)->get('/mi-clave')->assertOk()->assertSee('Sos la única persona que administra');
    }

    public function test_pagina_publica_y_pedido_sin_sesion(): void
    {
        $admin = $this->admin('Dirección');
        $persona = $this->persona('Ana Pérez', '30123456');

        $this->get('/eliminar-cuenta')->assertOk()
            ->assertSee('Qué se elimina')->assertSee('Qué se conserva')->assertSee(route('privacy'), false);
        $this->get('/privacidad')->assertOk()->assertSee(route('cuenta.eliminar.info'), false);

        $this->post('/eliminar-cuenta', ['nombre' => 'Ana Pérez', 'dni' => '30.123.456', 'contacto' => 'ana@correo.com'])
            ->assertRedirect(route('cuenta.eliminar.info'))->assertSessionHas('success');

        $aviso = $admin->notifications()->get()->firstWhere(fn ($n) => str_contains($n->data['titulo'] ?? '', 'Pedido de eliminación'));
        $this->assertNotNull($aviso);
        $this->assertSame('/personas/'.$persona->id, $aviso->data['enlace'] ?? null);
    }

    public function test_el_honeypot_no_genera_aviso(): void
    {
        $admin = $this->admin('Dirección');

        $this->post('/eliminar-cuenta', ['nombre' => 'Bot', 'contacto' => 'x', 'website' => 'http://spam'])
            ->assertRedirect(route('cuenta.eliminar.info'));

        $this->assertSame(0, $admin->notifications()->count());
    }
}
