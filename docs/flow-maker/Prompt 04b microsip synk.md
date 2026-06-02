# PROMPT 4b — Cliente HTTP, comando `microsip:sync`, servicios en vivo y scheduler

> **Cómo usar:** Sesión NUEVA de Claude Code en VSCode, workspace en `Sichat-vue`. **Todo el trabajo es en `Backend/`** — `Backend_microsip` ya quedó listo en Prompt 4a, no lo toques.

---

## Pre-requisitos

- ✅ Prompts 1, 2, 3 ejecutados y validados
- ✅ Prompt 4a completado — los 9 endpoints `/api/bot/*` en `Backend_microsip` responden correctamente
- ✅ Hay un endpoint corriendo de `Backend_microsip` accesible desde `Backend` (URL conocida)
- ✅ El método de auth entre los dos backends está documentado en `00-analisis.md` §3 (header `API-KEY` con JWT, confirmado en Prompt 4a)
- ✅ Las tablas `microsip_*` y `microsip_sync_log` existen (Prompt 1) — confirmado con `php artisan migrate:status`

---

## Contexto

Ya tenemos:
- Endpoints en `Backend_microsip` que sirven catálogo + precios + clientes desde Firebird
- Tablas vacías `microsip_grupos_lineas`, `microsip_lineas_articulos`, `microsip_articulos`, `microsip_claves_articulos`, `microsip_precios_empresa`, `microsip_precios_lista` esperando datos

Nos falta:
1. **Cliente HTTP** que llame esos endpoints desde Sichat con auth, retries y manejo de errores
2. **Servicios de sync** (uno por entidad cacheable) que llenan/actualizan las tablas locales
3. **Servicios en vivo** para lo que NO se cachea: precio por cliente, precio con impuestos, búsqueda de cliente
4. **Comando `php artisan microsip:sync`** que orquesta los syncs
5. **Scheduler** que corre el comando automáticamente cada X minutos

**Principios de diseño:**

- **Cache vs en vivo**: catálogo + claves + precio de lista → cache local; precio por cliente + impuestos + identificación de cliente → en vivo siempre.
- **Idempotencia**: ejecutar el comando dos veces seguidas no rompe nada. Usa upserts.
- **Resiliencia**: si `Backend_microsip` no responde (PC del cliente apagada/sin red), el sync falla con log pero NO rompe Sichat. El bot puede operar con cache stale; si necesita algo en vivo y el puente está caído, devuelve error controlado al usuario.
- **Observabilidad**: cada sync queda registrado en `microsip_sync_log` con timestamps, conteos, errores. Sin eso, debug en producción es a ciegas.
- **Locking**: dos syncs paralelos sobre la misma entidad pueden romper el cache. Usar `Cache::lock` para serializar.

---

## REGLAS CRÍTICAS

### Lo que SÍ haces

✅ Lees `00-analisis.md` §3 (conexión a Microsip) para confirmar la variable env del URL y método de auth — usa los mismos nombres exactos que ya están en uso.
✅ Lees `Backend/app/Http/Controllers/MicrosipController.php` para ver cómo Sichat hoy consume `Backend_microsip` — reusa ese patrón de cliente HTTP (probablemente `Http::` de Laravel).
✅ Usas el facade `Http::` de Laravel HTTP Client, no Guzzle directo.
✅ Cada llamada al puente tiene timeout explícito (15s para sync, 5s para llamadas en vivo durante una conversación).
✅ Logging con contexto: cada error de red incluye el endpoint, params, status, body de respuesta truncado.
✅ Sigues la convención de namespacing PSR-4 del proyecto.

### Lo que NO haces

❌ **No toques `Backend_microsip`** — el puente está validado y congelado en este prompt.
❌ **No corras el sync automáticamente** — solo créalo. El usuario lo dispara manualmente la primera vez con `php artisan microsip:sync --full` para validar paso a paso.
❌ **No agregues `--force` ni opciones destructivas** sin confirmación interactiva.
❌ **No metas paquetes nuevos** (Guzzle ya viene con Laravel; no necesitas nada más).
❌ **No actives el scheduler real** todavía. Se registra en `Kernel.php` pero comentado o detrás de un `if (env('MICROSIP_SYNC_ENABLED'))`. El usuario lo enciende cuando confirme que todo funciona.
❌ **No escribas tests** todavía.
❌ **No reescribas `MicrosipController.php` existente** — solo léelo para entender patrones. Si ves algo que mejorarías, anótalo y sigue.

---

## Fase 0 — Pre-flight

1. Leer `Backend/app/Http/Controllers/MicrosipController.php` completo — ver cómo se llaman hoy los endpoints viejos (`/almacenes`, `/articulos`, etc.) y qué método de auth se usa.
2. Buscar la variable env que apunta a Backend_microsip:
   ```bash
   grep -rn "URL_MICROSIP\|MICROSIP_URL\|backend_microsip" Backend/.env* Backend/config Backend/app 2>/dev/null | head -10
   ```
   Anota el nombre exacto. **Reusa ese nombre**, no inventes uno nuevo.

3. Buscar la variable env del token/API-KEY:
   ```bash
   grep -rn "API-KEY\|API_KEY\|MICROSIP_TOKEN" Backend/.env* Backend/config Backend/app 2>/dev/null | head -10
   ```

4. Confirmar que las tablas existen:
   ```bash
   cd Backend && php artisan tinker --execute="echo Schema::hasTable('microsip_articulos') ? 'OK' : 'FAIL'; echo PHP_EOL;"
   ```

5. Tomar nota del formato de respuesta de Backend_microsip (envelope `{status, message, dataset}` confirmado en Prompt 4a) — el cliente HTTP va a desenvolver el dataset.

Si algo de lo anterior falla, detente y reporta.

---

## Fase 1 — Cliente HTTP `MicrosipBotClient`

Crea `Backend/app/Services/Microsip/MicrosipBotClient.php`:

```php
<?php
declare(strict_types=1);

namespace App\Services\Microsip;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Services\Microsip\Exceptions\MicrosipBridgeException;
use App\Services\Microsip\Exceptions\MicrosipBridgeUnavailableException;

/**
 * Cliente HTTP para los endpoints /api/bot/* de Backend_microsip.
 *
 * Conecta a la instancia local de Microsip a través del puente PHP.
 * Variables env requeridas: [URL exacta detectada en Fase 0] y [API-KEY exacta].
 */
class MicrosipBotClient
{
    private const TIMEOUT_SYNC = 15;       // segundos para llamadas de sync
    private const TIMEOUT_LIVE = 5;        // segundos para llamadas en vivo durante conversación
    private const RETRY_TIMES = 2;
    private const RETRY_DELAY_MS = 500;

    public function __construct(
        private string $baseUrl,
        private string $apiKey,
    ) {}

    /**
     * Factory que arma el cliente desde config.
     * En el ServiceProvider se hace: $this->app->singleton(MicrosipBotClient::class, fn() => MicrosipBotClient::fromConfig());
     */
    public static function fromConfig(): self
    {
        $url = config('microsip.url') ?? env('URL_MICROSIP'); // usar nombre exacto detectado
        $key = config('microsip.api_key') ?? env('MICROSIP_API_KEY'); // usar nombre exacto detectado

        if (empty($url) || empty($key)) {
            throw new MicrosipBridgeException('MicrosipBotClient mal configurado: falta URL o API-KEY en env');
        }

        return new self(rtrim($url, '/'), $key);
    }

    // --- Endpoints ---

    public function gruposLineas(?string $modifiedSince = null): array
    {
        return $this->getDataset('/api/bot/grupos_lineas', array_filter([
            'modified_since' => $modifiedSince,
        ]), self::TIMEOUT_SYNC);
    }

    public function lineasArticulos(?int $grupoId = null, ?string $modifiedSince = null): array
    {
        return $this->getDataset('/api/bot/lineas_articulos', array_filter([
            'grupo_id' => $grupoId,
            'modified_since' => $modifiedSince,
        ]), self::TIMEOUT_SYNC);
    }

    public function articulosSync(?int $lineaId = null, ?string $modifiedSince = null, int $limit = 500, int $offset = 0): array
    {
        return $this->getDataset('/api/bot/articulos_sync', array_filter([
            'linea_id' => $lineaId,
            'modified_since' => $modifiedSince,
            'limit' => $limit,
            'offset' => $offset,
        ]), self::TIMEOUT_SYNC);
    }

    public function clavesArticulos(?int $articuloId = null, ?string $clave = null, ?array $articuloIds = null): array
    {
        $params = array_filter([
            'articulo_id' => $articuloId,
            'clave' => $clave,
        ]);
        if (!empty($articuloIds)) {
            $params['articulo_ids'] = implode(',', array_map('intval', $articuloIds));
        }
        return $this->getDataset('/api/bot/claves_articulos', $params, self::TIMEOUT_SYNC);
    }

    public function preciosEmpresa(): array
    {
        return $this->getDataset('/api/bot/precios_empresa', [], self::TIMEOUT_SYNC);
    }

    public function precioArticuloCliente(int $clienteId, int $articuloId, ?string $fechaVenta = null, int $sucursalId = 0): array
    {
        return $this->getDataset('/api/bot/precio_articulo_cliente', array_filter([
            'cliente_id' => $clienteId,
            'articulo_id' => $articuloId,
            'fecha_venta' => $fechaVenta,
            'sucursal_id' => $sucursalId,
        ]), self::TIMEOUT_LIVE);
    }

    public function precioConImpuestos(int $articuloId, float $precio, string $operacion = 'P', array $options = []): array
    {
        $params = array_merge([
            'articulo_id' => $articuloId,
            'precio' => $precio,
            'operacion' => $operacion,
            'cargar_sun' => 'S',
            'sucursal_id' => 0,
        ], $options);
        return $this->getDataset('/api/bot/precio_con_impuestos', $params, self::TIMEOUT_LIVE);
    }

    public function precioLista(int $articuloId): array
    {
        return $this->getDataset('/api/bot/precio_lista', ['articulo_id' => $articuloId], self::TIMEOUT_LIVE);
    }

    public function precioListaBatch(array $articuloIds): array
    {
        return $this->getDataset('/api/bot/precio_lista', [
            'articulo_ids' => implode(',', array_map('intval', $articuloIds)),
        ], self::TIMEOUT_SYNC);
    }

    public function clientesBuscarPorTelefono(string $telefono): array
    {
        return $this->getDataset('/api/bot/clientes/buscar', ['telefono' => $telefono], self::TIMEOUT_LIVE);
    }

    public function clientesBuscarPorRfc(string $rfc): array
    {
        return $this->getDataset('/api/bot/clientes/buscar', ['rfc' => $rfc], self::TIMEOUT_LIVE);
    }

    // --- Helpers privados ---

    private function getDataset(string $path, array $params, int $timeout): array
    {
        $response = $this->client($timeout)->get($this->baseUrl . $path, $params);

        if ($response->failed()) {
            $this->throwAppropriate($response, $path);
        }

        $json = $response->json();

        // Envelope del proyecto: { status, message, dataset }
        if (!is_array($json) || !array_key_exists('dataset', $json)) {
            throw new MicrosipBridgeException(
                "Respuesta inválida de {$path}: falta 'dataset' en el envelope",
                ['response' => $json]
            );
        }

        // El dataset interno tiene { data, count, took_ms, ... }
        $dataset = $json['dataset'];
        if (!is_array($dataset)) {
            throw new MicrosipBridgeException("dataset no es array en {$path}");
        }

        return $dataset;
    }

    private function client(int $timeout): PendingRequest
    {
        return Http::withHeaders([
                'API-KEY' => $this->apiKey, // o el header exacto detectado en Fase 0
                'Accept' => 'application/json',
            ])
            ->timeout($timeout)
            ->retry(self::RETRY_TIMES, self::RETRY_DELAY_MS, function ($exception) {
                // Reintentar solo en errores de red o 5xx — no en 4xx (que son problemas de input)
                return $exception instanceof \Illuminate\Http\Client\ConnectionException
                    || ($exception instanceof \Illuminate\Http\Client\RequestException
                        && $exception->response?->status() >= 500);
            }, throw: false);
    }

    private function throwAppropriate(\Illuminate\Http\Client\Response $response, string $path): never
    {
        $status = $response->status();
        $bodyTrunc = mb_substr((string) $response->body(), 0, 500);

        Log::error('MicrosipBotClient request failed', [
            'path' => $path,
            'status' => $status,
            'body' => $bodyTrunc,
        ]);

        if ($status === 0 || $status >= 500) {
            throw new MicrosipBridgeUnavailableException(
                "Puente Microsip no disponible (status {$status}) en {$path}",
                ['response_excerpt' => $bodyTrunc]
            );
        }

        throw new MicrosipBridgeException(
            "Puente Microsip respondió error {$status} en {$path}",
            ['response_excerpt' => $bodyTrunc]
        );
    }
}
```

### Excepciones

Crea estas dos en `Backend/app/Services/Microsip/Exceptions/`:

**`MicrosipBridgeException.php`** — error genérico del puente. Extiende `\RuntimeException`. Constructor `(string $message, array $context = [], ?\Throwable $previous = null)` con un método `context(): array`.

**`MicrosipBridgeUnavailableException.php`** — extiende `MicrosipBridgeException`. Se lanza cuando el puente está caído (timeout, 5xx, connection refused). El bot debe atrapar esta específicamente para degradar gracefully ("nuestro sistema está temporalmente sin conexión a inventario").

### Config

Crea `Backend/config/microsip.php`:

```php
<?php

return [
    'url' => env('URL_MICROSIP'),
    'api_key' => env('MICROSIP_API_KEY'),

    'sync' => [
        'enabled' => env('MICROSIP_SYNC_ENABLED', false),  // OFF por default, el usuario lo enciende
        'interval_minutes' => env('MICROSIP_SYNC_INTERVAL_MINUTES', 15),
        'articulos_page_size' => env('MICROSIP_SYNC_ARTICULOS_PAGE_SIZE', 500),
        'articulos_page_sleep_ms' => env('MICROSIP_SYNC_PAGE_SLEEP_MS', 200),
        'lock_ttl_seconds' => env('MICROSIP_SYNC_LOCK_TTL', 600),  // si un sync se cuelga, libera después de 10 min
    ],
];
```

**Importante:** usar `env()` SOLO en este archivo de config (no en código). Los nombres exactos de las variables env los confirmas en Fase 0; si la URL ya existe con otro nombre, **usa ese nombre** en el `env()` aquí.

Si el `.env.example` existe, agrega las variables nuevas ahí también (con valores placeholder, no reales).

---

## Fase 2 — Servicios de sync

Crea la base abstracta y 6 servicios concretos en `Backend/app/Services/Microsip/Sync/`:

### 2.1 — `BaseEntitySync.php` (abstract)

```php
<?php
declare(strict_types=1);

namespace App\Services\Microsip\Sync;

use App\Models\Microsip\MicrosipSyncLog;
use App\Services\Microsip\MicrosipBotClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

abstract class BaseEntitySync
{
    public function __construct(
        protected MicrosipBotClient $client,
    ) {}

    /**
     * Nombre de la entidad (para el sync log). Ej: 'grupos_lineas', 'articulos'.
     */
    abstract public function entityName(): string;

    /**
     * Ejecuta un sync incremental (desde el último cursor).
     */
    abstract public function runIncremental(): MicrosipSyncLog;

    /**
     * Ejecuta un sync completo (truncate cache + traer todo).
     */
    abstract public function runFull(): MicrosipSyncLog;

    /**
     * Devuelve el último FECHA_HORA_ULT_MODIF procesado con éxito,
     * leído del último sync log exitoso. null = primera vez.
     */
    protected function getLastCursor(): ?string
    {
        $lastSuccess = MicrosipSyncLog::query()
            ->where('entity', $this->entityName())
            ->where('status', MicrosipSyncLog::STATUS_SUCCESS)
            ->orderByDesc('finished_at')
            ->first();

        return $lastSuccess?->cursor['last_fecha_hora_ult_modif'] ?? null;
    }

    /**
     * Encapsula la ejecución: abre log, adquiere lock, corre $work, cierra log.
     */
    protected function execute(string $mode, \Closure $work): MicrosipSyncLog
    {
        $log = MicrosipSyncLog::create([
            'entity' => $this->entityName(),
            'mode' => $mode,
            'started_at' => now(),
            'status' => MicrosipSyncLog::STATUS_RUNNING,
        ]);

        $lockKey = "microsip:sync:{$this->entityName()}";
        $lockTtl = config('microsip.sync.lock_ttl_seconds');
        $lock = Cache::lock($lockKey, $lockTtl);

        try {
            if (!$lock->get()) {
                throw new \RuntimeException("Ya hay un sync corriendo para {$this->entityName()} (lock activo)");
            }

            $stats = $work($log);

            $log->update([
                'finished_at' => now(),
                'status' => MicrosipSyncLog::STATUS_SUCCESS,
                'records_processed' => $stats['processed'] ?? 0,
                'records_created' => $stats['created'] ?? 0,
                'records_updated' => $stats['updated'] ?? 0,
                'records_deleted' => $stats['deleted'] ?? 0,
                'cursor' => $stats['cursor'] ?? null,
            ]);
        } catch (\Throwable $e) {
            Log::error("Microsip sync {$this->entityName()} failed", [
                'mode' => $mode,
                'error' => $e->getMessage(),
                'trace' => mb_substr($e->getTraceAsString(), 0, 2000),
            ]);
            $log->update([
                'finished_at' => now(),
                'status' => MicrosipSyncLog::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            optional($lock)->release();
        }

        return $log->fresh();
    }
}
```

### 2.2 — `GruposLineasSync.php`

```php
class GruposLineasSync extends BaseEntitySync
{
    public function entityName(): string { return 'grupos_lineas'; }

    public function runFull(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_FULL, function ($log) {
            DB::table('microsip_grupos_lineas')->truncate();
            return $this->sync(null);
        });
    }

    public function runIncremental(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_INCREMENTAL, function ($log) {
            $cursor = $this->getLastCursor();
            return $this->sync($cursor);
        });
    }

    private function sync(?string $modifiedSince): array
    {
        $dataset = $this->client->gruposLineas($modifiedSince);
        $rows = $dataset['data'] ?? [];
        $created = 0; $updated = 0;
        $maxModif = $modifiedSince;

        foreach ($rows as $row) {
            $existing = \App\Models\Microsip\MicrosipGrupoLinea::where('grupo_linea_id', $row['grupo_linea_id'])->first();
            $payload = [
                'grupo_linea_id' => $row['grupo_linea_id'],
                'nombre' => $row['nombre'],
                'es_predet' => ($row['es_predet'] ?? 'N') === 'S',
                'oculto' => ($row['oculto'] ?? 'N') === 'S',
                'fecha_hora_ult_modif' => $row['fecha_hora_ult_modif'] ?? null,
                'synced_at' => now(),
            ];

            if ($existing) {
                $existing->update($payload);
                $updated++;
            } else {
                \App\Models\Microsip\MicrosipGrupoLinea::create($payload);
                $created++;
            }

            if (!empty($row['fecha_hora_ult_modif']) && (!$maxModif || $row['fecha_hora_ult_modif'] > $maxModif)) {
                $maxModif = $row['fecha_hora_ult_modif'];
            }
        }

        return [
            'processed' => count($rows),
            'created' => $created,
            'updated' => $updated,
            'cursor' => ['last_fecha_hora_ult_modif' => $maxModif],
        ];
    }
}
```

### 2.3 — `LineasArticulosSync.php`

Mismo patrón que el anterior. Endpoint: `lineasArticulos(null, $modifiedSince)`. Modelo: `MicrosipLineaArticulo`.

### 2.4 — `ArticulosSync.php`

**Más complejo** porque pagina:

```php
class ArticulosSync extends BaseEntitySync
{
    public function entityName(): string { return 'articulos'; }

    public function runFull(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_FULL, function ($log) {
            DB::table('microsip_articulos')->truncate();
            return $this->syncPaginated(null);
        });
    }

    public function runIncremental(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_INCREMENTAL, function ($log) {
            $cursor = $this->getLastCursor();
            return $this->syncPaginated($cursor);
        });
    }

    private function syncPaginated(?string $modifiedSince): array
    {
        $pageSize = config('microsip.sync.articulos_page_size');
        $sleepMs = config('microsip.sync.articulos_page_sleep_ms');
        $offset = 0;
        $totalProcessed = 0; $totalCreated = 0; $totalUpdated = 0;
        $maxModif = $modifiedSince;

        while (true) {
            $dataset = $this->client->articulosSync(null, $modifiedSince, $pageSize, $offset);
            $rows = $dataset['data'] ?? [];

            if (empty($rows)) break;

            foreach ($rows as $row) {
                $existing = \App\Models\Microsip\MicrosipArticulo::where('articulo_id', $row['articulo_id'])->first();
                $payload = [
                    'articulo_id' => $row['articulo_id'],
                    'linea_articulo_id' => $row['linea_articulo_id'] ?? null,
                    'nombre' => $row['nombre'],
                    'unidad_venta' => $row['unidad_venta'] ?? null,
                    'estatus' => $row['estatus'] ?? 'A',
                    'notas_ventas' => $row['notas_ventas'] ?? null,
                    'imprimir_notas_ventas' => ($row['imprimir_notas_ventas'] ?? 'N') === 'S',
                    'es_precio_variable' => ($row['es_precio_variable'] ?? 'N') === 'S',
                    'es_almacenable' => ($row['es_almacenable'] ?? 'S') === 'S',
                    'es_juego' => ($row['es_juego'] ?? 'N') === 'S',
                    'seguimiento' => $row['seguimiento'] ?? 'N',
                    'fecha_hora_ult_modif' => $row['fecha_hora_ult_modif'] ?? null,
                    'synced_at' => now(),
                ];

                if ($existing) { $existing->update($payload); $totalUpdated++; }
                else { \App\Models\Microsip\MicrosipArticulo::create($payload); $totalCreated++; }

                if (!empty($row['fecha_hora_ult_modif']) && (!$maxModif || $row['fecha_hora_ult_modif'] > $maxModif)) {
                    $maxModif = $row['fecha_hora_ult_modif'];
                }
            }

            $totalProcessed += count($rows);

            if (count($rows) < $pageSize) break; // última página

            $offset += $pageSize;
            usleep($sleepMs * 1000); // sleep entre páginas para no saturar
        }

        return [
            'processed' => $totalProcessed,
            'created' => $totalCreated,
            'updated' => $totalUpdated,
            'cursor' => ['last_fecha_hora_ult_modif' => $maxModif],
        ];
    }
}
```

### 2.5 — `ClavesArticulosSync.php`

> **Particularidad importante:** `CLAVES_ARTICULOS` no tiene `FECHA_HORA_ULT_MODIF`. El sync incremental va de la mano del de artículos: tras sincronizar artículos modificados, **rescatamos sus claves**.

```php
class ClavesArticulosSync extends BaseEntitySync
{
    public function entityName(): string { return 'claves_articulos'; }

    public function runFull(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_FULL, function ($log) {
            DB::table('microsip_claves_articulos')->truncate();
            // Para full: traer claves de TODOS los artículos en chunks
            return $this->syncByArticleChunks(
                \App\Models\Microsip\MicrosipArticulo::query()->pluck('articulo_id')->toArray()
            );
        });
    }

    public function runIncremental(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_INCREMENTAL, function ($log) {
            // Traer claves solo de artículos sincronizados en los últimos X minutos (los recién tocados)
            $sinceMinutes = config('microsip.sync.claves_sync_window_minutes', 30);
            $articuloIds = \App\Models\Microsip\MicrosipArticulo::query()
                ->where('synced_at', '>=', now()->subMinutes($sinceMinutes))
                ->pluck('articulo_id')
                ->toArray();

            if (empty($articuloIds)) {
                return ['processed' => 0, 'created' => 0, 'updated' => 0, 'cursor' => null];
            }

            return $this->syncByArticleChunks($articuloIds);
        });
    }

    private function syncByArticleChunks(array $articuloIds): array
    {
        $chunks = array_chunk($articuloIds, 100); // 100 IDs por llamada
        $totalProcessed = 0; $totalCreated = 0; $totalUpdated = 0;

        foreach ($chunks as $chunk) {
            $dataset = $this->client->clavesArticulos(null, null, $chunk);
            $rows = $dataset['data'] ?? [];

            foreach ($rows as $row) {
                $existing = \App\Models\Microsip\MicrosipClaveArticulo::where('clave_articulo_id', $row['clave_articulo_id'])->first();
                $payload = [
                    'clave_articulo_id' => $row['clave_articulo_id'],
                    'clave_articulo' => $row['clave_articulo'],
                    'articulo_id' => $row['articulo_id'],
                    'rol_clave_art_id' => $row['rol_clave_art_id'] ?? null,
                    'contenido_empaque' => $row['contenido_empaque'] ?? null,
                    'synced_at' => now(),
                ];
                if ($existing) { $existing->update($payload); $totalUpdated++; }
                else { \App\Models\Microsip\MicrosipClaveArticulo::create($payload); $totalCreated++; }
            }
            $totalProcessed += count($rows);
        }

        return [
            'processed' => $totalProcessed,
            'created' => $totalCreated,
            'updated' => $totalUpdated,
            'cursor' => null, // claves no tienen cursor propio
        ];
    }
}
```

### 2.6 — `PreciosEmpresaSync.php`

Pequeño, sin paginación, sin cursor. Trae las listas de precios y upsert.

### 2.7 — `PrecioListaSync.php`

Trae el precio "Precio de Lista" (`ID_INTERNO='L'`) de cada artículo cacheado, en batch de 100:

```php
class PrecioListaSync extends BaseEntitySync
{
    public function entityName(): string { return 'precio_lista'; }

    public function runFull(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_FULL, function ($log) {
            DB::table('microsip_precios_lista')->truncate();
            return $this->syncForArticles(
                \App\Models\Microsip\MicrosipArticulo::activos()->pluck('articulo_id')->toArray()
            );
        });
    }

    public function runIncremental(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_INCREMENTAL, function ($log) {
            // Solo artículos recién tocados
            $sinceMinutes = 30;
            $articuloIds = \App\Models\Microsip\MicrosipArticulo::query()
                ->where('synced_at', '>=', now()->subMinutes($sinceMinutes))
                ->pluck('articulo_id')
                ->toArray();

            return $this->syncForArticles($articuloIds);
        });
    }

    private function syncForArticles(array $articuloIds): array
    {
        $chunks = array_chunk($articuloIds, 100);
        $totalProcessed = 0; $totalCreated = 0; $totalUpdated = 0;

        foreach ($chunks as $chunk) {
            $dataset = $this->client->precioListaBatch($chunk);
            $rows = $dataset['data'] ?? [];

            foreach ($rows as $row) {
                $existing = \App\Models\Microsip\MicrosipPrecioLista::where('articulo_id', $row['articulo_id'])
                    ->where('precio_empresa_id', $row['precio_empresa_id'])
                    ->first();
                $payload = [
                    'articulo_id' => $row['articulo_id'],
                    'precio_empresa_id' => $row['precio_empresa_id'],
                    'precio' => $row['precio'],
                    'moneda_id' => $row['moneda_id'],
                    'fecha_hora_ult_modif' => $row['fecha_hora_ult_modif'] ?? null,
                    'synced_at' => now(),
                ];
                if ($existing) { $existing->update($payload); $totalUpdated++; }
                else { \App\Models\Microsip\MicrosipPrecioLista::create($payload); $totalCreated++; }
            }
            $totalProcessed += count($rows);
        }

        return [
            'processed' => $totalProcessed,
            'created' => $totalCreated,
            'updated' => $totalUpdated,
            'cursor' => null,
        ];
    }
}
```

---

## Fase 3 — Servicios en vivo (no cache)

Crea `Backend/app/Services/Microsip/Live/`:

### 3.1 — `MicrosipPriceService.php`

```php
<?php
declare(strict_types=1);

namespace App\Services\Microsip\Live;

use App\Services\Microsip\MicrosipBotClient;
use App\Services\Microsip\Exceptions\MicrosipBridgeException;
use App\Services\Microsip\Exceptions\MicrosipBridgeUnavailableException;

class MicrosipPriceService
{
    public function __construct(
        private MicrosipBotClient $client,
    ) {}

    /**
     * Obtiene el precio que aplica a un cliente específico para un artículo,
     * invocando el SP GET_PRECIO_ARTCLI vía el puente Microsip.
     *
     * @return array{precio_unitario: float, nombre_precio: string, moneda_cliente_id: int, precio_unit_orig: float, moneda_precio_orig_id: int, warning?: string}
     */
    public function priceForClient(int $clienteId, int $articuloId, ?string $fechaVenta = null, int $sucursalId = 0): array
    {
        $dataset = $this->client->precioArticuloCliente($clienteId, $articuloId, $fechaVenta, $sucursalId);
        $data = $dataset['data'] ?? [];

        if (empty($data)) {
            throw new MicrosipBridgeException(
                "Puente Microsip devolvió data vacío para precio cliente {$clienteId} artículo {$articuloId}"
            );
        }

        return $data + (isset($dataset['warning']) ? ['warning' => $dataset['warning']] : []);
    }

    /**
     * Aplica impuestos a un precio invocando el SP PRECIO_CON_IMPTO_SI.
     * Modo 'P' = poner impuestos (precio sin → con). Modo 'Q' = quitar.
     */
    public function priceWithTaxes(int $articuloId, float $precio, string $operation = 'P', array $options = []): float
    {
        $dataset = $this->client->precioConImpuestos($articuloId, $precio, $operation, $options);
        return (float) ($dataset['data']['precio'] ?? 0);
    }

    /**
     * Compone los dos anteriores: precio cliente + impuestos en una sola operación.
     * Es lo que el bot usa para mostrar el "precio final" antes de cerrar carrito.
     */
    public function finalPriceForClient(int $clienteId, int $articuloId, ?string $fechaVenta = null, int $sucursalId = 0): array
    {
        $base = $this->priceForClient($clienteId, $articuloId, $fechaVenta, $sucursalId);
        $withTax = $this->priceWithTaxes($articuloId, (float) $base['precio_unitario'], 'P', [
            'sucursal_id' => $sucursalId,
        ]);

        return [
            'precio_sin_impuestos' => (float) $base['precio_unitario'],
            'precio_con_impuestos' => $withTax,
            'nombre_lista' => $base['nombre_precio'],
            'moneda_id' => $base['moneda_cliente_id'],
            'warning' => $base['warning'] ?? null,
        ];
    }
}
```

### 3.2 — `MicrosipClienteService.php`

```php
<?php
declare(strict_types=1);

namespace App\Services\Microsip\Live;

use App\Models\BotContactMicrosipCliente;
use App\Models\Contact;
use App\Services\Microsip\MicrosipBotClient;

class MicrosipClienteService
{
    public function __construct(
        private MicrosipBotClient $client,
    ) {}

    /**
     * Busca un cliente Microsip por teléfono.
     * Devuelve array de matches (puede ser 0, 1 o N).
     */
    public function findByPhone(string $telefono): array
    {
        $dataset = $this->client->clientesBuscarPorTelefono($telefono);
        return $dataset['data'] ?? [];
    }

    /**
     * Busca por RFC (para desambiguar cuando hay múltiples matches por teléfono).
     */
    public function findByRfc(string $rfc): array
    {
        $dataset = $this->client->clientesBuscarPorRfc($rfc);
        return $dataset['data'] ?? [];
    }

    /**
     * Identifica al contacto y graba el link en bot_contact_microsip_clientes.
     * Si ya estaba linkeado, devuelve el link existente (no relinkea).
     */
    public function linkContactToCliente(Contact $contact, int $clienteId, string $method, ?int $linkedByUserId = null, array $metadata = []): BotContactMicrosipCliente
    {
        $existing = BotContactMicrosipCliente::where('contact_id', $contact->id)->first();
        if ($existing) {
            return $existing;
        }

        return BotContactMicrosipCliente::create([
            'contact_id' => $contact->id,
            'cliente_id' => $clienteId,
            'linked_method' => $method,
            'linked_by_user_id' => $linkedByUserId,
            'match_metadata' => $metadata,
            'linked_at' => now(),
        ]);
    }

    /**
     * Devuelve el cliente_id de Microsip linkeado a este contacto, si existe.
     */
    public function getLinkedClienteId(Contact $contact): ?int
    {
        return $contact->microsipCliente?->cliente_id;
    }

    /**
     * Flujo completo: intenta identificar por teléfono. Si match único, linkea automáticamente.
     * Devuelve ['matches' => [...], 'auto_linked' => bool, 'link' => ?BotContactMicrosipCliente]
     */
    public function identifyAndLinkByPhone(Contact $contact): array
    {
        // Si ya está linkeado, no hacer nada
        if ($contact->microsipCliente) {
            return [
                'matches' => [],
                'auto_linked' => false,
                'already_linked' => true,
                'link' => $contact->microsipCliente,
            ];
        }

        $matches = $this->findByPhone($contact->phone);

        if (count($matches) === 1) {
            $link = $this->linkContactToCliente(
                $contact,
                $matches[0]['cliente_id'],
                BotContactMicrosipCliente::METHOD_PHONE_MATCH,
                null,
                ['matched_phone' => $contact->phone, 'match_count' => 1]
            );
            return [
                'matches' => $matches,
                'auto_linked' => true,
                'link' => $link,
            ];
        }

        return [
            'matches' => $matches,
            'auto_linked' => false,
            'link' => null,
        ];
    }
}
```

### 3.3 — `MicrosipCatalogService.php`

```php
<?php
declare(strict_types=1);

namespace App\Services\Microsip\Live;

use App\Models\Microsip\MicrosipArticulo;
use App\Models\Microsip\MicrosipClaveArticulo;
use App\Models\Microsip\MicrosipGrupoLinea;
use App\Models\Microsip\MicrosipLineaArticulo;
use App\Models\Microsip\MicrosipPrecioLista;

/**
 * Servicio de lectura del catálogo cacheado.
 * NO va al puente; lee de las tablas microsip_*.
 *
 * Se llama "Live" porque sirve consultas en vivo del bot durante una conversación,
 * pero los datos vienen del cache local, no de Firebird.
 */
class MicrosipCatalogService
{
    /**
     * Grupos de líneas visibles (no ocultos), ordenados por nombre.
     */
    public function gruposVisibles(): \Illuminate\Support\Collection
    {
        return MicrosipGrupoLinea::query()
            ->where('oculto', false)
            ->orderBy('nombre')
            ->get();
    }

    public function lineasEnGrupo(int $grupoId): \Illuminate\Support\Collection
    {
        return MicrosipLineaArticulo::query()
            ->where('grupo_linea_id', $grupoId)
            ->where('oculto', false)
            ->orderBy('nombre')
            ->get();
    }

    public function articulosEnLinea(int $lineaId, int $limit = 25): \Illuminate\Support\Collection
    {
        return MicrosipArticulo::activos()
            ->where('linea_articulo_id', $lineaId)
            ->orderBy('nombre')
            ->limit($limit)
            ->get();
    }

    /**
     * Búsqueda por texto. Usa FULLTEXT en MySQL, fallback a LIKE en otros drivers.
     */
    public function buscar(string $termino, int $limit = 10): \Illuminate\Support\Collection
    {
        if (mb_strlen($termino) < 2) return collect();

        return MicrosipArticulo::activos()
            ->buscarFulltext($termino) // scope del modelo
            ->limit($limit)
            ->get();
    }

    /**
     * Busca un artículo por clave/SKU/código de barras.
     */
    public function buscarPorClave(string $clave): ?MicrosipArticulo
    {
        $claveModel = MicrosipClaveArticulo::where('clave_articulo', $clave)
            ->orderByDesc('synced_at')
            ->first();

        return $claveModel ? MicrosipArticulo::where('articulo_id', $claveModel->articulo_id)->first() : null;
    }

    /**
     * Devuelve el precio de lista (indicativo) de un artículo cacheado.
     * Para precio real por cliente: usa MicrosipPriceService.
     */
    public function precioListaIndicativo(int $articuloId): ?float
    {
        $p = MicrosipPrecioLista::where('articulo_id', $articuloId)->first();
        return $p ? (float) $p->precio : null;
    }
}
```

---

## Fase 4 — Service Provider

Crea `Backend/app/Providers/MicrosipServiceProvider.php`:

```php
<?php

namespace App\Providers;

use App\Services\Microsip\MicrosipBotClient;
use App\Services\Microsip\Live\MicrosipCatalogService;
use App\Services\Microsip\Live\MicrosipClienteService;
use App\Services\Microsip\Live\MicrosipPriceService;
use App\Services\Microsip\Sync\ArticulosSync;
use App\Services\Microsip\Sync\ClavesArticulosSync;
use App\Services\Microsip\Sync\GruposLineasSync;
use App\Services\Microsip\Sync\LineasArticulosSync;
use App\Services\Microsip\Sync\PrecioListaSync;
use App\Services\Microsip\Sync\PreciosEmpresaSync;
use Illuminate\Support\ServiceProvider;

class MicrosipServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/microsip.php', 'microsip');

        $this->app->singleton(MicrosipBotClient::class, fn() => MicrosipBotClient::fromConfig());

        // Servicios en vivo
        $this->app->singleton(MicrosipCatalogService::class);
        $this->app->singleton(MicrosipPriceService::class);
        $this->app->singleton(MicrosipClienteService::class);

        // Servicios de sync
        $this->app->singleton(GruposLineasSync::class);
        $this->app->singleton(LineasArticulosSync::class);
        $this->app->singleton(ArticulosSync::class);
        $this->app->singleton(ClavesArticulosSync::class);
        $this->app->singleton(PreciosEmpresaSync::class);
        $this->app->singleton(PrecioListaSync::class);
    }

    public function boot(): void
    {
        // El registro del scheduler está en Kernel.php; aquí solo nos aseguramos
        // de que la config esté publicable si el usuario quiere customizarla.
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/microsip.php' => config_path('microsip.php'),
            ], 'microsip-config');
        }
    }
}
```

Agrégalo a `config/app.php` providers (solo esa línea).

---

## Fase 5 — Comando `php artisan microsip:sync`

Crea `Backend/app/Console/Commands/MicrosipSyncCommand.php`:

```php
<?php

namespace App\Console\Commands;

use App\Services\Microsip\Sync\ArticulosSync;
use App\Services\Microsip\Sync\ClavesArticulosSync;
use App\Services\Microsip\Sync\GruposLineasSync;
use App\Services\Microsip\Sync\LineasArticulosSync;
use App\Services\Microsip\Sync\PrecioListaSync;
use App\Services\Microsip\Sync\PreciosEmpresaSync;
use Illuminate\Console\Command;

class MicrosipSyncCommand extends Command
{
    protected $signature = 'microsip:sync
                            {--full : Truncate y sync completo (lento)}
                            {--entity= : Solo una entidad: grupos_lineas, lineas_articulos, articulos, claves, precios_empresa, precio_lista}';

    protected $description = 'Sincroniza el cache local de Microsip desde el puente Backend_microsip';

    public function handle(): int
    {
        $entity = $this->option('entity');
        $full = $this->option('full');

        $this->info($full ? '⏳ Sync COMPLETO en marcha…' : '⏳ Sync INCREMENTAL en marcha…');

        $syncs = $this->buildSyncList($entity);

        foreach ($syncs as $name => $sync) {
            $this->info("→ {$name}");
            try {
                $log = $full ? $sync->runFull() : $sync->runIncremental();
                $this->line(sprintf(
                    "  ✓ %d procesados (%d nuevos, %d actualizados) en %.2fs",
                    $log->records_processed,
                    $log->records_created,
                    $log->records_updated,
                    $log->finished_at->diffInMilliseconds($log->started_at) / 1000,
                ));
            } catch (\Throwable $e) {
                $this->error("  ✗ Falló: " . $e->getMessage());
                return self::FAILURE;
            }
        }

        $this->info('✅ Sync terminado');
        return self::SUCCESS;
    }

    private function buildSyncList(?string $entity): array
    {
        $all = [
            'grupos_lineas' => app(GruposLineasSync::class),
            'lineas_articulos' => app(LineasArticulosSync::class),
            'precios_empresa' => app(PreciosEmpresaSync::class),
            'articulos' => app(ArticulosSync::class),
            'claves' => app(ClavesArticulosSync::class),
            'precio_lista' => app(PrecioListaSync::class),
        ];

        // Orden importa: grupos antes que líneas, líneas antes que artículos,
        // artículos antes que claves/precio_lista (que dependen de IDs de artículo).

        if ($entity) {
            if (!isset($all[$entity])) {
                $this->error("Entidad desconocida: {$entity}");
                $this->line("Disponibles: " . implode(', ', array_keys($all)));
                throw new \InvalidArgumentException();
            }
            return [$entity => $all[$entity]];
        }

        return $all;
    }
}
```

Registra el comando en `Backend/app/Console/Kernel.php` (debería autodescubrirse, pero verifica con `php artisan list | grep microsip`).

---

## Fase 6 — Scheduler

Agrega en `Backend/app/Console/Kernel.php`, dentro del método `schedule()`:

```php
protected function schedule(Schedule $schedule)
{
    // ... otros schedules existentes ...

    // Sincronización incremental de Microsip cada N minutos
    if (config('microsip.sync.enabled')) {
        $interval = (int) config('microsip.sync.interval_minutes', 15);
        $schedule->command('microsip:sync')
            ->cron("*/{$interval} * * * *")
            ->withoutOverlapping(20)  // si un sync se cuelga, espera hasta 20 min antes de volver a intentar
            ->onOneServer()           // si hay multi-server, solo uno corre el sync
            ->runInBackground()
            ->appendOutputTo(storage_path('logs/microsip-sync.log'));
    }
}
```

**Importante:**
- `MICROSIP_SYNC_ENABLED=false` por default en `.env.example`. El usuario lo enciende cuando confirme que todo funciona.
- El comando real de Laravel scheduler tiene que estar corriendo en producción (`* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`). Si no, esto no se dispara solo. Anota esto en el reporte para el usuario.

---

## Fase 7 — Verificación

### 7.1 — Sintaxis y autoload

```bash
cd Backend
find app/Services/Microsip -name "*.php" -exec php -l {} \;
php -l app/Providers/MicrosipServiceProvider.php
php -l app/Console/Commands/MicrosipSyncCommand.php
composer dump-autoload
php artisan about | grep -i microsip || true
```

### 7.2 — Comando registrado

```bash
php artisan list | grep microsip
# Debe mostrar: microsip:sync
```

### 7.3 — Conexión al puente

```bash
php artisan tinker
```

```php
$client = app(\App\Services\Microsip\MicrosipBotClient::class);
$dataset = $client->gruposLineas();
echo "Grupos recibidos: " . ($dataset['count'] ?? 'N/A') . "\n";
```

Debe devolver el mismo conteo que viste en el Prompt 4a con curl. Si truena con `MicrosipBridgeUnavailableException`, verifica que:
- La URL en env esté correcta y el puente esté corriendo
- El API-KEY sea válido

### 7.4 — Primera prueba real (full sync de una sola entidad pequeña)

```bash
php artisan microsip:sync --entity=grupos_lineas --full
```

Output esperado:

```
⏳ Sync COMPLETO en marcha…
→ grupos_lineas
  ✓ 11 procesados (11 nuevos, 0 actualizados) en 0.45s
✅ Sync terminado
```

Verificar BD:

```bash
php artisan tinker
```

```php
\App\Models\Microsip\MicrosipGrupoLinea::count(); // debe ser 11
\App\Models\Microsip\MicrosipGrupoLinea::take(3)->get(['grupo_linea_id','nombre','oculto']);
```

### 7.5 — Sync incremental sobre la entidad ya llena

```bash
php artisan microsip:sync --entity=grupos_lineas
```

Output esperado:

```
→ grupos_lineas
  ✓ 0 procesados (0 nuevos, 0 actualizados) en 0.12s
```

(Cero porque nada se modificó desde el último cursor.)

### 7.6 — Servicios en vivo

```php
$cliente = app(\App\Services\Microsip\Live\MicrosipClienteService::class);
$matches = $cliente->findByPhone('+1 432 556 1419'); // usar el teléfono que matcheó en Prompt 4a
echo "Matches: " . count($matches) . "\n";
print_r($matches[0] ?? null);
```

```php
$precio = app(\App\Services\Microsip\Live\MicrosipPriceService::class);
$result = $precio->finalPriceForClient(<cliente_id>, <articulo_id>);
print_r($result);
```

(Usa los IDs reales que detectó Prompt 4a.)

### 7.7 — Scheduler (sin encenderlo)

```bash
php artisan schedule:list
```

Si tienes `MICROSIP_SYNC_ENABLED=true` en `.env`, debe aparecer el job. Si está en `false` (default), no aparece. Confirma que el toggle funciona.

---

## Salida final esperada

```
✅ Prompt 4b completado

Cliente HTTP creado: App\Services\Microsip\MicrosipBotClient
  Variables env usadas: [URL_MICROSIP, MICROSIP_API_KEY o nombres reales detectados]
  Header de auth: [API-KEY o nombre real]

Servicios en vivo (3):
  - MicrosipCatalogService (lee del cache local)
  - MicrosipPriceService (en vivo: precio cliente + impuestos)
  - MicrosipClienteService (en vivo: buscar y linkear)

Servicios de sync (6):
  - GruposLineasSync, LineasArticulosSync, ArticulosSync, ClavesArticulosSync, PreciosEmpresaSync, PrecioListaSync

Comando creado: php artisan microsip:sync [--full] [--entity=X]
Scheduler registrado: condicional a config('microsip.sync.enabled') = false por default

Pruebas reales contra el puente:
  - MicrosipBotClient::gruposLineas() → N registros recibidos
  - php artisan microsip:sync --entity=grupos_lineas --full → N registros cacheados
  - Re-ejecución incremental → 0 registros (cursor funciona)
  - findByPhone(teléfono conocido) → N matches
  - finalPriceForClient(cliente conocido, artículo conocido) → precio sin imp X, con imp Y

Hallazgos:
- [...]
- ninguno

Para encender el scheduler automático:
  echo "MICROSIP_SYNC_ENABLED=true" >> .env
  Y asegurar que `php artisan schedule:run` corre cada minuto vía cron del SO.

Pendientes:
- Prompt 4.5: propagación de input rico al motor (botones/listas/media)
- Prompt 5: handlers Microsip que consumen estos servicios
```