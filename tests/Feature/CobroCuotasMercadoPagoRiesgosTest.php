<?php

namespace Tests\Feature;

use App\Domain\Finanzas\CobroCuotasService;
use App\Models\Alumno;
use App\Models\ComprobanteCuotaAlumno;
use App\Models\Cuota;
use App\Models\Pago;
use App\Models\PagoDetalle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\Escenarios;
use Tests\TestCase;

/**
 * Riesgos de dinero con Mercado Pago: cancelar con un pago en proceso, avisos sin pago
 * iniciado, pagos duplicados, devoluciones/contracargos y dos inicios seguidos.
 */
class CobroCuotasMercadoPagoRiesgosTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private User $juan;

    private Alumno $alumno;

    /** @var array<int, Cuota> */
    private array $cuotas = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('comprobantes');
        config([
            'chilinga.cobro' => ['alias' => 'cifra.jardin.pez', 'titular' => 'La Chilinga'],
            'services.mercadopago' => ['access_token' => 'TEST-token', 'webhook_secret' => null],
        ]);

        $persona = $this->persona('Juan Pérez');
        $this->juan = $this->usuario('Juan Pérez', $persona);
        foreach ([['Palomar', 18000], ['Saavedra', 20000]] as [$nombre, $monto]) {
            $sede = $this->sede($nombre);
            $bloque = $this->bloque($sede, "Bloque {$nombre}");
            $this->alumno = $this->inscribirAlumno($persona, $bloque);
            $this->cuotas[] = Cuota::query()->create([
                'bloque_id' => $bloque->id, 'alcance' => Cuota::ALCANCE_BLOQUE, 'nombre' => "Cuota {$nombre}",
                'año' => now()->year, 'mes' => now()->month, 'monto' => $monto, 'activo' => true,
            ]);
        }
    }

    /** Pago de MP iniciado (con preferencia) por la primera cuota. */
    private function iniciarConMercadoPago(): ComprobanteCuotaAlumno
    {
        $c = app(CobroCuotasService::class)->iniciar($this->juan, $this->alumno, [$this->cuotas[0]->id], 'mercadopago');
        $c->update(['mp_preference_id' => 'pref-1']);

        return $c;
    }

    /** @var array<string, mixed> */
    private array $pagoMp = [];

    /** @var list<array<string, mixed>>|null */
    private ?array $busquedaMp = [];

    private bool $fakeArmado = false;

    /**
     * Respuesta de Mercado Pago para el próximo aviso (los stubs de Http::fake se acumulan,
     * así que se arma una vez y lee siempre lo último que se cargó acá).
     *
     * @param  array<string, mixed>  $pago
     * @param  list<array<string, mixed>>|null  $busqueda  null = Mercado Pago no responde
     */
    private function fakePago(array $pago, ?array $busqueda = []): void
    {
        $this->pagoMp = $pago;
        $this->busquedaMp = $busqueda;
        if ($this->fakeArmado) {
            return;
        }
        $this->fakeArmado = true;
        Http::fake([
            'api.mercadopago.com/v1/payments/search*' => fn () => $this->busquedaMp === null ? Http::response(['message' => 'error'], 500) : Http::response(['results' => $this->busquedaMp]),
            'api.mercadopago.com/v1/payments/*' => fn () => Http::response($this->pagoMp + ['currency_id' => 'ARS', 'date_approved' => now()->toIso8601String()]),
        ]);
    }

    private function alertasA(string $prefijo): int
    {
        return DB::table('notificacion_envios')->where('canal', 'interna')->where('clave', 'like', 'interna:admin:'.$prefijo.'%')->count();
    }

    public function test_cancelar_sin_pagos_en_mercado_pago_lo_marca_cancelado_y_no_lo_borra(): void
    {
        $c = $this->iniciarConMercadoPago();
        $this->fakePago([], []);

        $this->actingAs($this->juan)->post(route('alumno.cuota.pago.cancelar', $c->referencia))->assertRedirect(route('alumno.cuota.pagar'));

        $this->assertSame(0, ComprobanteCuotaAlumno::query()->count());
        $guardado = ComprobanteCuotaAlumno::withTrashed()->findOrFail($c->id);
        $this->assertSame('cancelado', $guardado->estado);
        $this->assertTrue($guardado->trashed());
        $this->assertCount(1, $guardado->items);
        // Las cuotas vuelven a quedar para pagar.
        $this->assertNull(app(CobroCuotasService::class)->pendientes($this->alumno)->firstWhere('cuota_id', $this->cuotas[0]->id)['en_curso']);
    }

    public function test_no_cancela_si_mercado_pago_tiene_un_pago_en_proceso(): void
    {
        $c = $this->iniciarConMercadoPago();
        $this->fakePago([], [['id' => 900, 'status' => 'in_process', 'external_reference' => $c->referencia]]);

        $this->actingAs($this->juan)->from(route('alumno.cuota.pago', $c->referencia))
            ->post(route('alumno.cuota.pago.cancelar', $c->referencia))
            ->assertSessionHasErrors(['pago' => 'Tu pago está siendo procesado por Mercado Pago, así que no se puede cancelar. Cuando se acredite, las cuotas quedan registradas solas.']);

        $this->assertSame('esperando_pago', $c->fresh()->estado);
    }

    public function test_no_cancela_si_mercado_pago_ya_aprobo_y_lo_registra(): void
    {
        $c = $this->iniciarConMercadoPago();
        $this->fakePago(['id' => 901, 'status' => 'approved', 'external_reference' => $c->referencia, 'transaction_amount' => 18000],
            [['id' => 901, 'status' => 'approved', 'external_reference' => $c->referencia]]);

        $this->expectException(ValidationException::class);
        try {
            app(CobroCuotasService::class)->cancelar($c);
        } finally {
            $this->assertTrue($c->fresh()->estaPagado());
            $this->assertSame(1, PagoDetalle::query()->count());
        }
    }

    public function test_no_cancela_si_mercado_pago_no_responde(): void
    {
        $c = $this->iniciarConMercadoPago();
        $this->fakePago([], null);

        try {
            app(CobroCuotasService::class)->cancelar($c);
            $this->fail('Debió rechazar la cancelación.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('No pudimos confirmar con Mercado Pago', $e->errors()['pago'][0]);
        }
        $this->assertSame('esperando_pago', $c->fresh()->estado);
    }

    public function test_cancelar_dos_veces_la_segunda_se_rechaza(): void
    {
        $c = app(CobroCuotasService::class)->iniciar($this->juan, $this->alumno, [$this->cuotas[0]->id], 'transferencia');
        app(CobroCuotasService::class)->cancelar($c);

        $this->expectException(ValidationException::class);
        app(CobroCuotasService::class)->cancelar(ComprobanteCuotaAlumno::withTrashed()->findOrFail($c->id));
    }

    public function test_pago_aprobado_sin_pago_iniciado_alerta_a_administracion(): void
    {
        $this->admin();
        $this->fakePago(['id' => 950, 'status' => 'approved', 'external_reference' => 'CH-NOEXISTE', 'transaction_amount' => 5000]);

        $this->assertNull(app(CobroCuotasService::class)->procesarAvisoMercadoPago('950'));
        $this->assertSame(1, $this->alertasA('mp-sin-comprobante:950'));
        $this->assertSame(0, Pago::query()->count());
    }

    public function test_segundo_pago_distinto_por_la_misma_referencia_no_se_acredita_y_alerta(): void
    {
        $this->admin();
        $c = $this->iniciarConMercadoPago();
        $this->fakePago(['id' => 960, 'status' => 'approved', 'external_reference' => $c->referencia, 'transaction_amount' => 18000]);
        app(CobroCuotasService::class)->procesarAvisoMercadoPago('960');
        $this->assertTrue($c->fresh()->estaPagado());

        $this->fakePago(['id' => 961, 'status' => 'approved', 'external_reference' => $c->referencia, 'transaction_amount' => 18000]);
        app(CobroCuotasService::class)->procesarAvisoMercadoPago('961');
        app(CobroCuotasService::class)->procesarAvisoMercadoPago('961');

        $this->assertSame(1, Pago::query()->count());
        $this->assertSame(1, PagoDetalle::query()->count());
        $this->assertSame('960', $c->fresh()->mp_payment_id);
        $this->assertSame(1, $this->alertasA('mp-duplicado:961'));
    }

    public function test_devolucion_anula_el_pago_y_alerta_una_sola_vez(): void
    {
        $this->admin();
        $c = $this->iniciarConMercadoPago();
        $this->fakePago(['id' => 970, 'status' => 'approved', 'external_reference' => $c->referencia, 'transaction_amount' => 18000]);
        app(CobroCuotasService::class)->procesarAvisoMercadoPago('970');
        $pagoId = $c->fresh()->pago_id;
        $this->assertNotNull($pagoId);

        $this->fakePago(['id' => 970, 'status' => 'refunded', 'external_reference' => $c->referencia, 'transaction_amount' => 18000]);
        app(CobroCuotasService::class)->procesarAvisoMercadoPago('970');
        app(CobroCuotasService::class)->procesarAvisoMercadoPago('970');

        $pago = Pago::query()->findOrFail($pagoId);
        $this->assertTrue($pago->estaAnulado());
        $this->assertStringContainsString('Devolución/contracargo MP', (string) $pago->motivo_anulacion);
        $this->assertNull($pago->anulado_por);
        $c->refresh();
        $this->assertSame('devuelto', $c->estado);
        $this->assertNull($c->pago_id);
        $this->assertSame(1, $this->alertasA('mp-refunded:970'));

        // Un comprobante devuelto no se vuelve a aprobar a mano.
        $this->actingAs($this->admin('Otra admin'))->post(route('comprobantes-cuota-alumnos.aprobar-pago', $c->id));
        $this->assertSame(1, Pago::query()->count());
    }

    public function test_contracargo_tambien_anula(): void
    {
        $c = $this->iniciarConMercadoPago();
        $this->fakePago(['id' => 980, 'status' => 'approved', 'external_reference' => $c->referencia, 'transaction_amount' => 18000]);
        app(CobroCuotasService::class)->procesarAvisoMercadoPago('980');
        $this->fakePago(['id' => 980, 'status' => 'charged_back', 'external_reference' => $c->referencia, 'transaction_amount' => 18000]);
        app(CobroCuotasService::class)->procesarAvisoMercadoPago('980');

        $this->assertTrue(Pago::query()->firstOrFail()->estaAnulado());
        $this->assertSame('devuelto', $c->fresh()->estado);
    }

    public function test_pago_aprobado_sobre_un_pago_cancelado_no_se_acredita_y_alerta(): void
    {
        $this->admin();
        $c = app(CobroCuotasService::class)->iniciar($this->juan, $this->alumno, [$this->cuotas[0]->id], 'transferencia');
        app(CobroCuotasService::class)->cancelar($c);
        $this->fakePago(['id' => 990, 'status' => 'approved', 'external_reference' => $c->referencia, 'transaction_amount' => 18000]);

        app(CobroCuotasService::class)->procesarAvisoMercadoPago('990');

        $this->assertSame(0, Pago::query()->count());
        $this->assertSame(1, $this->alertasA('mp-cancelado:990'));
    }

    public function test_dos_inicios_seguidos_por_la_misma_cuota_crean_un_solo_pago(): void
    {
        $servicio = app(CobroCuotasService::class);
        $servicio->iniciar($this->juan, $this->alumno, [$this->cuotas[0]->id], 'transferencia');

        try {
            $servicio->iniciar($this->juan, $this->alumno->fresh(), [$this->cuotas[0]->id], 'transferencia');
            $this->fail('El segundo inicio debió rechazarse.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('ya tiene un pago en curso', $e->errors()['cuota_ids'][0]);
        }
        $this->assertSame(1, ComprobanteCuotaAlumno::query()->where('estado', 'esperando_pago')->count());
    }
}
