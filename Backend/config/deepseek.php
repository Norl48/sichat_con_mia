<?php

return [
    'api_key' => env('DEEPSEEK_API_KEY'),
    'base_url' => env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com'),
    'default_model' => env('DEEPSEEK_DEFAULT_MODEL', 'deepseek-chat'),
    'timeout' => env('DEEPSEEK_TIMEOUT', 60),
    'max_retries' => env('DEEPSEEK_MAX_RETRIES', 2),
    'temperature' => [
        'flow_generation' => 0.3,
        'ai_message' => 0.7,
        'ai_classify' => 0.1,
        'ai_agent' => 0.3,
    ],
    'agent' => [
        // Tope anti-bucle: maximo de rondas de herramientas por turno.
        'max_tool_iters' => env('DEEPSEEK_AGENT_MAX_TOOL_ITERS', 6),
    ],
];
