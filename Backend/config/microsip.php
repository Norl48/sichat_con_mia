<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Conexion al puente Backend_microsip
    |--------------------------------------------------------------------------
    |
    | URL_MICROSIP ya incluye el segmento /api (ej.
    | https://host/api). El MicrosipBotClient agrega rutas /bot/... encima.
    |
    | TOKEN_MICROSIP es el JWT que viaja en el header API-KEY. Lo valida el
    | middleware checkApiToken de Backend_microsip. Debe ser un JWT vigente
    | firmado con el secreto JWT de ese backend (no un valor placeholder).
    |
    */

    'url' => env('URL_MICROSIP'),
    'api_key' => env('TOKEN_MICROSIP'),

    // API Key que debe incluir la app C# en el header X-SICHAT-API-KEY
    // para acceder a los endpoints de autorizaciones.
    'autorizaciones_api_key' => env('SICHAT_MICROSIP_API_KEY'),

    // Nombre de la plantilla WhatsApp aprobada para notificar autorizaciones.
    // Dejar vacío para usar mensajes interactivos libres (requiere ventana 24h).
    // La plantilla debe tener: body con 4 variables + 2 botones Quick Reply.
    'plantilla_autorizacion' => env('SICHAT_MICROSIP_PLANTILLA', ''),

    // Autorizaciones: solicitudes PENDIENTE con mas de N minutos se marcan EXPIRADO.
    // Default 15 min — margen razonable para que el supervisor revise la evidencia.
    'autorizaciones_expiran_minutos' => env('SICHAT_MICROSIP_EXPIRAN_MINUTOS', 15),

    // Tamano maximo del screenshot enviado en base64 (en MB).
    'autorizaciones_max_screenshot_mb' => env('SICHAT_MICROSIP_MAX_SCREENSHOT_MB', 5),

    /*
    | Defaults para consultas de catalogo/precio que NO tienen contexto de
    | flujo (panel admin de imagenes, consultas sueltas). Los nodos del
    | FlowBuilder siguen configurandose por nodo; esto es solo para admin.
    */
    'catalogo' => [
        'cliente_id' => env('MICROSIP_CAT_CLIENTE_ID'),
        'almacen_id' => env('MICROSIP_CAT_ALMACEN_ID'),
        'sucursal_id' => env('MICROSIP_CAT_SUCURSAL_ID'),
        // Vendedor por defecto para pedidos del carrito admin (Microsip exige
        // vendedorId > 0). Los nodos del FlowBuilder lo resuelven por su cuenta.
        'vendedor_id' => env('MICROSIP_CAT_VENDEDOR_ID'),
        // Articulo que representa el costo de envio/flete; se agrega como
        // renglon del pedido cuando el carrito admin cobra envio.
        'envio_id' => env('MICROSIP_CAT_ENVIO_ID'),
    ],

    // Busqueda de imagenes de articulos en la web (SerpAPI / Google Images).
    'imagenes' => [
        'serpapi_key' => env('SERPAPI_KEY'),
    ],

    'sync' => [
        'enabled' => env('MICROSIP_SYNC_ENABLED', false),  // OFF por default, el usuario lo enciende
        'interval_minutes' => env('MICROSIP_SYNC_INTERVAL_MINUTES', 15),
        'articulos_page_size' => env('MICROSIP_SYNC_ARTICULOS_PAGE_SIZE', 500),
        'articulos_page_sleep_ms' => env('MICROSIP_SYNC_PAGE_SLEEP_MS', 200),
        'lock_ttl_seconds' => env('MICROSIP_SYNC_LOCK_TTL', 600),  // si un sync se cuelga, libera tras 10 min

        // Ventana para el sync incremental de entidades sin FECHA_HORA_ULT_MODIF
        // (claves y precio_lista): solo re-trae las de articulos tocados hace <= N min.
        'claves_sync_window_minutes' => env('MICROSIP_SYNC_CLAVES_WINDOW_MINUTES', 30),
    ],

    // Reintento automatico de documentos (pedido/remision/factura/venta) que
    // quedaron pendientes o con error en microsip_documentos.
    'retry' => [
        'enabled' => env('MICROSIP_RETRY_ENABLED', true),
        'interval_minutes' => env('MICROSIP_RETRY_INTERVAL_MINUTES', 10),
        'max_intentos' => env('MICROSIP_RETRY_MAX', 8),
        'batch' => env('MICROSIP_RETRY_BATCH', 25),
    ],
];
