<?php

namespace Tests\Feature;

use App\Models\ProgramaRitmo;
use App\Models\User;
use App\Support\PartituraAudio;
use App\Support\PartituraScore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Grabación de referencia: la sube quien puede editar el programa (partituras.edit), web y API. */
class PartituraGrabacionEdicionTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PartituraAudio::disco());
        config(['transcriptor.url' => null, 'chilinga.edicion_publica_programa' => false]);
        ProgramaRitmo::query()->create([
            'slug' => 'zz-grab', 'año' => 1, 'orden' => 97, 'nombre' => 'Grab', 'publicado' => true,
            'medios' => ['partitura_score' => PartituraScore::vacia('Grab')],
        ]);
    }

    private function audio(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('ensayo.mp3', "ID3\x03\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x00", 300));
    }

    private function conPermisos(string ...$permisos): User
    {
        $p = $this->persona('Usuario');
        $u = $this->usuario('Usuario', $p);
        foreach ($permisos as $permiso) {
            $this->asignarPermiso($p, $permiso);
        }

        return $u->fresh();
    }

    public function test_con_partituras_edit_sube_la_grabacion_en_web_y_api(): void
    {
        $editor = $this->conPermisos('partituras.view', 'partituras.edit');
        $toque = ProgramaRitmo::query()->where('slug', 'zz-grab')->firstOrFail();

        $this->actingAs($editor)->post(route('programa.toque.editor.audio', $toque), ['audio' => $this->audio(), 'editor_nombre' => 'Lu'], ['Accept' => 'application/json'])
            ->assertSuccessful();
        Sanctum::actingAs($editor);
        $this->post('/api/v1/partituras/zz-grab/audio', ['audio' => $this->audio()], ['Accept' => 'application/json'])->assertCreated();
    }

    public function test_solo_lectura_no_sube_ni_transcribe(): void
    {
        $lector = $this->conPermisos('partituras.view');
        $toque = ProgramaRitmo::query()->where('slug', 'zz-grab')->firstOrFail();

        $this->actingAs($lector)->post(route('programa.toque.editor.audio', $toque), ['audio' => $this->audio()], ['Accept' => 'application/json'])
            ->assertForbidden();
        $this->actingAs($lector)->postJson(route('programa.toque.editor.transcribir', $toque), ['path' => 'partituras/audio/1-abcdefghijklmnop.mp3'])
            ->assertForbidden();
        Sanctum::actingAs($lector);
        $this->post('/api/v1/partituras/zz-grab/audio', ['audio' => $this->audio()], ['Accept' => 'application/json'])->assertForbidden();
        $this->postJson('/api/v1/partituras/zz-grab/transcripciones', ['path' => 'partituras/audio/1-abcdefghijklmnop.mp3'])->assertForbidden();
        $this->putJson('/api/v1/partituras/zz-grab/audio/inicio', ['offset_seg' => 1])->assertForbidden();
    }
}
