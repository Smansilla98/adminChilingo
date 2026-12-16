<?php

namespace Tests\Feature;

use App\Domain\Finanzas\MercadoPagoClient;
use Tests\TestCase;

/** La firma de los avisos de Mercado Pago vence a los 10 minutos (evita reenvíos de avisos viejos). */
class MercadoPagoFirmaVigenciaTest extends TestCase
{
    private function firma(int|string $ts): string
    {
        return 'ts='.$ts.',v1='.hash_hmac('sha256', 'id:42;request-id:req-1;ts:'.$ts.';', 'secreto');
    }

    public function test_acepta_firma_reciente_en_segundos_o_milisegundos_y_rechaza_la_vieja(): void
    {
        config(['services.mercadopago.webhook_secret' => 'secreto']);
        $mp = app(MercadoPagoClient::class);
        $ahora = now()->getTimestamp();

        $this->assertTrue($mp->firmaValida($this->firma($ahora - 60), 'req-1', '42'));
        $this->assertTrue($mp->firmaValida($this->firma(($ahora - 60) * 1000), 'req-1', '42'));
        $this->assertFalse($mp->firmaValida($this->firma($ahora - 11 * 60), 'req-1', '42'));
        $this->assertFalse($mp->firmaValida($this->firma(($ahora - 11 * 60) * 1000), 'req-1', '42'));
        $this->assertFalse($mp->firmaValida($this->firma($ahora + 11 * 60), 'req-1', '42'));
        $this->assertFalse($mp->firmaValida($this->firma('abc'), 'req-1', '42'));
    }
}
