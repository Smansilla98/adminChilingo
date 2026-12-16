<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CicloLectivo;
use App\Models\Reinscripcion;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Ciclo lectivo: abrirlo es global, la baja y el listado de reinscripciones respetan el alcance. */
class CicloLectivoAlcanceTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function coordinador(Sede $sede, string $ambito = 'sede'): User
    {
        $p = $this->persona('Coord');
        $u = $this->usuario('Coord', $p);
        $this->asignarRol($p, 'coordinador', $ambito, $ambito === 'sede' ? $sede : null);

        return $u->fresh();
    }

    /** @return array{0: Sede, 1: Sede, 2: Alumno, 3: Alumno, 4: CicloLectivo} */
    private function escenario(): array
    {
        $a = $this->sede('Sede A');
        $b = $this->sede('Sede B');
        $alA = $this->inscribirAlumno($this->persona('Propiaxyz'), $this->bloque($a, 'BA'));
        $alB = $this->inscribirAlumno($this->persona('Ajenaxyz'), $this->bloque($b, 'BB'));
        $ciclo = CicloLectivo::query()->create(['anio' => 2027, 'nombre' => 'C', 'inicio' => '2027-03-01', 'fin' => '2028-02-28']);
        foreach ([$alA, $alB] as $al) {
            Reinscripcion::query()->create(['ciclo_lectivo_id' => $ciclo->id, 'alumno_id' => $al->id, 'estado' => 'pendiente']);
        }

        return [$a, $b, $alA, $alB, $ciclo];
    }

    public function test_coordinador_de_sede_no_abre_el_ciclo(): void
    {
        $u = $this->coordinador($this->sede('Sede A'));

        $this->actingAs($u)->post(route('ciclos.store'), ['anio' => 2031])->assertForbidden();
        $this->actingAs($u)->get(route('ciclos.index'))->assertOk()->assertDontSee('Abrir ciclo y avisar');
        Sanctum::actingAs($u);
        $this->postJson('/api/v1/ciclos-lectivos', ['anio' => 2031])->assertForbidden();
        $this->assertSame(0, CicloLectivo::query()->count());
    }

    public function test_coordinador_global_abre_el_ciclo(): void
    {
        $u = $this->coordinador($this->sede('Sede A'), 'global');

        $this->actingAs($u)->post(route('ciclos.store'), ['anio' => 2031])->assertRedirect();
        Sanctum::actingAs($u);
        $this->postJson('/api/v1/ciclos-lectivos', ['anio' => 2032])->assertCreated();
        $this->assertSame(2, CicloLectivo::query()->count());
    }

    public function test_no_da_de_baja_a_un_alumno_de_otra_sede(): void
    {
        [$a, , , $alB, $ciclo] = $this->escenario();
        $u = $this->coordinador($a);
        $r = Reinscripcion::query()->where('alumno_id', $alB->id)->firstOrFail();

        $this->actingAs($u)->post(route('reinscripciones.baja', $r))->assertForbidden();
        Sanctum::actingAs($u);
        $this->postJson("/api/v1/reinscripciones/{$r->id}/baja")->assertForbidden();

        $this->assertTrue((bool) $alB->fresh()->activo);
        $this->assertSame('pendiente', $r->fresh()->estado);
    }

    public function test_da_de_baja_a_un_alumno_de_su_sede(): void
    {
        [$a, , $alA] = $this->escenario();
        $u = $this->coordinador($a);
        $r = Reinscripcion::query()->where('alumno_id', $alA->id)->firstOrFail();

        Sanctum::actingAs($u);
        $this->postJson("/api/v1/reinscripciones/{$r->id}/baja")->assertOk();
        $this->postJson("/api/v1/reinscripciones/{$r->id}/baja")->assertStatus(422);

        $this->assertFalse((bool) $alA->fresh()->activo);
        $this->assertSame('baja', $r->fresh()->estado);
    }

    public function test_el_listado_de_reinscripciones_se_acota_a_su_sede(): void
    {
        [$a, , , , $ciclo] = $this->escenario();
        $u = $this->coordinador($a);

        $this->actingAs($u)->get(route('ciclos.show', $ciclo))->assertOk()->assertSee('Propiaxyz')->assertDontSee('Ajenaxyz');
        Sanctum::actingAs($u);
        $this->getJson("/api/v1/ciclos-lectivos/{$ciclo->id}/reinscripciones")->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.alumno', 'Propiaxyz')
            ->assertJsonPath('resumen.total', 1);

        Sanctum::actingAs($this->admin());
        $this->getJson("/api/v1/ciclos-lectivos/{$ciclo->id}/reinscripciones")->assertOk()->assertJsonCount(2, 'data');
    }
}
