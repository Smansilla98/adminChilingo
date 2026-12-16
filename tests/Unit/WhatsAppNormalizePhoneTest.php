<?php

namespace Tests\Unit;

use App\Services\WhatsAppService;
use PHPUnit\Framework\TestCase;

class WhatsAppNormalizePhoneTest extends TestCase
{
    public function test_movil_argentino_con_9(): void
    {
        $this->assertSame('+549111234567', WhatsAppService::normalizePhone('9111234567'));
        $this->assertSame('+5491112345678', WhatsAppService::normalizePhone('91112345678'));
        $this->assertSame('+5491112345678', WhatsAppService::normalizePhone('091112345678'));
        $this->assertSame('+5491112345678', WhatsAppService::normalizePhone('9 11 1234-5678'));
    }

    public function test_ya_internacional(): void
    {
        $this->assertSame('+5491112345678', WhatsAppService::normalizePhone('+5491112345678'));
        $this->assertSame('+5491112345678', WhatsAppService::normalizePhone('5491112345678'));
        $this->assertSame('+5491112345678', WhatsAppService::normalizePhone('whatsapp:+5491112345678'));
    }

    public function test_caba_con_15_y_011(): void
    {
        $this->assertSame('+5491112345678', WhatsAppService::normalizePhone('1512345678'));
        $this->assertSame('+5491112345678', WhatsAppService::normalizePhone('0111512345678'));
        $this->assertSame('+5491112345678', WhatsAppService::normalizePhone('011 15 1234-5678'));
    }

    public function test_011_sin_15_lleva_el_9(): void
    {
        $this->assertSame('+5491142345678', WhatsAppService::normalizePhone('01142345678'));
    }

    public function test_siempre_lleva_el_9_de_celular(): void
    {
        // Lo más común: celular cargado sin 15 ni 9.
        $this->assertSame('+5491123456789', WhatsAppService::normalizePhone('11 2345-6789'));
        $this->assertSame('+5491123456789', WhatsAppService::normalizePhone('+54 11 2345-6789'));
        $this->assertSame('+5491123456789', WhatsAppService::normalizePhone('541123456789'));
        $this->assertSame('+5492234567890', WhatsAppService::normalizePhone('223 456-7890'));
        $this->assertSame('+5493514567890', WhatsAppService::normalizePhone('(0351) 456-7890'));
    }

    public function test_interior_con_15(): void
    {
        $this->assertSame('+5492234567890', WhatsAppService::normalizePhone('0223 15 456-7890'));
        $this->assertSame('+5492234567890', WhatsAppService::normalizePhone('2234 15 567890'));
        $this->assertSame('+5493514567890', WhatsAppService::normalizePhone('351 15 456-7890'));
        $this->assertSame('+5491115345678', WhatsAppService::normalizePhone('11 15 1534-5678'));
    }

    public function test_sin_caracteristica_es_amba(): void
    {
        $this->assertSame('+5491123456789', WhatsAppService::normalizePhone('2345-6789'));
    }

    public function test_extranjero_se_respeta(): void
    {
        $this->assertSame('+59899123456', WhatsAppService::normalizePhone('+598 99 123 456'));
        $this->assertSame('+59899123456', WhatsAppService::normalizePhone('00598 99 123 456'));
    }

    public function test_enlace_wa_me(): void
    {
        $this->assertSame('https://wa.me/5491123456789?text=Hola%20che', WhatsAppService::enlace('11 2345-6789', 'Hola che'));
        $this->assertSame('https://wa.me/5491123456789', WhatsAppService::enlace('011 2345-6789'));
        $this->assertNull(WhatsAppService::enlace(null));
        $this->assertNull(WhatsAppService::enlace('123'));
    }

    public function test_vacio(): void
    {
        $this->assertSame('', WhatsAppService::normalizePhone(''));
        $this->assertSame('', WhatsAppService::normalizePhone('   '));
    }
}
