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

    public function test_grilla_de_6_8_se_agrupa_por_negra_con_puntillo(): void
    {
        $score = MuestraGrilla::aScore(['nombre' => 'Seis por ocho', 'tempo' => 90, 'compas' => '6/8', 'pasos' => 12, 'cuerdas' => [
            ['instrumento' => 'surdo_grave', 'compases' => ['x.....x.x...']],
            ['instrumento' => 'agogo', 'compases' => ['x.x.x.x.x.x.']],
        ]]);
        $normal = PartituraScore::normalizar($score);

        $this->assertNotNull($normal);
        $this->assertSame(['num' => 6, 'den' => 8], $normal['timeSignature']);
        $compas = $normal['sections'][0]['measures'][0];
        foreach ($compas['voces'] as $id => $notas) {
            $ticks = array_sum(array_map(fn ($n) => PartituraScore::ticksDeNota($n), $notas));
            $this->assertSame(144, $ticks, "La voz de {$id} tiene que llenar el compás de 6/8.");
        }

        // Primer tiempo: un golpe que dura todo el pulso → negra con puntillo; después corchea + negra.
        $grave = array_map(fn ($n) => [$n['dur'], $n['dots'], $n['rest']], $compas['voces']['surdo_grave']);
        $this->assertSame([['q', 1, false], ['8', 0, false], ['q', 0, false]], $grave);
        $this->assertCount(6, array_filter($compas['voces']['agogo'], fn ($n) => ! $n['rest']));

        // Sin "pasos", en 6/8 se asume una grilla de semicorcheas (12); también vale de corcheas (6).
        $corcheas = MuestraGrilla::aScore(['nombre' => 'x', 'compas' => '6/8', 'pasos' => 6, 'cuerdas' => [
            ['instrumento' => 'palmas', 'compases' => ['x..x.x']],
        ]]);
        $palmas = array_map(fn ($n) => [$n['dur'], $n['dots']], $corcheas['sections'][0]['measures'][0]['voces']['palmas']);
        $this->assertSame([['q', 1], ['q', 0], ['8', 0]], $palmas);
    }

    public function test_muestra_desde_partitura_del_cuadernillo_suma_las_cuerdas_que_faltan(): void
    {
        $this->artisan('muestras:cargar')->assertSuccessful();
        $m = Muestra::query()->where('slug', 'malamakua')->firstOrFail();

        $this->assertSame('6/8', $m->compas());
        $this->assertSame(88, $m->tempo);
        $score = $m->scoreNormalizado();
        $this->assertSame([...MuestraGrilla::CUERDAS, 'todos'], array_column($score['instruments'], 'id'));
        $this->assertSame(['INTRODUCCIÓN', 'TOQUE', 'VARIACIÓN', 'LLAMADA FINAL'], array_column($score['sections'], 'name'));
        $this->assertNotContains('palmas', $m->cuerdasQueSuenan());

        $this->get(route('muestras.show', $m))->assertOk()->assertSee('6/8 · 88 BPM');
        $this->assertStringStartsWith('MThd', $this->get(route('muestras.exportar', [$m, 'midi']))->getContent());
    }

    public function test_partitura_inexistente_falla(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MuestraGrilla::aScore(['nombre' => 'X', 'partitura' => '../../.env']);
    }

    public function test_pasos_que_no_entran_en_el_compas_fallan(): void
    {
        $this->expectException(InvalidArgumentException::class);
        // 12 pasos en 4/4 serían tresillos: no se pueden escribir como grilla.
        MuestraGrilla::aScore(['nombre' => 'Mal', 'compas' => '4/4', 'pasos' => 12, 'cuerdas' => [
            ['instrumento' => 'palmas', 'compases' => ['x..x..x..x..']],
        ]]);
    }

    public function test_se_crea_en_6_8_y_se_filtra_por_compas(): void
    {
        $this->artisan('muestras:cargar');
        $this->actingAs($this->editor());

        $this->post(route('muestras.store'), ['nombre' => 'Chacarera', 'compas' => '6/8'])->assertRedirect();
        $m = Muestra::query()->where('slug', 'chacarera')->firstOrFail();
        $this->assertSame('6/8', $m->compas());
        $this->assertSame(['num' => 6, 'den' => 8], PartituraScore::normalizar($m->score)['timeSignature']);

        $this->post(route('muestras.store'), ['nombre' => 'Raro', 'compas' => '7/8'])->assertSessionHasErrors('compas');

        $this->get(route('muestras.index', ['compas' => '6/8']))->assertOk()->assertSee('<h3>Chacarera</h3>', false)->assertDontSee('<h3>Afrobeats</h3>', false);
        $this->get(route('muestras.index'))->assertSee('6/8 ·', false)->assertSee('4/4 ·', false);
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
