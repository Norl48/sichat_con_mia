# Plan de implementación — Agente IA con herramientas en FlowMaker

> Estado: PROPUESTA para revisión. No se ha tocado código. Fecha: 2026-05-19.

## 0. Objetivo

Un nodo nuevo **"Agente IA"** que lleve la conversación de venta por WhatsApp:
entiende al cliente, responde dudas, y **usa Microsip por sí mismo**
(identificar cliente, buscar artículo, precio, stock, carrito, pedido) mediante
*function calling* de DeepSeek.

**Principio rector:** reutilizar todo lo que ya existe; el agente es un **camino
nuevo y opcional** que convive con los flujos por pasos. No se reescriben los
handlers Microsip, los nodos de IA actuales ni el motor.

---

## 1. Lo que ya existe y se reutiliza (no se reescribe)

| Pieza | Archivo | Rol en el agente |
|---|---|---|
| Cliente DeepSeek | `app/Services/Ai/DeepSeekClient.php` | Se **extiende** (método nuevo `chatWithTools()`), no se rompe `chat()/chatJson()` |
| Binding del cliente | `app/Providers/FlowMakerServiceProvider.php:61` | Ya resuelve la clave desde `AiSetting` (BD) → se reutiliza igual |
| Config | `config/deepseek.php` + tabla `AiSetting` | La clave vive en BD (`sk-522…`), no en `.env`. Sin cambios |
| Conector Microsip | `app/Services/Microsip/Connector/MicrosipConnectorClient.php` | **Implementación real de las herramientas**: `clientes()`, `buscarArticulos()`, `existencias()`, `folioSiguiente()`, `crearPedido()`, etc. |
| Pedido + persistencia | `MicrosipDocumentoService::aplicarPedido()` | La herramienta `crear_pedido` lo reutiliza (ya guarda intentos y reintenta) |
| Params Microsip | `app/Services/Flow/Handlers/Microsip/AbstractMicrosipHandler.php` | Lógica `filtrosPrecioExistencia()`, `almacenId()`, etc. → se extrae a un helper compartido |
| Motor de ejecución | `app/Services/Flow/FlowExecutor.php` | Loop pausa/reanuda. El agente encaja en `WAIT_INPUT` + `continueWith()` |
| Estado | `FlowExecution.context` / `cart` | Cliente, carrito y estado del turno |
| Log de costo | `app/Models/AiGenerationLog.php` | Se registra cada turno y cada tool-call (`operation='ai_agent'`) |
| Degradación | patrón `'ai_error'` de `AbstractAiNodeHandler` | Mismo patrón: si DeepSeek cae, fallback + salida `ai_error` |

**Clave técnica del motor (confirmada en código):** cuando un handler devuelve
`HandlerResult::waitInput()`, el motor guarda `status=awaiting_input` y vuelve;
al llegar el siguiente mensaje del cliente, `FlowExecutor::continueWith()`
**re-ejecuta el mismo nodo** ahora con `$input`. El nodo Agente IA será
**re-entrante** sobre este ciclo.

---

## 2. Arquitectura objetivo

```
Inicio → Identificar cliente (opcional) → ┌─────────── Nodo "Agente IA" ───────────┐
                                          │  loop interno:                          │
                                          │   1. transcript + tools → DeepSeek      │
                                          │   2. ¿pidió tool? → ejecutar → volver 1 │
                                          │   3. ¿texto p/cliente? → enviar         │
                                          │   4. ¿necesita respuesta? → waitInput   │◄── cliente responde
                                          │   5. ¿cierra venta / pide humano? →     │     (continueWith)
                                          │      advance('completado'|'handoff')    │
                                          └────────┬───────────────┬────────────────┘
                                                   │ completado     │ handoff / ai_error
                                                   ▼                ▼
                                                  Fin           Transferir a humano / fallback
```

### Decisiones de diseño

1. **Transcript en tabla propia, NO en `context`.** El motor mergea `context`
   con `array_replace_recursive` (`FlowExecutor::mergePatch`), que **no puede
   encoger arrays**: un historial creciente ahí es frágil. Se crea
   `flow_agent_messages` (1 fila por mensaje: role, content, tool_call_id…).
2. **Re-entrancia:** el handler distingue (a) primer ingreso sin input → arranca
   y saluda; (b) ingreso con input → es la respuesta del cliente al turno
   anterior; (c) necesita preguntar → `waitInput()` y termina el turno;
   (d) cierra → `advance()` con `sourceHandle`.
3. **Las herramientas envuelven el connector, no los handlers.** Los handlers
   Microsip mandan mensajes y ramifican el flujo (no sirven como función pura).
   Se crea una capa `AgentTool` que llama a `MicrosipConnectorClient` y devuelve
   datos limpios (JSON) al LLM.
4. **`crear_pedido` con gate de confirmación obligatorio:** la IA nunca genera
   un documento real sin que el cliente confirme explícitamente (botones).

---

## 3. Componentes nuevos (contratos)

### 3.1 `DeepSeekClient::chatWithTools()`  (extensión, no rompe lo existente)
```php
/**
 * @param array $messages   transcript estilo OpenAI (system/user/assistant/tool)
 * @param array $tools      definiciones JSON-schema de herramientas
 * @return array{ message: array, tool_calls: array, usage: array, latency_ms: int }
 */
public function chatWithTools(array $messages, array $tools, array $options = []): array
```
Agrega `tools` y `tool_choice:'auto'` al payload (DeepSeek es compatible con el
formato de function-calling de OpenAI). Parsea `choices[0].message.tool_calls`.
Mismo manejo de retries/errores que `chat()`.

### 3.2 Capa de herramientas
- `app/Services/Ai/Agent/Contracts/AgentTool.php` — interface:
  `name(): string`, `schema(): array`, `execute(array $args, AgentContext $ctx): array`.
- `AgentToolRegistry` — registra/expone las tools habilitadas por nodo.
- `AgentContext` — wrapper de `FlowExecution` (cliente, carrito, payload del nodo)
  para que las tools lean/escriban estado sin acoplarse al motor.

### 3.3 Herramientas — Fase 1 (solo lectura, sin escribir en Microsip)

| Tool | Args | Devuelve | Implementación |
|---|---|---|---|
| `identificar_cliente` | `telefono?` | `{cliente_id,nombre,vendedor_id}` o `null` | `MicrosipConnectorClient::clientes(telefono:)` (reusa lógica de `IdentificarClienteHandler`) |
| `buscar_articulo` | `termino`, `max?` | `[{articulo_id,clave,nombre,precio,existencia}]` | `buscarArticulos()` + `filtrosPrecioExistencia()` extraído |
| `consultar_precio` | `articulo_id` | `{precio_con_iva,precio_base,moneda}` | cache `_ms_articulos` / `buscarArticulos()` |
| `consultar_stock` | `articulo_id`, `almacen?` | `{existencia}` | `existencias()` |

### 3.4 `AgentNodeHandler` (extiende `AbstractAiNodeHandler`)
- `type() => FlowNode::TYPE_AI_AGENT`
- Reusa `handleSimulation()` (modo mock del editor) y `degrade()`/`logUsage()`.
- Implementa el loop de §5.

### 3.5 Migración + modelo
`flow_agent_messages`: `id, flow_execution_id, role, content(text),
tool_name, tool_call_id, tokens, created_at`. Modelo `FlowAgentMessage`.

### 3.6 Registro del nodo (backend)
- `FlowNode.php`: `const TYPE_AI_AGENT = 'ai_agent';` + en `getAllTypes()`.
- `FlowMakerServiceProvider.php`: bind `'ai_agent' => AgentNodeHandler`.
- Salidas (source_handle): `completado` | `handoff` | `ai_error`.

### 3.7 Frontend (editor visual)
- `Frontend/src/components/FlowBuilder/properties/forms/AiAgentForm.vue`
  (prompt de sistema, tools activas con checkboxes, modelo, temperatura,
  tope de iteraciones, tope de tokens, texto de fallback).
- Registrar en `NodePropertiesPanel.vue` (mapa `type → Form`).
- Agregar al catálogo de nodos en `stores/FlowBuilderStore.js` (`nodeCatalog`,
  con `label`, `icon`, `defaultPayload`).

---

## 4. El loop agéntico (Fase 1) — pseudocódigo

```
handleAi(execution, node, input, client):
  msgs = cargarTranscript(execution)            # tabla flow_agent_messages
  if msgs vacío:
      msgs += system(promptDelNodo + reglas duras)
  if input != null:
      msgs += user(input.text); persistir
  tools = registry.habilitadas(node.payload.tools)

  for i in 1..MAX_TOOL_ITERS (config, ej. 6):
      r = client.chatWithTools(msgs, tools, {temperature})
      logUsage(...turno...)
      if r.tool_calls:
          for tc in r.tool_calls:
              out = registry.get(tc.name).execute(tc.args, ctx)   # Microsip
              msgs += tool(out, tc.id); persistir; logUsage(...tool...)
          continue                          # vuelve a pedir al LLM
      texto = r.message.content
      enviarTextoAlCliente(texto); persistir assistant
      if señalCierre(texto|función fin):     # p.ej. tool 'finalizar' o marca
          return advance('completado')
      if señalHumano:    return advance('handoff')   # → status handoff
      return waitInput()                     # espera respuesta del cliente
  # se agotaron iteraciones de tool:
  return degrade(...'ai_error')              # fallback + salida ai_error
```

`MAX_TOOL_ITERS`, `max_tokens` y modelo salen de `node.payload` con default en
`config/deepseek.php` (se añade preset `ai_agent`).

---

## 5. Guardrails y seguridad (obligatorios desde Fase 1)

- **Anti-bucle:** tope de iteraciones de tool por turno (config) → si se agota,
  `ai_error`. (Aparte del `MAX_ITERATIONS=100` del motor.)
- **Tope de gasto:** límite de tokens por conversación; al excederlo, cierra con
  mensaje y `handoff`.
- **No alucinar precios/stock:** regla dura en el system prompt + **el precio y
  la existencia solo pueden venir de una tool**, nunca inventados.
- **Pedido real solo con confirmación:** Fase 2; `crear_pedido` exige paso de
  confirmación con botones (reutiliza patrón de `CrearPedidoHandler`).
- **Validación de argumentos** de cada tool antes de pegarle a Microsip.
- **Degradación:** si DeepSeek o el connector caen, fallback + `ai_error`
  (mismo patrón ya probado en los nodos actuales).
- **Trazabilidad:** cada turno y cada tool-call en `AiGenerationLog`
  (`operation='ai_agent'`) para el contador de costo de Configuración > IA.

---

## 6. Fases, entregables y criterios de aceptación

> Filosofía del proyecto: fases pequeñas con verificación entre cada una.

### Fase 0 — Cimientos (sin tocar ningún flujo)
- `DeepSeekClient::chatWithTools()` + tests con HTTP fake.
- Interface `AgentTool`, `AgentToolRegistry`, `AgentContext`.
- Migración `flow_agent_messages` + modelo.
- **Aceptación:** tests verdes; nada cambia en runtime; flujos actuales intactos.

### Fase 1 — Agente de solo lectura
- Tools: `identificar_cliente`, `buscar_articulo`, `consultar_precio`,
  `consultar_stock`.
- `AgentNodeHandler` + nodo `ai_agent` + `AiAgentForm.vue` + catálogo.
- Salidas `completado | handoff | ai_error`. **No** escribe en Microsip.
- **Aceptación:** en el **simulador** el agente busca y cotiza; luego prueba en
  un flujo nuevo `Agente Prueba` por WhatsApp real. Los flujos por pasos
  (incl. "Prueba 1") siguen funcionando igual.

### Fase 2 — Agente transaccional
- Tools: `agregar_carrito`, `ver_carrito`, `quitar_carrito`, `crear_pedido`
  (con gate de confirmación por botones).
- **Aceptación:** crea pedido real en Microsip **solo** tras confirmación;
  el intento queda en `microsip_documentos` (idempotente, ya existe).

### Fase 3 — Pulido
- Resumen/ventana del transcript para no explotar tokens en charlas largas.
- Tono/idioma configurable, métricas de costo por conversación, afinación de
  prompts, manejo de adjuntos (imágenes de artículo vía la tool de búsqueda).

---

## 7. Riesgos y mitigación

| Riesgo | Mitigación |
|---|---|
| Costo de tokens (transcript crece) | Tope por conversación + resumen (Fase 3) + modelo `deepseek-chat` |
| IA inventa precio/stock | Regla dura en prompt + dato solo vía tool |
| Pedido fantasma | Confirmación obligatoria + reuso de `MicrosipDocumentoService` (idempotente) |
| `array_replace_recursive` no encoge | Transcript en tabla propia; estado por mutación directa |
| Romper lo existente | El agente es nodo nuevo; cero cambios a handlers/nodos actuales |
| Clave IA solo en BD | Se reutiliza el binding `DeepSeekClient::fromConfig()` (ya lee `AiSetting`) |

---

## 8. Esfuerzo estimado (orden de magnitud)

- Fase 0: ~1 día.  Fase 1: ~2–3 días.  Fase 2: ~2–3 días.  Fase 3: ~1–2 días.
  (Estimación gruesa; se afina al cerrar las decisiones de §9.)

---

## 9. Decisiones tomadas (2026-05-19)

1. **Convivencia:** flujo **nuevo** de prueba (NO se reemplaza "Prueba 1").
2. **Modelo:** `deepseek-chat`.
3. **Tope de gasto de negocio:** NO (no se corta por costo). Se mantiene el
   **freno técnico anti-bucle** (máx. tool-calls por turno) — es seguridad, no
   presupuesto; obligatorio por la clave DeepSeek compartida.
4. **Confirmación de pedido (Fase 2):** con **botones**.
5. **Idioma:** fijo **es-MX**.
6. **Alcance:** ventas **y** soporte, con **handoff a humano** cuando no resuelva.

### Ruteo por número (verificado en `FlowDispatcher` + migraciones)

- El sistema SÍ admite varios flujos por número; decide el **trigger**
  (keyword + `priority`), no el número (no hay `unique` en `bot_phone_id`).
- Una ejecución activa nunca se la roba otro flujo (solo conversaciones nuevas
  pasan por match de triggers).
- Hoy: 1 número (`phone_number_id 832666323269176`), 1 flujo "Prueba 1",
  trigger keywords `["hola","buenas","hi"]` prio 100.
- **Plan:** el flujo del agente vive en el **mismo número de Prueba 1** con
  trigger de **keyword exclusiva** (ej. "probar agente") e **inactivo por
  defecto** (se activa solo en ventanas de prueba). No se toca el trigger de
  "Prueba 1". Pruebas iniciales en simulador (mock).
