<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CicloLectivo;
use App\Models\Profesor;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Selectores de sedes y bloques acotados al alcance del usuario (Villa Gesell y ciclo lectivo). */
class SelectoresAlcanceTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function coordinador(Sede $sede): User
    {
        $p = $this->persona('Coord');
        $u = $this->usuario('Coord', $p);
        $this->asignarRol($p, 'coordinador', 'sede', $sede);

        return $u->fresh();
    }

    /** @return array{0: Sede, 1: Sede} */
    private function dosSedes(): array
    {
        $a = $this->sede('Sedepropia');
        $b = $this->sede('Sedeajena');
        $this->asignarDocente($this->persona('Profepropio'), $this->bloque($a, 'Bloquepropio'));
        $this->asignarDocente($this->persona('Profeajeno'), $this->bloque($b, 'Bloqueajeno'));
        Profesor::query()->create(['nombre' => 'Profesuelto', 'activo' => true]);

        return [$a, $b];
    }

    public function test_villa_gesell_create_y_edit_solo_listan_sedes_bloques_y_profes_de_su_alcance(): void
    {
        [$a] = $this->dosSedes();
        $u = $this->coordinador($a);

        $this->actingAs($u)->get(route('villa-gesell.inscriptos.create'))
            ->assertOk()
            ->assertSee('Sedepropia')->assertDontSee('Sedeajena')
            ->assertSee('Bloquepropio')->assertDontSee('Bloqueajeno')
            ->assertSee('Profepropio')->assertDontSee('Profeajeno')->assertDontSee('Profesuelto');

        $alumno = $this->inscribirAlumno($this->persona('Viajero'), \App\Models\Bloque::query()->where('nombre', 'Bloquepropio')->firstOrFail());
        $inscripto = \App\Models\VillaGesellInscripto::query()->create(['alumno_id' => $alumno->id, 'estado_pago' => 'pendiente', 'monto_esperado' => 0, 'monto_pagado' => 0]);
        $this->actingAs($u)->get(route('villa-gesell.inscriptos.edit', $inscripto))
            ->assertOk()
            ->assertSee('Bloquepropio')->assertDontSee('Bloqueajeno')->assertDontSee('Sedeajena');
    }

    public function test_catalogo_api_de_villa_gesell_usa_el_mismo_alcance(): void
    {
        [$a] = $this->dosSedes();
        Sanctum::actingAs($this->coordinador($a));

        $json = $this->getJson('/api/v1/villa-gesell/catalogo')->assertOk()->json();
        $this->assertSame(['Sedepropia'], array_column($json['sedes'], 'nombre'));
        $this->assertSame(['Bloquepropio'], array_column($json['bloques'], 'nombre'));
        $this->assertSame(['Profepropio'], array_column($json['profesores'], 'nombre'));
    }

    public function test_admin_ve_todas_las_opciones(): void
    {
        $this->dosSedes();

        $this->actingAs($this->admin())->get(route('villa-gesell.inscriptos.create'))
            ->assertOk()
            ->assertSee('Sedeajena')->assertSee('Bloqueajeno')->assertSee('Profesuelto');
    }

    public function test_dni_repetido_no_revela_el_nombre_de_un_alumno_de_otra_sede(): void
    {
        [$a, $b] = $this->dosSedes();
        Alumno::query()->create(['nombre_apellido' => 'Secreta Ajena', 'dni' => '30111222', 'sede_id' => $b->id, 'activo' => true]);
        Alumno::query()->create(['nombre_apellido' => 'Visible Propia', 'dni' => '30333444', 'sede_id' => $a->id, 'activo' => true]);
        $u = $this->coordinador($a);

        // Con puntos no choca con la regla unique y llega a la búsqueda normalizada por DNI.
        $resp = $this->actingAs($u)->postJson(route('villa-gesell.alumnos-rapidos.store'), ['nombre_apellido' => 'X', 'dni' => '30.111.222', 'sede_id' => $a->id])
            ->assertStatus(422);
        $this->assertSame('Ese DNI ya está cargado en el padrón.', $resp->json('errors.dni.0'));

        $this->actingAs($u)->postJson(route('villa-gesell.alumnos-rapidos.store'), ['nombre_apellido' => 'X', 'dni' => '30.333.444', 'sede_id' => $a->id])
            ->assertStatus(422)
            ->assertJsonPath('errors.dni.0', 'Ese DNI ya está cargado en el padrón (Visible Propia).');
    }

    public function test_ficha_del_ciclo_lista_bloques_del_alcance_y_oculta_montos_sin_alcance_global(): void
    {
        [$a] = $this->dosSedes();
        $ciclo = CicloLectivo::query()->create(['anio' => 2027, 'nombre' => 'C', 'inicio' => '2027-03-01', 'fin' => '2028-02-28']);

        $tesoreroSede = $this->usuario('Teso');
        $this->asignarRol($tesoreroSede->persona, 'tesorero', 'sede', $a);
        $this->actingAs($tesoreroSede->fresh())->get(route('ciclos.show', $ciclo))
            ->assertOk()
            ->assertDontSee('Valor de las cuotas del ciclo')
            ->assertDontSee('Generar cuotas del ciclo')
            ->assertDontSee('Bloqueajeno');

        $this->actingAs($this->admin())->get(route('ciclos.show', $ciclo))
            ->assertOk()
            ->assertSee('Valor de las cuotas del ciclo')
            ->assertSee('Bloquepropio')->assertSee('Bloqueajeno');
    }
}
