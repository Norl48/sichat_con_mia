<?php
declare(strict_types=1);

namespace App\Providers;

use App\Services\Ai\Agent\AgentToolRegistry;
use App\Services\Ai\Agent\Tools\BuscarEnAyudaTool;
use App\Services\Knowledge\Contracts\KnowledgeSearch;
use App\Services\Knowledge\Embeddings\EmbeddingClient;
use App\Services\Knowledge\Embeddings\OpenAiEmbeddingClient;
use App\Services\Knowledge\LocalKnowledgeSearch;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

/**
 * Cablea el subsistema de conocimiento.
 *
 * ESTE ES EL UNICO ARCHIVO QUE CAMBIA AL PASAR A FASE 2: cuando exista la
 * implementacion 'central' (Postgres+pgvector via API), se agrega su clase al
 * match de abajo. La tool y el flujo no se tocan.
 */
class KnowledgeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Cliente de embeddings.
        $this->app->singleton(EmbeddingClient::class, function () {
            $provider = config('knowledge.embeddings.provider', 'openai');

            return match ($provider) {
                'openai' => new OpenAiEmbeddingClient(
                    apiKey: (string) config('knowledge.embeddings.openai.api_key'),
                    model: (string) config('knowledge.embeddings.openai.model'),
                    baseUrl: (string) config('knowledge.embeddings.openai.base_url'),
                ),
                default => throw new RuntimeException("Embedding provider no soportado: {$provider}"),
            };
        });

        // Implementacion de busqueda segun driver.
        $this->app->singleton(KnowledgeSearch::class, function ($app) {
            $driver = config('knowledge.driver', 'local');

            return match ($driver) {
                'local' => new LocalKnowledgeSearch($app->make(EmbeddingClient::class)),
                // 'central' => new CentralKnowledgeSearch(...),  // Fase 2
                default => throw new RuntimeException("Knowledge driver no soportado: {$driver}"),
            };
        });
    }

    public function boot(): void
    {
        // Registrar la tool en el registry del agente, junto a las de Microsip.
        // Ajusta este bloque al lugar donde tu app construye el AgentToolRegistry
        // si no se resuelve por contenedor (ver INSTALL.md, paso 6).
        $this->app->resolving(AgentToolRegistry::class, function (AgentToolRegistry $registry, $app) {
            $registry->register($app->make(BuscarEnAyudaTool::class));
        });
    }
}
