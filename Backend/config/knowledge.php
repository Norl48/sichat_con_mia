<?php

return [
    /*
    | Implementacion de busqueda activa.
    |   'local'   -> MySQL + coseno en PHP (Fase 1)
    |   'central' -> servicio Postgres+pgvector por API (Fase 2, aun no implementado)
    */
    'driver' => env('KNOWLEDGE_DRIVER', 'local'),

    'embeddings' => [
        'provider' => env('KNOWLEDGE_EMBED_PROVIDER', 'openai'),
        'openai' => [
            'api_key' => env('OPENAI_API_KEY', ''),
            'model' => env('KNOWLEDGE_EMBED_MODEL', 'text-embedding-3-small'),
            'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        ],
    ],

    // Fase 2: endpoint del servicio central. Sin uso en Fase 1.
    'central' => [
        'base_url' => env('KNOWLEDGE_CENTRAL_URL', ''),
        'token' => env('KNOWLEDGE_CENTRAL_TOKEN', ''),
    ],
];
