<?php
declare(strict_types=1);

namespace App\Services\Microsip;

/**
 * Resuelve la URL publica de la foto de un articulo Microsip, si existe.
 *
 * Convencion del panel admin de imagenes:
 *  - Archivo en `public/imagenesArticulos/{clave_sanitizada}.png`.
 *  - URL publica = APP_URL + `/imagenesArticulos/{archivo}`.
 *
 * Se sanitiza la clave para evitar problemas con caracteres no admitidos en
 * el filesystem / URL: cualquier char fuera de [A-Za-z0-9._-] se reemplaza
 * por `_` (misma regla que el panel para nombrar el archivo).
 *
 * Reusada por MostrarArticuloHandler (flujo por pasos) y por
 * AgentNodeHandler (tool 'mostrar_imagen_articulo' del agente IA).
 */
final class ArticuloImagen
{
    /**
     * URL publica del archivo `{clave}.png` si existe en disco; null si no.
     */
    public static function urlFor(string $clave): ?string
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', trim($clave));
        if ($safe === '') {
            return null;
        }
        $archivo = $safe . '.png';
        if (!file_exists(public_path('imagenesArticulos/' . $archivo))) {
            return null;
        }

        return rtrim((string) config('app.url'), '/') . '/imagenesArticulos/' . $archivo;
    }
}
