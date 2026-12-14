<?php

namespace Tests\Feature;

use App\Models\Muestra;
use App\Support\MuestraGrilla;
use App\Support\PartituraScore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Muestras: grillas de toques pasadas a las cuerdas, abiertas a todos y con MIDI. */
class MuestrasTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function afrobeats(): array
    {
        return json_decode((string) file_get_contents(database_path('data/muestras/afrobeats.json')), true);
    }

    private function editor(): \App\Models\User
    {
        $persona = $this->persona('Profe Muestras');
        $user = $this->usuario('Profe Muestras', $persona);
        $this->asignarPermiso($persona, 'partituras.edit');

        return $user->fresh();
    }

    public function test_la_grilla_se_pasa_a_una_partitura_valida_con_todas_las_cuerdas(): void
    {
        $score = MuestraGrilla::aScore($this->afrobeats());
        $normal = PartituraScore::normalizar($score);

        $this->assertNotNull($normal);
        $this->assertSame(112, $normal['tempo']);
        $this->assertSame(MuestraGrilla::CUERDAS, array_column($normal['instruments'], 'id'));

        $compas = $normal['sections'][0]['measures'][0];
        foreach ($compas['voces'] as $id => $notas) {
            $ticks = array_sum(array_map(fn ($n) => PartituraScore::ticksDeNota($n), $notas));
            $this->assertSame(192, $ticks, "La voz de {$id} tiene que llenar el compás de 4/4.");
        }

        // Kick "x..X......X....." → surdo grave: tres golpes, el del paso 4 fuerte.
        $grave = array_values(array_filter($compas['voces']['surdo_grave'], fn ($n) => ! $n['rest']));
        $this->assertCount(3, $grave);
        $this->assertSame('f', $grave[1]['dyn']);

        // Rim → repique en chapa, con el golpe suave en dinámica p.
        $repique = array_values(array_filter($compas['voces']['repique'], fn ($n) => ! $n['rest']));
        $this->assertCount(9, $repique);
        $this->assertSame('chapa', $repique[0]['stroke']);
        $this->assertSame('p', $repique[1]['dyn']);

        // Agogó y surdos medio/agudo no tocan, pero quedan disponibles en silencio.
        $this->assertTrue(collect($compas['voces']['agogo'])->every(fn ($n) => $n['rest']));
    }

    public function test_grilla_con_largo_o_cuerda_invalidos_falla_con_mensaje_claro(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MuestraGrilla::aScore(['nombre' => 'Mal', 'cuerdas' => [['instrumento' => 'kick', 'compases' => ['x...']]]]);
    }

    public function test_cargar_es_idempotente_y_no_pisa_ediciones(): void
    {
        $this->artisan('muestras:cargar')->assertSuccessful();
        $this->artisan('muestras:cargar')->assertSuccessful();
        $this->assertSame(1, Muestra::query()->where('slug', 'afrobeats')->count());

        $m = Muestra::query()->where('slug', 'afrobeats')->firstOrFail();
        $m->update(['editado_por' => 'Alguien', 'tempo' => 99]);
        $this->artisan('muestras:cargar', ['--actualizar' => true])->assertSuccessful();
        $this->assertSame(99, $m->fresh()->tempo);
    }

    public function test_cualquiera_ve_escucha_y_baja_el_midi_sin_cuenta(): void
    {
        $this->artisan('muestras:cargar');
        $m = Muestra::query()->where('slug', 'afrobeats')->firstOrFail();

        $this->get(route('muestras.index'))->assertOk()->assertSee('Afrobeats')->assertSee('Surdo Grave')->assertDontSee('Nueva muestra');
        $this->get(route('muestras.show', $m))->assertOk()->assertSee('data-partitura-viewer', false)->assertDontSee(route('muestras.editor', $m));

        $midi = $this->get(route('muestras.exportar', [$m, 'midi']));
        $midi->assertOk()->assertHeader('Content-Type', 'audio/midi');
        $this->assertStringStartsWith('MThd', $midi->getContent());

        $this->get(route('muestras.exportar', [$m, 'musicxml']))->assertOk();
    }

    public function test_sin_permiso_no_se_crea_ni_se_edita(): void
    {
        $this->artisan('muestras:cargar');
        $m = Muestra::query()->where('slug', 'afrobeats')->firstOrFail();

        $this->get(route('muestras.editor', $m))->assertRedirect(route('login'));
        $this->postJson(route('muestras.guardar', $m), ['score' => $m->score, 'editor_nombre' => 'X'])->assertStatus(401);

        $this->actingAs($this->usuario('Sin permiso'));
        $this->post(route('muestras.store'), ['nombre' => 'Funk'])->assertForbidden();
        $this->delete(route('muestras.destroy', $m))->assertForbidden();
    }

    public function test_quien_edita_el_programa_crea_y_guarda_muestras(): void
    {
        $this->actingAs($this->editor());

        $this->post(route('muestras.store'), ['nombre' => 'Funk carioca', 'genero' => 'Funk', 'tempo' => 130])
            ->assertRedirect(route('muestras.editor', 'funk-carioca'));
        $m = Muestra::query()->where('slug', 'funk-carioca')->firstOrFail();
        $this->assertSame(MuestraGrilla::CUERDAS, array_column($m->score['instruments'], 'id'));

        $this->get(route('muestras.editor', $m))->assertOk()->assertSee('data-partitura-editor', false);
        $this->get(route('muestras.index'))->assertSee('Nueva muestra');

        $score = MuestraGrilla::aScore(['nombre' => 'Funk carioca', 'tempo' => 130, 'cuerdas' => [
            ['instrumento' => 'surdo_grave', 'compases' => ['x..x..x.x..x..x.']],
            ['instrumento' => 'agogo', 'compases' => ['..x...x...x...x.']],
        ]]);
        $this->postJson(route('muestras.guardar', $m), ['score' => $score, 'editor_nombre' => 'otro nombre'])
            ->assertOk()->assertJson(['ok' => true, 'editado_por' => 'Profe Muestras']);

        $m->refresh();
        $this->assertSame(130, $m->tempo);
        $this->assertSame(['surdo_grave', 'agogo'], $m->cuerdasQueSuenan());
    }

    public function test_solo_administracion_borra(): void
    {
        $this->artisan('muestras:cargar');
        $m = Muestra::query()->where('slug', 'afrobeats')->firstOrFail();

        $this->actingAs($this->admin());
        $this->delete(route('muestras.destroy', $m))->assertRedirect(route('muestras.index'));
        $this->assertNull(Muestra::query()->find($m->id));
    }
}
