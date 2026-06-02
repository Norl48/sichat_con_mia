<?php
declare(strict_types=1);

namespace App\Services\Microsip\Search;

/**
 * Normaliza un termino libre del cliente para la busqueda de articulos del
 * connector (Microsip busca por subcadena, asi que conviene quitar muletillas
 * y singularizar).
 *
 * Estrategia (orden de clausulas que prueba searchArticulos hasta encontrar):
 *  1) NOMBRE con los tokens normalizados (searchTerms = AND si son varios;
 *     search simple si solo hay uno).
 *  2) CLAVE por token (las claves de Microsip suelen ser semanticas/
 *     abreviaturas y se buscan como prefijo). Util cuando el NOMBRE no
 *     coincide con como lo dice el cliente.
 *  3) Solo si la frase no produjo ningun token util (puro filler/chars
 *     cortos), se intenta NOMBRE con el texto crudo como ultimo recurso.
 *
 * Generico para cualquier giro/cliente: NO se hardcodea vocabulario de
 * dominio. La traduccion entre el habla del cliente y el catalogo (idioma,
 * sinonimos, marcas) la maneja el LLM. La persona del nodo (payload.prompt)
 * es donde cada tenant agrega su jerga si la necesita.
 *
 * Pendiente (deuda marcada, no se toca aqui): que BuscarArticuloHandler
 * delegue en esta clase para tener una sola implementacion.
 */
final class ArticuloSearch
{
    private const FILLERS = [
        'busco', 'buscar', 'tienes', 'tiene', 'quiero', 'necesito', 'ocupo',
        'hay', 'dame', 'algun', 'alguna', 'el', 'la', 'los', 'las', 'un',
        'una', 'unos', 'unas', 'de', 'del', 'con', 'para', 'me', 'que',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function clauses(string $term): array
    {
        $raw = trim($term);
        if ($raw === '') {
            return [];
        }

        $tokens = self::tokenize($raw);

        $clauses = [];

        if ($tokens !== []) {
            $clauses[] = count($tokens) === 1
                ? ['search' => $tokens[0]]
                : ['searchTerms' => array_values($tokens)];
        }

        // Fallback por CLAVE: las claves de Microsip son abreviaturas
        // semanticas (BEIS, GOLF, UNI...) y se buscan como prefijo
        // (V_CUALQUIER_POS='N'). Util cuando el NOMBRE no coincide con
        // como lo dice el cliente.
        foreach ($tokens as $token) {
            if (mb_strlen($token) >= 3) {
                $clauses[] = ['campoBusqueda' => 'CLAVE', 'search' => $token];
            }
        }

        // Ultimo recurso: si no hubo tokens utiles (todo era muletilla o
        // chars cortos), se prueba con el texto crudo. NO se usa cuando si
        // hay tokens: la doc del connector desaconseja `search` de la frase
        // completa como sustituto de `searchTerms`.
        if ($tokens === [] && $clauses === []) {
            $clauses[] = ['search' => $raw];
        }

        return $clauses;
    }

    /**
     * @return array<int, string>
     */
    public static function tokenize(string $term): array
    {
        $clean = self::stripAccents(mb_strtolower(trim($term)));
        $clean = (string) preg_replace('/[^a-z0-9 ]+/', ' ', $clean);

        $tokens = [];
        foreach (preg_split('/\s+/', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (mb_strlen($word) < 2 || in_array($word, self::FILLERS, true)) {
                continue;
            }
            $tokens[] = self::singularize($word);
        }

        return array_values(array_unique($tokens));
    }

    private static function singularize(string $word): string
    {
        if (mb_strlen($word) >= 5 && str_ends_with($word, 'es')) {
            return mb_substr($word, 0, -2);
        }
        if (mb_strlen($word) >= 4 && str_ends_with($word, 's')) {
            return mb_substr($word, 0, -1);
        }

        return $word;
    }

    private static function stripAccents(string $value): string
    {
        return strtr($value, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ü' => 'u', 'ñ' => 'n',
        ]);
    }
}
