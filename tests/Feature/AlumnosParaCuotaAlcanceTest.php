<?php

namespace Tests\Feature;

use App\Domain\Finanzas\EstadoCuentaService;
use App\Domain\Finanzas\RegistroPagoService;
use App\Models\Beca;
use App\Models\Cuota;
use App\Models\Pago;
use App\Models\PagoDetalle;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Alumnos para sumar a un pago de una cuota: acotados a la sede del usuario y con saldos en lote. */
class AlumnosParaCuotaAlcanceTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function tesorero(Sede $sede): User
    {
        $p = $this->persona('Teso');
        $u = $this->usuario('Teso', $p);
        $this->asignarRol($p, 'tesorero', 'sede', $sede);

        return $u->fresh();
    }

    private function general(): Cuota
    {
        return Cuota::query()->create(['alcance' => Cuota::ALCANCE_GENERAL, 'nombre' => 'General', 'año' => (int) now()->year, 'mes' => 12,
            'fecha_vencimiento' => now()->endOfYear()->toDateString(), 'monto' => 10000, 'activo' => true]);
    }

    public function test_solo_ofrece_alumnos_de_su_sede_web_y_api(): void
    {
        $a = $this->sede('Sede A');
        $b = $this->sede('Sede B');
        $propio = $this->inscribirAlumno($this->persona('Propio'), $this->bloque($a, 'BA'));
        $this->inscribirAlumno($this->persona('Ajeno'), $bloqueB = $this->bloque($b, 'BB'));
        $cuota = $this->general();
        $cuotaB = Cuota::query()->create(['alcance' => Cuota::ALCANCE_BLOQUE, 'bloque_id' => $bloqueB->id, 'nombre' => 'BB', 'año' => (int) now()->year, 'mes' => 12, 'monto' => 100, 'activo' => true]);
        $u = $this->tesorero($a);

        $web = $this->actingAs($u)->getJson(route('pagos.api.alumnos-cuota', ['cuota_id' => $cuota->id]))->assertOk()->json('alumnos');
        $this->assertSame([$propio->id], collect($web)->pluck('id')->all());
        $this->assertSame([], $this->actingAs($u)->getJson(route('pagos.api.alumnos-cuota', ['cuota_id' => $cuotaB->id]))->json('alumnos'));

        Sanctum::actingAs($u);
        $this->assertSame([$propio->id], collect($this->getJson("/api/v1/pagos/cuotas/{$cuota->id}/alumnos")->assertOk()->json('data'))->pluck('id')->all());
        $this->assertSame([], $this->getJson("/api/v1/pagos/cuotas/{$cuotaB->id}/alumnos")->assertOk()->json('data'));

        Sanctum::actingAs($this->admin());
        $this->assertCount(2, $this->getJson("/api/v1/pagos/cuotas/{$cuota->id}/alumnos")->json('data'));
    }

    public function test_sin_permiso_de_cobro_es_403(): void
    {
        $a = $this->sede('Sede A');
        $cuota = $this->general();
        $p = $this->persona('Coord');
        $u = $this->usuario('Coord', $p);
        $this->asignarRol($p, 'coordinador', 'sede', $a);

        $this->actingAs($u->fresh())->getJson(route('pagos.api.alumnos-cuota', ['cuota_id' => $cuota->id]))->assertForbidden();
        Sanctum::actingAs($u->fresh());
        $this->getJson("/api/v1/pagos/cuotas/{$cuota->id}/alumnos")->assertForbidden();
    }

    public function test_los_saldos_en_lote_coinciden_con_el_estado_de_cuenta(): void
    {
        $a = $this->sede('Sede A');
        $bloque = $this->bloque($a, 'BA');
        $cuota = $this->general();
        $alumnos = collect(range(1, 4))->map(fn ($i) => $this->inscribirAlumno($this->persona('Alu'.$i), $bloque));
        // 1: pagó todo; 2: pago parcial; 3: beca total; 4: nada.
        $pago = Pago::query()->create(['fecha_pago' => now()->toDateString(), 'monto_total' => 13000]);
        PagoDetalle::query()->create(['pago_id' => $pago->id, 'alumno_id' => $alumnos[0]->id, 'cuota_id' => $cuota->id, 'monto' => 10000]);
        PagoDetalle::query()->create(['pago_id' => $pago->id, 'alumno_id' => $alumnos[1]->id, 'cuota_id' => $cuota->id, 'monto' => 3000]);
        Beca::query()->create(['alumno_id' => $alumnos[2]->id, 'tipo' => 'total', 'fecha_inicio' => now()->startOfYear(), 'estado' => 'activa']);

        $estado = app(EstadoCuentaService::class);
        $lote = $estado->saldosDeCuota($cuota, $alumnos->pluck('id')->all());
        foreach ($alumnos as $al) {
            $this->assertEquals($estado->itemCuota($al, $cuota)['saldo'], $lote[$al->id], 'alumno '.$al->id);
        }
        $this->assertEquals([0.0, 7000.0, 0.0, 10000.0], array_values($lote));

        // Editando el pago, lo ya pagado en ese pago no cuenta.
        $sinPago = $estado->saldosDeCuota($cuota, $alumnos->pluck('id')->all(), $pago->id);
        $this->assertEquals($estado->itemCuota($alumnos[0], $cuota, $pago->id)['saldo'], $sinPago[$alumnos[0]->id]);

        $ids = collect(app(RegistroPagoService::class)->alumnosParaCuota($cuota, null, $this->admin()))->pluck('id')->all();
        $this->assertSame([$alumnos[1]->id, $alumnos[3]->id], $ids);
    }

    public function test_la_cantidad_de_consultas_no_crece_con_los_alumnos(): void
    {
        $a = $this->sede('Sede A');
        $bloque = $this->bloque($a, 'BA');
        $cuota = $this->general();
        $admin = $this->admin();
        $admin->acceso();

        $contar = function () use ($cuota, $admin): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(RegistroPagoService::class)->alumnosParaCuota($cuota->fresh(), null, $admin);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->inscribirAlumno($this->persona('Uno'), $bloque);
        $contar(); // la primera llamada calienta cachés de esquema y de ajustes
        $con1 = $contar();
        foreach (range(1, 15) as $i) {
            $this->inscribirAlumno($this->persona('Mas'.$i), $bloque);
        }
        $this->assertSame($con1, $contar());
    }
}
