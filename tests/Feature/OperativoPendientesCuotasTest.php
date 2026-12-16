<?php

namespace Tests\Feature;

use App\Models\Cuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** «Qué necesita tu atención»: la sección de cuotas sólo para quien puede verlas. */
class OperativoPendientesCuotasTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    public function test_profesor_sin_cuotas_view_no_ve_la_seccion_de_cuotas(): void
    {
        $bloque = $this->bloque($this->sede('Palomar'), '1° A');
        $persona = $this->persona('Rodri');
        $user = $this->usuario('Rodri', $persona);
        $this->asignarDocente($persona, $bloque);

        $this->actingAs($user->fresh())->get(route('operativo.pendientes'))
            ->assertOk()
            ->assertDontSee('Cuotas (referencia)')
            ->assertDontSee('asistencias de hoy y cuotas del mes')
            ->assertDontSee('Cierre de mes');
    }

    public function test_administrativo_de_sede_ve_cuotas_solo_de_su_sede(): void
    {
        $palomar = $this->sede('Palomar');
        $varela = $this->sede('Varela');
        $mio = $this->bloque($palomar, 'Mío');
        $ajeno = $this->bloque($varela, 'Ajeno');
        foreach ([[$mio, 'Cuota Palomar'], [$ajeno, 'Cuota Varela']] as [$b, $nombre]) {
            Cuota::query()->create(['bloque_id' => $b->id, 'alcance' => Cuota::ALCANCE_BLOQUE, 'nombre' => $nombre, 'año' => now()->year, 'mes' => now()->month, 'monto' => 1000, 'activo' => true]);
        }
        $user = $this->usuario('Secre');
        $this->asignarRol($user->persona, 'administrativo', 'sede', $palomar);

        $this->actingAs($user->fresh())->get(route('operativo.pendientes'))
            ->assertOk()
            ->assertSee('Cuotas (referencia)')
            ->assertSee('Cuota Palomar')
            ->assertDontSee('Cuota Varela')
            ->assertDontSee('Cierre de mes');
    }

    public function test_admin_ve_cuotas_y_cierre_de_mes(): void
    {
        $this->actingAs($this->admin())->get(route('operativo.pendientes'))
            ->assertOk()
            ->assertSee('Cuotas (referencia)')
            ->assertSee('Cierre de mes');
    }
}
