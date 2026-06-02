<?php
declare(strict_types=1);

namespace App\Services\Whatsapp;

use App\Models\BotPhoneNumber;

/**
 * Fuente unica de credenciales de WhatsApp para los caminos que NO pasan por
 * un flujo (mensajeria de consultor/agente, plantillas, campanias,
 * verificacion del webhook).
 *
 * Resuelve desde el numero marcado como Principal en "Numeros de WhatsApp"
 * (BD) y cae al `.env` solo si no hay numero configurado: asi la pantalla
 * "Numeros de WhatsApp" es la fuente de verdad y el `.env` queda como red de
 * seguridad (cero-downtime).
 *
 * El path del bot FlowMaker NO usa esto: ese resuelve el numero por flujo via
 * WhatsAppSender::usingCredentials(). Este resolver es para todo lo demas.
 */
class WhatsAppCredentials
{
    private static ?BotPhoneNumber $cached = null;
    private static bool $resolved = false;

    /**
     * Memoizado por request: bajo PHP-FPM/CLI el estado estatico se destruye
     * al terminar cada request, asi que esto solo cachea dentro de un mismo
     * request (varias llamadas en HelpersChatController, etc.) sin riesgo de
     * dato viejo. Bajo un runtime persistente (Octane/Swoole) habria que
     * llamar flush() al inicio de cada request.
     */
    private static function primary(): ?BotPhoneNumber
    {
        if (self::$resolved) {
            return self::$cached;
        }
        try {
            self::$cached = BotPhoneNumber::primary();
        } catch (\Throwable $e) {
            self::$cached = null;
        }
        self::$resolved = true;

        return self::$cached;
    }

    /**
     * Invalida el numero memoizado. Llamar si el Principal cambia en el mismo
     * request, o por request bajo Octane/Swoole.
     */
    public static function flush(): void
    {
        self::$cached = null;
        self::$resolved = false;
    }

    public static function accessToken(): ?string
    {
        $token = self::primary()?->getAccessToken();

        return ($token !== null && $token !== '') ? $token : env('WHATSAPP_ACCESS_TOKEN');
    }

    public static function phoneId(): ?string
    {
        $value = self::primary()?->phone_number_id;

        return ($value !== null && $value !== '') ? $value : env('WHATSAPP_PHONE_ID');
    }

    public static function verifyToken(): ?string
    {
        $value = self::primary()?->verify_token;

        return ($value !== null && $value !== '') ? $value : env('WHATSAPP_VERIFY_TOKEN');
    }

    public static function businessAccountId(): ?string
    {
        $value = self::primary()?->whatsapp_business_account_id;

        return ($value !== null && $value !== '') ? $value : env('WHATSAPP_ACCOUNT_ID');
    }

    public static function appId(): ?string
    {
        $value = self::primary()?->app_id;

        return ($value !== null && $value !== '') ? $value : env('WHATSAPP_APP_ID');
    }

    public static function apiVersion(): string
    {
        $value = self::primary()?->api_version;

        return ($value !== null && $value !== '') ? $value : (env('WHATSAPP_API_VERSION') ?: 'v20.0');
    }
}
