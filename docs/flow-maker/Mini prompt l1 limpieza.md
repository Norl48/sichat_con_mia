# MINI-PROMPT L1 — Limpieza y robustez post-Prompt 8

> **Cómo usar:** Sesión NUEVA en Claude Code, workspace `Sichat-vue`. Este es un prompt de calidad/robustez, no agrega features nuevas. Se puede ejecutar cualquier momento entre Prompt 8 y el lanzamiento a producción.

---

## Pre-requisitos

- ✅ Prompts 1-8 completados
- ✅ El simulador funciona pero deja basura en `contacts` y truena con nodos IA

---

## Contexto y objetivo

3 deudas detectadas en Prompt 8 + 2 catches adicionales que vamos a resolver de un tiro:

1. **Contactos basura `sim_*`** — cada simulación crea un `Contact` que nunca se limpia
2. **Stubs IA truenan el simulador** — `ai_message`, `ai_collect`, `ai_classify`, `survey` lanzan excepción si el flow llega a ellos sin DeepSeek configurado
3. **Modo "Microsip Real" antes de Prompt 5** — el toggle existe pero al llegar a un nodo Microsip lanza excepción cruda. UX pobre.
4. **Validación de IDs duplicados en `interactive_buttons`/`interactive_list`** — Vue Flow trona silenciosamente si dos handles tienen el mismo id
5. **`config:cache` rompe el proyecto** — porque hay `env()` fuera de archivos config (deuda anotada desde el 00-analisis)

---

## REGLAS CRÍTICAS

✅ Cambios pequeños, focalizados, sin reescribir nada.
✅ Cada fix se valida individualmente antes de pasar al siguiente.
✅ No tocar nada fuera de lo declarado.

❌ No agregar features nuevas.
❌ No instalar paquetes.
❌ No tocar migraciones (excepto crear índices nuevos si aplica).

---

## Fase 1 — Limpieza automática de contactos `sim_*`

**Problema:** `FlowSimulationService::getOrCreateSimulationContact()` crea un `Contact` con `phone = 'sim_xxxxx'` por cada `start()`. Nunca se borran.

**Solución:** comando de limpieza programable + soft-delete al `reset()`.

### 1.1 — Comando `cleanup:simulation-contacts`

Crea `Backend/app/Console/Commands/CleanupSimulationContacts.php`:

```php
<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\Flow\FlowExecution;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CleanupSimulationContacts extends Command
{
    protected $signature = 'cleanup:simulation-contacts
                            {--hours=24 : Borrar contactos sim_* más viejos que N horas}
                            {--dry-run : Solo mostrar lo que borraría sin tocar nada}';

    protected $description = 'Limpia contactos virtuales de simulación que ya no se usan';

    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $dryRun = $this->option('dry-run');
        $cutoff = now()->subHours($hours);

        $query = Contact::where('phone', 'like', 'sim_%')
            ->where('created_at', '<', $cutoff);

        $count = $query->count();
        $this->info("Encontrados {$count} contactos sim_* creados antes de {$cutoff->toDateTimeString()}");

        if ($count === 0) {
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->table(['ID', 'Phone', 'Created'], $query->take(10)->get(['id', 'phone', 'created_at'])->toArray());
            $this->warn("Dry-run activo, no se borró nada.");
            return self::SUCCESS;
        }

        // Borrar en cascada: contact → flow_executions (con is_simulation=true) → flow_execution_steps
        DB::transaction(function () use ($query) {
            $contactIds = $query->pluck('id')->all();

            // Borrar steps de ejecuciones de simulación de esos contactos
            $executionIds = FlowExecution::whereIn('contact_id', $contactIds)
                ->where('is_simulation', true)
                ->pluck('id')->all();
            DB::table('flow_execution_steps')->whereIn('flow_execution_id', $executionIds)->delete();

            // Borrar ejecuciones
            FlowExecution::whereIn('id', $executionIds)->delete();

            // Borrar contactos
            Contact::whereIn('id', $contactIds)->delete();
        });

        $this->info("✅ Borrados {$count} contactos sim_* + sus ejecuciones de simulación");
        return self::SUCCESS;
    }
}
```

### 1.2 — Schedule del cleanup

En `Backend/app/Console/Kernel.php` dentro de `schedule()`:

```php
$schedule->command('cleanup:simulation-contacts --hours=24')
    ->daily()
    ->at('03:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/cleanup-sim.log'));
```

### 1.3 — Modificar `FlowSimulationService::reset()`

Hoy borra ejecución y steps. Hacer que **también borre el Contact virtual** si era de simulación:

```php
public function reset(int $executionId): void
{
    $execution = FlowExecution::where('is_simulation', true)->with('contact')->find($executionId);
    if (!$execution) return;

    DB::transaction(function () use ($execution) {
        $execution->steps()->delete();
        $contactId = $execution->contact_id;
        $contact = $execution->contact;
        $execution->delete();

        // Si el contacto era virtual de simulación, borrarlo
        if ($contact && str_starts_with($contact->phone ?? '', 'sim_')) {
            // Verificar que no haya otras ejecuciones activas para este contacto
            $hasOther = FlowExecution::where('contact_id', $contactId)->exists();
            if (!$hasOther) $contact->delete();
        }
    });
}
```

---

## Fase 2 — Mock para handlers IA en simulación

**Problema:** `AiMessageNodeHandler`, `AiCollectNodeHandler`, `AiClassifyNodeHandler`, `SurveyNodeHandler` lanzan `FlowHandlerException` siempre. Si simulas un flow que los incluye, truena.

**Solución:** crear `AiMockHandler` análogo al `MicrosipMockHandler`. Se registra al final del provider, sobrescribiendo los stubs **solo cuando `is_simulation=true`**.

Más simple aún: hacer que los stubs detecten simulación y respondan mock.

### 2.1 — Modificar `AiMessageNodeHandler`

```php
public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
{
    // En simulación responde mock; en producción sigue lanzando excepción hasta que se implemente
    if ($execution->is_simulation) {
        $promptHint = $node->payload['prompt'] ?? 'sin prompt definido';
        $envelope = MessageEnvelope::text("[MOCK IA] Respuesta simulada para: " . mb_substr($promptHint, 0, 80));
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        return HandlerResult::advance();
    }

    throw new FlowHandlerException(
        'Handler ai_message no implementado todavía (viene en prompt posterior con DeepSeek)',
        $node->id
    );
}
```

Análogo para `ai_collect` (guarda en variable un valor mock):

```php
if ($execution->is_simulation) {
    $varName = $node->payload['variable_name'] ?? 'recolectado';
    $envelope = MessageEnvelope::text("[MOCK IA] Recolectado en `{$varName}`: 'valor de ejemplo'");
    $this->sendOrFail($execution, $node, $envelope);
    return HandlerResult::advance(null, [$varName => 'valor de ejemplo']);
}
```

Análogo `ai_classify` (toma la primera categoría como rama):

```php
if ($execution->is_simulation) {
    $categories = $node->payload['categories'] ?? ['general'];
    $first = is_array($categories) ? ($categories[0] ?? 'general') : 'general';
    $envelope = MessageEnvelope::text("[MOCK IA] Clasificado como: '{$first}'");
    $this->sendOrFail($execution, $node, $envelope);
    return HandlerResult::advance($first); // sourceHandle = categoría seleccionada
}
```

Y `survey` simplemente avanza:

```php
if ($execution->is_simulation) {
    $envelope = MessageEnvelope::text("[MOCK] Encuesta omitida en simulación");
    $this->sendOrFail($execution, $node, $envelope);
    return HandlerResult::advance();
}
```

---

## Fase 3 — UX cuando el simulador en modo "Real" llega a Microsip y puente está caído

**Problema:** si el toggle está en "Real" y el handler Microsip (cuando exista en Prompt 5) lanza `MicrosipBridgeUnavailableException`, hoy queda un error feo en la consola.

**Solución:** capturar específicamente esa excepción en `FlowSimulationService::continueWith()` y devolver un snapshot con un mensaje de error visible en el tab de Chat.

```php
public function continueWith(int $executionId, array $rawInput): array
{
    $execution = FlowExecution::where('is_simulation', true)->findOrFail($executionId);
    $userInput = $this->buildUserInputFromSimulation($rawInput);

    try {
        $this->executor->continueWith($execution, $userInput);
    } catch (\App\Services\Microsip\Exceptions\MicrosipBridgeUnavailableException $e) {
        // Registrar como step de error y devolver snapshot graceful
        app(FlowExecutionTracker::class)->recordError(
            $execution,
            null,
            new \RuntimeException('Puente Microsip no disponible. Considera usar modo Mock para probar este flujo.')
        );
        $execution->update(['status' => 'failed', 'error_message' => $e->getMessage()]);
    } catch (\App\Services\Flow\Exceptions\FlowHandlerException $e) {
        app(FlowExecutionTracker::class)->recordError($execution, null, $e);
        $execution->update(['status' => 'failed', 'error_message' => $e->getMessage()]);
    }

    return $this->buildSnapshot($execution->fresh());
}
```

Y en `SimulatorChatTab.vue`, mostrar `snapshot.status === 'failed'` con una banda de error visible:

```vue
<v-banner v-if="snapshot?.status === 'failed'" color="error" :icon="'mdi-alert-circle'">
  <template #text>
    <div class="text-body-2">
      <strong>Simulación detenida.</strong>
      Probablemente un nodo necesita conexión a Microsip y el puente no responde.
      Cambia el modo a "Mock" y reinicia la simulación.
    </div>
  </template>
</v-banner>
```

---

## Fase 4 — Validación de IDs duplicados en `ButtonsRepeater` y `ListSectionsRepeater`

**Problema:** Vue Flow necesita handles únicos por nodo. Si configuras dos botones con `id="opt_si"`, ambos handles colisionan y solo uno recibe click.

**Solución:** validación reactiva en los repeaters.

### 4.1 — `ButtonsRepeater.vue`

Agregar al script:

```javascript
import { computed } from 'vue';

const duplicateIds = computed(() => {
    const counts = {};
    items.value.forEach(b => {
        if (b.id) counts[b.id] = (counts[b.id] || 0) + 1;
    });
    return Object.keys(counts).filter(k => counts[k] > 1);
});

const hasError = computed(() => duplicateIds.value.length > 0);
```

Y en template agregar:

```vue
<v-alert v-if="hasError" type="error" variant="tonal" density="compact" class="mb-2">
  Hay IDs duplicados: <strong>{{ duplicateIds.join(', ') }}</strong>.
  Cada botón debe tener un ID único.
</v-alert>
```

Y en el input de ID, marcar el que está duplicado:

```vue
<v-text-field :model-value="b.id" label="ID interno"
              :error="duplicateIds.includes(b.id)"
              density="compact" hide-details variant="outlined"
              placeholder="ej: opt_a"
              @update:model-value="update(i, 'id', $event)" />
```

### 4.2 — Análogo en `ListSectionsRepeater.vue`

Verificar IDs únicos **a lo largo de TODAS las rows de TODAS las secciones** (no por sección):

```javascript
const duplicateRowIds = computed(() => {
    const counts = {};
    (props.modelValue || []).forEach(section => {
        (section.rows || []).forEach(row => {
            if (row.id) counts[row.id] = (counts[row.id] || 0) + 1;
        });
    });
    return Object.keys(counts).filter(k => counts[k] > 1);
});
```

Con su alerta correspondiente.

---

## Fase 5 — Eliminar `env()` fuera de configs

**Problema:** según `00-analisis.md` §10, hay llamadas a `env()` fuera de archivos `config/`. Eso rompe `php artisan config:cache` en producción.

**Solución:** identificar y mover a configs.

### 5.1 — Auditar

```bash
cd Backend
grep -rn "env(" app/ --include="*.php" | grep -v "// " | head -50
```

Listar todos los archivos que llaman `env()`. Para cada uno:

1. Si la variable ya existe en algún archivo de `config/`, cambiar `env('X')` por `config('archivo.x')`.
2. Si no, **crear** la entrada en el config más cercano semánticamente:
   - WhatsApp tokens → `config/services.php` o crear `config/whatsapp.php`
   - URLs externas → `config/services.php`
   - Claves de API → `config/services.php`

### 5.2 — Validar

Después de migrar todas las llamadas:

```bash
cd Backend
php artisan config:cache
php artisan route:list  # debe seguir funcionando
php artisan tinker
# Probar que las features que usaban env() siguen leyendo bien:
config('whatsapp.token'); // o el que aplique
```

Si todo carga, el cache de config queda viable y la app es production-ready.

```bash
# Limpia el cache al final del prompt
php artisan config:clear
```

---

## Fase 6 — Verificación

### Limpieza de contactos

```bash
cd Backend

# Crear varias simulaciones para llenar de basura
php artisan tinker
```

```php
for ($i = 0; $i < 5; $i++) {
    \App\Models\Contact::create(['phone' => 'sim_test_' . $i, 'name' => 'Test ' . $i, 'created_at' => now()->subHours(48)]);
}
```

```bash
# Dry-run primero
php artisan cleanup:simulation-contacts --hours=24 --dry-run
# Debería listar los 5

# Borrar
php artisan cleanup:simulation-contacts --hours=24
# Debería decir "✅ Borrados 5 contactos sim_*"

# Verificar
php artisan tinker
```

```php
\App\Models\Contact::where('phone', 'like', 'sim_%')->count(); // 0
```

### Mock IA

1. Crea un flow: `Inicio → ai_message → Texto ("Fin") → Fin`
2. Configura el payload del `ai_message` con `prompt: "saluda al cliente"`
3. Abre simulador, click Iniciar
4. Debe aparecer mensaje `[MOCK IA] Respuesta simulada para: saluda al cliente`
5. El flow continúa hasta el final sin truenan

### Validación IDs duplicados

1. Editor → nodo `interactive_buttons` → 2 botones con id `opt_a` ambos
2. Debe aparecer alerta roja "Hay IDs duplicados: opt_a"
3. Cambiar uno a `opt_b` → alerta desaparece

### Config cache

```bash
cd Backend
php artisan config:cache
php artisan tinker
```

```php
config('deepseek.api_key'); // debe devolver el valor real
config('microsip.url'); // idem
config('whatsapp.token'); // idem (si existe)
```

```bash
php artisan config:clear
```

---

## Salida final esperada

```
✅ Mini-Prompt L1 completado

Limpieza:
- Comando cleanup:simulation-contacts creado + scheduled diario 3 AM
- FlowSimulationService::reset() borra contacto sim_ asociado
- N contactos sim_* viejos borrados en prueba

Mocks IA:
- AiMessageNodeHandler: responde [MOCK IA] en simulación
- AiCollectNodeHandler: guarda 'valor de ejemplo' en variable
- AiClassifyNodeHandler: toma primera categoría como rama
- SurveyNodeHandler: avanza con mensaje de omisión

UX puente caído:
- FlowSimulationService::continueWith() captura MicrosipBridgeUnavailableException
- SimulatorChatTab.vue muestra banner de error con sugerencia "cambiar a Mock"

Validaciones IDs únicos:
- ButtonsRepeater.vue: alerta + marcado en rojo del input duplicado
- ListSectionsRepeater.vue: mismo patrón a nivel global de todas las rows

env() fuera de configs:
- Archivos auditados: [lista]
- Migrados a config(): [N llamadas]
- php artisan config:cache ahora corre sin romper nada

Hallazgos:
- [...]

Pendientes:
- Prompt 5: handlers Microsip reales (cuando puente esté listo)
- Prompt 9: widget web chat embebido
```