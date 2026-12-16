<?php

namespace Tests\Feature;

use App\Domain\Datos\Respaldo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * En producción el backup sin copia externa termina con error (así no sale el heartbeat
 * y el monitoreo avisa), salvo que se acepte el riesgo con RESPALDO_PERMITIR_SOLO_LOCAL.
 */
class RespaldoProduccionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('comprobantes');
        Storage::fake('s3');
        config(['operacion.respaldo.disco_externo' => null, 'operacion.respaldo.clave' => null, 'operacion.respaldo.permitir_solo_local' => false]);
    }

    private function enProduccion(): void
    {
        $this->app['env'] = 'production';
        $this->assertTrue($this->app->isProduction());
    }

    public function test_en_produccion_sin_copia_externa_falla_pero_deja_el_backup_local(): void
    {
        $this->enProduccion();

        $this->artisan('chilinga:respaldo')
            ->expectsOutputToContain('en producción hace falta la copia externa. Configurá RESPALDO_DISCO_EXTERNO y RESPALDO_CLAVE (ver docs/DEPLOY_RAILWAY.md), o poné RESPALDO_PERMITIR_SOLO_LOCAL=true si aceptás el riesgo.')
            ->assertFailed();

        $this->assertCount(1, Respaldo::archivos());
    }

    public function test_en_produccion_se_puede_aceptar_el_riesgo_de_solo_local(): void
    {
        $this->enProduccion();
        config(['operacion.respaldo.permitir_solo_local' => true]);

        $this->artisan('chilinga:respaldo')
            ->expectsOutputToContain('Sin copia fuera del servidor')
            ->assertSuccessful();
    }

    public function test_en_produccion_con_copia_externa_sale_bien(): void
    {
        $this->enProduccion();
        config(['operacion.respaldo.disco_externo' => 's3', 'operacion.respaldo.clave' => 'una-clave-larga-de-prueba-123']);

        $this->artisan('chilinga:respaldo')->assertSuccessful();

        $this->assertCount(1, Respaldo::archivosExternos());
    }

    public function test_fuera_de_produccion_sin_copia_externa_solo_avisa(): void
    {
        $this->artisan('chilinga:respaldo')
            ->expectsOutputToContain('Sin copia fuera del servidor')
            ->assertSuccessful();
    }
}
