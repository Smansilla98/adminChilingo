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

    public function test_el_menu_publico_lleva_al_estudio(): void
    {
        $this->get(route('programa.index'))->assertOk()->assertSee(route('programa.estudio'), false);
    }
}
