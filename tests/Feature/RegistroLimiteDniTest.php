<?php

namespace Tests\Feature;

use App\Domain\Personas\RegistroAlumnoService;
use App\Models\Alumno;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Autoregistro: límite de intentos por DNI (con cualquier IP) y avisos a administración. */
class RegistroLimiteDniTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function alumno(string $dni = '30123456', string $nacimiento = '2001-05-20'): Alumno
    {
        $alumno = $this->inscribirAlumno($this->persona('Ana Gómez', $dni), $this->bloque($this->sede('Saavedra')));
        $alumno->forceFill(['dni' => $dni, 'fecha_nacimiento' => $nacimiento])->save();
        $alumno->persona->forceFill(['fecha_nacimiento' => $nacimiento])->save();

        return $alumno->fresh();
    }

    /** @return array<string, string> */
    private function datos(array $extra = []): array
    {
        return $extra + ['dni' => '30123456', 'fecha_nacimiento' => '2001-05-20', 'password' => 'tambor123', 'password_confirmation' => 'tambor123'];
    }

    private function desdeIp(int $n): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$n]);
    }

    /** @return list<string> */
    private function avisos(User $user): array
    {
        return $user->notifications()->get()->map(fn ($n) => (string) ($n->data['titulo'] ?? ''))->all();
    }

    public function test_cinco_fechas_equivocadas_bloquean_el_dni_aunque_cambie_la_ip(): void
    {
        Mail::fake();
        $this->alumno();
        $admin = $this->admin('Dirección');

        for ($i = 1; $i <= RegistroAlumnoService::MAX_INTENTOS_DNI; $i++) {
            $this->desdeIp($i)->postJson('/api/v1/auth/registro', $this->datos(['fecha_nacimiento' => '1990-01-0'.$i]))
                ->assertUnprocessable()->assertJsonPath('errors.dni.0', RegistroAlumnoService::NO_ENCONTRADO);
        }

        // Con la fecha correcta y otra IP, igual queda bloqueado (web y app).
        $this->desdeIp(99)->postJson('/api/v1/auth/registro', $this->datos(['dni' => '30.123.456']))
            ->assertUnprocessable()->assertJsonPath('errors.dni.0', RegistroAlumnoService::BLOQUEADO);
        $this->desdeIp(98)->post(route('registro.alumno.store'), $this->datos())->assertSessionHasErrors('dni');
        $this->assertSame(0, User::query()->where('username', '30123456')->count());

        $titulos = $this->avisos($admin);
        $this->assertCount(1, $titulos);
        $this->assertStringContainsString('30123456', $titulos[0]);

        // A las 24 horas se libera.
        $this->travel(25)->hours();
        $this->desdeIp(7)->postJson('/api/v1/auth/registro', $this->datos())->assertCreated();
    }

    public function test_dni_inexistente_tambien_se_bloquea_pero_sin_avisar(): void
    {
        Mail::fake();
        $admin = $this->admin('Dirección');

        for ($i = 1; $i <= RegistroAlumnoService::MAX_INTENTOS_DNI; $i++) {
            $this->desdeIp($i)->postJson('/api/v1/auth/registro', $this->datos(['dni' => '41999888', 'fecha_nacimiento' => '1990-01-0'.$i]))
                ->assertUnprocessable()->assertJsonPath('errors.dni.0', RegistroAlumnoService::NO_ENCONTRADO);
        }
        $this->desdeIp(50)->postJson('/api/v1/auth/registro', $this->datos(['dni' => '41999888']))
            ->assertJsonPath('errors.dni.0', RegistroAlumnoService::BLOQUEADO);

        $this->assertCount(0, $this->avisos($admin));
    }

    public function test_un_registro_correcto_limpia_los_intentos_de_ese_dni(): void
    {
        $this->alumno();
        for ($i = 1; $i < RegistroAlumnoService::MAX_INTENTOS_DNI; $i++) {
            $this->desdeIp($i)->postJson('/api/v1/auth/registro', $this->datos(['fecha_nacimiento' => '1990-01-0'.$i]))->assertUnprocessable();
        }
        $this->desdeIp(20)->postJson('/api/v1/auth/registro', $this->datos())->assertCreated();
        $this->assertSame(0, \Illuminate\Support\Facades\RateLimiter::attempts(RegistroAlumnoService::claveLimite('30123456')));
    }

    public function test_menor_de_edad_que_se_registra_solo_avisa_a_administracion(): void
    {
        Mail::fake();
        $nacimiento = now()->subYears(15)->toDateString();
        $this->alumno('45123456', $nacimiento);
        $this->alumno('31123456', '2001-05-20');
        $admin = $this->admin('Dirección');

        $this->postJson('/api/v1/auth/registro', $this->datos(['dni' => '45123456', 'fecha_nacimiento' => $nacimiento]))->assertCreated();
        $this->assertCount(1, $this->avisos($admin));
        $this->assertStringContainsString('menor de edad', $this->avisos($admin)[0]);

        // Un adulto no genera aviso.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/registro', $this->datos(['dni' => '31123456']))->assertCreated();
        $this->assertCount(1, $this->avisos($admin));
    }
}
