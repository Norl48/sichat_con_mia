# PROMPT 1 — Migraciones y modelos del FlowMaker

> **Cómo usar:** Sesión NUEVA de Claude Code en VSCode, workspace en `Sichat-vue`. Pega este archivo completo. NO ejecutes nada después del Prompt 0 hasta haber revisado el `00-analisis.md`.

---

## Contexto

Vamos a crear toda la capa de persistencia del FlowMaker para Sichat:

1. **Modificar `messages`** para multi-canal (WhatsApp + WebChat futuro)
2. **Tablas del motor de flujos**: `flows`, `flow_nodes`, `flow_edges`, `flow_triggers`, `flow_executions`, `flow_execution_steps`
3. **Tablas de cache de Microsip**: `microsip_grupos_lineas`, `microsip_lineas_articulos`, `microsip_articulos`, `microsip_claves_articulos`, `microsip_precios_empresa`, `microsip_precios_lista`, `microsip_sync_log`
4. **Tabla puente bot ↔ Microsip**: `bot_contact_microsip_clientes`

Más los **modelos Eloquent** correspondientes con relaciones, casts y `fillable`.

Decisiones de arquitectura ya tomadas (no las re-discutir):

- **Modelo: instalación por empresa.** No hay `company_id` en ninguna tabla. Cada Sichat instalado = su propia BD.
- **`messages` se reutiliza** con columna `channel` y `channel_message_id`. `fb_message_id` pasa a NULLABLE.
- **Cache Microsip es híbrido**: catálogo + claves + precio de lista (`ID_INTERNO='L'`) se cachean. Precios por cliente y stock siempre van en vivo (eso es Prompt 4/5, no aquí).
- **Bot legacy se queda**: `Contact::botReply()` sigue funcionando como fallback. Las tablas nuevas no rompen nada existente.

---

## REGLAS CRÍTICAS

### Lo que SÍ haces

✅ Lees `docs/flow-maker/00-analisis.md` **completo** antes de tocar código. Es la fuente de verdad sobre versiones, patrones y bugs conocidos.
✅ Creas migraciones nuevas en `Backend/database/migrations/` con timestamps actuales.
✅ Creas modelos nuevos en `Backend/app/Models/Flow/` (nueva carpeta) y `Backend/app/Models/Microsip/` (nueva carpeta).
✅ Sigues el patrón Eloquent observado en los modelos existentes (revisa `Backend/app/Models/Contact.php` y `Message.php` para confirmar convenciones: `$fillable`, `$casts`, `$dates`, relaciones).
✅ Usas los mismos tipos de columna que Laravel 10 sugiere (`unsignedBigInteger`, `foreignId`, `timestamp`, `json`, `text`, `decimal`).

### Lo que NO haces

❌ **NO toques tablas existentes** salvo el `ALTER` específico de `messages` que aquí se documenta.
❌ **NO escribas seeders todavía** — los seeders van en un prompt posterior.
❌ **NO escribas controllers ni rutas** — esto es solo persistencia.
❌ **NO corras las migraciones automáticamente.** Solo créalas. El usuario las correrá manualmente con `php artisan migrate` para validar paso a paso.
❌ **NO ejecutes `composer install`, `npm install`, ni nada de instalación.** Los paquetes necesarios ya están según el `00-analisis.md`.
❌ **NO uses `env()` directamente dentro de las migraciones.** Si necesitas algo de configuración, usa `config()`.
❌ **NO escribas tests** todavía.
❌ Si encuentras código que parece bug (referencias al modelo `Company` inexistente, etc.) — **anótalo en la sección final del reporte**, pero no lo corrijas en este prompt.

---

## Fase 0 — Pre-flight

Antes de generar nada:

1. Abre `docs/flow-maker/00-analisis.md` y reléelo. Confirma estos puntos:
   - Auth es JWT custom HS256 con `firebase/php-jwt`. ¿Sigue siendo cierto?
   - Tabla `messages` tiene columnas `fb_message_id`, `is_message_by_contact`. ¿Sigue siendo cierto?
   - Tabla `contacts` tiene columna `phone`. ¿Sigue siendo cierto?
   - Driver de queue actual. ¿Cuál es?
2. Corre `php artisan --version` para confirmar versión exacta de Laravel (debería ser 10.x). Si no es 10.x, **detente y reporta**.
3. Lista las migraciones existentes en `Backend/database/migrations/` con `ls -la`. Verifica que NO existan ya migraciones con nombres que vamos a crear (improbable, pero validar).

Si algo de lo anterior falla o no coincide con `00-analisis.md`, **detente y reporta** antes de generar archivos.

---

## Fase 1 — Migraciones

Genera **15 archivos de migración** en `Backend/database/migrations/`, en este orden de timestamps (separa cada uno por 1 segundo para garantizar el orden):

### 1.1 `alter_messages_add_channel_columns`

```php
public function up(): void
{
    // Agrega columnas para soporte multi-canal
    Schema::table('messages', function (Blueprint $table) {
        $table->string('channel', 20)->default('whatsapp')->after('id')->index();
        $table->string('channel_message_id', 120)->nullable()->after('fb_message_id');
    });

    // fb_message_id se vuelve nullable (WebChat no lo tiene)
    // Sintaxis depende del driver, usar raw para máxima compatibilidad MySQL
    DB::statement('ALTER TABLE messages MODIFY fb_message_id VARCHAR(255) NULL');

    // Backfill: todos los mensajes existentes son de WhatsApp
    DB::table('messages')->update([
        'channel' => 'whatsapp',
        'channel_message_id' => DB::raw('fb_message_id'),
    ]);

    // Índice compuesto para deduplicación de webhooks
    Schema::table('messages', function (Blueprint $table) {
        $table->index(['channel', 'channel_message_id'], 'messages_channel_msgid_idx');
    });
}

public function down(): void
{
    Schema::table('messages', function (Blueprint $table) {
        $table->dropIndex('messages_channel_msgid_idx');
        $table->dropIndex(['channel']);
        $table->dropColumn(['channel', 'channel_message_id']);
    });
    // No revertimos fb_message_id a NOT NULL porque podrían existir filas con NULL
}
```

**Verifica antes de continuar:** ¿la columna `fb_message_id` ya existe en `messages`? Confirma con `DESCRIBE messages` o leyendo migraciones existentes/SQL dumps. Si no existe, **detente y reporta**.

### 1.2 `create_flows_table`

```php
Schema::create('flows', function (Blueprint $table) {
    $table->id();
    $table->string('name', 120);
    $table->string('slug', 120)->unique();
    $table->text('description')->nullable();
    $table->boolean('is_active')->default(false);
    $table->string('purpose', 40)->default('general'); // general, sales, support, survey, etc.
    $table->json('settings')->nullable(); // configs varias del flujo
    $table->unsignedBigInteger('created_by')->nullable();
    $table->unsignedBigInteger('updated_by')->nullable();
    $table->timestamps();
    $table->softDeletes();

    $table->index(['is_active', 'purpose']);
});
```

### 1.3 `create_flow_nodes_table`

```php
Schema::create('flow_nodes', function (Blueprint $table) {
    $table->id();
    $table->foreignId('flow_id')->constrained()->cascadeOnDelete();
    $table->string('type', 60); // 'start', 'message', 'condition', 'microsip_articulo_picker', etc.
    $table->string('label', 200)->nullable();
    $table->json('payload')->nullable(); // configuración específica por tipo
    $table->integer('position_x')->default(0);
    $table->integer('position_y')->default(0);
    $table->string('media_url', 500)->nullable(); // para nodos image/video/audio/document
    $table->timestamps();

    $table->index(['flow_id', 'type']);
});
```

### 1.4 `create_flow_edges_table`

```php
Schema::create('flow_edges', function (Blueprint $table) {
    $table->id();
    $table->foreignId('flow_id')->constrained()->cascadeOnDelete();
    $table->foreignId('source_node_id')->constrained('flow_nodes')->cascadeOnDelete();
    $table->foreignId('target_node_id')->constrained('flow_nodes')->cascadeOnDelete();
    $table->string('source_handle', 60)->nullable(); // para nodos con múltiples salidas: 'yes', 'no', 'default', 'opcion_1', etc.
    $table->string('condition_label', 200)->nullable(); // etiqueta visual de la rama
    $table->integer('order')->default(0); // orden de evaluación cuando hay múltiples edges desde un nodo
    $table->timestamps();

    $table->index(['flow_id', 'source_node_id']);
    $table->index('target_node_id');
});
```

### 1.5 `create_flow_triggers_table`

```php
Schema::create('flow_triggers', function (Blueprint $table) {
    $table->id();
    $table->foreignId('flow_id')->constrained()->cascadeOnDelete();
    $table->string('trigger_type', 40); // 'keyword', 'first_contact', 'manual', 'after_flow', 'webhook'
    $table->json('trigger_data')->nullable(); // keywords[], etc.
    $table->integer('priority')->default(100); // menor = mayor prioridad
    $table->boolean('is_active')->default(true);
    $table->timestamps();

    $table->index(['is_active', 'priority']);
    $table->index(['trigger_type', 'is_active']);
});
```

### 1.6 `create_flow_executions_table`

```php
Schema::create('flow_executions', function (Blueprint $table) {
    $table->id();
    $table->foreignId('flow_id')->constrained();
    $table->foreignId('contact_id')->nullable()->constrained();
    $table->unsignedBigInteger('current_node_id')->nullable();
    $table->foreign('current_node_id')->references('id')->on('flow_nodes')->nullOnDelete();

    $table->string('status', 30)->default('active');
    // status: active, awaiting_input, paused, completed, cancelled, failed, handoff

    $table->string('channel', 20); // 'whatsapp', 'webchat'
    $table->json('context')->nullable(); // variables de sesión (cliente_id, último input, etc.)
    $table->json('cart')->nullable(); // estado del carrito
    $table->timestamp('last_input_at')->nullable();
    $table->timestamp('paused_until')->nullable(); // para nodo delay
    $table->text('error_message')->nullable();
    $table->timestamps();

    $table->index(['contact_id', 'status']);
    $table->index(['flow_id', 'status']);
    $table->index('paused_until'); // para el job que reanuda flujos pausados
});
```

### 1.7 `create_flow_execution_steps_table`

```php
Schema::create('flow_execution_steps', function (Blueprint $table) {
    $table->id();
    $table->foreignId('flow_execution_id')->constrained()->cascadeOnDelete();
    $table->unsignedBigInteger('node_id')->nullable();
    $table->foreign('node_id')->references('id')->on('flow_nodes')->nullOnDelete();

    $table->string('node_type', 60);
    $table->string('action', 60); // 'enter', 'sent', 'awaiting_input', 'received', 'exit', 'condition_branch', 'error'
    $table->json('data')->nullable(); // payload de auditoría: qué se envió, qué se recibió, qué rama tomó, etc.
    $table->timestamp('created_at')->useCurrent();

    $table->index(['flow_execution_id', 'created_at']);
});
```

> **Nota:** sin `updated_at` porque los steps son inmutables (log append-only).

### 1.8 `create_microsip_grupos_lineas_table`

```php
Schema::create('microsip_grupos_lineas', function (Blueprint $table) {
    $table->id();
    $table->integer('grupo_linea_id')->unique(); // ID original de Microsip
    $table->string('nombre', 100);
    $table->boolean('es_predet')->default(false);
    $table->boolean('oculto')->default(false)->index();
    $table->timestamp('fecha_hora_ult_modif')->nullable(); // para sync incremental
    $table->timestamp('synced_at')->useCurrent();
    $table->timestamps();
});
```

### 1.9 `create_microsip_lineas_articulos_table`

```php
Schema::create('microsip_lineas_articulos', function (Blueprint $table) {
    $table->id();
    $table->integer('linea_articulo_id')->unique();
    $table->integer('grupo_linea_id')->nullable()->index(); // FK lógica, NO real (Microsip ID)
    $table->string('nombre', 100);
    $table->boolean('es_predet')->default(false);
    $table->boolean('oculto')->default(false)->index();
    $table->timestamp('fecha_hora_ult_modif')->nullable();
    $table->timestamp('synced_at')->useCurrent();
    $table->timestamps();
});
```

### 1.10 `create_microsip_articulos_table`

```php
Schema::create('microsip_articulos', function (Blueprint $table) {
    $table->id();
    $table->integer('articulo_id')->unique();
    $table->integer('linea_articulo_id')->nullable()->index();
    $table->string('nombre', 200);
    $table->string('unidad_venta', 30)->nullable();
    $table->string('estatus', 1)->default('A')->index();
    $table->text('notas_ventas')->nullable();
    $table->boolean('imprimir_notas_ventas')->default(false);
    $table->boolean('es_precio_variable')->default(false);
    $table->boolean('es_almacenable')->default(true);
    $table->boolean('es_juego')->default(false);
    $table->string('seguimiento', 1)->default('N'); // N=ninguno, L=lote, S=serie
    $table->timestamp('fecha_hora_ult_modif')->nullable();
    $table->timestamp('synced_at')->useCurrent();
    $table->timestamps();
});

// Fulltext aparte (MySQL específico)
DB::statement('ALTER TABLE microsip_articulos ADD FULLTEXT INDEX microsip_articulos_nombre_ft (nombre)');
```

> **Verifica:** que el driver sea MySQL/MariaDB (debería serlo según `00-analisis.md`). Si es otro driver (SQLite en testing, PostgreSQL), envuelve el `FULLTEXT` en un `if (DB::getDriverName() === 'mysql')`.

### 1.11 `create_microsip_claves_articulos_table`

```php
Schema::create('microsip_claves_articulos', function (Blueprint $table) {
    $table->id();
    $table->integer('clave_articulo_id')->unique();
    $table->string('clave_articulo', 60)->index(); // ¡no único! puede haber colisiones tras desincronizar
    $table->integer('articulo_id')->index();
    $table->integer('rol_clave_art_id')->nullable()->index();
    $table->decimal('contenido_empaque', 18, 6)->nullable();
    $table->timestamp('synced_at')->useCurrent();
    $table->timestamps();
});
```

> **Nota:** En Microsip `CLAVE_ARTICULO` es UNIQUE globalmente, pero en el cache lo dejamos como INDEX no único porque durante un resync parcial pueden coexistir dos registros con la misma clave entre `delete` y `insert`. La query del bot debe usar `LIMIT 1` ordenando por `synced_at DESC`.

### 1.12 `create_microsip_precios_empresa_table`

```php
Schema::create('microsip_precios_empresa', function (Blueprint $table) {
    $table->id();
    $table->integer('precio_empresa_id')->unique();
    $table->string('nombre', 60);
    $table->string('id_interno', 1)->nullable()->index(); // 'L' = Precio de Lista, 'M' = Precio Mínimo
    $table->integer('posicion')->default(0);
    $table->timestamp('synced_at')->useCurrent();
    $table->timestamps();
});
```

### 1.13 `create_microsip_precios_lista_table`

```php
Schema::create('microsip_precios_lista', function (Blueprint $table) {
    // SOLO cacheamos el precio "Precio de Lista" (ID_INTERNO='L') para mostrar precios indicativos
    // cuando el cliente no está identificado. Para precios reales por cliente: GET_PRECIO_ARTCLI en vivo.
    $table->id();
    $table->integer('articulo_id')->index();
    $table->integer('precio_empresa_id')->index();
    $table->decimal('precio', 18, 6);
    $table->integer('moneda_id');
    $table->timestamp('fecha_hora_ult_modif')->nullable();
    $table->timestamp('synced_at')->useCurrent();
    $table->timestamps();

    $table->unique(['articulo_id', 'precio_empresa_id']);
});
```

### 1.14 `create_microsip_sync_log_table`

```php
Schema::create('microsip_sync_log', function (Blueprint $table) {
    $table->id();
    $table->string('entity', 60)->index(); // 'grupos_lineas', 'lineas_articulos', 'articulos', 'claves', 'precios_empresa', 'precios_lista'
    $table->string('mode', 20); // 'full', 'incremental'
    $table->timestamp('started_at');
    $table->timestamp('finished_at')->nullable();
    $table->string('status', 20)->index(); // 'running', 'success', 'failed'
    $table->integer('records_processed')->default(0);
    $table->integer('records_created')->default(0);
    $table->integer('records_updated')->default(0);
    $table->integer('records_deleted')->default(0);
    $table->text('error_message')->nullable();
    $table->json('cursor')->nullable(); // último fecha_hora_ult_modif procesado, para reanudar
    $table->timestamps();
});
```

### 1.15 `create_bot_contact_microsip_clientes_table`

```php
Schema::create('bot_contact_microsip_clientes', function (Blueprint $table) {
    $table->id();
    $table->foreignId('contact_id')->unique()->constrained()->cascadeOnDelete();
    $table->integer('cliente_id')->index(); // Microsip CLIENTE_ID
    $table->string('linked_method', 20); // 'phone_match', 'rfc_confirm', 'agent_set'
    $table->unsignedBigInteger('linked_by_user_id')->nullable();
    $table->foreign('linked_by_user_id')->references('id')->on('users')->nullOnDelete();
    $table->json('match_metadata')->nullable(); // info del match: teléfono usado, score, etc.
    $table->timestamp('linked_at')->useCurrent();
    $table->timestamps();
});
```

---

## Fase 2 — Modelos Eloquent

Genera modelos en dos carpetas nuevas, **siguiendo el patrón Eloquent observado en `Backend/app/Models/Contact.php`**. Cada modelo debe tener:

- Namespace correcto
- `$table` solo si difiere de la convención de nombre
- `$fillable`
- `$casts` (especialmente para `json` → `array` y timestamps)
- Relaciones Eloquent (`hasMany`, `belongsTo`, etc.)
- Constantes de clase para valores enum-like (status, types)

### 2.1 — `Backend/app/Models/Flow/Flow.php`

```php
namespace App\Models\Flow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Flow extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'slug', 'description', 'is_active', 'purpose', 'settings', 'created_by', 'updated_by'];

    protected $casts = [
        'is_active' => 'boolean',
        'settings' => 'array',
    ];

    // Constantes de propósito
    public const PURPOSE_GENERAL = 'general';
    public const PURPOSE_SALES = 'sales';
    public const PURPOSE_SUPPORT = 'support';
    public const PURPOSE_SURVEY = 'survey';

    public function nodes(): HasMany { return $this->hasMany(FlowNode::class); }
    public function edges(): HasMany { return $this->hasMany(FlowEdge::class); }
    public function triggers(): HasMany { return $this->hasMany(FlowTrigger::class); }
    public function executions(): HasMany { return $this->hasMany(FlowExecution::class); }

    public function startNode()
    {
        return $this->nodes()->where('type', FlowNode::TYPE_START)->first();
    }
}
```

### 2.2 — `Backend/app/Models/Flow/FlowNode.php`

Debe definir **constantes públicas para todos los tipos de nodo**. Estos son los tipos que van a existir en Sichat (no copies todos los de Yamii, solo estos):

**Core (independientes de Microsip):**
- `TYPE_START = 'start'`
- `TYPE_END = 'end'`
- `TYPE_MESSAGE = 'message'`
- `TYPE_IMAGE = 'image'`
- `TYPE_VIDEO = 'video'`
- `TYPE_AUDIO = 'audio'`
- `TYPE_DOCUMENT = 'document'`
- `TYPE_LOCATION_REQUEST = 'location_request'`
- `TYPE_INTERACTIVE_BUTTONS = 'interactive_buttons'`
- `TYPE_INTERACTIVE_LIST = 'interactive_list'`
- `TYPE_CONDITION = 'condition'`
- `TYPE_WAIT_INPUT = 'wait_input'`
- `TYPE_DELAY = 'delay'`
- `TYPE_AI_MESSAGE = 'ai_message'`
- `TYPE_AI_COLLECT = 'ai_collect'`
- `TYPE_AI_CLASSIFY = 'ai_classify'`
- `TYPE_HANDOFF_HUMAN = 'handoff_human'`
- `TYPE_CANCEL_PROCESS = 'cancel_process'`
- `TYPE_SURVEY = 'survey'`

**Microsip (placeholders — los handlers vienen en Prompt 5):**
- `TYPE_MICROSIP_ARTICULO_PICKER = 'microsip_articulo_picker'`
- `TYPE_MICROSIP_BUSCAR_ARTICULO = 'microsip_buscar_articulo'`
- `TYPE_MICROSIP_MOSTRAR_ARTICULO = 'microsip_mostrar_articulo'`
- `TYPE_MICROSIP_AGREGAR_CARRITO = 'microsip_agregar_carrito'`
- `TYPE_MICROSIP_SHOW_CART = 'microsip_show_cart'`
- `TYPE_MICROSIP_IDENTIFICAR_CLIENTE = 'microsip_identificar_cliente'`
- `TYPE_MICROSIP_CONSULTA_SALDO = 'microsip_consulta_saldo'`
- `TYPE_MICROSIP_CHECK_STOCK = 'microsip_check_stock'`
- `TYPE_MICROSIP_CREAR_PEDIDO = 'microsip_crear_pedido'`
- `TYPE_MICROSIP_CREAR_REMISION = 'microsip_crear_remision'`
- `TYPE_MICROSIP_CREAR_FACTURA = 'microsip_crear_factura'`
- `TYPE_MICROSIP_VENTA_MOSTRADOR = 'microsip_venta_mostrador'`

Métodos requeridos:
- `flow(): BelongsTo`
- `outgoingEdges(): HasMany` (edges donde `source_node_id = this.id`)
- `incomingEdges(): HasMany` (edges donde `target_node_id = this.id`)
- `static getAllTypes(): array` — devuelve array con todas las constantes `TYPE_*`

Cast: `payload` → `array`.

### 2.3 — `Backend/app/Models/Flow/FlowEdge.php`

Fillable, casts, relaciones a `flow`, `source` (FlowNode), `target` (FlowNode).

### 2.4 — `Backend/app/Models/Flow/FlowTrigger.php`

Fillable, casts (`trigger_data` → array, `is_active` → boolean), relación a `flow`.

Constantes:
- `TYPE_KEYWORD = 'keyword'`
- `TYPE_FIRST_CONTACT = 'first_contact'`
- `TYPE_MANUAL = 'manual'`
- `TYPE_AFTER_FLOW = 'after_flow'`
- `TYPE_WEBHOOK = 'webhook'`

### 2.5 — `Backend/app/Models/Flow/FlowExecution.php`

Casts: `context` → array, `cart` → array, `last_input_at` → datetime, `paused_until` → datetime.

Constantes de status:
- `STATUS_ACTIVE = 'active'`
- `STATUS_AWAITING_INPUT = 'awaiting_input'`
- `STATUS_PAUSED = 'paused'`
- `STATUS_COMPLETED = 'completed'`
- `STATUS_CANCELLED = 'cancelled'`
- `STATUS_FAILED = 'failed'`
- `STATUS_HANDOFF = 'handoff'`

Relaciones: `flow`, `contact`, `currentNode` (FlowNode), `steps` (HasMany FlowExecutionStep).

Scopes útiles: `scopeActive($query)`, `scopeForContact($query, $contactId)`.

### 2.6 — `Backend/app/Models/Flow/FlowExecutionStep.php`

`$timestamps = false;` porque solo tiene `created_at`. Asignar manualmente o con `$dates`.

Fillable: `flow_execution_id`, `node_id`, `node_type`, `action`, `data`.
Cast: `data` → array, `created_at` → datetime.

Constantes de action:
- `ACTION_ENTER = 'enter'`
- `ACTION_SENT = 'sent'`
- `ACTION_AWAITING_INPUT = 'awaiting_input'`
- `ACTION_RECEIVED = 'received'`
- `ACTION_EXIT = 'exit'`
- `ACTION_CONDITION_BRANCH = 'condition_branch'`
- `ACTION_ERROR = 'error'`

### 2.7 — `Backend/app/Models/Microsip/MicrosipGrupoLinea.php`

`$table = 'microsip_grupos_lineas';`
Fillable, casts (`oculto` → boolean, `es_predet` → boolean, `fecha_hora_ult_modif` → datetime).

Scope: `scopeVisible($query)` → `where('oculto', false)`.

Relación lógica (no FK real, hidratada manualmente):
```php
public function lineas()
{
    return $this->hasMany(MicrosipLineaArticulo::class, 'grupo_linea_id', 'grupo_linea_id');
}
```

### 2.8 — `Backend/app/Models/Microsip/MicrosipLineaArticulo.php`

Similar al anterior. Relaciones:
```php
public function grupo()
{
    return $this->belongsTo(MicrosipGrupoLinea::class, 'grupo_linea_id', 'grupo_linea_id');
}

public function articulos()
{
    return $this->hasMany(MicrosipArticulo::class, 'linea_articulo_id', 'linea_articulo_id');
}
```

### 2.9 — `Backend/app/Models/Microsip/MicrosipArticulo.php`

Fillable amplio. Casts: `imprimir_notas_ventas`, `es_precio_variable`, `es_almacenable`, `es_juego` → boolean. `fecha_hora_ult_modif`, `synced_at` → datetime.

Constantes:
- `ESTATUS_ACTIVO = 'A'`
- `ESTATUS_VIGENCIA = 'V'`
- `ESTATUS_CANCELADO = 'C'`
- `ESTATUS_SUSPENDIDO = 'S'`
- `ESTATUS_BAJA = 'B'`
- `SEGUIMIENTO_NINGUNO = 'N'`
- `SEGUIMIENTO_LOTE = 'L'`
- `SEGUIMIENTO_SERIE = 'S'`

Scopes:
- `scopeActivos($query)` → `where('estatus', 'A')`
- `scopeBuscarFulltext($query, string $term)` — usa `MATCH...AGAINST` si MySQL, fallback a `LIKE` si no
- `scopePorLinea($query, int $lineaId)`

Relaciones: `linea` (BelongsTo), `claves` (HasMany MicrosipClaveArticulo), `precioLista` (HasOne MicrosipPrecioLista).

### 2.10 — `Backend/app/Models/Microsip/MicrosipClaveArticulo.php`

Fillable, casts. Relación a `articulo` por `articulo_id` lógico.

### 2.11 — `Backend/app/Models/Microsip/MicrosipPrecioEmpresa.php`

Constantes:
- `INTERNO_PRECIO_LISTA = 'L'`
- `INTERNO_PRECIO_MINIMO = 'M'`

### 2.12 — `Backend/app/Models/Microsip/MicrosipPrecioLista.php`

Fillable, casts (`precio` → decimal:6).

### 2.13 — `Backend/app/Models/Microsip/MicrosipSyncLog.php`

Fillable amplio. Casts: `cursor` → array, `started_at` → datetime, `finished_at` → datetime.

Constantes:
- `STATUS_RUNNING = 'running'`
- `STATUS_SUCCESS = 'success'`
- `STATUS_FAILED = 'failed'`
- `MODE_FULL = 'full'`
- `MODE_INCREMENTAL = 'incremental'`

### 2.14 — `Backend/app/Models/BotContactMicrosipCliente.php`

(Va en `app/Models/`, no en subcarpeta, porque es el puente entre dominios.)

Fillable. Casts: `match_metadata` → array, `linked_at` → datetime.

Constantes:
- `METHOD_PHONE_MATCH = 'phone_match'`
- `METHOD_RFC_CONFIRM = 'rfc_confirm'`
- `METHOD_AGENT_SET = 'agent_set'`

Relación: `contact` (BelongsTo Contact), `linkedBy` (BelongsTo User).

---

## Fase 3 — Relación inversa en Contact

Agrega un método **único** al modelo existente `Backend/app/Models/Contact.php`:

```php
public function microsipCliente()
{
    return $this->hasOne(\App\Models\BotContactMicrosipCliente::class);
}
```

Insértalo después de la última relación existente del modelo. **No modifiques nada más** del archivo. Si el modelo tiene relaciones similares en cierto orden, respeta ese orden y solo agrega esta una.

---

## Fase 4 — Verificación

Cuando termines de generar todos los archivos, ejecuta SOLO la siguiente verificación (no migres, no instales nada):

```bash
cd Backend && php artisan migrate:status
```

Esto debe **mostrar** las 15 migraciones nuevas como `Pending`. Si alguna sale como `Ran` significa que las corriste por error o que existe duplicado — **detente y reporta**.

Luego corre:

```bash
cd Backend && php -l app/Models/Flow/Flow.php
cd Backend && php -l app/Models/Flow/FlowNode.php
cd Backend && php -l app/Models/Flow/FlowEdge.php
cd Backend && php -l app/Models/Flow/FlowTrigger.php
cd Backend && php -l app/Models/Flow/FlowExecution.php
cd Backend && php -l app/Models/Flow/FlowExecutionStep.php
cd Backend && php -l app/Models/Microsip/MicrosipGrupoLinea.php
cd Backend && php -l app/Models/Microsip/MicrosipLineaArticulo.php
cd Backend && php -l app/Models/Microsip/MicrosipArticulo.php
cd Backend && php -l app/Models/Microsip/MicrosipClaveArticulo.php
cd Backend && php -l app/Models/Microsip/MicrosipPrecioEmpresa.php
cd Backend && php -l app/Models/Microsip/MicrosipPrecioLista.php
cd Backend && php -l app/Models/Microsip/MicrosipSyncLog.php
cd Backend && php -l app/Models/BotContactMicrosipCliente.php
cd Backend && php -l app/Models/Contact.php
```

Todos deben decir `No syntax errors detected`. Si alguno falla, corrígelo antes de cerrar el turno.

---

## Salida final esperada

Cuando termines, responde con **exactamente este formato**:

```
✅ Prompt 1 completado

Archivos creados:
- 15 migraciones en Backend/database/migrations/
- 14 modelos Eloquent (6 en Flow/, 7 en Microsip/, 1 en raíz)
- 1 método agregado a Contact.php

Migraciones pendientes según `migrate:status`: 15 (correcto)
Modelos compilados sin error de sintaxis: 14/14

Para ejecutar las migraciones manualmente:
  cd Backend && php artisan migrate

Hallazgos durante el trabajo (si hay):
- [bug/observación 1 — sin corregir]
- [bug/observación 2 — sin corregir]
- ninguno

Preguntas / decisiones pendientes para el siguiente prompt:
- [si alguna]
- ninguna
```

Nada más. Sin propuestas de siguiente paso, sin emojis decorativos.
