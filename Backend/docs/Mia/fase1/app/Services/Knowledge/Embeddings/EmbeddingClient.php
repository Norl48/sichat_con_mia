<?php
declare(strict_types=1);

namespace App\Services\Knowledge\Embeddings;

/**
 * Genera embeddings (vectores) de texto. Aislado en su propia interfaz para
 * poder cambiar de proveedor (OpenAI -> local) sin tocar indexacion ni busqueda.
 */
interface EmbeddingClient
{
    /**
     * Vectoriza uno o varios textos. El orden de salida corresponde al de entrada.
     *
     * @param array<int, string> $texts
     * @return array<int, array<int, float>>  un vector por texto
     */
    public function embed(array $texts): array;

    /** Nombre del modelo, para guardarlo junto al vector. */
    public function model(): string;
}
