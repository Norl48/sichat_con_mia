<?php
declare(strict_types=1);

namespace App\Services\Pagos;

use App\Models\Config;
use MercadoPago\Client\Preference\PreferenceClient;
use MercadoPago\MercadoPagoConfig;

class MercadoPagoService
{
    public function __construct(?string $accessToken = null)
    {
        $token = $accessToken ?? $this->resolveAccessToken();
        MercadoPagoConfig::setAccessToken($token);
        if (app()->environment('local')) {
            MercadoPagoConfig::setRuntimeEnviroment(MercadoPagoConfig::LOCAL);
        }
    }

    /**
     * Crea una preferencia y devuelve preference_id + init_point (o sandbox_init_point
     * si el token es de pruebas, prefijo TEST-).
     *
     * $item esperado: ['title' => string, 'quantity' => int, 'unit_price' => float, 'currency_id' => 'MXN'].
     * $params soporta 'reference_id' (se manda como external_reference) y cualquier
     * otra cosa que quieras ver en metadata del pago.
     */
    public function createPreferenceWithId(array $item, array $params = []): array
    {
        $client = new PreferenceClient();

        $preference = $client->create([
            'items' => [$item],
            'metadata' => $params,
            'external_reference' => $params['reference_id'] ?? null,
            'notification_url' => $this->webhookUrl(),
            'back_urls' => [
                'success' => url('/'),
                'failure' => url('/'),
                'pending' => url('/'),
            ],
        ]);

        $isSandbox = str_starts_with((string) $this->resolveAccessToken(), 'TEST-');

        return [
            'preference_id' => $preference->id,
            'init_point' => $isSandbox ? $preference->sandbox_init_point : $preference->init_point,
        ];
    }

    private function resolveAccessToken(): string
    {
        $row = Config::where('key', 'mercado_access_token')->first();
        return $row?->value ? trim((string) $row->value) : '';
    }

    /**
     * URL donde Mercado Pago notifica los pagos.
     * Se puede sobreescribir con MERCADOPAGO_WEBHOOK_URL en .env,
     * util para tuneles de prueba (ngrok, Cloudflare Tunnel, etc.).
     */
    private function webhookUrl(): string
    {
        $override = trim((string) (env('MERCADOPAGO_WEBHOOK_URL', '') ?? ''));
        if ($override !== '') {
            return rtrim($override, '/') . '/webhook/mercadopago';
        }
        return url('/webhook/mercadopago');
    }
}
