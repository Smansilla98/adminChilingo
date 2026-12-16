<?php

namespace Tests\Feature;

use App\Domain\Finanzas\CobroCuotasService;
use App\Models\Alumno;
use App\Models\ComprobanteCuotaAlumno;
use App\Models\Cuota;
use App\Models\Pago;
use App\Models\PagoDetalle;
use App\Models\User;
use App\Services\PagoDesdeComprobanteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\Escenarios;
use Tests\TestCase;

/**
 * Aprobar un comprobante relee el comprobante y bloquea las cuotas antes de calcular el
 * saldo: una copia vieja o un segundo comprobante por la misma cuota no cobran de más.
 */
class PagoDesdeComprobanteBloqueoTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private User $juan;

    private Alumno $alumno;

    private Cuota $cuota;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('comprobantes');
        config(['chilinga.cobro' => ['alias' => 'cifra.jardin.pez']]);
        $persona = $this->persona('Juan Pérez');
        $this->juan = $this->usuario('Juan Pérez', $persona);
        $bloque = $this->bloque($this->sede('Palomar'), 'Bloque Palomar');
        $this->alumno = $this->inscribirAlumno($persona, $bloque);
        $this->cuota = Cuota::query()->create([
            'bloque_id' => $bloque->id, 'alcance' => Cuota::ALCANCE_BLOQUE, 'nombre' => 'Cuota Palomar',
            'año' => now()->year, 'mes' => now()->month, 'monto' => 18000, 'activo' => true,
        ]);
    }

    /** Comprobante pendiente de revisión por una parte de la cuota. */
    private function comprobante(float $monto): ComprobanteCuotaAlumno
    {
        $c = app(CobroCuotasService::class)->iniciar($this->juan, $this->alumno, [$this->cuota->id], 'transferencia', [$this->cuota->id => $monto]);
        $c->update(['estado' => 'pendiente']);

        return $c;
    }

    public function test_aprobar_dos_veces_con_una_copia_vieja_no_genera_dos_pagos(): void
    {
        $c = $this->comprobante(5000);
        $vieja = ComprobanteCuotaAlumno::query()->findOrFail($c->id);

        app(PagoDesdeComprobanteService::class)->aprobar($c, null);
        $this->assertNotNull($c->pago_id);

        try {
            app(PagoDesdeComprobanteService::class)->aprobar($vieja, null);
            $this->fail('La segunda aprobación debió rechazarse.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ya tiene un pago asociado', $e->getMessage());
        }
        $this->assertSame(1, Pago::query()->count());
        $this->assertSame(5000.0, (float) PagoDetalle::query()->sum('monto'));
    }

    public function test_segundo_comprobante_por_una_cuota_ya_saldada_se_rechaza(): void
    {
        $primero = $this->comprobante(18000);
        app(PagoDesdeComprobanteService::class)->aprobar($primero, null);

        // Otro comprobante cargado a mano por la misma cuota (sin pasar por «pago en curso»).
        $segundo = ComprobanteCuotaAlumno::query()->create([
            'alumno_id' => $this->alumno->id, 'fecha_pago' => now()->toDateString(), 'monto_total' => 18000,
            'estado' => 'pendiente', 'origen' => 'transferencia', 'referencia' => 'CH-OTRO1',
        ]);
        $segundo->items()->create(['cuota_id' => $this->cuota->id, 'bloque_id' => $this->cuota->bloque_id, 'monto' => 18000]);

        $this->expectException(RuntimeException::class);
        try {
            app(PagoDesdeComprobanteService::class)->aprobar($segundo, null);
        } finally {
            $this->assertSame(1, Pago::query()->count());
            $this->assertNull($segundo->fresh()->pago_id);
        }
    }

    public function test_el_llamador_queda_con_el_estado_pagado(): void
    {
        $c = $this->comprobante(18000);
        $r = app(PagoDesdeComprobanteService::class)->aprobar($c, null);

        $this->assertSame('pagado', $c->estado);
        $this->assertSame($r['pago']->id, $c->pago_id);
        $this->assertArrayNotHasKey('comprobante', $r);
    }
}
