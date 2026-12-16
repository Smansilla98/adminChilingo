<?php

namespace Tests\Feature;

use App\Models\OrdenCompra;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\Escenarios;
use Tests\TestCase;

/**
 * Tesorería tiene compras.approve sin compras.create: aprueba o rechaza órdenes enviadas
 * (web y API) pero no las edita; el encargado (compras.create) no las aprueba.
 */
class OrdenCompraAprobacionTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function conRol(string $rol, Sede $sede, string $nombre): User
    {
        $p = $this->persona($nombre);
        $u = $this->usuario($nombre, $p);
        $this->asignarRol($p, $rol, 'sede', $sede);

        return $u->fresh();
    }

    private function orden(Sede $sede, string $estado = 'enviada'): OrdenCompra
    {
        return OrdenCompra::query()->create(['sede_id' => $sede->id, 'motivo' => 'reposicion', 'estado' => $estado, 'total_estimado' => 0]);
    }

    public function test_tesoreria_aprueba_y_rechaza_por_web(): void
    {
        $a = $this->sede('Sede A');
        $teso = $this->conRol('tesorero', $a, 'Teso');
        $uno = $this->orden($a);
        $dos = $this->orden($a);

        $this->actingAs($teso)->get(route('ordenes-compra.show', $uno))->assertOk()
            ->assertSee('Aprobar')->assertSee('Rechazar')->assertDontSee(route('ordenes-compra.edit', $uno));

        $this->actingAs($teso)->post(route('ordenes-compra.estado', $uno), ['estado' => 'aprobada'])->assertRedirect(route('ordenes-compra.show', $uno));
        $this->actingAs($teso)->post(route('ordenes-compra.estado', $dos), ['estado' => 'cancelada'])->assertRedirect();
        $this->assertSame('aprobada', $uno->fresh()->estado);
        $this->assertSame('cancelada', $dos->fresh()->estado);

        // Sin compras.create no hace cambios operativos (volver a borrador) ni edita.
        $this->actingAs($teso)->post(route('ordenes-compra.estado', $uno), ['estado' => 'borrador'])->assertForbidden();
        $this->actingAs($teso)->put(route('ordenes-compra.update', $uno), [])->assertForbidden();
    }

    public function test_tesoreria_aprueba_por_api_y_ve_los_estados_posibles(): void
    {
        $a = $this->sede('Sede A');
        $teso = $this->conRol('tesorero', $a, 'Teso');
        $orden = $this->orden($a);
        Sanctum::actingAs($teso);

        $posibles = $this->getJson("/api/v1/compras/{$orden->id}")->assertOk()->json('data.acciones.estados_posibles');
        $this->assertEqualsCanonicalizing(['aprobada', 'recibida', 'cancelada'], $posibles);

        $this->postJson("/api/v1/compras/{$orden->id}/estado", ['estado' => 'aprobada'])->assertOk()->assertJsonPath('data.estado', 'aprobada');
        $this->postJson("/api/v1/compras/{$orden->id}/estado", ['estado' => 'enviada'])->assertForbidden();
        $this->postJson("/api/v1/compras/{$orden->id}/estado", ['estado' => 'inventado'])->assertStatus(422);
    }

    public function test_tesoreria_de_otra_sede_no_aprueba(): void
    {
        $a = $this->sede('Sede A');
        $b = $this->sede('Sede B');
        $teso = $this->conRol('tesorero', $b, 'Teso');
        $orden = $this->orden($a);

        $this->actingAs($teso)->post(route('ordenes-compra.estado', $orden), ['estado' => 'aprobada'])->assertForbidden();
        Sanctum::actingAs($teso);
        $this->postJson("/api/v1/compras/{$orden->id}/estado", ['estado' => 'cancelada'])->assertForbidden();
        $this->assertSame('enviada', $orden->fresh()->estado);
    }

    public function test_encargado_envia_pero_no_aprueba_ni_rechaza(): void
    {
        $a = $this->sede('Sede A');
        $enc = $this->conRol('encargado', $a, 'Enc');
        $borrador = $this->orden($a, 'borrador');
        $enviada = $this->orden($a);

        $this->actingAs($enc)->get(route('ordenes-compra.show', $enviada))->assertOk()->assertDontSee('Rechazar');
        $this->actingAs($enc)->post(route('ordenes-compra.estado', $borrador), ['estado' => 'enviada'])->assertRedirect();
        $this->actingAs($enc)->post(route('ordenes-compra.estado', $enviada), ['estado' => 'aprobada'])->assertForbidden();
        Sanctum::actingAs($enc);
        $this->postJson("/api/v1/compras/{$enviada->id}/estado", ['estado' => 'cancelada'])->assertForbidden();
        // Un borrador sí lo puede cancelar quien arma la orden.
        $otro = $this->orden($a, 'borrador');
        $this->postJson("/api/v1/compras/{$otro->id}/estado", ['estado' => 'cancelada'])->assertOk();

        $this->assertSame('enviada', $borrador->fresh()->estado);
        $this->assertSame('enviada', $enviada->fresh()->estado);
    }

    public function test_sin_permisos_de_compras_es_403(): void
    {
        $a = $this->sede('Sede A');
        $coord = $this->conRol('coordinador', $a, 'Coord');
        $orden = $this->orden($a);

        $this->actingAs($coord)->post(route('ordenes-compra.estado', $orden), ['estado' => 'aprobada'])->assertForbidden();
        Sanctum::actingAs($coord);
        $this->postJson("/api/v1/compras/{$orden->id}/estado", ['estado' => 'aprobada'])->assertForbidden();
    }
}
