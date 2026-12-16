<?php

namespace Tests\Feature;

use App\Domain\Biblioteca\BibliotecaService;
use App\Models\BibliotecaItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Aportes de visitantes sin sesión: quedan en revisión, con archivo más chico y cuota diaria por IP. */
class BibliotecaModeracionAnonimaTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    public function test_aporte_anonimo_queda_pendiente_e_invisible_hasta_que_moderacion_lo_aprueba(): void
    {
        Storage::fake('comprobantes');

        $this->post(route('biblioteca.store'), [
            'titulo' => 'Foto del corso',
            'archivo' => UploadedFile::fake()->image('corso.png'),
        ])->assertRedirect(route('biblioteca.index'))->assertSessionHas('success', BibliotecaService::MENSAJE_PENDIENTE);

        $item = BibliotecaItem::query()->sole();
        $this->assertSame(BibliotecaItem::PENDIENTE, $item->estado);

        // No se ve en el listado público ni por enlace directo.
        $this->get(route('biblioteca.index'))->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 0);
        $this->get(route('biblioteca.show', $item))->assertNotFound();
        $this->get(route('biblioteca.archivo', $item))->assertNotFound();

        // Moderación lo ve primero y lo aprueba.
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('biblioteca.admin.index'))->assertOk()
            ->assertSee('Foto del corso')->assertSee('Aprobar')->assertSee('aporte espera revisión', false);
        $this->actingAs($admin)->get(route('biblioteca.admin.index', ['estado' => 'pendiente']))->assertOk()
            ->assertViewHas('items', fn ($p) => $p->total() === 1);
        $this->post(route('biblioteca.admin.toggle', $item))->assertRedirect();
        $this->assertSame('publicado', $item->fresh()->estado);

        auth()->logout();
        $this->get(route('biblioteca.index'))->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 1);
        $this->get(route('biblioteca.show', $item))->assertOk();
    }

    public function test_el_honeypot_responde_igual_que_un_aporte_en_revision(): void
    {
        $this->post(route('biblioteca.store'), ['titulo' => 'Spam', 'url' => 'https://example.com', 'website' => 'x'])
            ->assertSessionHas('success', BibliotecaService::MENSAJE_PENDIENTE);
        $this->assertSame(0, BibliotecaItem::query()->count());
    }

    public function test_usuario_con_sesion_sigue_publicando_directo_y_con_100_mb(): void
    {
        Storage::fake('comprobantes');
        $this->actingAs($this->usuario('Ana'))->post(route('biblioteca.store'), [
            'titulo' => 'Video ensayo',
            'archivo' => UploadedFile::fake()->image('ensayo.png')->size(30000),
        ])->assertSessionHasNoErrors();

        $this->assertSame('publicado', BibliotecaItem::query()->sole()->estado);
    }

    public function test_anonimo_no_puede_subir_mas_de_20_mb(): void
    {
        Storage::fake('comprobantes');
        $this->post(route('biblioteca.store'), [
            'titulo' => 'Pesado',
            'archivo' => UploadedFile::fake()->image('pesado.png')->size(21000),
        ])->assertSessionHasErrors('archivo');
        $this->assertSame(0, BibliotecaItem::query()->count());
    }

    public function test_anonimo_tiene_cuota_diaria_por_ip(): void
    {
        Storage::fake('comprobantes');
        RateLimiter::increment('biblioteca-anonimo-kb:127.0.0.1', 86400, BibliotecaService::CUOTA_DIARIA_KB_ANONIMO - 1000);

        $this->post(route('biblioteca.store'), [
            'titulo' => 'Uno más',
            'archivo' => UploadedFile::fake()->image('uno.png')->size(2000),
        ])->assertSessionHasErrors('archivo');
        $this->assertSame(0, BibliotecaItem::query()->count());

        // Otra IP no comparte la cuota; los enlaces no consumen cuota.
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.1'])->post(route('biblioteca.store'), [
            'titulo' => 'Otra IP',
            'archivo' => UploadedFile::fake()->image('otra.png')->size(2000),
        ])->assertSessionHasNoErrors();
        $this->post(route('biblioteca.store'), ['titulo' => 'Enlace', 'url' => 'https://example.com/v'])->assertSessionHasNoErrors();
        $this->assertSame(2, BibliotecaItem::query()->where('estado', BibliotecaItem::PENDIENTE)->count());
    }
}
