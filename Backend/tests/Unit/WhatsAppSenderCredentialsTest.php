<?php

namespace Tests\Unit;

use App\Services\Whatsapp\WhatsAppSender;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Regresion del ruteo multi-numero (Prompt 10).
 *
 * Bloquea el comportamiento no obvio de WhatsAppSender::usingCredentials():
 * los metodos privados getToken()/getPhoneID() sobreescriben a los del
 * WhatsAppTrait, y la api_version reescribe el endpoint base. Si un refactor
 * rompe esto, los flujos enviarian con las credenciales/version equivocadas.
 *
 * Test puro (PHPUnit\TestCase): sin DB ni contenedor. phpunit.xml tiene la
 * conexion sqlite comentada, asi que un test con DB correria contra la BD
 * real de desarrollo; por eso aqui no se toca BD.
 */
class WhatsAppSenderCredentialsTest extends TestCase
{
    private const DEFAULT_BASE = 'https://graph.facebook.com/v20.0/';

    protected function tearDown(): void
    {
        // $facebookAPI es estatico: restaurarlo para no filtrar estado.
        WhatsAppSender::$facebookAPI = self::DEFAULT_BASE;
        parent::tearDown();
    }

    private function invokePrivate(WhatsAppSender $sender, string $method): mixed
    {
        $ref = new ReflectionMethod($sender, $method);
        $ref->setAccessible(true);

        return $ref->invoke($sender);
    }

    public function test_credenciales_override_se_aplican_sobre_el_trait(): void
    {
        $sender = new WhatsAppSender();
        $sender->usingCredentials('TOKEN_NUM_2', 'PHONE_ID_NUM_2', 'v19.0');

        $this->assertSame('TOKEN_NUM_2', $this->invokePrivate($sender, 'getToken'));
        $this->assertSame('PHONE_ID_NUM_2', $this->invokePrivate($sender, 'getPhoneID'));
        $this->assertSame('https://graph.facebook.com/v19.0/', WhatsAppSender::$facebookAPI);
    }

    public function test_api_version_se_normaliza_con_prefijo_v(): void
    {
        $sender = new WhatsAppSender();
        $sender->usingCredentials('T', 'P', '21.0');

        $this->assertSame('https://graph.facebook.com/v21.0/', WhatsAppSender::$facebookAPI);
    }

    public function test_reset_restaura_endpoint_por_defecto(): void
    {
        $sender = new WhatsAppSender();
        $sender->usingCredentials('T', 'P', 'v18.0');
        $this->assertSame('https://graph.facebook.com/v18.0/', WhatsAppSender::$facebookAPI);

        $sender->usingCredentials(null, null, null);
        $this->assertSame(self::DEFAULT_BASE, WhatsAppSender::$facebookAPI);
    }

    public function test_cadenas_vacias_no_cuentan_como_override(): void
    {
        $sender = new WhatsAppSender();
        $sender->usingCredentials('REAL_TOKEN', 'REAL_PID', 'v20.0');
        $sender->usingCredentials('', '', '');

        // '' no debe quedar como token/phone; getToken cae al fallback (env),
        // que en testing puede ser null: lo relevante es que NO sea ''.
        $this->assertNotSame('', $this->invokePrivate($sender, 'getToken'));
        $this->assertNotSame('', $this->invokePrivate($sender, 'getPhoneID'));
        $this->assertSame(self::DEFAULT_BASE, WhatsAppSender::$facebookAPI);
    }
}
