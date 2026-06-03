<?php
declare(strict_types=1);

namespace App\Services\Knowledge\Embeddings;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Embeddings via API de OpenAI. Por defecto text-embedding-3-small (1536 dims,
 * multilingue, economico). Hace lotes y reintenta ante errores transitorios.
 */
final class OpenAiEmbeddingClient implements EmbeddingClient
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'text-embedding-3-small',
        private readonly string $baseUrl = 'https://api.openai.com/v1',
        private readonly int $maxRetries = 3,
    ) {
        if ($this->apiKey === '') {
            throw new RuntimeException('OpenAiEmbeddingClient: falta OPENAI_API_KEY.');
        }
    }

    public function model(): string
    {
        return $this->model;
    }

    /**
     * @param array<int, string> $texts
     * @return array<int, array<int, float>>
     */
    public function embed(array $texts): array
    {
        if ($texts === []) {
            return [];
        }

        // La API acepta hasta ~2048 entradas por request; usamos lotes
        // conservadores para no pasarnos de tokens por request.
        $out = [];
        foreach (array_chunk($texts, 96) as $batch) {
            $out = array_merge($out, $this->embedBatch(array_values($batch)));
        }

        return $out;
    }

    /**
     * @param array<int, string> $batch
     * @return array<int, array<int, float>>
     */
    private function embedBatch(array $batch): array
    {
        $attempt = 0;
        do {
            $attempt++;
            $resp = Http::withToken($this->apiKey)
                ->timeout(60)
                ->acceptJson()
                ->post($this->baseUrl . '/embeddings', [
                    'model' => $this->model,
                    'input' => $batch,
                ]);

            if ($resp->successful()) {
                $data = $resp->json('data') ?? [];
                // La API garantiza el mismo orden via el campo 'index'.
                usort($data, static fn ($a, $b) => ($a['index'] ?? 0) <=> ($b['index'] ?? 0));

                return array_map(
                    static fn ($row) => array_map('floatval', $row['embedding'] ?? []),
                    $data,
                );
            }

            // 429/5xx: backoff y reintento. 4xx (salvo 429): aborta.
            $status = $resp->status();
            if ($status !== 429 && $status < 500) {
                throw new RuntimeException(
                    "OpenAI embeddings fallo ({$status}): " . $resp->body(),
                );
            }

            usleep((int) (250_000 * (2 ** ($attempt - 1)))); // 0.25s, 0.5s, 1s...
        } while ($attempt < $this->maxRetries);

        throw new RuntimeException('OpenAI embeddings: se agotaron los reintentos.');
    }
}
