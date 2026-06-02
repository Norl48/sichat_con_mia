# SICHAT — Stack de Voz · Bitácora de continuación

> **Cómo usar:** Cuando estés listo para arrancar el stack de voz, abre una conversación nueva con Claude y pega este archivo completo en el primer mensaje. Claude recuperará todo el contexto necesario (qué tienes, qué decidiste, qué falta) y arrancará directo con el primer prompt.

---

## CONTEXTO DEL PROYECTO BASE

Sichat es un SaaS de atención WhatsApp con FlowMaker (motor de flujos visuales channel-agnostic). Cada empresa cliente tiene su propia instalación (Laravel 10 + Vue 3 + Microsip ERP via puente Firebird).

### Estado actual del producto base (al momento de cerrar esta conversación)

```
✅ Prompts 0 a 9b   — Producto completo + web chat validado al 100%
✅ Prompt 5         — Handlers Microsip reales operando bien
✅ Mini-Prompt L1.5 — Limpieza pre-producción aplicada
🟡 Prompt 10        — Multi-número WhatsApp (generado, pendiente ejecutar)
🟡 Mini-Prompt IA UI — Pestaña DeepSeek admin (generado, pendiente ejecutar)
```

### Arquitectura del producto base (resumen rápido)

- **Backend Laravel 10:** motor FlowMaker channel-agnostic con 31 handlers
- **3 drivers activos:** WhatsApp, WebChat (widget + página dedicada), Simulation
- **AI:** DeepSeek (generador de flows + iterador) con log de uso `ai_generation_log`
- **Microsip:** integración real operando — identificar cliente, buscar artículo, cotizar, crear pedidos/remisiones/facturas
- **Frontend Vue 3 + Vuetify 3 + Pinia:** editor visual Vue Flow, 27 tipos de nodo, simulador integrado, UI admin de configuración
- **Auth:** JWT custom HS256 en `users.remember_token`

---

## OBJETIVO DEL STACK DE VOZ

Construir un producto NUEVO dentro de Sichat: **Voice Agent** con soporte completo de:

1. **Voz Web** (LiveKit en widget) — visitante habla con el bot desde el sitio
2. **Teléfono Inbound** (Twilio) — cliente llama por teléfono, agente atiende
3. **Teléfono Outbound + Cobranza** (Twilio) — Sichat llama proactivamente a clientes con cartera vencida
4. **CRM Unificado** — timeline por contacto que mezcla chats + llamadas + web

Es un **producto premium** distinto del FlowMaker. NO migra los flows visuales — los agentes Realtime usan system prompts + tool calling (paradigma distinto).

---

## DECISIONES DE DISEÑO YA TOMADAS

### Stack técnico

| Componente | Tecnología | Razón |
|---|---|---|
| **LLM Realtime** | OpenAI `gpt-4o-realtime-preview` | DeepSeek NO tiene Realtime API, OpenAI es el estándar |
| **Transporte voz web** | LiveKit (Cloud o self-hosted) | Soporta nativamente OpenAI Realtime |
| **Transporte voz teléfono** | Twilio + SIP trunk a LiveKit | Inbound + Outbound calls |
| **STT/TTS** | Incluido en OpenAI Realtime | No requiere Whisper/ElevenLabs separados |
| **Persistencia** | MySQL existente de Sichat | Reusa esquema actual |

### Producto

- **Dos modalidades en un producto:** Inbound (cliente llama) + Outbound (Sichat llama, cobranza)
- **CRM transversal:** unifica chats + llamadas en mismo timeline de contacto
- **Reusa Microsip:** las tools del agente conectan a los handlers Microsip ya existentes
- **Compliance México:** grabación con aviso, horarios 8am-9pm, no domingos, identificación obligatoria, opción opt-out

### Cliente target

- Empresas con cartera vencida real (ferreterías, distribuidoras, talleres mexicanos del cliente actual)
- Volumen estimado: 200-1000 llamadas/mes por empresa
- Disposición a pagar premium ($200-500 USD/mes módulo + costos operativos OpenAI/Twilio transparentes)

---

## PLAN DE 6 PROMPTS

```
PROMPT VOICE-1: Infraestructura del Voice Agent          (~1.5 sem)
  ├─ Tabla voice_agents (config: prompt, voz, modelo, herramientas)
  ├─ VoiceAgentService (wrapper OpenAI Realtime API)
  ├─ Tools adapter: expone operaciones Microsip como functions
  │   (identificar_cliente, buscar_articulo, cotizar_precio,
  │    consultar_saldo, crear_pedido, registrar_compromiso, etc.)
  ├─ Tabla voice_calls (timestamps, duración, transcripción, tools usadas)
  ├─ UI admin: pantalla "Agentes de Voz" con CRUD + system prompt editor
  └─ Sandbox: botón "Probar agente" en chat de texto (sin audio aún)

PROMPT VOICE-2: Canal Web (LiveKit)                      (~1 sem)
  ├─ LiveKit server config (cloud o self-hosted)
  ├─ Botón "🎤 Llamada" en widget web chat existente
  ├─ Room creation + token + agente conectado
  ├─ UI llamada: timer, mute, hangup, transcripción en vivo
  └─ Persist call al colgar

PROMPT VOICE-3: Canal Teléfono Twilio (Inbound)          (~1 sem)
  ├─ Twilio número provisioning + UI admin
  ├─ SIP trunk Twilio → LiveKit
  ├─ Webhook entrante: cliente llama, se conecta al agente
  ├─ Identificación caller por teléfono (lookup Microsip)
  └─ Fallback: transfer a humano

PROMPT VOICE-4: CRM Unificado                            (~3-5 días)
  ├─ Vista timeline contacto: chats + llamadas + web en un lugar
  ├─ Reproductor de audio para llamadas grabadas
  ├─ Métricas por agente: minutos, calls atendidas
  └─ Filtros: por canal, por agente, por período

PROMPT COBRANZA-1: Outbound + Campañas                   (~1.5 sem)
  ├─ Tabla collection_campaigns (filtros Microsip, agente, horario)
  ├─ Tabla collection_campaign_calls (status por cliente)
  ├─ Tabla payment_commitments (compromisos negociados)
  ├─ Twilio outbound calling
  ├─ Scheduler: llamadas en paralelo respetando horarios
  ├─ Compliance ley mexicana (8-21h, no domingos, identificación, grabación)
  ├─ Reintentos con backoff
  └─ UI admin: crear campaña, progreso, métricas

PROMPT COBRANZA-2: Integración Microsip de regreso       (~3-5 días)
  ├─ Registrar nota en cliente Microsip al cerrar llamada
  ├─ Crear compromiso de pago
  ├─ Notificar consultor si cliente pide hablar con humano
  └─ Reportes: $ recuperado por campaña vs costo
```

**Tiempo total estimado:** 6-8 semanas de desarrollo iterativo.

---

## PREPARATIVOS PREVIOS (trabajo no-código antes del Prompt VOICE-1)

Estos los hace el usuario en paralelo a que arranquemos:

### 1. OpenAI

- Verificar que la API key actual de Sichat tenga acceso a `gpt-4o-realtime-preview`
- Requiere tier 1+ o aprobación explícita
- Si no tiene acceso: solicitarlo en https://platform.openai.com → Limits
- Apuntar: API Key (la misma que ya tienes posiblemente sirve)

### 2. LiveKit

- Registrarse en https://cloud.livekit.io (plan gratis suficiente para empezar)
- Crear un proyecto
- Apuntar:
  - `LIVEKIT_API_KEY`
  - `LIVEKIT_API_SECRET`
  - `LIVEKIT_URL` (formato `wss://xxxx.livekit.cloud`)

### 3. Twilio (cuando llegues a VOICE-3)

- Registrarse en https://twilio.com
- Agregar tarjeta de crédito (modo prueba da $15 USD)
- Comprar número mexicano (~$1.15 USD/mes) — verifica zona de cobertura
- Apuntar:
  - `TWILIO_ACCOUNT_SID`
  - `TWILIO_AUTH_TOKEN`
  - `TWILIO_PHONE_NUMBER` (el número comprado)

### 4. Definir compliance (lo trabajamos en VOICE-1)

System prompt del agente debe incluir obligatoriamente:
- "Esta llamada se graba para fines de cobranza/atención"
- "Mi nombre es [agente], le llamo de [empresa cliente]"
- "Si desea no recibir más llamadas, dígalo y le retiraremos"
- Horarios permitidos para llamar (8am-9pm hora local, no domingos)
- Identificación al inicio (no llamadas anónimas)

---

## COSTOS OPERATIVOS DE REFERENCIA (cuando opere)

| Concepto | Costo unitario | Estimado/mes (500 calls de 4 min) |
|---|---|---|
| OpenAI Realtime (audio in) | $0.06/min | $120 |
| OpenAI Realtime (audio out) | $0.24/min | $240 (aprox 50% out) |
| LiveKit Cloud | Gratis hasta 50 sims | $0 |
| Twilio número | ~$1.15/mes | $1.15 |
| Twilio llamadas inbound | $0.013/min | $26 |
| Twilio llamadas outbound (México) | $0.05/min | $100 |
| **Total estimado** | | **~$487 USD/mes** |

Para una empresa con $500K MXN en cartera vencida, recuperar 30% = $150K MXN.
Costos voz = $487 USD ≈ $9,500 MXN. **ROI ~15x.**

---

## CASO DE USO COBRANZA — FLUJO COMPLETO

```
1. Admin Sichat va a /admin/cobranza → "Nueva campaña"
2. Configura filtros Microsip:
   - Saldo vencido > $1,000
   - Días mora > 30
   - Tiene teléfono
3. Selecciona "Agente Cobranza" + horario (L-V, 10:00-18:00)
4. Vista previa muestra 127 clientes objetivo
5. Click "Iniciar" → scheduler arranca

PARALELO (5 llamadas simultáneas):
6. Sichat → Twilio → marca cliente
7. Cliente contesta → Twilio conecta a LiveKit room → agente OpenAI Realtime
8. Agente (compliance):
   "Buenos días, le llamo de Ferretería del Norte, esta llamada se graba.
    ¿Hablo con el Sr. González?"
9. Cliente: "Sí"
10. Agente identifica vía tool: identificar_cliente_por_telefono(+52614...)
    → Microsip devuelve: cliente_id=9421, saldo=$8,420, días_mora=45
11. Agente: "Tiene un saldo vencido de $8,420 con 45 días. ¿Cómo le ayudo?"
12. Cliente negocia: "Puedo pagar el viernes"
13. Agente tool: registrar_compromiso(cliente_id=9421, monto=8420,
                                      fecha='viernes', método='transferencia')
14. Agente: "Perfecto, anoté su compromiso. Le mandaré recordatorio por WhatsApp."
15. Cuelga
16. Sichat persiste: voice_call + payment_commitment + nota en Microsip
17. Si era el cliente #45 de 127, sigue al #46
```

---

## DECISIONES ABIERTAS (pendientes para resolver al arrancar)

- [ ] ¿LiveKit Cloud o self-hosted? (Cloud más rápido, self-hosted más control)
- [ ] ¿Grabaciones almacenadas en Backend o S3? (S3 escala mejor pero costo extra)
- [ ] ¿Voz del agente: alloy / echo / fable / onyx / nova / shimmer? (definir con usuario)
- [ ] ¿Permitir múltiples agentes por empresa (Cobranza + Atención) o uno solo?
- [ ] ¿Transcripciones en vivo visibles al consultor humano o solo post-llamada?
- [ ] ¿Cobranza solo voz o también incluye recordatorios por WhatsApp?

---

## NOTAS IMPORTANTES PARA RETOMAR

1. **El FlowMaker NO migra a Voice Agent.** Son productos distintos. Los flows visuales seguirán siendo para texto (WhatsApp + Web). Los agentes Realtime usan system prompt + tools.

2. **Reusar al máximo lo existente:**
   - Tabla `contacts` (los contactos son compartidos entre canales)
   - Handlers Microsip (se exponen como tools del agente)
   - Auth admin (mismo login)
   - UI de configuración (se agrega pestaña nueva)

3. **Compliance NO es opcional.** En cobranza por voz hay ley mexicana que respetar:
   - Horarios: 8am-9pm hora local, no domingos ni festivos federales
   - Aviso de grabación al inicio (PFP de Datos Personales)
   - Identificación obligatoria del agente y la empresa acreedora
   - Opción opt-out registrada para no contactar más
   - Límite de reintentos por día (acoso vs cobranza legítima)
   - Estos van CODIFICADOS en el system prompt y en el scheduler, no son opcionales del usuario

4. **Empezar con nueva conversación de Claude.** El contexto base de Sichat ya está armado. El stack de voz es producto nuevo que merece su propio hilo limpio.

---

## PRIMER PROMPT QUE SE GENERARÁ

Cuando retomes, pediré:

1. Confirmar que tienes OpenAI Realtime + LiveKit listos
2. Definir la voz del agente
3. Definir el primer system prompt (caso de uso: atención general o cobranza primero?)
4. Generar **PROMPT VOICE-1** con todo lo necesario para tener el agente operando en sandbox de texto antes de meter audio real

---

## SIGUIENTES PASOS CUANDO RETOMES

1. Abrir conversación nueva con Claude
2. Pegar este archivo como primer mensaje
3. Decir: "Quiero retomar el stack de voz de Sichat, empecemos con VOICE-1"
4. Claude verificará preparativos (OpenAI Realtime, LiveKit) y arrancará el prompt
