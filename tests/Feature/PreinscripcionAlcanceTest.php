<?php

namespace Tests\Feature;

use App\Domain\Personas\PreinscripcionPasosService;
use App\Models\Alumno;
use App\Models\LegajoMenor;
use App\Models\Preinscripcion;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Bandeja de preinscripciones acotada por sede (web y API), reactivación de ex alumnos y legajo del menor. */
class PreinscripcionAlcanceTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function pre(Sede $sede, string $apellido, array $extra = []): Preinscripcion
    {
        return Preinscripcion::query()->create($extra + [
            'nombre' => 'Ana', 'apellido' => $apellido, 'dni' => (string) random_int(20000000, 49999999),
            'fecha_nacimiento' => '1990-01-01', 'telefono' => '1155550000', 'sede_id' => $sede->id, 'estado' => 'pendiente',
        ]);
    }

    private function coordinador(Sede $sede, string $nombre = 'Coord'): User
    {
        $p = $this->persona($nombre);
        $u = $this->usuario($nombre, $p);
        $this->asignarRol($p, 'coordinador', 'sede', $sede);

        return $u->fresh();
    }

    public function test_coordinador_ve_solo_las_de_su_sede_en_web_y_api(): void
    {
        $a = $this->sede('Sede A');
        $b = $this->sede('Sede B');
        $this->pre($a, 'Propiaxyz');
        $this->pre($b, 'Ajenaxyz');
        $u = $this->coordinador($a);

        $this->actingAs($u)->get(route('preinscripciones.index'))->assertOk()->assertSee('Propiaxyz')->assertDontSee('Ajenaxyz');

        Sanctum::actingAs($u);
        $this->getJson('/api/v1/preinscripciones')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.apellido', 'Propiaxyz');
    }

    public function test_profesor_con_alcance_de_bloque_no_ve_la_bandeja(): void
    {
        $a = $this->sede('Sede A');
        $bloque = $this->bloque($a, 'BA');
        $this->pre($a, 'Propiaxyz');
        $p = $this->persona('Profe');
        $u = $this->usuario('Profe', $p);
        $this->asignarDocente($p, $bloque);

        $this->actingAs($u->fresh())->get(route('preinscripciones.index'))->assertOk()->assertDontSee('Propiaxyz');
        Sanctum::actingAs($u->fresh());
        $this->getJson('/api/v1/preinscripciones')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_show_de_otra_sede_es_403(): void
    {
        $a = $this->sede('Sede A');
        $b = $this->sede('Sede B');
        $u = $this->coordinador($a);

        $this->actingAs($u)->get(route('preinscripciones.show', $this->pre($b, 'Ajena')))->assertForbidden();
        $this->actingAs($u)->get(route('preinscripciones.show', $this->pre($a, 'Propia')))->assertOk()->assertSee('Aprobar e inscribir');
    }

    public function test_no_aprueba_ni_rechaza_fuera_de_su_sede(): void
    {
        $a = $this->sede('Sede A');
        $b = $this->sede('Sede B');
        $u = $this->coordinador($a);
        $ajena = $this->pre($b, 'Ajena');

        $this->actingAs($u)->post(route('preinscripciones.aprobar', $ajena))->assertForbidden();
        $this->actingAs($u)->post(route('preinscripciones.rechazar', $ajena), ['motivo' => 'x'])->assertForbidden();
        Sanctum::actingAs($u);
        $this->postJson("/api/v1/preinscripciones/{$ajena->id}/aprobar")->assertForbidden();
        $this->postJson("/api/v1/preinscripciones/{$ajena->id}/rechazar")->assertForbidden();

        $this->assertSame('pendiente', $ajena->fresh()->estado);
        $this->assertSame(0, Alumno::query()->count());
    }

    public function test_aprueba_y_rechaza_en_su_sede(): void
    {
        $a = $this->sede('Sede A');
        $u = $this->coordinador($a);
        $uno = $this->pre($a, 'Uno');
        $dos = $this->pre($a, 'Dos');

        $this->actingAs($u)->post(route('preinscripciones.aprobar', $uno))->assertRedirect();
        Sanctum::actingAs($u);
        $this->postJson("/api/v1/preinscripciones/{$dos->id}/rechazar", ['motivo' => 'Sin cupo'])->assertOk();
        $this->postJson("/api/v1/preinscripciones/{$dos->id}/rechazar")->assertStatus(422);

        $this->assertSame('aprobada', $uno->fresh()->estado);
        $this->assertSame('rechazada', $dos->fresh()->estado);
    }

    public function test_aprobar_un_ex_alumno_lo_reactiva_sin_duplicar(): void
    {
        $a = $this->sede('Sede A');
        $bloque = $this->bloque($a, 'Martes');
        $ex = Alumno::query()->create(['nombre_apellido' => 'Ex Alumna', 'dni' => '30555111', 'sede_id' => $a->id, 'activo' => false]);
        $pre = $this->pre($a, 'Alumna', ['dni' => '30.555.111', 'bloque_id' => $bloque->id]);

        $this->actingAs($this->admin())->post(route('preinscripciones.aprobar', $pre))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, Alumno::query()->count());
        $ex->refresh();
        $this->assertTrue((bool) $ex->activo);
        $this->assertNotNull($ex->persona_id);
        $this->assertTrue($ex->bloques()->where('bloques.id', $bloque->id)->exists());
        $this->assertSame($ex->id, $pre->fresh()->alumno_id);
    }

    public function test_aprobar_un_menor_crea_el_legajo_con_el_tutor(): void
    {
        $a = $this->sede('Sede A');
        $pre = $this->pre($a, 'Chica', [
            'fecha_nacimiento' => now()->subYears(12)->toDateString(),
            'tutor_nombre' => 'Marta Pérez', 'tutor_dni' => '20111222', 'tutor_telefono' => '1144443333', 'tutor_vinculo' => 'madre',
        ]);

        $this->actingAs($this->admin())->post(route('preinscripciones.aprobar', $pre))->assertRedirect();

        $alumno = Alumno::query()->findOrFail($pre->fresh()->alumno_id);
        $legajo = LegajoMenor::query()->where('persona_id', $alumno->persona_id)->firstOrFail();
        $this->assertSame('Marta Pérez', $legajo->tutor_nombre);
        $this->assertSame('madre', $legajo->tutor_vinculo);
        $this->assertSame('1144443333', $legajo->tutor_telefono);
    }

    public function test_los_avisos_van_solo_a_quien_inscribe_en_esa_sede(): void
    {
        $a = $this->sede('Sede A');
        $b = $this->sede('Sede B');
        $coordA = $this->coordinador($a, 'CoordA');
        $coordB = $this->coordinador($b, 'CoordB');
        $admin = $this->admin();

        app(PreinscripcionPasosService::class)->notificarPaso($this->pre($a, 'Aviso'), 1);

        $this->assertSame(1, $coordA->notifications()->count());
        $this->assertSame(1, $admin->notifications()->count());
        $this->assertSame(0, $coordB->notifications()->count());
    }
}
