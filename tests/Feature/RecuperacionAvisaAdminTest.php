<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Los pedidos de recuperación de una cuenta existente avisan a administración (uno cada 6 h por cuenta). */
class RecuperacionAvisaAdminTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function cuenta(string $dni = '30123456'): User
    {
        $persona = $this->persona('Ana', $dni);

        return User::query()->create([
            'persona_id' => $persona->id,
            'name' => 'Ana',
            'username' => $dni,
            'email' => 'ana@test.local',
            'password' => bcrypt('vieja-clave'),
            'role' => 'usuario',
            'activo' => true,
        ])->fresh();
    }

    private function avisos(User $user): array
    {
        return $user->notifications()->get()->map(fn ($n) => $n->data['titulo'] ?? '')->all();
    }

    public function test_pedido_de_una_cuenta_existente_avisa_a_los_administradores(): void
    {
        Mail::fake();
        $this->cuenta('30123456');
        $admin = $this->admin('Dirección');

        $this->postJson('/api/v1/auth/recuperar', ['usuario' => '30.123.456'])->assertOk();

        $titulos = $this->avisos($admin);
        $this->assertCount(1, $titulos);
        $this->assertStringContainsString('30.123.456', $titulos[0]); // tal como lo escribió la persona
    }

    public function test_pedido_de_un_identificador_inexistente_no_avisa(): void
    {
        Mail::fake();
        $admin = $this->admin('Dirección');

        $this->postJson('/api/v1/auth/recuperar', ['usuario' => '99999999'])->assertOk();

        $this->assertCount(0, $this->avisos($admin));
    }

    public function test_la_respuesta_al_solicitante_no_cambia_y_no_se_avisa_a_usuarios_comunes(): void
    {
        Mail::fake();
        $this->cuenta('30123456');
        $comun = $this->usuario('Vecina');
        $admin = $this->admin('Dirección');

        $existe = $this->postJson('/api/v1/auth/recuperar', ['usuario' => '30123456'])->assertOk()->json('mensaje');
        $noExiste = $this->postJson('/api/v1/auth/recuperar', ['usuario' => '99999999'])->assertOk()->json('mensaje');

        $this->assertSame($existe, $noExiste);
        $this->assertCount(0, $this->avisos($comun));
        $this->assertCount(1, $this->avisos($admin));
    }

    public function test_pedidos_repetidos_de_la_misma_cuenta_avisan_una_vez_cada_6_horas(): void
    {
        Mail::fake();
        $this->cuenta('30123456');
        $admin = $this->admin('Dirección');

        $this->postJson('/api/v1/auth/recuperar', ['usuario' => '30123456'])->assertOk();
        $this->postJson('/api/v1/auth/recuperar', ['usuario' => '30.123.456'])->assertOk();
        $this->travel(5)->hours();
        $this->postJson('/api/v1/auth/recuperar', ['usuario' => 'ana@test.local'])->assertOk();
        $this->assertCount(1, $this->avisos($admin));

        $this->travel(2)->hours();
        $this->postJson('/api/v1/auth/recuperar', ['usuario' => '30123456'])->assertOk();
        $this->assertCount(2, $this->avisos($admin));
    }

    public function test_el_limite_por_cuenta_cuenta_igual_el_dni_con_o_sin_puntos(): void
    {
        Mail::fake();
        $this->cuenta('30123456');
        $formas = ['30123456', '30.123.456', ' 30 123 456 ', '30.123.456 ', '30123456'];

        // 10 por hora por cuenta, desde IPs distintas (el límite por IP no entra en juego).
        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.'.$i])
                ->postJson('/api/v1/auth/recuperar', ['usuario' => $formas[$i % count($formas)]])->assertOk();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.50'])
            ->postJson('/api/v1/auth/recuperar', ['usuario' => '30.123.456'])->assertStatus(429);
    }

    public function test_normalizar_identificador(): void
    {
        $this->assertSame('30123456', \App\Domain\Acceso\RecuperacionClaveService::normalizarIdentificador(' 30.123 456 '));
        $this->assertSame('ana@test.local', \App\Domain\Acceso\RecuperacionClaveService::normalizarIdentificador(' Ana@Test.Local '));
        $this->assertSame('ana.gomez', \App\Domain\Acceso\RecuperacionClaveService::normalizarIdentificador('Ana.Gomez'));
    }
}
