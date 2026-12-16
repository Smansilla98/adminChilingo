<?php

namespace Tests\Feature\Api;

use App\Models\ProgramaRitmo;
use App\Models\User;
use App\Support\PartituraScore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\Support\Escenarios;
use Tests\TestCase;

/**
 * Partituras en la API con la misma regla que la web: la partitura y el texto del
 * toque se editan con partituras.edit; ficha, PDF original, nombre y publicación
 * siguen siendo de administración (partituras.admin).
 */
class PartiturasPermisosParidadTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function toque(bool $publicado = true, string $slug = 'zz-paridad'): ProgramaRitmo
    {
        return ProgramaRitmo::query()->create(['slug' => $slug, 'año' => 1, 'orden' => 1, 'nombre' => 'Paridad', 'publicado' => $publicado]);
    }

    private function profesor(): User
    {
        $persona = $this->persona('Profe Edita');
        $user = $this->usuario('Profe Edita', $persona);
        $this->asignarDocente($persona, $this->bloque($this->sede('Palomar')));

        return $user->fresh();
    }

    public function test_profesor_con_partituras_edit_guarda_score_y_texto_del_toque(): void
    {
        $toque = $this->toque();
        $profe = $this->profesor();
        $this->assertTrue($profe->acceso()->puede('partituras.edit'));
        $this->assertFalse($profe->acceso()->puede('partituras.admin'));
        Sanctum::actingAs($profe);

        $this->putJson('/api/v1/partituras/zz-paridad/score', ['score' => PartituraScore::vacia('Paridad')])->assertOk();
        $this->putJson('/api/v1/partituras/zz-paridad', ['autor' => 'Bloque Palomar', 'resumen' => 'Llamada y corte'])->assertOk();
        $this->assertSame('Bloque Palomar', $toque->fresh()->autor);

        // Nombre y publicación: sólo administración (como en la web).
        $this->putJson('/api/v1/partituras/zz-paridad', ['nombre' => 'Otro nombre'])->assertForbidden();
        $this->putJson('/api/v1/partituras/zz-paridad', ['publicado' => false])->assertForbidden();
        $this->assertSame('Paridad', $toque->fresh()->nombre);
        $this->assertTrue((bool) $toque->fresh()->publicado);

        // Ficha y PDF original siguen pidiendo partituras.admin (rutas admin en la web).
        $this->putJson('/api/v1/partituras/zz-paridad/ficha', ['origen' => 'x'])->assertForbidden();
        $this->post('/api/v1/partituras/zz-paridad/archivo', ['partitura_archivo' => UploadedFile::fake()->create('p.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertForbidden();
    }

    public function test_editor_no_toca_toques_sin_publicar(): void
    {
        $this->toque(false);
        Sanctum::actingAs($this->profesor());

        $this->putJson('/api/v1/partituras/zz-paridad/score', ['score' => PartituraScore::vacia('Paridad')])->assertNotFound();
        $this->putJson('/api/v1/partituras/zz-paridad', ['autor' => 'x'])->assertNotFound();
    }

    public function test_sin_permiso_de_edicion_no_guarda(): void
    {
        $this->toque();
        $persona = $this->persona('Alu');
        $alumno = $this->usuario('Alu', $persona);
        $this->asignarRol($persona, 'alumno');
        Sanctum::actingAs($alumno->fresh());

        $this->putJson('/api/v1/partituras/zz-paridad/score', ['score' => PartituraScore::vacia('Paridad')])->assertForbidden();
        $this->putJson('/api/v1/partituras/zz-paridad', ['autor' => 'x'])->assertForbidden();
    }

    public function test_admin_cambia_nombre_y_publicacion(): void
    {
        $toque = $this->toque(false);
        Sanctum::actingAs($this->admin());

        $this->putJson('/api/v1/partituras/zz-paridad', ['nombre' => 'Renombrado', 'publicado' => true])->assertOk();
        $this->assertSame('Renombrado', $toque->fresh()->nombre);
        $this->assertTrue((bool) $toque->fresh()->publicado);
    }
}
