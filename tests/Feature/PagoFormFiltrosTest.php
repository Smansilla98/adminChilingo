<?php

namespace Tests\Feature;

use App\Models\Cuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Registrar pago: el filtro de bloque acota cuotas y alumnos, y lista todos los bloques activos. */
class PagoFormFiltrosTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function cuota(string $alcance, array $extra = []): Cuota
    {
        return Cuota::query()->create($extra + ['alcance' => $alcance, 'nombre' => 'Cuota '.$alcance, 'año' => (int) now()->year, 'mes' => 12,
            'fecha_vencimiento' => now()->endOfYear()->toDateString(), 'monto' => 10000, 'activo' => true]);
    }

    public function test_cuota_general_con_bloque_trae_solo_alumnos_de_ese_bloque_web_y_api(): void
    {
        $sede = $this->sede('Palomar');
        $b1 = $this->bloque($sede, 'Inicial');
        $b2 = $this->bloque($sede, 'Avanzado');
        $de1 = $this->inscribirAlumno($this->persona('Ana Uno'), $b1);
        $de2 = $this->inscribirAlumno($this->persona('Beto Dos'), $b2);
        $cuota = $this->cuota(Cuota::ALCANCE_GENERAL);
        $admin = $this->admin();

        $sinFiltro = $this->actingAs($admin)->getJson(route('pagos.api.alumnos-cuota', ['cuota_id' => $cuota->id]))->assertOk()->json('alumnos');
        $this->assertEqualsCanonicalizing([$de1->id, $de2->id], collect($sinFiltro)->pluck('id')->all());
        // En una cuota general se muestra el bloque real del alumno, no «Cuota general».
        $this->assertSame('Avanzado', collect($sinFiltro)->firstWhere('id', $de2->id)['bloque_nombre']);

        $conFiltro = $this->actingAs($admin)->getJson(route('pagos.api.alumnos-cuota', ['cuota_id' => $cuota->id, 'bloque_id' => $b1->id]))->assertOk()->json('alumnos');
        $this->assertSame([$de1->id], collect($conFiltro)->pluck('id')->all());
        $this->assertSame('Inicial', $conFiltro[0]['bloque_nombre']);

        Sanctum::actingAs($admin);
        $api = $this->getJson("/api/v1/pagos/cuotas/{$cuota->id}/alumnos?bloque_id={$b2->id}")->assertOk()->json('data');
        $this->assertSame([$de2->id], collect($api)->pluck('id')->all());
    }

    public function test_cuota_de_sede_con_bloque_acota_a_ese_bloque(): void
    {
        $sede = $this->sede('Quilmes');
        $b1 = $this->bloque($sede, 'Martes');
        $b2 = $this->bloque($sede, 'Jueves');
        $de1 = $this->inscribirAlumno($this->persona('Caro'), $b1);
        $this->inscribirAlumno($this->persona('Dani'), $b2);
        $cuota = $this->cuota(Cuota::ALCANCE_SEDE, ['sede_id' => $sede->id]);

        $ids = collect($this->actingAs($this->admin())
            ->getJson(route('pagos.api.alumnos-cuota', ['cuota_id' => $cuota->id, 'bloque_id' => $b1->id]))
            ->assertOk()->json('alumnos'))->pluck('id')->all();
        $this->assertSame([$de1->id], $ids);
    }

    public function test_el_filtro_lista_todos_los_bloques_activos_aunque_no_tengan_cuota_propia(): void
    {
        $sede = $this->sede('Banfield');
        $this->bloque($sede, 'Bloque sin cuota propia');
        $this->cuota(Cuota::ALCANCE_GENERAL);
        $this->cuota(Cuota::ALCANCE_GENERAL, ['nombre' => 'Vieja', 'mes' => 3, 'activo' => false]);

        $this->actingAs($this->admin())->get(route('pagos.create'))
            ->assertOk()
            ->assertSee('Bloque sin cuota propia')
            ->assertSee('<optgroup label="Banfield">', false)
            ->assertSee('Mes de la cuota')
            ->assertSee('Incluir cuotas inactivas');
    }

    public function test_bloque_inexistente_es_422(): void
    {
        $cuota = $this->cuota(Cuota::ALCANCE_GENERAL);
        $this->actingAs($this->admin())
            ->getJson(route('pagos.api.alumnos-cuota', ['cuota_id' => $cuota->id, 'bloque_id' => 999999]))
            ->assertStatus(422);
    }
}
