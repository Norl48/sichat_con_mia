# Fase 1 — Base de conocimiento para el Agente IA (RAG)

Agrega al **nodo Agente IA** una herramienta `buscar_en_ayuda` que responde dudas
de uso del ERP Microsip a partir de los manuales `.chm` indexados. Reutiliza tu
flujo existente: cuando la ayuda no alcanza, el agente usa `pasar_a_humano` y tu
`HandoffHumanNodeHandler` asigna al consultor. **No hay código nuevo para el
handoff.**

Está diseñada para crecer a Fase 2 (servicio central Postgres+pgvector) y Fase 3
(aprendizaje curado de consultores) **sin rehacer nada**: la tabla ya trae
`tenant_id`, `source`, `status`, `module`; y la búsqueda está detrás de la
interfaz `KnowledgeSearch`.

---

## Archivos incluidos

```
database/migrations/2026_06_02_120000_create_knowledge_chunks_table.php
app/Models/Knowledge/KnowledgeChunk.php
app/Services/Knowledge/Contracts/KnowledgeSearch.php      <- la "costura" clave
app/Services/Knowledge/Contracts/KnowledgeHit.php
app/Services/Knowledge/Embeddings/EmbeddingClient.php
app/Services/Knowledge/Embeddings/OpenAiEmbeddingClient.php
app/Services/Knowledge/LocalKnowledgeSearch.php           <- Fase 1 (MySQL+coseno PHP)
app/Services/Knowledge/ChmExtractor.php
app/Console/Commands/IndexChmCommand.php
app/Services/Ai/Agent/Tools/BuscarEnAyudaTool.php
app/Providers/KnowledgeServiceProvider.php
config/knowledge.php
```

Copia respetando las rutas (ya calzan con tus namespaces `App\...`).

---

## Pasos

### 1. Dependencia del sistema (servidor)
El extractor invoca `extract_chmLib` (estándar para descomprimir `.chm`):
```bash
sudo apt-get install libchm-bin
```
Verifica: `extract_chmLib` debe responder en la terminal.

### 2. Variables de entorno (`.env`)
```
OPENAI_API_KEY=sk-...
KNOWLEDGE_DRIVER=local
KNOWLEDGE_EMBED_MODEL=text-embedding-3-small
```

### 3. Registrar config y provider
- `config/knowledge.php` ya queda al copiarlo.
- Registra el provider en `config/app.php` (o `bootstrap/providers.php` en Laravel 11):
  ```php
  App\Providers\KnowledgeServiceProvider::class,
  ```

### 4. Migración
```bash
php artisan migrate
```
> Nota: la tabla usa un índice `FULLTEXT`. Requiere MySQL 5.7+/MariaDB 10.x con
> InnoDB (lo estándar). Si tu motor no lo soporta, quita la línea `fullText(...)`
> de la migración; `LocalKnowledgeSearch` degrada al universo reciente sin él.

### 5. Indexar los `.chm`
Un archivo:
```bash
php artisan knowledge:index-chm /ruta/Contab.chm --module=Contabilidad
```
Todos los del ERP (una carpeta con todos los `.chm`):
```bash
php artisan knowledge:index-chm /ruta/ayuda-microsip/
```
El módulo se infiere del nombre del archivo si no lo pasas. Es idempotente:
re-correrlo solo agrega lo nuevo.

### 6. Conectar la tool al Agente  (IMPORTANTE — edición manual)
Tu `AgentNodeHandler::buildRegistry()` instancia las tools a mano. Agrega ahí la
nueva, después del bloque del connector Microsip:

```php
// app/Services/Flow/Handlers/AgentNodeHandler.php  -> buildRegistry()

use App\Services\Ai\Agent\Tools\BuscarEnAyudaTool;          // arriba, con los demás use
use App\Services\Knowledge\Contracts\KnowledgeSearch;        // idem

// ...dentro de buildRegistry(), antes de `return $registry;`:
try {
    $registry->register(new BuscarEnAyudaTool(app(KnowledgeSearch::class)));
} catch (\Throwable $e) {
    \Log::warning('AgentNodeHandler: tool de ayuda no disponible', ['error' => $e->getMessage()]);
}
```
> Por eso `KnowledgeServiceProvider::boot()` trae el `resolving()` comentado como
> alternativa: tu registry no se resuelve por contenedor, así que el registro real
> es esta línea. El provider sigue siendo necesario para los **bindings** de
> `KnowledgeSearch` y `EmbeddingClient`.

### 7. Habilitar la tool en el nodo + system prompt
- En el FlowMaker, en la lista `tools` del nodo Agente, incluye `buscar_en_ayuda`
  (igual que habilitas `buscar_articulo`, etc.). Si tu nodo deja `tools` en null,
  todas quedan activas y no hace falta.
- Agrega una línea al `buildSystemPrompt()` (o al prompt/persona del nodo):
  > "Para dudas de cómo usar o configurar Microsip, usa `buscar_en_ayuda` antes de
  > responder y básate solo en lo que devuelva. Si la ayuda no resuelve la duda o el
  > cliente pide una persona, usa `pasar_a_humano`."
- Multi-tenant (opcional, ya listo): pon `tenant_id` en el payload del nodo para
  aislar conocimiento por franquicia. Sin él, usa `global`.

---

## Cómo probarlo
1. Indexa `Contab.chm`.
2. En el simulador del editor, al nodo Agente pregúntale algo del manual
   (ej. "¿cómo registro una póliza de diario?").
3. Debe llamar `buscar_en_ayuda`, responder con base en los fragmentos, y ante una
   duda fuera de alcance ("quiero hablar con alguien") disparar `pasar_a_humano`.

---

## El salto a Fase 2 (cuando llegue la 2ª franquicia / pese el volumen)
Solo se crea `App\Services\Knowledge\CentralKnowledgeSearch` (implementa
`KnowledgeSearch`, pega al servicio central por HTTP) y se agrega al `match` de
`KnowledgeServiceProvider` bajo el driver `central`. Se cambia
`KNOWLEDGE_DRIVER=central`. **La tool, el handler y el flujo no se tocan.**

## Nota de rendimiento (todo el ERP en Fase 1)
Con decenas de miles de chunks, el coseno en PHP corre solo sobre los candidatos
del prefiltro FULLTEXT (máx. 80), no sobre toda la tabla, así que se mantiene
usable. Si aun así notas latencia o el FULLTEXT deja fuera respuestas por
sinónimos, esa es justo la señal para pasar a Fase 2.
