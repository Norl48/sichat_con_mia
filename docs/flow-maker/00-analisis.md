# Análisis del proyecto Sichat — Base para el módulo FlowMaker

> Generado por Claude Code. Fecha: 2026-05-15
> NO editar manualmente — se regenera con el Prompt 0.

## 1. Versiones detectadas

### Backend principal (`Backend/composer.json`)
- PHP requerido: `^8.1`
- Laravel: `^10.10` (`laravel/framework`)
- Paquetes notables:
  - `laravel/sanctum` `^3.3` (declarado, pero la auth real es JWT custom — ver §2)
  - `firebase/php-jwt` `^6.10` (auth real)
  - `pusher/pusher-php-server` `^7.2`
  - `guzzlehttp/guzzle` `^7.2`
  - `maatwebsite/excel` `^3.1`
  - `phpoffice/phpspreadsheet` `^1.29`
  - `php-ffmpeg/php-ffmpeg` `^1.2`
  - `barryvdh/laravel-dompdf` `^3.0`
  - `laravel/tinker` `^2.8`

### Backend_microsip (`Backend_microsip/composer.json`)
- PHP requerido: `^8.1`
- Laravel: `^10.10`
- Driver Firebird: `danidoble/laravel-firebird` `^4.0`
- Otros: `firebase/php-jwt` `^6.10`, `guzzlehttp/guzzle` `^7.2`, `laravel/sanctum` `^3.3`, `barryvdh/laravel-dompdf` `^3.0`

### Frontend (`Frontend/package.json`)
- Vue: `^3.4.29`
- Vuetify: `^3.6.11`
- Pinia: `^2.1.7` + `pinia-plugin-persistedstate` `^3.2.1`
- Vue Router: `^4.3.3`
- Axios: `^1.7.2`
- Pusher JS: `^8.4.0-rc2`
- vue-i18n: `^9.14.0`
- chart.js: `^3.9.1`
- leaflet: `^1.9.4`
- recordrtc: `^5.6.2`
- sweetalert2: `^11.12.1`
- lodash: `^4.17.21`
- vue-laravel-pagination: `^1.0.3`
- @mdi/font: `^7.4.47`, bootstrap-icons: `^1.11.3`
- Build: vite `^5.3.1`, @vitejs/plugin-vue `^5.0.5`

## 2. Auth flow actual

- **Endpoint de login**: `POST /api/login` (`Backend/routes/api.php:18`)
- **Controlador**: `App\Http\Controllers\LoginController@login`
- **Tipo de token emitido**: **JWT custom** firmado con HS256 vía `firebase/php-jwt`. NO se usa Sanctum (a pesar de estar en composer y declarado en `Route::middleware('auth:sanctum')` en `routes/api.php:23` — esa ruta `/user` no se usa).
- Helper de tokens: `Backend/app/Http/Helpers/JwtHandler.php`. Claims: `id`, `rol_id`, `init` (timestamp), `exp` (`time() + 60*60*12` → 12 h). Secret: `env('JWT_KEY')` con fallback hardcoded en el código (ver §10).
- Cuando el usuario inicia sesión, además de regresar el JWT, lo guarda en `users.remember_token` para validarlo después.
- **Middleware de validación de sesión**: `App\Http\Middleware\IsAuth` (alias `is.auth` en `Backend/app/Http/Kernel.php`).
  - Lee header `API-KEY` (no `Authorization`).
  - Decodifica vía `JwtHandler::decodeToken()`.
  - Verifica `exp <= time()` y `User::where('id', $jwt->id)->where('remember_token', $header)->first()`.
  - Llama `Auth::loginUsingId($user->id)`.
- **Diferenciación ADMIN vs CONSULTOR**: columna `users.rol` (`enum('ADMIN','CONSULTOR')`) más columna `permiso` (`enum('TODO','NOMBRE','CELULAR','NADA')`). NO hay middleware que valide el rol — los endpoints están todos detrás del mismo middleware `is.auth`; la diferenciación ocurre en frontend (router meta y guardas) y dentro de cada controlador.
- **Frontend**:
  - Token persistido en `localStorage` con clave `user` (JSON stringified — ver `Frontend/src/stores/UserStore.js` y `pinia-plugin-persistedstate` con `paths: ["user", "modo"]`).
  - Adicionalmente se guarda en `localStorage.access_token`.
  - Inyectado en axios como header `api-key` en `Frontend/src/main.js:24-31` (interceptor request).
  - Sesión expira a las 3 horas en frontend (`UserStore.createUserData` setea `time = Date.now() + 3*60*60*1000`; backend dice 12 h en el JWT — desfase).
  - **NO hay interceptor 401 en axios**; la expiración la valida `UserStore.loadUserData()` comparando `Date.now()` vs `user.time`.

## 3. Conexión Backend → Backend_microsip

- **Variable env**: `URL_MICROSIP` (ej. `http://127.0.0.1:8000` según el seed de `configs`).
- **Token opcional**: `TOKEN_MICROSIP` (existe en `.env` y como fila en `configs`).
- **Endpoints consumidos hoy desde Backend principal** (todos en `Backend/app/Http/Controllers/MicrosipController.php`, llamadas HTTP GET con Guzzle / `Http::get`):
  - `GET {URL_MICROSIP}/almacenes` → método `getAlmacenes`
  - `GET {URL_MICROSIP}/folios_venta` → `getFoliosVenta`
  - `GET {URL_MICROSIP}/folios_venta_mostrador` → `getFoliosVentaMostrador`
  - `GET {URL_MICROSIP}/articulos` → `getArticulos`
- **Rutas en Backend principal que exponen estos al frontend** (`Backend/routes/Admin/RoutesMicrosip.php`):
  - `POST /api/microsip/almacenes`
  - `POST /api/microsip/folios_venta`
  - `POST /api/microsip/folios_venta_mostrador`
  - `POST /api/microsip/articulos`
- **Auth entre los dos backends**: el `MicrosipController` del backend principal **no envía API-KEY** en las llamadas a microsip (no detectado en el código). El backend microsip, por su parte, tiene middleware `IsAuth` que valida API-KEY en rutas como `/articulos`. Esto sugiere que las llamadas funcionan porque el microsip está en localhost sin auth real o porque `IsAuth` no está aplicado a esa ruta. Verificar con el equipo (ver §12).
- **Manejo de errores cuando microsip está caído**: **no manejado**. Las llamadas usan `Http::get(...)` sin `timeout()`, sin `retry()`, sin `try/catch` específico. Si microsip está caído, el endpoint del backend principal devolverá 5xx genérico.
- **Bug crítico observado**: las rutas de microsip-proxy en `Backend/routes/api.php:44` están **fuera** del `Route::middleware(['is.auth'])->group(...)` del bloque anterior. Es decir, `POST /api/microsip/*` es público (sin auth de sesión del frontend).

## 4. WhatsApp Business API

- **Variables env requeridas** (presentes en `Backend/.env`):
  - `WHATSAPP_ACCESS_TOKEN`
  - `WHATSAPP_PHONE_ID`
  - `WHATSAPP_ACCOUNT_ID`
  - `WHATSAPP_WEBHOOK_SECRET`
  - `WHATSAPP_VERIFY_TOKEN`
  - `WHATSAPP_APP_ID`
  - `URL_TOOL_TO_CONVERT` (servicio externo para convertir audio/video a formatos aceptados por Meta)

- **Controlador que ENVÍA mensajes**: `App\Http\Controllers\WhatsappController`. Métodos públicos:
  - `sendMessage` — texto
  - `sendImage` — imagen
  - `sendVideo` — video (convierte a H.264+AAC, máx 16 MB)
  - `sendAudio` — audio (.ogg)
  - `sendDocument` — PDF/Word/Excel
  - `sendLocation` — ubicación (lat/lon/nombre/dirección)
  - `sendCompressedFile` — envía como enlace
  - `sendArticulos` — múltiples artículos (precio/imagen/existencias)
  - `sendTemplateMessage`, `sendTemplateMessageToContact` — plantillas con componentes (header media/text, body, buttons, flow)
- También usado: `App\Traits\WhatsAppTrait` (`Backend/app/Traits/WhatsAppTrait.php`) con métodos `getToken`, `getPhoneID`, `sendWhatsAppMessage`, `sendWhatsAppAudioMessage`, `sendWhatsAppImageMessage`, `sendWhatsAppLocationMessage`, `sendWhatsAppDocumentMessage`, `uploadMediaToWhatsApp`, `uploadViaUploadSession`, `sendTemplate`, `formatPhone`. Usado por `WhatsappController`, `CampaignController`, comando `SendPendingCampaigns`.

- **Controlador que RECIBE webhook**: `App\Http\Controllers\WhatsappWebhookController`. Métodos:
  - `verify` — verificación inicial GET (Meta envía `hub.challenge`).
  - `handle` — POST con payload (delega procesamiento a `App\Jobs\ProcessWhatsappWebhook`).

- **Tipos de payload soportados al ENVIAR**:

| Tipo | ¿Implementado? | Método |
|---|---|---|
| text | Sí | `sendMessage` |
| image | Sí | `sendImage` |
| video | Sí | `sendVideo` |
| audio | Sí | `sendAudio` |
| document | Sí | `sendDocument` |
| location | Sí | `sendLocation` |
| template | Sí | `sendTemplateMessage`, `sendTemplateMessageToContact` |
| interactive_buttons | Sí (a través de plantillas con `button` components y dentro de `HelpersChatController`) | `HelpersChatController::enviarGraciasPorSeleccionar` |
| interactive_list | Sí (lista de consultores) | `HelpersChatController::enviarConsultores`, `enviarOpciones`, `volverEnviarConsultores` |

- **Cómo se identifica al contacto entrante**: `WhatsappWebhookController::handle` lee `from` del payload (`$value['messages'][0]['from']`). Formato sin `+` prefix (ej. `5212345678901`). Busca con `Contact::where('phone', $phone)->orWhere('phone', "+" . $phone)->first()` y crea si no existe.
- **Verificación de signature webhook**: Sí, header `x-hub-signature-256`. Aparece referenciado en `WhatsappWebhookController` (verificar implementación completa en §10).

- **Flujo de respuestas automáticas / bot mínimo existente** (`Backend/app/Http/Controllers/HelpersChatController.php`, 669 líneas):
  - `enviarMensajeRandom` — texto simple
  - `enviarConsultores` — lista interactiva con consultores disponibles (type `list`)
  - `enviarOpciones` — lista "Agendar cita" vs "Soporte"
  - `volverEnviarConsultores` — reenvía excluyendo el actual
  - `enviarGraciasPorSeleccionar` — botón "Reasignar"
  - `enviarGraciasPorContestarEncuesta` — texto
  - `enviarMensajeMotivoReasignacion` — texto al consultor
  - `enviarEncuesta` — plantilla con `interactive flow` (`flow_token: "FLOW_TOKEN"`)
- Hay lógica de "saludo automático" en `Contact::botReply()` (`Backend/app/Models/Contact.php:170`) que detecta palabras clave (`HOLA`, `BUENOS`, `GRACIAS`, etc.) y dispara `HelpersChatController::enviarConsultores`. Esto es la **base actual de "bot"** sobre la que se construirá FlowMaker.

## 5. Modelo de mensajes y conversaciones

### Tabla `users` (de `sichat-202507111151.sql:458`)

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint unsigned | PK auto-increment |
| name | varchar(255) | |
| email | varchar(255) | UNIQUE |
| email_verified_at | timestamp NULL | |
| password | varchar(255) | bcrypt |
| remember_token | varchar(255) NULL | guarda el JWT vigente |
| created_at, updated_at | timestamp NULL | |
| rol | enum('ADMIN','CONSULTOR') NULL | |
| permiso | enum('TODO','NOMBRE','CELULAR','NADA') NULL | granularidad de qué datos ve el consultor del contacto |
| descripcion | text NULL | |
| estatus | tinyint(1) NULL | activo / inactivo |
| ultimo_inicio | timestamp NULL | |
| ultimo_mensaje | varchar(255) NULL | |
| ultima_conexion | timestamp NULL | |

### Tabla `contacts` (de `sichat-202507111151.sql:52`)

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint unsigned | PK |
| name | varchar(100) NULL | |
| phone | varchar(100) NULL | sin `+`, formato `52...` o `521...` |
| deleted_at | timestamp NULL | soft delete |
| created_at, updated_at | timestamp NULL | |
| last_reply_at | timestamp NULL | última respuesta (cualquier dirección) |
| last_client_reply_at | timestamp NULL | última respuesta del cliente |
| last_message | varchar(255) NULL | preview (40 chars truncado) |
| is_last_message_by_contact | tinyint(1) NULL | |
| has_chat | tinyint(1) NULL | |
| resolved_chat | tinyint(1) NULL | |
| user_id | bigint NULL | consultor asignado |
| enable_ai_bot | tinyint(1) NULL | |
| enable_auto_responses | tinyint(1) DEFAULT 1 | |
| is_chat_with_admin | tinyint(1) NULL | |
| last_admin_interaction | timestamp NULL | |

### Tabla `messages` (de `sichat-202507111151.sql:264`)

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint unsigned | PK |
| fb_message_id | varchar(191) NULL | id devuelto por Meta |
| contact_id | bigint unsigned NOT NULL | |
| header_text | varchar(191) NOT NULL DEFAULT '' | |
| footer_text | varchar(191) NOT NULL DEFAULT '' | |
| header_image | varchar(191) NOT NULL DEFAULT '' | filename |
| header_video | varchar(191) NOT NULL DEFAULT '' | |
| header_location | varchar(191) NOT NULL DEFAULT '' | JSON string (lat/lon/...) |
| header_document | varchar(191) NOT NULL DEFAULT '' | |
| buttons | text NOT NULL | JSON |
| value | text NOT NULL | cuerpo del mensaje |
| error | text NULL | |
| is_campign_messages | tinyint(1) DEFAULT 0 | **typo en columna**: dice "campign" no "campaign" |
| is_message_by_contact | tinyint(1) DEFAULT 0 | |
| message_type | int DEFAULT 1 | `1-text, 2-media, 3-location` |
| status | int DEFAULT 1 | `0-Schuduled, 1-Sending, 2-Sent, 3-Delivered, 4-Read, 5-Failed` |
| created_at, updated_at | timestamp NULL | |
| scchuduled_at | timestamp NULL | **typo en columna**: "scchuduled" |
| components | text NOT NULL | JSON de plantilla |
| campaign_id | bigint unsigned DEFAULT 1 | |
| header_audio | varchar(191) NULL | |
| bot_has_replied | tinyint(1) DEFAULT 0 | |
| ai_bot_has_replied | tinyint(1) DEFAULT 0 | |
| estatus_atencion_filter | tinyint(1) NULL | |
| header-location | json NULL | **columna con guión, choca con la de varchar de arriba** — ver §10 |
| read | tinyint(1) DEFAULT 0 | |

- Otras tablas relevantes: `groups`, `groups_contacts` (pivote contacto↔grupo), `wa_templates`, `wa_campaings` (sic — typo en nombre de tabla), `registro_conversaciones` (id_user, id_contacto, create_at, finish_at, tiempo_conversacion), `respuestas_encuestas` (id_contacto, id_usuario, id_campaing, fb_message_id_encuesta, respuesta_encuesta), `configs` (key/value), `horarios` (días/horas de atención), `failed_jobs`, `jobs`, `personal_access_tokens`, `password_reset_tokens`.

- **Cómo se mantiene el "hilo" de la conversación**: por `contact_id`. No hay tabla `sessions` ni `threads`. La "conversación activa" se modela aparte en `registro_conversaciones` (id_user + id_contacto + finish_at IS NULL).

- **Eventos disparados**:

| Clase (`Backend/app/Events/`) | ShouldBroadcast | Canal | Evento (broadcastAs) |
|---|---|---|---|
| `MessageSent` | Sí | `chat` | `MessageSent` |
| `Chatlistchange` | Sí | `chatupdate` | `general` |
| `AgentReplies` | Sí | `chat.{contact.id}` | `general` |
| `ContactReplies` | Sí | `chat.{contact.id}` | `general` |

- **Pusher para tiempo real**: Sí. Driver default en `config/broadcasting.php` es `env('BROADCAST_DRIVER', 'null')`, pero en `.env` se usa `pusher`. Configurado con `PUSHER_APP_ID`, `PUSHER_APP_KEY`, `PUSHER_APP_SECRET`, `PUSHER_APP_CLUSTER`, `PUSHER_HOST`, `PUSHER_PORT`, `PUSHER_SCHEME`. El frontend lo inicializa en `Frontend/src/plugins/pusher.js` (`initializePusher()`), pidiendo la config al endpoint `/configuracion` y suscribiéndose al canal `chat` con evento `MessageSent`.

## 6. Jobs y queues

- **Driver de queue**: `config/queue.php` → default `env('QUEUE_CONNECTION', 'database')`. La tabla `jobs` existe en el dump (`sichat-202507111151.sql:234`).
- **Jobs existentes** (`Backend/app/Jobs/`):
  - `ProcessWhatsappWebhook.php` — procesa webhooks de WhatsApp asincronamente (reintentos backoff 1s / 3s / 6s).
  - `ProcessWhatsappWebhook copy.php` — **archivo duplicado / legacy**, ver §10.
- **Horizon / supervisor**: no detectado. Hay rutas manuales para reiniciar la queue: `GET /queue-restart` en `routes/web.php` que ejecuta `php artisan queue:restart`, y `GET /campaigns-pending` que dispara comandos artisan en background.
- **Comandos artisan custom** referenciados desde rutas: `check:admin_chat_inactivity` (`routes/web.php`).

## 7. Microsip — qué está implementado hoy

### Conexión Firebird (`Backend_microsip/config/database.php`)
- Conexión: `firebird` (default)
- Env vars: `DB_HOST` (ej. `192.168.1.222`), `DB_PORT` (`3050`), `DB_DATABASE` (`C:\Microsip datos\...FDB`), `DB_USERNAME` (`SYSDBA`), `DB_PASSWORD`, `DB_CHARSET` (`UTF8`)

### Endpoints existentes en Backend_microsip (`Backend_microsip/routes/api.php`)

| Método | Ruta | Controller@método | Lo que hace (1 línea) | Tabla/SP Firebird |
|---|---|---|---|---|
| POST | `/auth` | (closure, sin controlador — middleware `IsAuth` valida) | Valida token JWT | (ninguna) |
| POST | `/login` | `LoginController@login` | Login usuario→token JWT 12h | `VENDEDORES`, `VENDEDORES_USUARIOS` |
| GET | `/articulos` | `ArticulosController@buscarArticulos` | Busca artículos por nombre o clave | función/SP `obtener_articulos_con_clave(almacen_id)` |
| GET | `/almacenes` | `MicrosipController@getAlmacenes` | Lista almacenes activos | `ALMACENES` |
| GET | `/folios_venta` | `MicrosipController@getFolios_venta` | Series de folios tipo 'F' (factura) | `FOLIOS_VENTAS` |
| GET | `/folios_venta_mostrador` | `MicrosipController@getFolios_venta_mostrador` | Series/consecutivos PV ('V') | `FOLIOS_CAJAS`, `CAJAS` |
| GET | `/sucursales` | `MicrosipController@getSucursales` | Lista sucursales | `SUCURSALES` |
| GET | `/clientes` | `MicrosipController@getClientes` | Lista clientes (ID + NOMBRE solamente) | `CLIENTES` |
| POST | `/ventas` | `VentaController@post` | Crea factura completa | `DOCTOS_VE`, `DOCTOS_VE_DET`, `DIRS_CLIENTES`, `CLIENTES`, `LUGARES_EXPEDICION`, `SUCURSALES`. SPs: `GET_SIGFOL_VE`, `CALC_TOTALES_DOCTO_VE`, `APLICA_DOCTO_VE` |
| POST | `/venta_mostrador` | `VentaMostradorController@post` | Crea venta de mostrador (PV) | `DOCTOS_PV`, `DOCTOS_PV_DET`, `FOLIOS_CAJAS`, `CAJAS`, `SUCURSALES`, `REGISTRY`. SPs: `CALC_TOTALES_DOCTO_PV`, `APLICA_DOCTO_PV` |

- Controllers importados en `routes/api.php` pero **sin rutas reales asignadas** (referencias dangling): `ClientesController`, `PedidosController`, `ReportController`, `ConfiguracionController`, `VendedorController`, `ImageController`. Verificar si existen como archivos (ver §12).
- Método interno presente pero no expuesto en rutas: `ArticulosController::getPrecios()` (consulta `PRECIOS_ARTICULOS`, `PRECIOS_EMPRESA`).
- Método interno `MicrosipController::verificarClave()` consulta `NG_CONFIGURACION_PEDIDOS`, `DOCTOS_VE`. No expuesto.

### Endpoints faltantes para el bot (lista anticipada, no implementar todavía)
- `GET /grupos_lineas` — listar grupos no ocultos
- `GET /lineas_articulos` — con filtro por grupo
- `GET /claves_articulos/{clave}` — buscar artículo por código
- `GET /precio_articulo_cliente` — invoca `GET_PRECIO_ARTCLI`
- `GET /precio_con_impuestos` — invoca `PRECIO_CON_IMPTO_SI`
- `GET /precio_lista` — precio indicativo cuando no hay cliente identificado
- `GET /clientes/buscar` — identificar cliente por teléfono/RFC

### En Backend principal — qué consume hoy de microsip
- `MicrosipController` en backend principal hace HTTP GET a `URL_MICROSIP` para: `/almacenes`, `/folios_venta`, `/folios_venta_mostrador`, `/articulos`.
- El frontend usa estos vía `ArticulosService.buscarArticulos()` → `POST /microsip/articulos` (en backend principal).
- **NO se consume ninguno de los endpoints faltantes** porque no existen aún.

## 8. Frontend — patrones a respetar

- **Estructura de routes**: un `index.js` principal en `src/router/` que combina `routesAdmin.js` (13 rutas, layout `DashboardLayoutAdmin.vue`) y `routesConsultor.js` (3 rutas, layout `DashboardLayoutConsultor.vue`).
- **Guards**: hay `beforeEach` en `Frontend/src/router/index.js`. Lógica:
  - Si `!isLogged` y la ruta no es `/login` → redirige a `/login`.
  - Si está logueado y va a `/login` → redirige al dashboard según `user.rol`.
  - Si la ruta tiene `meta.isAdmin` y el rol es CONSULTOR → bloquea (y viceversa con `meta.isConsultor`).
  - Bonus: en cada navegación, si `rol == 'CONSULTOR'`, llama `ConsultorService.actualizarUltimaConexion`.
- **Patrón Pinia**: setup-style (`defineStore('x', () => { const x = ref(); ... return {...} })`) en todos los stores.
- **Persistencia de stores**: `pinia-plugin-persistedstate` activo, pero **sólo `UserStore` persiste**, con `paths: ["user", "modo"]`. Los demás stores (`ChatStore`, `ArticulosStore`, `CarritoStore`, `CarritoTemporalStore`) tienen el bloque `persist:` **comentado**.
- **Librería UI**: Vuetify 3.6.11. Temas light/dark personalizados definidos en `src/main.js` con paletas `primary`, `secondary`, `bg`, `sibot`, `sidev*`, etc.
- **Patrón de servicios axios**: archivos por dominio en `src/services/` (`authService.js`, `ContactosService.js`, `ConsultorService.js`, `DashboardService.js`, `UsuariosService.js`, `GruposService.js`, `ConfiguracionService.js`, `Plantilas-CampaniasService.js`, `Carrito/ArticulosService.js`). Cada uno exporta un objeto con métodos que retornan `axios.post(...)` o `axios.get(...)`. La instancia es la global de `axios` (no se crea instancia per-feature); el `baseURL` se configura una vez en `main.js`.
- **i18n**: `vue-i18n` 9.14.0 activo, configurado en `main.js` con `legacy: false`. Diccionario en `src/Utils/Diccionario.js` con 2 idiomas: `en` y `es`, ambos bajo `message.*`. Locale persistido en `localStorage.user-locale`. Usado activamente en views administrativas.
- **Iconos**: predominio claro de **Material Design Icons** (`mdi-*`, vía `@mdi/font`). Bootstrap Icons (`bi bi-*`) residual en pocos lugares (las vistas post-rediseño UI eliminaron casi todas las apariciones).
- **Manejo de diálogos / alertas**: SweetAlert2 vía wrappers en `src/Utils/Dialogs.js` (9 funciones: `showErrorDialog`, `showErrorDialogTemprary`, `showConfirmDialog`, `showCancelConfirmDialog`, `showCloseConfirmDialog`, `showDataTableDeleteConfirmDialog`, `showDataTableStatusConfirmDialog`, `showSuccessDialog`). Tema light/dark dinámico según `UserStore.modo`.
- **Tiempo real**: `Frontend/src/plugins/pusher.js` exporta `initializePusher()` que obtiene la config desde `/configuracion`, instancia `Pusher` con cluster `us2` y `forceTLS: true`. La suscripción al canal `chat` ocurre en `Vista_General.vue`.
- **Variables de entorno**: definidas inline en `Frontend/src/env.js` (no usa `import.meta.env`). Claves: `AGENTE_DE_VENTAS`, `API_URL`, `IMAGES_URL`, `PDFs_URL`, `document`, `base_url`, `video_url`, `audio_url`, `articulosUrl`, `imgWhatsapp_url`. Hay dos bloques (producción comentado / desarrollo activo) y se cambia editando el archivo a mano.

## 9. Multi-tenancy actual

- **¿Hay tenant separation hoy?** **No.** El proyecto está modelado como **una instalación por empresa** (sin `company_id` ni middleware de tenant).
- **Evidencia en BD**: ninguna de las tablas (`users`, `contacts`, `messages`, `wa_campaings`, `wa_templates`, `configs`, `groups`, `registro_conversaciones`, etc.) tiene columna `company_id`, `tenant_id` o equivalente.
- **Evidencia en código**: `Backend/app/Models/Contact.php:139` referencia `$this->company_id` en `sendReply()` y `Contact.php:159` invoca `Company::first()->user`, pero el modelo `Company` **no existe** en `Backend/app/Models/`. Es **código muerto / restos de un fork de otro producto**.
- **Patrón observado / esperado**: instalación por empresa — cada cliente Sichat → su Backend (mysql aparte) + Frontend (con `env.js` apuntando a su API) + Backend_microsip (en la red local del cliente).
- **¿Hay alguna columna que podría servir para introducirla?**: no, ninguna. Si en el futuro se quisiera multi-tenant en una sola BD, habría que agregar `company_id` (o `instance_id`) a casi todas las tablas y middleware de scope global.

## 10. Hallazgos / deuda técnica observada

(No proponer fixes — solo nombrar.)

### Archivos duplicados con "copy"
- `Backend/app/Jobs/ProcessWhatsappWebhook copy.php`
- `Frontend/src/views/Admin/Chat/Chat copy.vue`
- `Backend_microsip/.env copy`
- `Frontend/src/views/Admin/DashboardLayoutAdmin Diseño con botones.vue`
- `Frontend/src/views/Admin/DashboardLayoutAdmin diseño viejito.vue`
- `Frontend/src/views/Admin/Plantillas/Plantillas_antes_de_crear_templates.vue`

### Migraciones inexistentes para tablas activas
- `database/migrations/` sólo tiene: `users`, `password_reset_tokens`, `failed_jobs`, `personal_access_tokens`, `jobs`.
- Las tablas reales en uso (`contacts`, `messages`, `wa_campaings`, `wa_templates`, `configs`, `groups`, `groups_contacts`, `registro_conversaciones`, `respuestas_encuestas`, `horarios`, `det_venta`, `venta`) **no tienen migración versionada**. La verdad del esquema vive en los SQL dumps de la raíz del repo (`sichat-202507111151.sql` y otros).

### Typos en nombres (DB y código)
- Tabla `wa_campaings` (debería ser `wa_campaigns`).
- Columna `messages.is_campign_messages` (campign → campaign).
- Columna `messages.scchuduled_at` (scchuduled → scheduled).
- Columna `messages.header-location` (json) con guión en el nombre, **convive con** `messages.header_location` (varchar) — dos columnas casi idénticas, ver duplicidad abajo.
- Método `Backend/app/Models/Contact.php:198` llama `\Log::debugt($mensajeDenada)` (typo, debería ser `debug`).

### Bugs latentes / código muerto
- `Backend/app/Models/Contact.php:139` referencia `$this->company_id` → la columna no existe.
- `Backend/app/Models/Contact.php:159` llama `Company::first()->user` → el modelo `Company` no existe.
- `Backend/app/Models/Contact.php:293` llama `$consultor->hasRole('staff')` → el modelo `User` no usa ningún trait/método `hasRole`.
- `Backend_microsip/routes/api.php` importa varios controllers que parecen no tener archivo (`ClientesController`, `PedidosController`, `ReportController`, `ConfiguracionController`, `VendedorController`, `ImageController`).
- `Backend/routes/api.php:23` declara `Route::middleware('auth:sanctum')->get('/user', ...)` y luego dentro del grupo `is.auth` declara la misma ruta `/user` — colisión / endpoint duerto.

### `env()` fuera de `config/*.php`
- `Backend/app/Http/Controllers/WhatsappWebhookController.php`: `env('WHATSAPP_VERIFY_TOKEN')`, `env('WHATSAPP_PHONE_ID')`, `env('WHATSAPP_ACCESS_TOKEN')`.
- `Backend/app/Http/Controllers/HelpersChatController.php`: `env('WHATSAPP_PHONE_ID')`, `env('WHATSAPP_ACCESS_TOKEN')`, `env('APP_URL')`.
- `Backend/app/Http/Controllers/MicrosipController.php`: `env('URL_MICROSIP')`.
- `Backend_microsip/app/Http/Helpers/JwtHandler.php`: `env('JWT_KEY')` con secret hardcoded como fallback dentro del código.
- Esto rompe con `php artisan config:cache`.

### Variables env declaradas en `configs` (tabla DB) duplicando lo del `.env`
- Filas en `configs`: `URL_MICROSIP`, `TOKEN_MICROSIP`, `nombreEmpresa`, `respuestaSaludo`, `respuestaAgradecimiento`, `nameSurvey`, `lenguageSurvey`, `tiempo_espera`, `diaInicio`, `diaTermino`, `horaEntrada`, `horaSalida`, `horaEntradaComida`, `horaSalidaComida`, `withImagen`, `imagenEncuesta`. Hay duplicación de propósito con `.env` (URL/token de microsip especialmente).

### Rutas declaradas pero sin protección esperada
- `Backend/routes/Admin/RoutesMicrosip.php` está `require`'d **fuera** del grupo `Route::middleware(['is.auth'])` en `Backend/routes/api.php:44`. Esos endpoints (`POST /api/microsip/*`) son **públicos**.
- `Backend/routes/web.php` expone rutas operacionales sin auth: `GET /campaigns-pending`, `GET /check_admin_chat_inactivity`, `GET /queue-restart`, `GET /webhook`, `POST /webhook`. El webhook está exceptuado de CSRF en `VerifyCsrfToken.php`. Las otras tres deberían tener auth o token.

### Variables env usadas pero no documentadas en `.env.example`
- `Backend/.env.example` **no existe** (sólo hay `.env` real, lo cual es problemático para onboarding).
- Variables presentes en `.env` que no aparecen en ningún `.env.example` análogo: `JWT_KEY`, `WHATSAPP_*`, `URL_MICROSIP`, `TOKEN_MICROSIP`, `URL_TOOL_TO_CONVERT`, `licencia`, `clave_producto`, `hardware_id`.

### Otros
- Auto-increment de `wa_templates.id` arranca en `3370491726584052` (uso de IDs externos de Meta como PK). No es bug pero atípico.
- `Backend/routes/api.php` declara `auth:sanctum` aunque Sanctum no se usa realmente — `laravel/sanctum` debería evaluarse si conviene quitarlo o adoptarlo.
- `BROADCAST_DRIVER` default es `null` en `config/broadcasting.php`; el frontend asume Pusher prendido. Si no se setea explícitamente, Pusher no broadcastea.
- En frontend `Frontend/src/env.js` los URLs de producción y desarrollo se intercambian comentando/descomentando líneas a mano (no hay build-time switch).
- Sesión: backend genera JWT de 12 h, frontend asume 3 h. Discrepancia.
- `Frontend/src/main.js`: no hay interceptor `response` para 401 (no se autohace logout en token expirado).
- En `Backend/app/Models/Contact.php:486-500` (clase entera) hay funciones declaradas dentro de `botReply()` con nombre `str_contains_any` — colisión potencial con `str_contains` nativo PHP 8 y mal estilo.

## 11. Inventario de archivos clave

| Archivo | Líneas (aprox) | Propósito breve |
|---|---|---|
| `Backend/composer.json` | 72 | Dependencias del backend principal |
| `Backend/.env` | — | Configuración real (no hay .env.example) |
| `Backend/routes/api.php` | 55 | Routes API — login + `is.auth` group + Admin/* |
| `Backend/routes/web.php` | — | Webhook WhatsApp + rutas operacionales |
| `Backend/routes/channels.php` | — | Canales de broadcast |
| `Backend/routes/Admin/RoutesUser.php` | — | CRUD usuarios + reasignación de consultores |
| `Backend/routes/Admin/RoutesDashboard.php` | — | KPIs del dashboard |
| `Backend/routes/Admin/RoutesContacts.php` | — | CRUD contactos + import + mensajes-no-leidos |
| `Backend/routes/Admin/RoutesConversaciones.php` | 11 | Iniciar/terminar/listar conversaciones |
| `Backend/routes/Admin/RoutesGroups.php` | 12 | CRUD grupos |
| `Backend/routes/Admin/RoutesWhatsapp.php` | — | Envío de mensajes WA (text/audio/imagen/location/compressed) |
| `Backend/routes/Admin/RoutesConfiguracion.php` | 13 | GET/save configuración por categorías |
| `Backend/routes/Admin/RoutePlantillas-Campanias.php` | 21 | Templates Meta + Campaigns CRUD |
| `Backend/routes/Admin/RoutesReportes.php` | 10 | Exportación de reportes |
| `Backend/routes/Admin/RoutesMicrosip.php` | 9 | Proxy a microsip (público, ver §10) |
| `Backend/config/database.php` | — | MySQL default |
| `Backend/config/auth.php` | — | Guard default `web`, provider Eloquent `User` |
| `Backend/config/broadcasting.php` | — | Pusher / Redis / Ably / null |
| `Backend/config/queue.php` | — | Default `database`, tabla `jobs` |
| `Backend/app/Http/Kernel.php` | — | middleware alias `is.auth` → `IsAuth::class` |
| `Backend/app/Http/Middleware/IsAuth.php` | — | Valida JWT (header `API-KEY` + cross-check `remember_token`) |
| `Backend/app/Http/Helpers/JwtHandler.php` | — | createTokenUser / decodeToken (HS256, 12h) |
| `Backend/app/Http/Controllers/LoginController.php` | — | login(), destroy() |
| `Backend/app/Http/Controllers/WhatsappController.php` | — | Envío de mensajes WhatsApp (todos los tipos) |
| `Backend/app/Http/Controllers/WhatsappWebhookController.php` | — | verify() + handle() (delega a Job) |
| `Backend/app/Http/Controllers/HelpersChatController.php` | ~669 | Helpers de "bot mínimo" (consultores list, encuestas, etc.) |
| `Backend/app/Http/Controllers/MessageController.php` | — | sendMessage() (broadcast del evento, no envía a WA) |
| `Backend/app/Http/Controllers/MicrosipController.php` | — | HTTP proxy hacia `URL_MICROSIP` |
| `Backend/app/Http/Controllers/ConversacionesController.php` | — | iniciar/terminar/listar conversación + desasignar todas |
| `Backend/app/Http/Controllers/ContactController.php` | — | CRUD contactos + import + mensajesPendientes |
| `Backend/app/Http/Controllers/DashboardController.php` | — | KPIs |
| `Backend/app/Http/Controllers/UserController.php` | — | CRUD usuarios (consultores y admins) |
| `Backend/app/Http/Controllers/ConsultoresController.php` | — | Asignación / reasignación / contactos asignados |
| `Backend/app/Http/Controllers/CampaignController.php` | — | Campañas WA |
| `Backend/app/Http/Controllers/PlantillasController.php` | — | Templates Meta CRUD |
| `Backend/app/Http/Controllers/ConfiguracionController.php` | — | Guardar/leer `configs` |
| `Backend/app/Http/Controllers/GruposController.php` | — | CRUD grupos |
| `Backend/app/Http/Controllers/ReportesController.php` | — | Exportación a PDF/Excel |
| `Backend/app/Traits/WhatsAppTrait.php` | — | Wrapper Graph API (token, upload, send, formatPhone) |
| `Backend/app/Models/User.php` | — | Modelo users con $fillable extendido |
| `Backend/app/Models/Contact.php` | 353 | Lógica de contacto + sendMessage + botReply |
| `Backend/app/Models/Message.php` | — | $table='messages', relaciones a Contact/Campaign/contexto/respuestas |
| `Backend/app/Models/Campaign.php` | — | $table='wa_campaings' |
| `Backend/app/Models/Config.php` | — | key/value model |
| `Backend/app/Models/Group.php` | — | Modelo grupos |
| `Backend/app/Models/GroupContact.php` | — | Pivote (probable) |
| `Backend/app/Models/RegistroConversacion.php` | — | Sesión de conversación activa |
| `Backend/app/Models/RespuestaEncuesta.php` | — | Respuestas a encuesta NPS |
| `Backend/app/Models/WaTemplate.php` | — | Templates de WhatsApp |
| `Backend/app/Events/MessageSent.php` | — | Canal `chat`, broadcastAs `MessageSent` |
| `Backend/app/Events/Chatlistchange.php` | — | Canal `chatupdate`, broadcastAs `general` |
| `Backend/app/Events/AgentReplies.php` | — | Canal `chat.{contact.id}` |
| `Backend/app/Events/ContactReplies.php` | — | Canal `chat.{contact.id}` |
| `Backend/app/Jobs/ProcessWhatsappWebhook.php` | — | Procesa webhook en cola con backoff |
| `Backend/app/Jobs/ProcessWhatsappWebhook copy.php` | — | DUPLICADO (legacy) |
| `Backend_microsip/composer.json` | 69 | Dependencias del puente Firebird |
| `Backend_microsip/.env.example` | — | Plantilla de env |
| `Backend_microsip/routes/api.php` | — | Rutas del puente (catálogo + ventas) |
| `Backend_microsip/config/database.php` | — | Conexión `firebird` default |
| `Backend_microsip/app/Http/Controllers/LoginController.php` | — | Login JWT vs `VENDEDORES_USUARIOS` (+ admin/masterkey hardcoded) |
| `Backend_microsip/app/Http/Controllers/ArticulosController.php` | — | buscarArticulos (función `obtener_articulos_con_clave`) + getPrecios (interno) |
| `Backend_microsip/app/Http/Controllers/MicrosipController.php` | — | Catálogos: almacenes, folios, sucursales, clientes |
| `Backend_microsip/app/Http/Controllers/VentaController.php` | — | Crear factura (INSERT + 3 SPs) |
| `Backend_microsip/app/Http/Controllers/VentaMostradorController.php` | — | Crear venta de mostrador (2 SPs) |
| `Backend_microsip/app/Http/Helpers/JwtHandler.php` | — | createTokenUser / decodeToken |
| `Backend_microsip/app/Http/Helpers/ApiResponse.php` | — | Formato JSON estándar (status / message / dataset) |
| `Backend_microsip/app/Http/Middleware/IsAuth.php` | — | Valida JWT en header `API-KEY` |
| `Frontend/package.json` | 33 | Dependencias frontend |
| `Frontend/src/main.js` | 95 | Bootstrap: Pinia + Router + Vuetify + i18n + axios interceptor |
| `Frontend/src/App.vue` | 27 | Shell mínimo con `<RouterView />` |
| `Frontend/src/env.js` | 24 | URLs + flag `AGENTE_DE_VENTAS` |
| `Frontend/src/router/index.js` | — | Router + beforeEach (auth guard + role check) |
| `Frontend/src/router/routesAdmin.js` | — | 13 rutas admin, layout `DashboardLayoutAdmin.vue` |
| `Frontend/src/router/routesConsultor.js` | 42 | 3 rutas consultor, layout `DashboardLayoutConsultor.vue` |
| `Frontend/src/stores/UserStore.js` | 124 | Auth, token, modo, expira 3h, persiste paths `user`+`modo` |
| `Frontend/src/stores/ChatStore.js` | 130 | Lista contactos, contactoSeleccionado, messages, viewCarrito |
| `Frontend/src/stores/ArticulosStore.js` | — | Búsqueda y selección de artículos (carrito de chat) |
| `Frontend/src/stores/CarritoStore.js` | — | Carrito (vacío / placeholder) |
| `Frontend/src/stores/CarritoTemporalStore.js` | — | Variante temporal del carrito |
| `Frontend/src/services/authService.js` | — | login, destroy |
| `Frontend/src/services/Carrito/ArticulosService.js` | 10 | `POST /microsip/articulos`, `POST /send-articulos` |
| `Frontend/src/services/ContactosService.js` | — | CRUD + chat + envío de mensajes |
| `Frontend/src/services/ConsultorService.js` | — | get, actualizarUltimaConexion, darAltaBaja, reasignar |
| `Frontend/src/services/DashboardService.js` | — | KPIs varios |
| `Frontend/src/services/UsuariosService.js` | — | CRUD usuarios + getPermissions |
| `Frontend/src/services/GruposService.js` | — | CRUD grupos |
| `Frontend/src/services/ConfiguracionService.js` | — | save* por sección (Webhook/Pusher/Schedules/Messages/Survey/ApiMicrosip/Licencia) |
| `Frontend/src/services/Plantilas-CampaniasService.js` | — | Templates Meta + Campaigns |
| `Frontend/src/plugins/pusher.js` | — | initializePusher() async |
| `Frontend/src/views/Login.vue` | — | Login page (rediseñada) |
| `Frontend/src/views/Admin/DashboardLayoutAdmin.vue` | — | Sidebar + topbar admin (rediseñado) |
| `Frontend/src/views/Admin/Chat/Vista_General.vue` | — | Pantalla principal del chat |
| `Frontend/src/views/Admin/Chat/Components/Mensajes.vue` | — | Lista de burbujas |
| `Frontend/src/views/Admin/Chat/Components/Acciones.vue` | — | Composer (texto/imagen/audio/video/ubicación/template) |
| `Frontend/src/views/Admin/Chat/Components/Articulos.vue` | — | Sidebar de carrito (búsqueda + selección + envío) |
| `Frontend/src/Utils/Diccionario.js` | — | i18n en + es |
| `Frontend/src/Utils/Dialogs.js` | — | Wrappers SweetAlert2 |
| `Frontend/src/Utils/Helpers.js` | — | fileToBase64, validator, openPDF, anchoPantalla |
| `Frontend/src/Utils/Rules.js` | — | Reglas de validación Vuetify |
| `sichat-202507111151.sql` | — | Dump de referencia del esquema actual (otros dumps también en raíz) |

## 12. Riesgos / preguntas para el siguiente paso

1. **Multi-tenancy del FlowMaker**: el proyecto es "una instalación por empresa" hoy. ¿El FlowMaker debe seguir el mismo modelo (flujos viven en la BD de cada instalación) o se contempla un panel central de FlowMaker que gestione múltiples instalaciones?
2. **Web chat embebido**: el prompt menciona "WhatsApp y un web chat embebido (mismo motor, dos canales)". Hoy no existe ningún canal web — todo es WhatsApp Cloud API. ¿El web chat tendrá su propia tabla `messages` separada o se reusa la actual identificando por un campo `channel`?
3. **Identificación de cliente en Microsip**: la lista de "endpoints faltantes" (`/clientes/buscar` por teléfono/RFC) implica una nueva forma de buscar en `CLIENTES`. ¿Hay un campo `telefono` confiable en `CLIENTES` o habría que mantener un mapping aparte entre `contacts.phone` (WA) y `CLIENTES.CLIENTE_ID`?
4. **JWT vs Sanctum**: ¿se mantiene el JWT custom (HS256 con `JWT_KEY` env + fallback hardcoded) para el FlowMaker o se aprovecha para migrar a Sanctum (que ya está instalado pero sin usar)?
5. **`config:cache` no es safe hoy**: hay `env()` en controllers y traits. Si el FlowMaker introduce ajustes que requieran `php artisan config:cache` (común en producción), ¿se permite primero hacer la migración a `config()` en los archivos afectados, o se asume que producción no usa `config:cache`?
6. **Backend_microsip auth**: actualmente las llamadas del backend principal a microsip parecen no enviar API-KEY. ¿Microsip va a tener auth obligatoria a partir del FlowMaker (compartiendo secret entre los dos backends), o se asume red privada / localhost?
7. **Endpoints públicos en `routes/web.php`**: `GET /campaigns-pending`, `GET /check_admin_chat_inactivity`, `GET /queue-restart` son hoy públicos. ¿Aceptable mantenerlos así o el FlowMaker requiere blindarlos?
8. **Cleanup de código muerto antes**: hay archivos "copy", referencias a `Company`/`hasRole` que ya no existen, controllers importados sin archivo en microsip (`PedidosController`, etc.). ¿Estos se limpian como parte del Prompt 1 o se mantienen intactos para no introducir más cambios fuera del scope?
9. **Persistencia del FlowBuilder**: cada flujo va a tener nodes/edges, condiciones, llamadas a microsip, plantillas. ¿Esquema esperado: tablas relacionales (`flows`, `flow_nodes`, `flow_edges`) o JSON por flujo en una sola tabla `flows.definition`?
10. **Ejecución del flow en runtime**: el "bot mínimo" actual está en `HelpersChatController` (estático, código directo). ¿El FlowMaker debe coexistir como un motor paralelo que se activa cuando el contacto entra a un flujo, o reemplazar completamente el flujo de saludo/consultores existente?
