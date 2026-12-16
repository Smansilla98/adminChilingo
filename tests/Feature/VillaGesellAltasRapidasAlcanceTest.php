<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\Bloque;
use App\Models\Profesor;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Altas rápidas de la gira: alumnos.create, bloques.manage y profesores.create en la sede pedida. */
class VillaGesellAltasRapidasAlcanceTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function coordinador(Sede $sede): User
    {
        $p = $this->persona('Coord');
        $u = $this->usuario('Coord', $p);
        $this->asignarRol($p, 'coordinador', 'sede', $sede);

        return $u->fresh();
    }

    public function test_alumno_rapido_solo_en_su_sede_web_y_api(): void
    {
        $a = $this->sede('Sede A');
        $b = $this->sede('Sede B');
        $bloqueB = $this->bloque($b, 'BB');
        $u = $this->coordinador($a);

        $this->actingAs($u)->postJson(route('villa-gesell.alumnos-rapidos.store'), ['nombre_apellido' => 'X', 'sede_id' => $b->id])->assertForbidden();
        // Sede propia pero bloque de otra sede: tampoco.
        $this->actingAs($u)->postJson(route('villa-gesell.alumnos-rapidos.store'), ['nombre_apellido' => 'X', 'sede_id' => $a->id, 'bloque_id' => $bloqueB->id])->assertForbidden();
        // Sin sede ni bloque hace falta alcance global.
        $this->actingAs($u)->postJson(route('villa-gesell.alumnos-rapidos.store'), ['nombre_apellido' => 'X'])->assertForbidden();
        Sanctum::actingAs($u);
        $this->postJson('/api/v1/villa-gesell/alumnos-rapidos', ['nombre_apellido' => 'X', 'bloque_id' => $bloqueB->id])->assertForbidden();
        $this->assertSame(0, Alumno::query()->count());

        $this->actingAs($u)->postJson(route('villa-gesell.alumnos-rapidos.store'), ['nombre_apellido' => 'Propia', 'sede_id' => $a->id])->assertOk();
        $this->postJson('/api/v1/villa-gesell/alumnos-rapidos', ['nombre_apellido' => 'Propia2', 'sede_id' => $a->id])->assertCreated();
        $this->assertSame(2, Alumno::query()->where('sede_id', $a->id)->count());
    }

    public function test_bloque_rapido_solo_en_su_sede(): void
    {
        $a = $this->sede('Sede A');
        $b = $this->sede('Sede B');
        $u = $this->coordinador($a);

        $this->actingAs($u)->postJson(route('villa-gesell.bloques-rapidos.store'), ['nombre' => 'Ajeno', 'sede_id' => $b->id])->assertForbidden();
        Sanctum::actingAs($u);
        $this->postJson('/api/v1/villa-gesell/bloques-rapidos', ['nombre' => 'Ajeno', 'sede_id' => $b->id])->assertForbidden();
        $this->assertSame(0, Bloque::query()->count());

        // Sin sede: toma la primera sede activa donde puede gestionar bloques.
        $this->postJson('/api/v1/villa-gesell/bloques-rapidos', ['nombre' => 'Gira'])->assertCreated();
        $this->assertSame($a->id, (int) Bloque::query()->value('sede_id'));
    }

    public function test_profesor_rapido_exige_profesores_create(): void
    {
        $u = $this->coordinador($this->sede('Sede A'));

        $this->actingAs($u)->postJson(route('villa-gesell.profesores-rapidos.store'), ['nombre' => 'Profe'])->assertForbidden();
        Sanctum::actingAs($u);
        $this->postJson('/api/v1/villa-gesell/profesores-rapidos', ['nombre' => 'Profe'])->assertForbidden();
        $this->assertSame(0, Profesor::query()->count());

        $this->actingAs($this->admin())->postJson(route('villa-gesell.profesores-rapidos.store'), ['nombre' => 'Profe'])->assertOk();
        $this->assertSame(1, Profesor::query()->count());
    }
}
