# PROMPT 0 — Análisis y mapeo del proyecto Sichat para construir el FlowMaker

> **Cómo usar este prompt:** Abre Claude Code en VSCode con el proyecto Sichat-vue como workspace raíz (debes ver carpetas `Backend/`, `Backend_microsip/`, `Frontend/`). Inicia una sesión nueva. Pega este archivo completo como primer mensaje.

---

## Contexto

Estás trabajando en el monorepo **Sichat-vue**, un producto SaaS con tres piezas:

- **`Backend/`** — Laravel 10. API principal: WhatsApp Business API, conversaciones, contactos, campañas, plantillas, reportes.
- **`Backend_microsip/`** — Laravel 10 con driver `danidoble/laravel-firebird`. Puente local que se instala junto a Microsip y expone su BD Firebird vía REST.
- **`Frontend/`** — Vue 3 + Vuetify + Pinia + Vue Router. Interfaz de operador (chat manual con WhatsApp).

El producto hoy es **100% chat manual** — un operador humano atiende WhatsApp desde la UI. Vamos a agregar un **módulo de bot con FlowMaker visual** parecido al de un proyecto hermano llamado *Yamii*, donde cada empresa diseña sus propios flujos de conversación. El bot se conecta al catálogo de artículos de Microsip vía el `Backend_microsip` y deberá poder:

- Navegar el catálogo (jerarquía Grupos de Líneas → Líneas → Artículos)
- Buscar por nombre y por clave/SKU/código de barras (`CLAVES_ARTICULOS`)
- Cotizar precios reales por cliente usando el SP `GET_PRECIO_ARTCLI` y `PRECIO_CON_IMPTO_SI`
- Identificar al cliente para desbloquear precios personalizados
- Armar un carrito
- (Ola 2) Cerrar venta como pedido, remisión o venta mostrador

El bot atenderá por **WhatsApp y por un web chat embebido** (mismo motor, dos canales).

---

## Objetivo de este prompt

**Análisis sin modificar código.** Vas a recorrer el monorepo y producir un único documento markdown que será la base de los prompts 1-9 que vienen después. Necesito que el documento sea preciso: nombres exactos de variables env, columnas, controladores y rutas — copia-pega de los archivos, **nunca inventes nombres**.

---

## REGLA CRÍTICA — NO MODIFIQUES NINGÚN ARCHIVO

Este prompt es de **solo lectura del código existente**. La única escritura permitida es **crear** el archivo `docs/flow-maker/00-analisis.md`.

**NO hagas nada de esto:**

- ❌ No edites archivos `.php`, `.vue`, `.js`, `.json`, `.env`
- ❌ No corras migraciones, seeders, ni `php artisan` de ningún tipo
- ❌ No corras `composer install`, `npm install`, `npm run`, `php artisan serve`
- ❌ No corras tests
- ❌ No corras formateadores ni linters (Pint, Prettier, ESLint)
- ❌ No crees migraciones nuevas, ni stubs, ni placeholders
- ❌ No propongas fixes para los bugs que encuentres — solo anótalos

Si por inercia ibas a tocar algo, detente y anótalo en la sección 10 del documento como "cambio sugerido para prompt futuro".

---

## Archivos que tienes que leer (en este orden)

Para cada archivo usa la herramienta `view` (no `cat`, no `head` por bash). Si un archivo no existe, anótalo en la sección 12 del documento como "archivo esperado pero no encontrado".

Cuando un archivo supere las 500 líneas, lee primero las primeras 100 y las últimas 100; usa `grep`/`Grep` para buscar términos específicos del resto.

### Raíz del repo

- `Backend/composer.json`
- `Backend_microsip/composer.json`
- `Frontend/package.json`

### Backend principal

- `Backend/.env.example` (si no existe, busca `.env.sample` o similar)
- `Backend/routes/api.php`
- `Backend/routes/web.php`
- `Backend/routes/Admin/` — lista todos los archivos de rutas admin
- `Backend/config/database.php`
- `Backend/config/auth.php`
- `Backend/config/broadcasting.php`
- `Backend/config/queue.php`
- `Backend/app/Http/Controllers/LoginController.php`
- `Backend/app/Http/Controllers/WhatsappController.php`
- `Backend/app/Http/Controllers/WhatsappWebhookController.php`
- `Backend/app/Http/Controllers/HelpersChatController.php`
- `Backend/app/Http/Controllers/MessageController.php`
- `Backend/app/Http/Controllers/MicrosipController.php`
- `Backend/app/Http/Controllers/ConversacionesController.php`
- `Backend/app/Http/Controllers/ContactController.php`
- `Backend/app/Http/Middleware/` — lista todos
- `Backend/app/Models/User.php`
- `Backend/app/Models/Contact.php`
- `Backend/app/Models/Message.php`
- `Backend/app/Models/` — lista todos los modelos restantes
- `Backend/app/Events/` — lista todos
- `Backend/app/Jobs/` — lista todos
- `Backend/app/Traits/WhatsAppTrait.php`
- `Backend/database/migrations/` — lista todos los archivos (solo nombres + propósito inferido del nombre)

### Backend_microsip (puente Firebird)

- `Backend_microsip/.env.example` (si no existe, busca alternativo)
- `Backend_microsip/routes/api.php`
- `Backend_microsip/config/database.php`
- `Backend_microsip/app/Http/Controllers/LoginController.php`
- `Backend_microsip/app/Http/Controllers/ArticulosController.php`
- `Backend_microsip/app/Http/Controllers/MicrosipController.php`
- `Backend_microsip/app/Http/Controllers/VentaController.php`
- `Backend_microsip/app/Http/Controllers/VentaMostradorController.php`
- `Backend_microsip/app/Http/Helpers/` — lista todos
- `Backend_microsip/app/Http/Middleware/` — lista todos

### Frontend

- `Frontend/src/main.js`
- `Frontend/src/App.vue`
- `Frontend/src/router/` — lista todos los archivos
- `Frontend/src/env.js`
- `Frontend/src/stores/UserStore.js`
- `Frontend/src/stores/ChatStore.js`
- `Frontend/src/stores/ArticulosStore.js`
- `Frontend/src/stores/CarritoStore.js`
- `Frontend/src/stores/CarritoTemporalStore.js`
- `Frontend/src/services/authService.js`
- `Frontend/src/services/Carrito/ArticulosService.js`
- `Frontend/src/services/` — lista todos los servicios restantes (solo nombres)
- `Frontend/src/plugins/` — lista todos
- `Frontend/src/views/Login.vue`
- `Frontend/src/views/Admin/DashboardLayoutAdmin.vue`
- `Frontend/src/views/Admin/Chat/Components/Articulos.vue`
- `Frontend/src/views/Admin/Chat/Components/Acciones.vue`
- `Frontend/src/views/Admin/Chat/Components/Mensajes.vue`
- `Frontend/src/Utils/` — lista todos los archivos

---

## Documento a generar

Crea `docs/flow-maker/00-analisis.md` con **exactamente esta estructura**, todas las secciones presentes (si una sección no aplica o no hay info, escribe "N/A — no detectado" en lugar de omitirla):

```markdown
# Análisis del proyecto Sichat — Base para el módulo FlowMaker

> Generado por Claude Code. Fecha: [YYYY-MM-DD]
> NO editar manualmente — se regenera con el Prompt 0.

## 1. Versiones detectadas

### Backend principal
- PHP requerido: [del composer.json]
- Laravel: [versión]
- Paquetes notables (auth, queues, broadcasting): [listar con versión]

### Backend_microsip
- PHP requerido: [...]
- Laravel: [...]
- Driver Firebird: [versión de danidoble/laravel-firebird]
- Otros paquetes notables: [...]

### Frontend
- Vue: [...]
- Vuetify: [...]
- Pinia: [...]
- Vue Router: [...]
- Axios: [...]
- Pusher JS: [...]
- Otros: [...]

## 2. Auth flow actual

- Endpoint de login: [ruta exacta]
- Controlador: [archivo:método]
- Tipo de token emitido: [JWT custom / Sanctum / otro — basado en código observado]
- Middleware que valida sesión: [nombre exacto y archivo]
- Cómo se diferencian roles ADMIN vs CONSULTOR: [columna en users? guard? meta del router?]
- Frontend: dónde se persiste el token, cómo se inyecta en axios (incluir archivo:línea)

## 3. Conexión Backend → Backend_microsip

- Variable env que apunta al microsip: [nombre exacto, ej `URL_MICROSIP`]
- Endpoints consumidos hoy desde Backend principal: [lista de los que llaman a microsip]
- Método de autenticación entre los dos backends (si existe): [sin auth / token / IP]
- Manejo de errores cuando microsip está caído: [observado en código o "no manejado"]

## 4. WhatsApp Business API

- Variables env requeridas: [WHATSAPP_PHONE_ID, WHATSAPP_ACCESS_TOKEN, etc — nombres exactos]
- Controlador que ENVÍA mensajes: [archivo:método principal]
- Controlador que RECIBE webhook: [archivo:método]
- Tipos de payload soportados al enviar hoy: [text, image, video, audio, document, interactive_buttons, interactive_list, location, template — marcar cuáles SÍ están implementados]
- Cómo se identifica al contacto entrante (campo phone, formato): [...]
- Si hay verificación de signature webhook: [sí/no, código]

## 5. Modelo de mensajes y conversaciones

- Tabla `messages`: [columnas relevantes, en orden, con tipo]
- Tabla `contacts`: [columnas relevantes]
- Cómo se mantiene el "hilo" de la conversación: [por contacto, por campaign, por session]
- Eventos disparados al enviar/recibir: [`MessageSent`, `Chatlistchange`, etc — nombres exactos]
- Si usa Pusher para tiempo real: [sí/no, qué canal, qué evento]

## 6. Jobs y queues

- Driver de queue configurado: [sync, database, redis, etc]
- Jobs existentes: [lista de clases en app/Jobs con propósito]
- Si hay `Horizon` o supervisor configurado: [observado o no]

## 7. Microsip — qué está implementado hoy

### Endpoints existentes en Backend_microsip
| Método | Ruta | Controller:método | Lo que hace (en una línea) | Tabla/SP Firebird que toca |
|---|---|---|---|---|
| ... | ... | ... | ... | ... |

### Endpoints faltantes para el bot (lista anticipada, no implementar todavía)
- `GET /grupos_lineas` — listar grupos no ocultos
- `GET /lineas_articulos` — con filtro por grupo
- `GET /claves_articulos/{clave}` — buscar artículo por código
- `GET /precio_articulo_cliente` — invoca `GET_PRECIO_ARTCLI`
- `GET /precio_con_impuestos` — invoca `PRECIO_CON_IMPTO_SI`
- `GET /precio_lista` — precio indicativo cuando no hay cliente identificado
- `GET /clientes/buscar` — identificar cliente por teléfono/RFC

### En Backend principal — qué consume hoy de microsip
- [...]

## 8. Frontend — patrones a respetar

- Estructura de routes: [un archivo principal + por rol / único / etc]
- Cómo se definen guards: [`beforeEach` global, meta por ruta, etc — archivo:línea]
- Patrón Pinia: [setup-style con composables / options-style]
- Persistencia de stores: [pinia-plugin-persistedstate sí/no, qué stores persisten]
- Librería UI: [Vuetify versión X — confirmar]
- Patrón de servicios axios: [instancia única / por feature / inline — archivo de ejemplo]
- i18n: [vue-i18n usado activamente? archivos de locales encontrados?]
- Iconos: [Material Design Icons / Bootstrap Icons / Lucide — cuál se usa más]
- Manejo de diálogos/alertas: [SweetAlert2 / Vuetify dialogs — patrón observado]

## 9. Multi-tenancy actual

- ¿Hay tenant separation hoy en el código?
- Si sí: ¿cómo? (columna `company_id` en tablas, BD aparte, .env diferente por instancia, middleware tenant)
- Si no: ¿hay alguna columna que podría servir para introducirla? (ej. usuario tiene relación a empresa?)
- Modelo observado: instalación por empresa (cada cliente Sichat → su Backend + Frontend + Backend_microsip)

## 10. Hallazgos / deuda técnica observada

(Lista todo lo raro que encuentres. No proponer fixes, solo nombrarlo.)

- Archivos duplicados con " copy" o " copia" en el nombre: [...]
- Código comentado en bloque: [archivo:rango]
- `env()` llamado fuera de archivos de config: [archivo:línea — esto rompe con `config:cache`]
- Migraciones con el mismo nombre / colisiones: [...]
- Rutas declaradas pero sin controlador real: [...]
- Variables env usadas pero no documentadas en .env.example: [...]
- Cualquier otra cosa que te llame la atención

## 11. Inventario de archivos clave

Tabla con todos los archivos leídos:

| Archivo | Líneas | Propósito breve |
|---|---|---|
| ... | ... | ... |

## 12. Riesgos / preguntas para el siguiente paso

(Cosas que el usuario tiene que aclarar o decidir antes de los Prompts 1-9.)

- [pregunta concreta 1]
- [pregunta concreta 2]
- ...
```

---

## Cómo trabajar

1. **Lee todo antes de redactar.** No empieces a escribir el documento sin haber visitado al menos el 80% de los archivos de la lista. La precisión vale más que la velocidad.
2. **Usa `view` para directorios** cuando la lista diga "lista todos" — eso te da el árbol sin tener que abrir cada uno.
3. **Para archivos grandes**, usa `view` con rango de líneas + `Grep` para términos específicos. Por ejemplo, en `HelpersChatController.php` (~669 líneas), busca términos como `interactive`, `template`, `bot`, `automation`, `flow` para ubicar contexto.
4. **No instales nada. No corras nada.** Solo lectura del FS.
5. Cuando termines de redactar el `00-analisis.md`, responde **una sola vez** con exactamente este formato:

   ```
   ✅ Documento generado en docs/flow-maker/00-analisis.md
   
   Resumen ejecutivo (3-4 líneas):
   [tu resumen aquí]
   
   Preguntas críticas para resolver antes del Prompt 1:
   1. [...]
   2. [...]
   3. [...]
   ```

   Nada más. Sin emojis decorativos, sin "espero que te sirva", sin propuestas de siguiente paso.

---

## Verificación final antes de entregar

Antes de cerrar tu turno con el resumen ejecutivo, valida:

- [ ] El archivo `docs/flow-maker/00-analisis.md` existe y tiene las **12 secciones** completas.
- [ ] Ningún otro archivo del proyecto fue modificado. Si tienes `git` disponible, corre `git status` y confirma que solo aparece ese archivo nuevo.
- [ ] Los nombres de columnas, variables env, controladores y tablas son **exactos** (copia-pega de los archivos, no parafraseo).
- [ ] Las secciones que no aplican dicen "N/A — no detectado" en vez de estar vacías.
- [ ] La sección 7 (Microsip) incluye la tabla de endpoints existentes **y** la lista de endpoints faltantes tal como vienen en este prompt (la lista de faltantes la mantienes textual, no la inventes — ya la definimos).
- [ ] La sección 12 tiene al menos 3 preguntas o "ninguna" explícito si todo quedó claro.
