<?php

namespace Tests\Feature;

use App\Models\ProgramaRitmo;
use App\Support\PartituraScore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Estudio de batucada: tocar es abierto; los toques para tocar encima son material. */
class EstudioTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function toque(string $nombre, int $año, bool $conGolpes = true): ProgramaRitmo
    {
        $score = PartituraScore::vacia($nombre);
        if ($conGolpes) {
            $score['sections'][0]['measures'][0]['voces']['repique'] = [['dur' => 'q', 'stroke' => 'nota']];
        }

        return ProgramaRitmo::query()->create([
            'slug' => \Illuminate\Support\Str::slug($año.'-'.$nombre), 'año' => $año, 'orden' => 90,
            'nombre' => $nombre, 'publicado' => true, 'medios' => ['partitura_score' => $score],
        ]);
    }

    private function alumnoDeSegundo()
    {
        $bloque = $this->bloque($this->sede('Saavedra'), 'Bloque sábado', 2);
        $alumno = $this->inscribirAlumno($this->persona('Ana Gómez', '30123456'), $bloque);

        return $this->usuario('Ana Gómez', $alumno->persona);
    }

    public function test_sin_cuenta_se_puede_tocar_pero_no_se_listan_toques(): void
    {
        $this->toque('Samba reggae', 1);

        $this->get(route('programa.estudio'))
            ->assertOk()
            ->assertSee('Estudio de batucada')
            ->assertSee('data-estudio', false)
            ->assertSee('data-con-cuenta="0"', false)
            ->assertDontSee('Samba reggae');

        $this->getJson(route('programa.toque.estudio', 'samba-reggae'))->assertStatus(404);
        $this->getJson(route('programa.toque.estudio', '1-samba-reggae'))->assertUnauthorized();
    }

    public function test_el_alumno_ve_solo_los_toques_de_su_año_con_partitura_digital(): void
    {
        $this->toque('Toque de segundo', 2);
        $this->toque('Toque de tercero', 3);
        $this->toque('Sin digital', 1, false);
        $this->actingAs($this->alumnoDeSegundo());

        $this->get(route('programa.estudio'))
            ->assertOk()
            ->assertSee('data-con-cuenta="1"', false)
            ->assertSee('Toque de segundo')
            ->assertDontSee('Toque de tercero')
            ->assertDontSee('Sin digital');

        $this->getJson(route('programa.toque.estudio', '2-toque-de-segundo'))
            ->assertOk()
            ->assertJsonPath('nombre', 'Toque de segundo')
            ->assertJsonPath('score.sections.0.measures.0.voces.repique.0.stroke', 'nota');

        $this->getJson(route('programa.toque.estudio', '3-toque-de-tercero'))->assertForbidden();
        $this->getJson(route('programa.toque.estudio', '1-sin-digital'))->assertNotFound();
    }

    public function test_el_admin_ve_todos_los_toques_digitales(): void
    {
        $this->toque('Toque de tercero', 3);
        $this->actingAs($this->admin());

        $this->get(route('programa.estudio'))->assertOk()->assertSee('Toque de tercero');
    }

    private function editorDePartituras()
    {
        $persona = $this->persona('Profe Editor');
        $this->asignarPermiso($persona, 'partituras.edit');

        return $this->usuario('Profe Editor', $persona);
    }

    private function scoreConGolpe(string $titulo = 'Nuevo'): array
    {
        $score = PartituraScore::vacia($titulo);
        $score['sections'][0]['measures'][0]['voces']['surdo_grave'] = [['dur' => 'q', 'stroke' => 'nota', 'digitacion' => 'D']];

        return $score;
    }

    public function test_quien_edita_ve_los_toques_sin_partitura_para_crearla(): void
    {
        $this->toque('Sin digital', 1, false);
        $this->actingAs($this->editorDePartituras());

        $this->get(route('programa.estudio'))->assertOk()
            ->assertSee('data-puede-editar="1"', false)
            ->assertSee('Sin digital');

        $this->getJson(route('programa.toque.estudio', '1-sin-digital'))
            ->assertOk()
            ->assertJsonPath('nombre', 'Sin digital')
            ->assertJsonPath('score', null);
    }

    public function test_quien_edita_guarda_la_partitura_escrita_en_el_estudio(): void
    {
        $toque = $this->toque('Sin digital', 1, false);
        $this->actingAs($this->editorDePartituras());

        $this->postJson(route('programa.toque.editor.guardar', $toque), ['score' => $this->scoreConGolpe(), 'editor_nombre' => 'Estudio', 'nota' => 'Desde el Estudio'])
            ->assertOk()->assertJsonPath('ok', true);

        $score = $toque->fresh()->mediosNormalizados()['partitura_score'];
        $this->assertTrue(PartituraScore::tieneGolpes($score));
        $this->assertSame('D', $score['sections'][0]['measures'][0]['voces']['surdo_grave'][0]['digitacion']);
    }

    public function test_un_ritmo_nuevo_se_guarda_como_muestra_y_se_vuelve_a_abrir(): void
    {
        $this->actingAs($this->editorDePartituras());

        $r = $this->postJson(route('muestras.estudio.store'), ['nombre' => 'Ijexá de prueba', 'score' => $this->scoreConGolpe(), 'editor_nombre' => 'x'])
            ->assertCreated()->assertJsonPath('ok', true);
        $slug = $r->json('slug');

        $this->getJson(route('muestras.estudio', $slug))->assertOk()
            ->assertJsonPath('nombre', 'Ijexá de prueba')
            ->assertJsonPath('score.title', 'Ijexá de prueba');
        $this->assertSame('Profe Editor', \App\Models\Muestra::query()->where('slug', $slug)->value('editado_por'));

        $this->postJson(route('muestras.estudio.store'), ['nombre' => 'Vacía', 'score' => PartituraScore::vacia('Vacía'), 'editor_nombre' => 'x'])
            ->assertStatus(422);
    }

    public function test_sin_permiso_no_se_guarda_nada(): void
    {
        $toque = $this->toque('Toque de segundo', 2);
        $this->actingAs($this->alumnoDeSegundo());

        $this->get(route('programa.estudio'))->assertOk()->assertSee('data-puede-editar="0"', false);
        $this->postJson(route('muestras.estudio.store'), ['nombre' => 'Intruso', 'score' => $this->scoreConGolpe()])->assertForbidden();
        $this->postJson(route('programa.toque.editor.guardar', $toque), ['score' => $this->scoreConGolpe(), 'editor_nombre' => 'Ana'])->assertForbidden();
        $this->assertSame(0, \App\Models\Muestra::query()->count());

        auth()->logout();
        $this->postJson(route('muestras.estudio.store'), ['nombre' => 'Intruso', 'score' => $this->scoreConGolpe()])->assertUnauthorized();
    }

    public function test_el_menu_publico_lleva_al_estudio(): void
    {
        $this->get(route('programa.index'))->assertOk()->assertSee(route('programa.estudio'), false);
    }

    public function test_la_partitura_de_un_toque_y_una_muestra_se_abren_en_el_estudio(): void
    {
        $toque = $this->toque('Samba reggae', 1);
        $this->actingAs($this->admin());
        $this->get(route('programa.toque.show', $toque))->assertOk()
            ->assertSee(route('programa.estudio', ['toque' => $toque->slug]), false);

        $muestra = \App\Models\Muestra::query()->create(['nombre' => 'Ijexá', 'tempo' => 90]);
        $this->get(route('muestras.show', $muestra))->assertOk()
            ->assertSee(route('programa.estudio', ['muestra' => $muestra->slug]), false);
    }
}
