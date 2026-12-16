<?php

namespace Tests\Feature;

use App\Domain\Docentes\LiquidacionService;
use App\Models\Gasto;
use App\Models\LiquidacionDocenteMensual;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Escenarios;
use Tests\TestCase;

/**
 * Cambios de estado de una liquidación con la fila releída bajo lock: una instancia vieja
 * (doble clic, dos pestañas, reintento de la app) no paga dos veces ni duplica gastos.
 */
class LiquidacionDocenteEstadosTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private User $tesorero;

    private LiquidacionDocenteMensual $liq;

    protected function setUp(): void
    {
        parent::setUp();
        $sede = $this->sede('Palomar');
        $bloque = $this->bloque($sede, 'Bloque lunes');
        $profesor = $this->asignarDocente($this->usuario('Profe Lunes')->persona, $bloque);
        $this->tesorero = $this->usuario('Tesorera');
        $this->asignarRol($this->tesorero->persona, 'tesorero');
        $this->tesorero = $this->tesorero->fresh();

        $this->liq = app(LiquidacionService::class)->generar($this->tesorero, $profesor, 2026, 10);
        $this->liq->forceFill(['modalidad' => 'porcentaje', 'monto_total' => 9000, 'detalle' => []])->save();
    }

    private function servicio(): LiquidacionService
    {
        return app(LiquidacionService::class);
    }

    private function esperar422(callable $accion): void
    {
        try {
            $accion();
            $this->fail('Debió rechazarse con 422.');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
    }

    public function test_pagar_dos_veces_con_la_misma_instancia_no_duplica_gastos(): void
    {
        $vieja = LiquidacionDocenteMensual::query()->findOrFail($this->liq->id);
        $this->servicio()->aprobar($this->tesorero, $this->liq);
        $vieja->forceFill(['estado' => LiquidacionDocenteMensual::APROBADA]); // como la veía la otra pestaña

        $r = $this->servicio()->pagar($this->tesorero, LiquidacionDocenteMensual::query()->findOrFail($this->liq->id));
        $this->assertCount(1, $r['gastos']);

        // La segunda llamada llega con una copia que todavía dice «aprobada».
        $this->esperar422(fn () => $this->servicio()->pagar($this->tesorero, $vieja));

        $this->assertSame(1, Gasto::query()->where('subtipo', 'liquidacion_docente')->count());
        $this->assertSame('pagada', $this->liq->fresh()->estado);
    }

    public function test_aprobar_con_una_copia_vieja_de_una_ya_pagada_se_rechaza(): void
    {
        $vieja = LiquidacionDocenteMensual::query()->findOrFail($this->liq->id); // borrador
        $this->servicio()->aprobar($this->tesorero, $this->liq);
        $this->servicio()->pagar($this->tesorero, $this->liq);

        $this->esperar422(fn () => $this->servicio()->aprobar($this->tesorero, $vieja));
        $this->assertSame('pagada', $this->liq->fresh()->estado);
    }

    public function test_volver_a_borrador_con_una_copia_vieja_de_una_pagada_se_rechaza(): void
    {
        $this->servicio()->aprobar($this->tesorero, $this->liq);
        $vieja = LiquidacionDocenteMensual::query()->findOrFail($this->liq->id); // aprobada
        $this->servicio()->pagar($this->tesorero, $this->liq);

        $this->esperar422(fn () => $this->servicio()->volverABorrador($this->tesorero, $vieja));
        $this->assertSame('pagada', $this->liq->fresh()->estado);
    }

    public function test_la_api_pagar_dos_veces_responde_422_la_segunda(): void
    {
        $this->servicio()->aprobar($this->tesorero, $this->liq);
        \Laravel\Sanctum\Sanctum::actingAs($this->tesorero);

        $this->postJson("/api/v1/gestion/liquidaciones/{$this->liq->id}/pagar", ['registrar_gasto' => true])->assertOk();
        $this->postJson("/api/v1/gestion/liquidaciones/{$this->liq->id}/pagar", ['registrar_gasto' => true])->assertStatus(422);

        $this->assertSame(1, Gasto::query()->where('subtipo', 'liquidacion_docente')->count());
    }

    public function test_el_llamador_ve_el_estado_nuevo(): void
    {
        $this->servicio()->aprobar($this->tesorero, $this->liq);
        $this->assertSame('aprobada', $this->liq->estado);
        $this->servicio()->volverABorrador($this->tesorero, $this->liq);
        $this->assertSame('borrador', $this->liq->estado);
    }
}
