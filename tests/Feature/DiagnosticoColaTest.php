<?php

namespace Tests\Feature;

use App\Domain\Datos\Diagnostico;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TranscribirAudio se encola en la cola `database`: sin servicio worker los trabajos
 * quedan en `jobs` para siempre. chilinga:diagnose (que corre en cada deploy) lo avisa.
 */
class DiagnosticoColaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database']);
    }

    private function encolar(int $disponibleHaceMinutos, string $cola = 'default'): void
    {
        $t = now()->subMinutes($disponibleHaceMinutos)->getTimestamp();
        DB::table('jobs')->insert([
            'queue' => $cola,
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $t,
            'created_at' => $t,
        ]);
    }

    public function test_avisa_trabajos_esperando_mas_de_diez_minutos(): void
    {
        $this->encolar(25);
        $this->encolar(15);
        $this->encolar(2);            // recién encolado: todavía no es un problema
        $this->encolar(-30, 'otra');  // diferido a propósito: aún no está disponible

        $chequeo = (new Diagnostico)->ejecutar()['cola_trabada'];

        $this->assertSame('alta', $chequeo['severidad']);
        $this->assertCount(1, $chequeo['items']);
        $this->assertSame('default', $chequeo['items'][0]['cola']);
        $this->assertSame(2, $chequeo['items'][0]['trabajos']);

        $this->artisan('chilinga:diagnose')->assertSuccessful();
        $this->artisan('chilinga:diagnose', ['--strict' => true])->assertFailed();
    }

    public function test_sin_trabajos_viejos_no_hay_hallazgo(): void
    {
        $this->encolar(3);

        $this->assertSame([], (new Diagnostico)->ejecutar()['cola_trabada']['items']);
    }

    public function test_con_cola_sync_no_aplica(): void
    {
        config(['queue.default' => 'sync']);
        $this->encolar(60);

        $this->assertSame([], (new Diagnostico)->ejecutar()['cola_trabada']['items']);
    }
}
