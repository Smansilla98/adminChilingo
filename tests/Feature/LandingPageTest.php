<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitado_ve_la_portada_con_acceso_al_login(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('ITO')
            ->assertSee('Caso de éxito')
            ->assertSee(route('login'), false)
            ->assertSee(route('registro.alumno'), false)
            ->assertSee('Quiero inscribirme')
            ->assertSee(route('inscripcion.create'), false)
            ->assertSee('San Marcos Sierras')
            ->assertSee('Avellaneda');
    }

    public function test_usuario_con_sesion_va_al_panel(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect(route('dashboard'));
    }
}
