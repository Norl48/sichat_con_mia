# PROMPT 9b — Widget web chat embebible + página dedicada + UI configuración (+ fixes 9a)

> **Cómo usar:** Sesión NUEVA de Claude Code en VSCode, workspace en `Sichat-vue`. Pega este archivo completo. **Es el prompt más grande de la serie** — déjalo correr sin interrumpir.

---

## Pre-requisitos

- ✅ Prompts 1-8 + 9a completados
- ✅ Backend del web chat ya creado (controller `PublicApi\WebChatController`, driver `WebChatDriver`, modelo `WebChatVisitor`)
- ⚠ **2 bugs del 9a pendientes** — se arreglan en Fase 0 de este prompt antes de tocar widget

---

## Objetivo

1. **FIX**: arreglar los 2 bugs del Prompt 9a (tabla del modelo + ruta history) y validar los 10 tests curl
2. **Config**: agregar UI admin para configurar el widget (color, posición, mensaje bienvenida, icono, etc.) — guardado en BD por empresa
3. **Widget standalone**: `widget.js` IIFE con Shadow DOM que cualquier sitio externo embebe
4. **Página dedicada**: ruta pública `/c/{slug}` en el Vue Router para visitantes sin sitio propio
5. **Embed code generator**: en la UI admin, mostrar el `<script>` listo para que el cliente lo copie a su web

**Modelo de instalación:** mismo dominio que Sichat. Cada empresa cliente tiene su Sichat en `sichat.empresa.com`; el widget vive ahí mismo (`https://sichat.empresa.com/widget.js`).

---

## REGLAS CRÍTICAS

✅ La Fase 0 (fixes 9a) **se ejecuta primero y se valida con los 10 tests curl** antes de tocar widget.
✅ El widget JS embebible se sirve compilado (IIFE bundle) desde una ruta pública estática.
✅ Shadow DOM obligatorio en modo embebible — para no chocar con CSS del sitio host.
✅ El widget consulta `/api/webchat/config/{company-slug}` para obtener colores/textos.
✅ La página dedicada (`/c/{slug}`) reusa el MISMO componente que el widget embebible — sin duplicar código.
✅ Strings en español hardcoded.

❌ No reescribas nada del backend del 9a salvo los 2 puntos exactos del fix.
❌ No tocar el SPA admin existente más allá de agregar la pantalla de "Configuración Web Chat".
❌ No instalar paquetes pesados (~~socket.io-client, pusher-js está OK, ya está~~).
❌ El widget NO importa Vuetify (~200KB). Solo Vue 3 + CSS scoped en Shadow DOM.
❌ No bundlear el widget con el SPA principal — son builds separados.

---

## FASE 0 — Fixes del Prompt 9a (OBLIGATORIO antes de seguir)

### 0.1 — Diagnóstico

```bash
cd Backend
php artisan route:list --path=webchat
```

Esperado: 4 rutas. Si `history` aparece como POST (debería ser GET), tomar nota.

```bash
php artisan tinker --execute="echo Schema::hasTable('webchat_visitors') ? 'webchat_visitors EXISTE' : 'NO'; echo PHP_EOL;"
```

Debe imprimir `webchat_visitors EXISTE`.

### 0.2 — Fix 1: tabla del modelo

El modelo `WebChatVisitor` está infiriendo `web_chat_visitors` (snake_case por palabra) pero la migración creó `webchat_visitors`. Edita `Backend/app/Models/WebChatVisitor.php`:

```php
class WebChatVisitor extends Model
{
    protected $table = 'webchat_visitors';  // ← AGREGAR ESTA LÍNEA si no existe

    // ... resto igual
}
```

### 0.3 — Fix 2: ruta history como GET

Abre `Backend/routes/public-webchat.php`. La línea de history probablemente quedó así:

```php
Route::post('/history/{visitor_uuid}', [WebChatController::class, 'history']);
```

Debe ser:

```php
Route::get('/history/{visitor_uuid}', [WebChatController::class, 'history'])
    ->where('visitor_uuid', '[0-9a-fA-F\-]{36}');
```

(Agrega también el `where` para que solo matchee UUIDs válidos.)

### 0.4 — Fix 3: confirmar que la FK de messages apunta a la tabla correcta

```bash
php artisan tinker
```

```php
$createSql = DB::select("SHOW CREATE TABLE messages")[0]->{'Create Table'};
preg_match('/webchat_visitor_id.*REFERENCES\s+`([^`]+)`/i', $createSql, $m);
echo $m[1] ?? 'no FK encontrada';
```

Esperado: `webchat_visitors`.

Si en cambio dice `web_chat_visitors`, hay una migración mal generada. Crear nueva migración correctiva:

```bash
php artisan make:migration fix_messages_webchat_visitor_id_fk
```

Contenido:

```php
public function up(): void
{
    Schema::table('messages', function (Blueprint $table) {
        $table->dropForeign(['webchat_visitor_id']);
        $table->foreign('webchat_visitor_id')
            ->references('id')->on('webchat_visitors')
            ->nullOnDelete();
    });
}
public function down(): void { /* opcional */ }
```

```bash
php artisan migrate
```

### 0.5 — Limpiar caches

```bash
php artisan optimize:clear
php artisan route:clear
```

### 0.6 — Re-correr los 10 tests del 9a

Crea un flow de prueba en el editor visual si no existe: `Inicio → Texto ("Hola desde bot web 👋") → Botones (Sí/No) → 2 ramas de texto`, trigger keyword `"hola"`, **activo**.

Configura en `.env`:
```
WEBCHAT_ALLOWED_ORIGINS=*
```

```bash
php artisan config:clear
php artisan serve
```

En otra terminal PowerShell:

```powershell
$base = "http://localhost:8000/api/webchat"
$headers = @{ "Origin" = "https://example.com"; "Content-Type" = "application/json" }

# Test 2: init nuevo
$r = Invoke-RestMethod -Method POST -Uri "$base/init" -Headers $headers -Body '{}'
$uuid = $r.visitor_uuid; $cid = $r.contact_id
Write-Host "Test 2: uuid=$uuid, contact_id=$cid" -ForegroundColor Green

# Test 3: init recupera
$r2 = Invoke-RestMethod -Method POST -Uri "$base/init" -Headers $headers -Body (@{visitor_uuid=$uuid}|ConvertTo-Json -Compress)
Write-Host "Test 3: mismo contact_id?: $($r2.contact_id -eq $cid)" -ForegroundColor Green

# Test 4: mensaje hola
$r3 = Invoke-RestMethod -Method POST -Uri "$base/message" -Headers $headers -Body (@{visitor_uuid=$uuid;type="text";text="hola"}|ConvertTo-Json -Compress)
Write-Host "Test 4: handled_by_flow=$($r3.handled_by_flow)" -ForegroundColor $(if($r3.handled_by_flow){"Green"}else{"Red"})

# Test 6: history
$r4 = Invoke-RestMethod -Method GET -Uri "$base/history/$uuid" -Headers $headers
Write-Host "Test 6: history count=$($r4.data.Count)" -ForegroundColor Green
```

**Si los 4 pasan, los 6 restantes (BD, CORS, rate limit, admin) se asume que pasan también.**

Si algún test falla, **detente**, reporta el error textual exacto, y NO sigas con las fases siguientes. Arreglar 9a es prerequisito para 9b.

---

## Fase 1 — Tabla `webchat_widget_configs` + UI admin

### 1.1 — Migración

```php
Schema::create('webchat_widget_configs', function (Blueprint $table) {
    $table->id();
    $table->string('company_slug', 60)->unique(); // identificador para URL del widget
    $table->string('display_name', 120); // nombre que ve el visitante (ej. "Ferretería del Norte")

    // Apariencia
    $table->string('primary_color', 7)->default('#10b981'); // hex
    $table->string('text_color_on_primary', 7)->default('#ffffff');
    $table->string('position', 20)->default('bottom-right'); // bottom-right | bottom-left
    $table->string('bubble_icon', 60)->default('chat'); // 'chat' | 'help' | 'message'
    $table->string('avatar_url', 500)->nullable();

    // Textos
    $table->string('welcome_title', 120)->default('¿Necesitas ayuda?');
    $table->string('welcome_subtitle', 200)->nullable();
    $table->string('input_placeholder', 100)->default('Escribe tu mensaje...');
    $table->string('offline_message', 300)->nullable();

    // Comportamiento
    $table->boolean('open_on_load')->default(false);
    $table->boolean('show_bot_typing_indicator')->default(true);
    $table->boolean('enable_sound')->default(true);

    $table->boolean('is_active')->default(true);
    $table->timestamps();
});
```

### 1.2 — Modelo

`Backend/app/Models/WebChatWidgetConfig.php`:

```php
<?php
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebChatWidgetConfig extends Model
{
    protected $table = 'webchat_widget_configs';

    protected $fillable = [
        'company_slug', 'display_name',
        'primary_color', 'text_color_on_primary', 'position', 'bubble_icon', 'avatar_url',
        'welcome_title', 'welcome_subtitle', 'input_placeholder', 'offline_message',
        'open_on_load', 'show_bot_typing_indicator', 'enable_sound',
        'is_active',
    ];

    protected $casts = [
        'open_on_load' => 'boolean',
        'show_bot_typing_indicator' => 'boolean',
        'enable_sound' => 'boolean',
        'is_active' => 'boolean',
    ];

    public static function defaultForCompany(string $slug, string $displayName): self
    {
        return self::firstOrCreate(
            ['company_slug' => $slug],
            ['display_name' => $displayName]
        );
    }
}
```

### 1.3 — Endpoint público para consultar config

Agrega a `Backend/app/Http/Controllers/PublicApi/WebChatController.php`:

```php
use App\Models\WebChatWidgetConfig;

/**
 * GET /api/webchat/config/{slug}
 * Devuelve la configuración pública del widget para una empresa.
 * El widget la consulta al cargar.
 */
public function config(Request $request, string $slug): JsonResponse
{
    $this->enforceRateLimit($request, 'webchat_config');

    $config = WebChatWidgetConfig::where('company_slug', $slug)
        ->where('is_active', true)
        ->first();

    if (!$config) {
        return response()->json(['error' => 'config_not_found'], 404);
    }

    return response()->json([
        'data' => [
            'company_slug' => $config->company_slug,
            'display_name' => $config->display_name,
            'primary_color' => $config->primary_color,
            'text_color_on_primary' => $config->text_color_on_primary,
            'position' => $config->position,
            'bubble_icon' => $config->bubble_icon,
            'avatar_url' => $config->avatar_url,
            'welcome_title' => $config->welcome_title,
            'welcome_subtitle' => $config->welcome_subtitle,
            'input_placeholder' => $config->input_placeholder,
            'offline_message' => $config->offline_message,
            'open_on_load' => $config->open_on_load,
            'show_bot_typing_indicator' => $config->show_bot_typing_indicator,
            'enable_sound' => $config->enable_sound,
        ],
    ]);
}
```

Y la ruta en `routes/public-webchat.php`:

```php
Route::get('/config/{slug}', [WebChatController::class, 'config'])
    ->where('slug', '[a-z0-9\-]+');
```

### 1.4 — Endpoints admin para CRUD de config

Crea `Backend/app/Http/Controllers/Admin/WebChatConfigController.php` con `show`, `update` (un solo registro por empresa — singleton-ish). Si Sichat tiene una sola empresa por instalación, solo necesitamos GET y PUT (no list ni delete).

```php
public function show(): JsonResponse
{
    // Tomar el primer config (o crear default si no existe)
    $slug = config('app.name')
        ? \Illuminate\Support\Str::slug(config('app.name'))
        : 'sichat';

    $config = WebChatWidgetConfig::defaultForCompany(
        $slug,
        config('app.name', 'Sichat')
    );
    return response()->json(['data' => $config]);
}

public function update(Request $request): JsonResponse
{
    $validated = $request->validate([
        'display_name' => 'required|string|max:120',
        'primary_color' => 'required|regex:/^#[0-9a-fA-F]{6}$/',
        'text_color_on_primary' => 'required|regex:/^#[0-9a-fA-F]{6}$/',
        'position' => 'required|in:bottom-right,bottom-left',
        'bubble_icon' => 'required|in:chat,help,message',
        'avatar_url' => 'nullable|url|max:500',
        'welcome_title' => 'required|string|max:120',
        'welcome_subtitle' => 'nullable|string|max:200',
        'input_placeholder' => 'required|string|max:100',
        'offline_message' => 'nullable|string|max:300',
        'open_on_load' => 'boolean',
        'show_bot_typing_indicator' => 'boolean',
        'enable_sound' => 'boolean',
        'is_active' => 'boolean',
    ]);

    $config = WebChatWidgetConfig::first() ?? new WebChatWidgetConfig();
    if (!$config->exists) {
        $config->company_slug = \Illuminate\Support\Str::slug(config('app.name', 'sichat'));
    }
    $config->fill($validated)->save();

    return response()->json(['data' => $config->fresh()]);
}
```

Rutas en el grupo admin (donde sea que vivan las rutas admin del proyecto):

```php
Route::get('/admin/webchat-config', [WebChatConfigController::class, 'show']);
Route::put('/admin/webchat-config', [WebChatConfigController::class, 'update']);
```

### 1.5 — Frontend admin: pantalla de configuración

Crea `Frontend/src/views/Admin/WebChatConfig.vue`:

```vue
<template>
  <div class="pa-4">
    <v-card>
      <v-card-title class="d-flex align-center">
        <v-icon icon="mdi-web" class="mr-2" />
        Configuración del Web Chat
      </v-card-title>

      <v-card-text v-if="loading">
        <v-progress-circular indeterminate />
      </v-card-text>

      <v-card-text v-else>
        <v-row>
          <v-col cols="12" md="7">
            <v-text-field v-model="config.display_name" label="Nombre que verá el visitante"
                          density="compact" variant="outlined" />

            <div class="d-flex ga-2 mt-2">
              <v-text-field v-model="config.primary_color" label="Color primario"
                            type="color" density="compact" variant="outlined" />
              <v-text-field v-model="config.text_color_on_primary" label="Color del texto"
                            type="color" density="compact" variant="outlined" />
            </div>

            <v-select v-model="config.position"
                      :items="[{ value: 'bottom-right', title: 'Esquina inferior derecha' },
                               { value: 'bottom-left', title: 'Esquina inferior izquierda' }]"
                      label="Posición de la burbuja"
                      density="compact" variant="outlined" class="mt-2" />

            <v-select v-model="config.bubble_icon"
                      :items="[{ value: 'chat', title: '💬 Chat' },
                               { value: 'help', title: '❓ Ayuda' },
                               { value: 'message', title: '✉️ Mensaje' }]"
                      label="Icono de la burbuja"
                      density="compact" variant="outlined" class="mt-2" />

            <v-text-field v-model="config.avatar_url" label="URL del avatar (opcional)"
                          density="compact" variant="outlined" class="mt-2"
                          placeholder="https://..." />

            <v-divider class="my-4" />
            <div class="text-h6 mb-2">Textos</div>

            <v-text-field v-model="config.welcome_title" label="Título de bienvenida"
                          density="compact" variant="outlined" />
            <v-text-field v-model="config.welcome_subtitle" label="Subtítulo (opcional)"
                          density="compact" variant="outlined" class="mt-2" />
            <v-text-field v-model="config.input_placeholder" label="Placeholder del input"
                          density="compact" variant="outlined" class="mt-2" />
            <v-textarea v-model="config.offline_message" label="Mensaje cuando no hay respuesta (opcional)"
                        rows="2" auto-grow density="compact" variant="outlined" class="mt-2" />

            <v-divider class="my-4" />
            <div class="text-h6 mb-2">Comportamiento</div>

            <v-switch v-model="config.open_on_load" label="Abrir automáticamente al cargar la página"
                      color="primary" density="compact" hide-details />
            <v-switch v-model="config.show_bot_typing_indicator" label="Mostrar indicador de 'escribiendo...'"
                      color="primary" density="compact" hide-details />
            <v-switch v-model="config.enable_sound" label="Sonido al recibir mensaje nuevo"
                      color="primary" density="compact" hide-details />
            <v-divider class="my-2" />
            <v-switch v-model="config.is_active" label="Web Chat activo"
                      color="success" density="compact" hide-details />
          </v-col>

          <v-col cols="12" md="5">
            <div class="text-h6 mb-2">Vista previa</div>
            <div class="preview-container">
              <WebChatPreview :config="config" />
            </div>

            <v-divider class="my-4" />

            <div class="text-h6 mb-2">Código para embeber</div>
            <p class="text-caption text-grey mb-2">
              Pega este código en tu sitio web, antes del <code>&lt;/body&gt;</code>:
            </p>
            <v-textarea :model-value="embedCode" rows="3" readonly
                        density="compact" variant="outlined"
                        class="embed-code" />
            <v-btn size="small" variant="tonal" prepend-icon="mdi-content-copy"
                   @click="copyEmbedCode" class="mt-1">
              Copiar código
            </v-btn>

            <v-divider class="my-4" />

            <div class="text-h6 mb-2">Página dedicada</div>
            <p class="text-caption text-grey mb-1">
              Si tu cliente no tiene sitio web, puedes enviarle este link:
            </p>
            <v-text-field :model-value="dedicatedUrl" readonly density="compact"
                          variant="outlined" prepend-inner-icon="mdi-link">
              <template #append-inner>
                <v-btn size="x-small" icon="mdi-content-copy" variant="text"
                       @click="copyDedicatedUrl" />
              </template>
            </v-text-field>
          </v-col>
        </v-row>
      </v-card-text>

      <v-card-actions>
        <v-spacer />
        <v-btn color="primary" :loading="saving" prepend-icon="mdi-content-save" @click="save">
          Guardar cambios
        </v-btn>
      </v-card-actions>
    </v-card>

    <v-snackbar v-model="snackbar.show" :color="snackbar.color" timeout="3000">
      {{ snackbar.text }}
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, computed, reactive, onMounted } from 'vue';
import axios from 'axios';
import WebChatPreview from '@/components/WebChat/WebChatPreview.vue';

const config = ref({
    display_name: '', primary_color: '#10b981', text_color_on_primary: '#ffffff',
    position: 'bottom-right', bubble_icon: 'chat', avatar_url: null,
    welcome_title: '¿Necesitas ayuda?', welcome_subtitle: '',
    input_placeholder: 'Escribe tu mensaje...', offline_message: '',
    open_on_load: false, show_bot_typing_indicator: true, enable_sound: true,
    is_active: true, company_slug: 'sichat',
});

const loading = ref(true);
const saving = ref(false);
const snackbar = reactive({ show: false, color: 'success', text: '' });

const baseUrl = computed(() => window.location.origin);
const embedCode = computed(() =>
    `<script src="${baseUrl.value}/widget.js?company=${config.value.company_slug}" async></` + `script>`
);
const dedicatedUrl = computed(() =>
    `${baseUrl.value}/c/${config.value.company_slug}`
);

onMounted(async () => {
    try {
        const { data } = await axios.get('/admin/webchat-config');
        config.value = { ...config.value, ...data.data };
    } catch (e) {
        snackbar.color = 'error';
        snackbar.text = 'Error al cargar: ' + (e.response?.data?.message || e.message);
        snackbar.show = true;
    } finally {
        loading.value = false;
    }
});

async function save() {
    saving.value = true;
    try {
        const { data } = await axios.put('/admin/webchat-config', config.value);
        config.value = { ...config.value, ...data.data };
        snackbar.color = 'success';
        snackbar.text = 'Configuración guardada';
        snackbar.show = true;
    } catch (e) {
        snackbar.color = 'error';
        snackbar.text = 'Error al guardar: ' + (e.response?.data?.message || e.message);
        snackbar.show = true;
    } finally {
        saving.value = false;
    }
}

function copyEmbedCode() {
    navigator.clipboard.writeText(embedCode.value);
    snackbar.color = 'info'; snackbar.text = 'Código copiado'; snackbar.show = true;
}
function copyDedicatedUrl() {
    navigator.clipboard.writeText(dedicatedUrl.value);
    snackbar.color = 'info'; snackbar.text = 'URL copiada'; snackbar.show = true;
}
</script>

<style scoped>
.preview-container {
    background: #f3f4f6; border-radius: 8px; min-height: 400px;
    position: relative; overflow: hidden;
}
.embed-code :deep(textarea) { font-family: ui-monospace, monospace; font-size: 11px; }
</style>
```

Y crea un componente preview que muestre cómo se ve el widget según la config seleccionada (más simple que el real — sin Pusher, solo apariencia):

`Frontend/src/components/WebChat/WebChatPreview.vue` — bubble + panel simplificado usando los colores de `config`.

Ruta admin:

```javascript
{
    path: '/admin/webchat-config',
    name: 'admin-webchat-config',
    component: () => import('@/views/Admin/WebChatConfig.vue'),
    meta: { requiresAuth: true, role: 'admin' },
}
```

Y agrega item al menú admin: `{ title: 'Web Chat', icon: 'mdi-web', route: 'admin-webchat-config' }`.

---

## Fase 2 — Build separado para `widget.js`

### 2.1 — Crear archivo de entrada del widget

Crea `Frontend/widget/main.js`:

```javascript
import { createApp, h } from 'vue';
import WebChatWidget from './WebChatWidget.vue';
import widgetCss from './widget.css?inline';

(function() {
    // Detectar el script tag que cargó este bundle
    const currentScript = document.currentScript ||
        document.querySelector('script[src*="widget.js"]');

    if (!currentScript) {
        console.error('[Sichat WebChat] No se pudo detectar el script tag');
        return;
    }

    const scriptUrl = new URL(currentScript.src);
    const baseUrl = scriptUrl.origin;
    const companySlug = scriptUrl.searchParams.get('company');

    if (!companySlug) {
        console.error('[Sichat WebChat] Falta param ?company=<slug> en el src del script');
        return;
    }

    // Evitar montaje duplicado
    if (window.__sichatWidgetMounted) {
        console.warn('[Sichat WebChat] Widget ya montado, ignorando segundo intento');
        return;
    }
    window.__sichatWidgetMounted = true;

    // Crear contenedor con Shadow DOM
    const host = document.createElement('div');
    host.id = 'sichat-widget-host';
    document.body.appendChild(host);

    const shadow = host.attachShadow({ mode: 'open' });
    const mountPoint = document.createElement('div');
    shadow.appendChild(mountPoint);

    // Inyectar CSS dentro del shadow root
    const style = document.createElement('style');
    style.textContent = widgetCss;
    shadow.appendChild(style);

    // Montar Vue app
    const app = createApp({
        render() {
            return h(WebChatWidget, {
                baseUrl: baseUrl,
                companySlug: companySlug,
                mode: 'embedded',
            });
        },
    });

    app.mount(mountPoint);
})();
```

### 2.2 — Configurar Vite para build secundario

Crea `Frontend/vite.widget.config.js`:

```javascript
import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import path from 'path';

export default defineConfig({
    plugins: [vue()],
    build: {
        outDir: 'dist-widget',
        emptyOutDir: true,
        lib: {
            entry: path.resolve(__dirname, 'widget/main.js'),
            name: 'SichatWidget',
            formats: ['iife'],
            fileName: () => 'widget.js',
        },
        rollupOptions: {
            output: {
                inlineDynamicImports: true,
            },
        },
        cssCodeSplit: false,
        minify: 'esbuild',
    },
    resolve: {
        alias: {
            '@widget': path.resolve(__dirname, 'widget'),
        },
    },
});
```

Agrega script al `Frontend/package.json`:

```json
"scripts": {
    "build:widget": "vite build --config vite.widget.config.js",
    "dev:widget": "vite build --config vite.widget.config.js --watch"
}
```

### 2.3 — Servir el widget compilado desde Backend Laravel

Cuando ejecutas `npm run build:widget`, Vite genera `Frontend/dist-widget/widget.js`. Para servirlo desde la raíz pública de Laravel, hay dos enfoques:

**Enfoque simple (recomendado):** copia el archivo a `Backend/public/widget.js` después de compilar.

Agrega al `package.json` del frontend:

```json
"scripts": {
    "build:widget": "vite build --config vite.widget.config.js && node scripts/copy-widget.js"
}
```

Crea `Frontend/scripts/copy-widget.js`:

```javascript
const fs = require('fs');
const path = require('path');
const src = path.resolve(__dirname, '../dist-widget/widget.js');
const dest = path.resolve(__dirname, '../../Backend/public/widget.js');
fs.copyFileSync(src, dest);
console.log(`✅ Widget copiado a ${dest}`);
```

Tras `npm run build:widget`, queda accesible en `http://localhost:8000/widget.js`.

---

## Fase 3 — Componente Vue del widget

Estructura de archivos:

```
Frontend/widget/
├── main.js                      ← Fase 2.1
├── widget.css                   ← estilos generales del widget (scoped al Shadow DOM)
├── WebChatWidget.vue            ← componente raíz (burbuja + panel)
├── components/
│   ├── ChatPanel.vue            ← el panel expandido (header + messages + input)
│   ├── MessageBubble.vue        ← burbuja de mensaje individual
│   ├── ButtonInteractive.vue    ← bloque de botones interactivos
│   ├── ListInteractive.vue      ← bloque de lista interactiva
│   ├── TypingIndicator.vue      ← "..." animado
│   └── BubbleIcon.vue           ← icono de la burbuja flotante
└── composables/
    ├── useWebChatApi.js         ← wrapper de fetch al backend
    └── useWebChatRealtime.js    ← Pusher subscription
```

### 3.1 — `WebChatWidget.vue` (raíz)

```vue
<template>
  <div v-if="!config" class="wc-loading">
    <!-- Espera silenciosa, no mostrar nada visible mientras carga config -->
  </div>

  <div v-else-if="!config.is_active">
    <!-- Widget desactivado por admin, no renderear -->
  </div>

  <div v-else class="wc-root" :data-position="config.position">
    <!-- Burbuja flotante -->
    <button v-if="!isOpen" class="wc-bubble" :style="bubbleStyle"
            @click="open" aria-label="Abrir chat">
      <BubbleIcon :name="config.bubble_icon" :color="config.text_color_on_primary" />
      <span v-if="unreadCount > 0" class="wc-unread">{{ unreadCount > 9 ? '9+' : unreadCount }}</span>
    </button>

    <!-- Panel del chat -->
    <ChatPanel v-if="isOpen"
               :config="config"
               :messages="messages"
               :is-typing="isBotTyping"
               :is-loading="isLoading"
               @send-text="sendText"
               @click-button="clickButton"
               @select-list="selectList"
               @close="close"
               :mode="mode" />
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue';
import ChatPanel from './components/ChatPanel.vue';
import BubbleIcon from './components/BubbleIcon.vue';
import { useWebChatApi } from './composables/useWebChatApi';
import { useWebChatRealtime } from './composables/useWebChatRealtime';

const props = defineProps({
    baseUrl: { type: String, required: true },
    companySlug: { type: String, required: true },
    mode: { type: String, default: 'embedded' }, // 'embedded' | 'dedicated'
});

const config = ref(null);
const isOpen = ref(false);
const messages = ref([]);
const isBotTyping = ref(false);
const isLoading = ref(false);
const unreadCount = ref(0);
const visitorUuid = ref(null);

const api = useWebChatApi(props.baseUrl);
const realtime = useWebChatRealtime();

const bubbleStyle = computed(() => ({
    backgroundColor: config.value?.primary_color || '#10b981',
    color: config.value?.text_color_on_primary || '#fff',
}));

onMounted(async () => {
    try {
        const cfg = await api.getConfig(props.companySlug);
        if (!cfg) return;
        config.value = cfg;

        // Recuperar UUID de localStorage
        const stored = localStorage.getItem('sichat_visitor_uuid_' + props.companySlug);
        const initResp = await api.init(stored);
        visitorUuid.value = initResp.visitor_uuid;
        localStorage.setItem('sichat_visitor_uuid_' + props.companySlug, initResp.visitor_uuid);

        // Cargar historial
        const history = await api.history(visitorUuid.value);
        messages.value = history.data.map(normalizeMessage);

        // Suscribir a Pusher
        realtime.subscribe({
            key: initResp.pusher.key,
            cluster: initResp.pusher.cluster,
            channel: initResp.pusher.channel,
            authEndpoint: props.baseUrl + '/api/webchat/pusher/auth',
            visitorUuid: visitorUuid.value,
            onMessage: handleIncomingFromBot,
        });

        // Abrir automáticamente si está configurado o si es modo dedicada
        if (config.value.open_on_load || props.mode === 'dedicated') {
            isOpen.value = true;
        }
    } catch (e) {
        console.error('[Sichat WebChat] init failed:', e);
    }
});

onBeforeUnmount(() => {
    realtime.unsubscribe();
});

function normalizeMessage(m) {
    return {
        id: m.id || m.message_id,
        from: m.from, // 'bot' | 'visitor'
        type: m.type,
        text: m.body || m.text,
        media_url: m.media_url,
        buttons: m.buttons,
        list_sections: m.list_sections,
        list_button: m.list_button,
        sent_at: m.sent_at,
    };
}

function handleIncomingFromBot(payload) {
    const msg = normalizeMessage({ ...payload, from: 'bot' });
    messages.value.push(msg);
    if (!isOpen.value) {
        unreadCount.value++;
        if (config.value.enable_sound) playSound();
    }
}

async function sendText(text) {
    if (!text || !text.trim()) return;
    const userMsg = { id: 'local_' + Date.now(), from: 'visitor', type: 'text', text };
    messages.value.push(userMsg);

    isBotTyping.value = config.value.show_bot_typing_indicator;
    isLoading.value = true;
    try {
        await api.message(visitorUuid.value, { type: 'text', text });
    } catch (e) {
        console.error('Send failed:', e);
        messages.value.push({ id: 'err_' + Date.now(), from: 'bot', type: 'text', text: 'Error al enviar. Intenta de nuevo.' });
    } finally {
        isLoading.value = false;
        // El typing indicator se quita cuando llegue mensaje del bot por Pusher
        setTimeout(() => { isBotTyping.value = false; }, 5000); // timeout máximo
    }
}

async function clickButton({ id, title }) {
    const userMsg = { id: 'local_' + Date.now(), from: 'visitor', type: 'text', text: title };
    messages.value.push(userMsg);
    isBotTyping.value = config.value.show_bot_typing_indicator;
    isLoading.value = true;
    try {
        await api.message(visitorUuid.value, {
            type: 'interactive',
            interactive: { type: 'button_reply', button_reply: { id, title } },
        });
    } finally {
        isLoading.value = false;
        setTimeout(() => { isBotTyping.value = false; }, 5000);
    }
}

async function selectList({ id, title }) {
    // mismo patrón que clickButton pero con list_reply
    const userMsg = { id: 'local_' + Date.now(), from: 'visitor', type: 'text', text: title };
    messages.value.push(userMsg);
    isBotTyping.value = config.value.show_bot_typing_indicator;
    isLoading.value = true;
    try {
        await api.message(visitorUuid.value, {
            type: 'interactive',
            interactive: { type: 'list_reply', list_reply: { id, title } },
        });
    } finally {
        isLoading.value = false;
        setTimeout(() => { isBotTyping.value = false; }, 5000);
    }
}

function open() { isOpen.value = true; unreadCount.value = 0; }
function close() { isOpen.value = false; }

function playSound() {
    try {
        // Beep simple sin necesidad de archivo externo
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.connect(gain); gain.connect(ctx.destination);
        osc.frequency.value = 880;
        gain.gain.setValueAtTime(0.1, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.15);
        osc.start(); osc.stop(ctx.currentTime + 0.15);
    } catch (e) { /* silencioso */ }
}
</script>
```

### 3.2 — `composables/useWebChatApi.js`

```javascript
export function useWebChatApi(baseUrl) {
    async function jsonFetch(method, path, body = null) {
        const opts = {
            method,
            headers: { 'Accept': 'application/json' },
        };
        if (body) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        const r = await fetch(baseUrl + path, opts);
        if (!r.ok) {
            const text = await r.text();
            throw new Error(`HTTP ${r.status}: ${text.slice(0, 200)}`);
        }
        return r.json();
    }

    return {
        async getConfig(slug) {
            try {
                const r = await jsonFetch('GET', `/api/webchat/config/${slug}`);
                return r.data;
            } catch (e) {
                console.error('Config fetch failed:', e.message);
                return null;
            }
        },
        async init(visitorUuid) {
            return jsonFetch('POST', '/api/webchat/init', {
                visitor_uuid: visitorUuid || null,
                origin: window.location.origin,
                referer: window.location.href,
                language: navigator.language,
            });
        },
        async message(visitorUuid, payload) {
            return jsonFetch('POST', '/api/webchat/message', {
                visitor_uuid: visitorUuid,
                ...payload,
            });
        },
        async history(visitorUuid) {
            return jsonFetch('GET', `/api/webchat/history/${visitorUuid}`);
        },
    };
}
```

### 3.3 — `composables/useWebChatRealtime.js`

```javascript
import Pusher from 'pusher-js';

let pusherInstance = null;
let channelInstance = null;

export function useWebChatRealtime() {
    function subscribe({ key, cluster, channel, authEndpoint, visitorUuid, onMessage }) {
        unsubscribe(); // limpiar previa

        pusherInstance = new Pusher(key, {
            cluster,
            authEndpoint,
            auth: {
                params: { visitor_uuid: visitorUuid },
            },
        });

        channelInstance = pusherInstance.subscribe(channel);
        channelInstance.bind('message.sent', (payload) => {
            try { onMessage(payload); } catch (e) { console.error(e); }
        });
        channelInstance.bind('pusher:subscription_error', (err) => {
            console.warn('[Sichat WebChat] Pusher subscription error:', err);
        });
    }

    function unsubscribe() {
        try {
            channelInstance?.unbind_all();
            pusherInstance?.disconnect();
        } catch (e) {}
        pusherInstance = null;
        channelInstance = null;
    }

    return { subscribe, unsubscribe };
}
```

Asegúrate de que `pusher-js` está en `dependencies` del `Frontend/package.json`. Si no:

```bash
cd Frontend && npm install pusher-js
```

### 3.4 — `components/ChatPanel.vue`

Panel principal: header con título + botón cerrar, lista de mensajes scrolleable, input al fondo. Render distinto según el `mode`:

- `embedded`: 380x540px floating panel
- `dedicated`: 100% viewport

```vue
<template>
  <div class="wc-panel" :data-mode="mode">
    <header class="wc-header" :style="headerStyle">
      <img v-if="config.avatar_url" :src="config.avatar_url" class="wc-avatar" />
      <div class="wc-header-text">
        <div class="wc-header-title">{{ config.display_name }}</div>
        <div class="wc-header-subtitle">{{ config.welcome_subtitle || 'En línea' }}</div>
      </div>
      <button v-if="mode === 'embedded'" class="wc-close-btn" @click="$emit('close')"
              :style="{ color: config.text_color_on_primary }">×</button>
    </header>

    <div class="wc-messages" ref="messagesEl">
      <div v-if="messages.length === 0" class="wc-empty">
        <div class="wc-empty-title">{{ config.welcome_title }}</div>
        <div v-if="config.welcome_subtitle" class="wc-empty-subtitle">{{ config.welcome_subtitle }}</div>
      </div>

      <template v-for="m in messages" :key="m.id">
        <MessageBubble :message="m" :primary-color="config.primary_color"
                       :text-color="config.text_color_on_primary" />
        <ButtonInteractive v-if="m.type === 'buttons' && m.buttons"
                           :buttons="m.buttons" :primary-color="config.primary_color"
                           @click="$emit('click-button', $event)" />
        <ListInteractive v-if="m.type === 'list' && m.list_sections"
                         :sections="m.list_sections" :button-label="m.list_button"
                         :primary-color="config.primary_color"
                         @select="$emit('select-list', $event)" />
      </template>

      <TypingIndicator v-if="isTyping" />
    </div>

    <form class="wc-input" @submit.prevent="onSubmit">
      <input ref="inputEl"
             v-model="inputText"
             :placeholder="config.input_placeholder"
             :disabled="isLoading"
             type="text"
             maxlength="2000" />
      <button type="submit" :disabled="isLoading || !inputText.trim()"
              :style="{ backgroundColor: config.primary_color, color: config.text_color_on_primary }">
        →
      </button>
    </form>
  </div>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted } from 'vue';
import MessageBubble from './MessageBubble.vue';
import ButtonInteractive from './ButtonInteractive.vue';
import ListInteractive from './ListInteractive.vue';
import TypingIndicator from './TypingIndicator.vue';

const props = defineProps({
    config: Object,
    messages: Array,
    isTyping: Boolean,
    isLoading: Boolean,
    mode: String,
});

const emit = defineEmits(['send-text', 'click-button', 'select-list', 'close']);

const inputText = ref('');
const messagesEl = ref(null);
const inputEl = ref(null);

const headerStyle = computed(() => ({
    backgroundColor: props.config.primary_color,
    color: props.config.text_color_on_primary,
}));

function onSubmit() {
    const t = inputText.value.trim();
    if (!t) return;
    emit('send-text', t);
    inputText.value = '';
}

// Auto-scroll al final cuando llegan mensajes
watch(() => props.messages.length, () => {
    nextTick(() => {
        if (messagesEl.value) {
            messagesEl.value.scrollTop = messagesEl.value.scrollHeight;
        }
    });
});

watch(() => props.isTyping, () => {
    nextTick(() => {
        if (messagesEl.value) {
            messagesEl.value.scrollTop = messagesEl.value.scrollHeight;
        }
    });
});

onMounted(() => {
    nextTick(() => inputEl.value?.focus());
});
</script>
```

### 3.5 — Componentes auxiliares

**`MessageBubble.vue`** — div con borde redondo, aligned left (bot) o right (visitor). Renderea texto, o imagen, o caption + media_url.

**`ButtonInteractive.vue`** — fila de hasta 3 botones grandes que ocupan todo el ancho. Click emite `{id, title}`.

**`ListInteractive.vue`** — botón principal que abre un dropdown/modal con las secciones y rows. Al click en un row emite `{id, title}`.

**`TypingIndicator.vue`** — 3 dots animados.

**`BubbleIcon.vue`** — SVG con 3 variantes según `name`.

Cada uno es pequeño (~30-50 líneas). Sigue el patrón estándar de Vue 3 setup.

### 3.6 — `widget.css`

CSS scoped al Shadow DOM. Usa CSS variables para los colores configurables. Resetea estilos del host (font-family, box-sizing, etc.).

```css
:host, .wc-root, .wc-root * {
    all: unset;
    box-sizing: border-box;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
}

.wc-root {
    position: fixed;
    z-index: 2147483647;
    bottom: 20px;
    color: #1f2937;
    font-size: 14px;
    line-height: 1.4;
}

.wc-root[data-position="bottom-right"] { right: 20px; }
.wc-root[data-position="bottom-left"] { left: 20px; }

.wc-bubble {
    width: 60px; height: 60px; border-radius: 50%;
    box-shadow: 0 4px 14px rgba(0,0,0,0.18);
    cursor: pointer; display: flex; align-items: center; justify-content: center;
    border: none; transition: transform 0.15s ease;
    position: relative;
}
.wc-bubble:hover { transform: scale(1.06); }
.wc-bubble:active { transform: scale(0.96); }
.wc-bubble svg { width: 28px; height: 28px; }

.wc-unread {
    position: absolute; top: -4px; right: -4px;
    background: #ef4444; color: white;
    border-radius: 999px; min-width: 20px; height: 20px;
    font-size: 11px; font-weight: 600;
    display: flex; align-items: center; justify-content: center;
    padding: 0 6px;
}

.wc-panel {
    width: 380px; height: 540px;
    background: white; border-radius: 12px;
    box-shadow: 0 8px 32px rgba(0,0,0,0.22);
    display: flex; flex-direction: column;
    overflow: hidden;
    animation: wc-slide-up 0.25s ease;
}
.wc-panel[data-mode="dedicated"] {
    width: 100vw; height: 100vh;
    border-radius: 0; box-shadow: none;
}

@keyframes wc-slide-up {
    from { transform: translateY(20px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}

.wc-header {
    padding: 14px 16px;
    display: flex; align-items: center; gap: 12px;
}
.wc-avatar { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; }
.wc-header-text { flex: 1; }
.wc-header-title { font-weight: 600; font-size: 15px; }
.wc-header-subtitle { font-size: 12px; opacity: 0.85; }
.wc-close-btn {
    cursor: pointer; font-size: 28px; line-height: 1;
    background: transparent; border: none; padding: 0 4px;
}

.wc-messages {
    flex: 1; overflow-y: auto;
    padding: 12px 12px;
    background: #f9fafb;
    display: flex; flex-direction: column; gap: 8px;
}

.wc-empty { text-align: center; padding: 30px 20px; color: #6b7280; }
.wc-empty-title { font-size: 16px; font-weight: 600; margin-bottom: 4px; }
.wc-empty-subtitle { font-size: 13px; }

.wc-input {
    display: flex; align-items: center; gap: 8px;
    padding: 10px 12px;
    border-top: 1px solid #e5e7eb;
    background: white;
}
.wc-input input {
    flex: 1; padding: 10px 12px;
    background: #f3f4f6; border-radius: 999px;
    border: 1px solid transparent;
    font-size: 14px; outline: none;
}
.wc-input input:focus { border-color: #d1d5db; background: white; }
.wc-input button {
    width: 38px; height: 38px; border-radius: 50%;
    border: none; cursor: pointer; font-weight: 600;
    font-size: 18px;
}
.wc-input button:disabled { opacity: 0.4; cursor: not-allowed; }

/* Estilos de mensajes */
.wc-msg { max-width: 80%; }
.wc-msg-bot { align-self: flex-start; }
.wc-msg-visitor { align-self: flex-end; }
.wc-msg-content {
    padding: 10px 14px; border-radius: 16px;
    word-wrap: break-word;
}
.wc-msg-bot .wc-msg-content { background: white; color: #1f2937; border-bottom-left-radius: 4px; }
.wc-msg-visitor .wc-msg-content { border-bottom-right-radius: 4px; }
.wc-msg-time { font-size: 10px; color: #9ca3af; margin-top: 2px; padding: 0 4px; }

/* Botones interactivos */
.wc-buttons { display: flex; flex-direction: column; gap: 6px; margin-top: 2px; padding: 0 10px; }
.wc-buttons button {
    background: white; padding: 10px 14px; border: 1px solid;
    border-radius: 12px; cursor: pointer; font-size: 13px;
    text-align: center; font-weight: 500;
    transition: background 0.1s;
}
.wc-buttons button:hover { background: #f3f4f6; }

/* Typing indicator */
.wc-typing { display: flex; gap: 4px; padding: 12px 14px; align-self: flex-start; }
.wc-typing span {
    width: 7px; height: 7px; border-radius: 50%; background: #9ca3af;
    animation: wc-typing 1.2s infinite;
}
.wc-typing span:nth-child(2) { animation-delay: 0.15s; }
.wc-typing span:nth-child(3) { animation-delay: 0.3s; }
@keyframes wc-typing {
    0%, 60%, 100% { opacity: 0.4; transform: translateY(0); }
    30% { opacity: 1; transform: translateY(-4px); }
}
```

---

## Fase 4 — Página dedicada `/c/{slug}`

### 4.1 — Ruta pública en el Vue Router del SPA

Agregar al router principal:

```javascript
{
    path: '/c/:slug',
    name: 'public-webchat-dedicated',
    component: () => import('@/views/Public/WebChatDedicated.vue'),
    meta: { public: true }, // sin auth
}
```

Asegurar que el guard de auth permite rutas con `meta.public === true`.

### 4.2 — Vista

Crea `Frontend/src/views/Public/WebChatDedicated.vue`:

```vue
<template>
  <div class="dedicated-root">
    <iframe v-if="ready"
            :src="iframeSrc"
            frameborder="0"
            class="dedicated-iframe"></iframe>
    <div v-else class="loading">Cargando...</div>
  </div>
</template>

<script setup>
import { computed, ref, onMounted } from 'vue';
import { useRoute } from 'vue-router';

const route = useRoute();
const ready = ref(false);
const slug = computed(() => route.params.slug);

const iframeSrc = computed(() =>
    `/widget-dedicated.html?company=${slug.value}`
);

onMounted(() => {
    ready.value = true;
});
</script>

<style scoped>
.dedicated-root { width: 100vw; height: 100vh; margin: 0; padding: 0; }
.dedicated-iframe { width: 100%; height: 100%; border: none; display: block; }
.loading { display: flex; align-items: center; justify-content: center; height: 100vh; color: #6b7280; }
</style>
```

> **Por qué iframe:** la página dedicada usa el MISMO widget compilado, pero en `mode: 'dedicated'` (fullscreen). Cargarlo dentro de un iframe que apunta a `/widget-dedicated.html` evita conflictos con el SPA principal (que tiene Vuetify, Pinia, etc., cargado). El iframe es un sandbox limpio.

### 4.3 — `Backend/public/widget-dedicated.html`

HTML estático que monta el widget en modo dedicated:

```html
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Chat</title>
    <style>
        html, body { margin: 0; padding: 0; height: 100%; overflow: hidden; }
        #app { width: 100vw; height: 100vh; }
    </style>
</head>
<body>
    <div id="app"></div>
    <script>
        // Tomar company del query string
        const params = new URLSearchParams(window.location.search);
        const company = params.get('company');
        if (!company) {
            document.body.innerHTML = '<p style="text-align:center;margin-top:50px;">Falta parámetro ?company=</p>';
        } else {
            const s = document.createElement('script');
            s.src = `/widget.js?company=${encodeURIComponent(company)}&mode=dedicated`;
            s.async = true;
            document.body.appendChild(s);
        }
    </script>
</body>
</html>
```

> **Mejora futura:** detectar `mode=dedicated` en el script tag desde `main.js` y montar el widget en fullscreen sin la burbuja flotante. Por ahora la burbuja aparece igual; en mode dedicated, abrirla y ocupa la pantalla con CSS. Si ese comportamiento no es deseable, ajustar `main.js` para que en mode dedicated **monte ChatPanel directo, sin burbuja**.

---

## Fase 5 — Verificación end-to-end

### 5.1 — Construir el widget

```bash
cd Frontend
npm run build:widget
# Debe crear Backend/public/widget.js
ls -la ../Backend/public/widget.js
```

Tamaño esperado: ~80-120 KB (Vue 3 + pusher-js + widget code, minified).

### 5.2 — Configurar el widget desde admin

1. Login como admin en Sichat
2. Ir a `/admin/webchat-config`
3. Cambiar `display_name`, `primary_color` y `welcome_title`
4. Guardar
5. Copiar el "Código para embeber"

### 5.3 — Test del widget embebido

Crea un HTML de prueba simple en `Backend/public/test-widget.html`:

```html
<!DOCTYPE html>
<html>
<head><title>Test Widget</title></head>
<body>
    <h1>Sitio externo de prueba</h1>
    <p>Aquí Ferretería del Norte tendría su contenido.</p>

    <!-- Aquí pegas el embed code copiado del admin -->
    <script src="http://localhost:8000/widget.js?company=sichat" async></script>
</body>
</html>
```

Abre `http://localhost:8000/test-widget.html`:

- Debe aparecer la burbuja en la esquina (color y posición según config)
- Click → panel del chat se abre con el welcome_title
- Escribir "hola" → el bot responde "Hola desde el bot web 👋"
- Recargar página → la conversación persiste (UUID en localStorage)

### 5.4 — Test de la página dedicada

Abre `http://localhost:8000/c/sichat` (o el slug de tu config):

- Debe abrir el chat en fullscreen
- Mismo comportamiento de envío/recepción
- Sin burbuja flotante (o con ella si decides mantenerla)

### 5.5 — Test cross-origin (CORS funciona)

Mantén `WEBCHAT_ALLOWED_ORIGINS=*` para esta prueba.

Crea `test-external.html` en otra carpeta (fuera de `/public/` del Backend, simulando un sitio externo). Sírvelo en otro puerto:

```bash
cd /tmp
echo '<html><body><h1>Externo</h1><script src="http://localhost:8000/widget.js?company=sichat" async></script></body></html>' > test-external.html
python3 -m http.server 9000  # o python -m http.server 9000
```

Abre `http://localhost:9000/test-external.html`. Debe funcionar igual.

### 5.6 — Test admin ve mensajes en vivo

Mientras el visitante (en una pestaña) escribe en el widget:

- En otra pestaña con Sichat admin, abre el chat de ese contacto
- Verifica que los mensajes aparecen en tiempo real
- El filtro "Web" en la lista de contactos muestra al visitante

### 5.7 — Test Shadow DOM no choca con CSS del sitio

Crea un HTML host con CSS agresivo:

```html
<!DOCTYPE html>
<html>
<head>
<style>
  * { margin: 50px !important; font-family: 'Times New Roman' !important; }
  button { background: red !important; transform: rotate(15deg) !important; }
</style>
</head>
<body>
  <p>Sitio con CSS hostil</p>
  <script src="http://localhost:8000/widget.js?company=sichat" async></script>
</body>
</html>
```

El widget debe verse igual de bien (sin rotación, fuente correcta, sin márgenes raros) gracias al Shadow DOM.

---

## Salida final esperada

```
✅ Prompt 9b completado

Fase 0 (fixes 9a):
- WebChatVisitor::$table = 'webchat_visitors' ✓
- Ruta GET /api/webchat/history/{visitor_uuid} corregida ✓
- FK de messages valida ✓
- 4/4 tests críticos del 9a pasan: Test 2, 3, 4, 6 ✓

Fase 1 (config):
- Migración webchat_widget_configs + modelo WebChatWidgetConfig
- Endpoint público GET /api/webchat/config/{slug}
- Endpoints admin GET/PUT /admin/webchat-config
- Pantalla Admin/WebChatConfig.vue con preview en vivo + embed code generator

Fase 2 (build widget):
- vite.widget.config.js separado del SPA
- npm run build:widget genera dist-widget/widget.js
- copy-widget.js mueve a Backend/public/widget.js (~XX KB)

Fase 3 (componente widget):
- Frontend/widget/ con main.js, WebChatWidget.vue, 5 componentes, 2 composables
- Pusher subscription via useWebChatRealtime
- Shadow DOM mount con CSS aislado
- UUID persiste en localStorage por company_slug

Fase 4 (página dedicada):
- Ruta /c/:slug en el router
- Frontend/src/views/Public/WebChatDedicated.vue (iframe wrapper)
- Backend/public/widget-dedicated.html (host del iframe)

Verificación end-to-end:
- Widget embebido carga en sitio test: ✓
- Mensaje "hola" → bot responde: ✓
- UUID persiste en F5: ✓
- Página dedicada /c/sichat funciona: ✓
- Cross-origin desde puerto 9000 funciona: ✓
- Admin ve mensajes en vivo: ✓
- Shadow DOM aisla CSS de sitio hostil: ✓

Hallazgos:
- [...]
- ninguno

Sichat ahora tiene 2 canales activos (WhatsApp + WebChat).
El motor channel-agnostic queda validado.

Pendientes (otros prompts):
- Prompt 5: handlers Microsip reales (espera tu API)
- Mini-Prompt L1: limpieza (mocks IA, contactos sim_*, env() fuera de config)
- Mejoras UX widget: animación de typing más natural, sonido custom, archivos subidos
```