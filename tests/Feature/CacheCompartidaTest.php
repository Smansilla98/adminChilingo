<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * onOneServer() necesita una caché compartida entre web y scheduler: en producción
 * start.sh pasa CACHE_STORE a database, que usa las tablas cache y cache_locks.
 */
class CacheCompartidaTest extends TestCase
{
    use RefreshDatabase;

    public function test_existen_las_tablas_de_cache_y_locks(): void
    {
        $this->assertTrue(Schema::hasTable('cache'));
        $this->assertTrue(Schema::hasTable('cache_locks'));
    }

    public function test_start_sh_fuerza_cache_en_base_en_produccion(): void
    {
        $script = (string) file_get_contents(base_path('start.sh'));

        $this->assertStringContainsString('[ "${CACHE_STORE:-file}" = "file" ]', $script);
        $this->assertStringContainsString('export CACHE_STORE=database', $script);
        // Antes de cachear la configuración, para que el cambio se tome.
        $this->assertLessThan(strpos($script, 'php artisan optimize'), strpos($script, 'export CACHE_STORE=database'));
    }
}
