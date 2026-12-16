<?php

namespace Tests\Feature;

use App\Domain\Finanzas\PagoService;
use App\Models\Auditoria;
use App\Models\Pago;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\Escenarios;
use Tests\TestCase;

/**
 * La anulación relee el pago bloqueado: una segunda anulación con una copia vieja (doble
 * clic, reintento de la app) se rechaza y no pisa el motivo ni duplica la auditoría.
 */
class PagoAnulacionBloqueoTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    public function test_anular_dos_veces_con_una_copia_vieja_se_rechaza_la_segunda(): void
    {
        $admin = $this->admin();
        $pago = Pago::query()->create(['fecha_pago' => now(), 'monto_total' => 1000]);
        $vieja = Pago::query()->findOrFail($pago->id);

        app(PagoService::class)->anular($pago, $admin, 'Transferencia rechazada');
        $this->assertTrue($pago->estaAnulado()); // la instancia del llamador queda al día

        try {
            app(PagoService::class)->anular($vieja, $admin, 'Otro motivo distinto');
            $this->fail('La segunda anulación debió rechazarse.');
        } catch (ValidationException $e) {
            $this->assertSame('El pago ya estaba anulado.', $e->errors()['pago'][0]);
        }

        $this->assertSame('Transferencia rechazada', $pago->fresh()->motivo_anulacion);
        $this->assertSame(1, Auditoria::query()->where('entidad_tipo', 'Pago')->where('entidad_id', $pago->id)->where('accion', 'anulado')->count());
    }

    public function test_motivo_corto_se_rechaza_sin_anular(): void
    {
        $pago = Pago::query()->create(['fecha_pago' => now(), 'monto_total' => 1000]);

        $this->expectException(ValidationException::class);
        try {
            app(PagoService::class)->anular($pago, $this->admin(), 'no');
        } finally {
            $this->assertNull($pago->fresh()->anulado_at);
        }
    }
}
