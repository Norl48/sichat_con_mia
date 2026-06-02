<?php
declare(strict_types=1);

namespace App\Services\Surveys;

/**
 * Limpia el texto crudo de una respuesta de WhatsApp Flow.
 *
 * Meta envia valores como "2_Muy bueno?\n" con prefijos numericos, guiones,
 * signos de interrogacion y saltos. Esta limpieza permite agrupar respuestas
 * iguales en analytics (sin esto, "2_Bueno" y "Bueno" se cuentan como dos).
 *
 * Replica EXACTAMENTE las 5 transformaciones de
 * ReportesController::limpiarValor (privada, no se puede reusar tal cual).
 */
class SurveyValueCleaner
{
    public static function clean(mixed $value): string
    {
        if ($value === null) return '';
        if (is_array($value)) {
            $value = $value[0] ?? '';
        }
        $value = (string) $value;

        // Elimina prefijos como "2_"
        $value = preg_replace('/^\d+_/', '', $value);
        // Elimina guiones bajos
        $value = str_replace('_', '', $value);
        // Elimina saltos de linea y retornos de carro
        $value = str_replace(["\n", "\r"], '', $value);
        // Elimina emojis (fuera del BMP)
        $value = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $value);
        // Elimina cualquier signo de interrogacion
        $value = str_replace('?', '', $value);
        // Limpieza final de espacios
        return trim(preg_replace('/\s+/', ' ', $value));
    }

    /**
     * Normaliza para agrupar: aplica clean() + minusculas + sin acentos.
     * Permite que "Si", "sí", "SI" y "Sí" se cuenten juntos en analytics.
     */
    public static function normalize(string $value): string
    {
        $value = mb_strtolower(self::clean($value));
        return strtr($value, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ì' => 'i',
            'ò' => 'o', 'ù' => 'u',
        ]);
    }
}
