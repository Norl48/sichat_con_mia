<template>
    <div>
        <v-textarea
            :model-value="payload.prompt || ''"
            label="Personalidad / instrucciones del agente"
            rows="8"
            variant="outlined"
            density="compact"
            no-resize
            @update:model-value="update('prompt', $event)"
        />
        <div class="agent-hint">
            Quien es, como trata al cliente y su objetivo. Las herramientas de Microsip se usan solas.
        </div>

        <v-select
            :model-value="payload.tools || defaultTools"
            :items="toolOptions"
            item-title="label"
            item-value="value"
            label="Herramientas habilitadas"
            multiple
            chips
            closable-chips
            density="compact"
            variant="outlined"
            @update:model-value="update('tools', $event)"
        />
        <div class="agent-hint">
            finalizar y pasar a humano siempre estan disponibles.
        </div>

        <MicrosipClienteSelect
            :model-value="payload.cliente_default_id || null"
            :display-label="payload.cliente_default_label || ''"
            label="Cliente por defecto"
            icon="mdi-account"
            @update:model-value="update('cliente_default_id', $event)"
            @update:label="update('cliente_default_label', $event)"
        />
        <div class="agent-hint">
            Si el telefono del cliente no hace match en Microsip, se usa este cliente para precio y pedido. Requerido para cotizar/pedir sin match.
        </div>

        <MicrosipResourceSelect
            :model-value="payload.cliente_default_vendedor_id || null"
            endpoint="/microsip/vendedores"
            label="Vendedor del cliente por defecto"
            icon="mdi-account-tie"
            item-title="nombre"
            item-value="vendedorId"
            @update:model-value="update('cliente_default_vendedor_id', $event)"
        />
        <div class="agent-hint">
            Opcional. Vendedor que lleva el pedido si se usa el cliente por defecto.
        </div>

        <MicrosipResourceSelect
            :model-value="payload.almacen_id || null"
            endpoint="/microsip/almacenes"
            label="Almacen (para precio/stock)"
            icon="mdi-warehouse"
            item-title="nombre"
            item-value="almacenId"
            @update:model-value="update('almacen_id', $event)"
        />

        <MicrosipResourceSelect
            :model-value="payload.sucursal_id || null"
            endpoint="/microsip/sucursales"
            label="Sucursal (para precio)"
            icon="mdi-store"
            item-title="nombre"
            item-value="sucursalId"
            @update:model-value="update('sucursal_id', $event)"
        />

        <v-text-field
            :model-value="payload.folio_serie || ''"
            label="Serie del folio (pedido)"
            placeholder="Z"
            density="compact"
            variant="outlined"
            @update:model-value="update('folio_serie', $event)"
        />
        <div class="agent-hint">
            Serie con la que se crea el pedido en Microsip (ej. Z, la misma de "Prueba 1"). Requerida para crear pedidos.
        </div>

        <v-select
            :model-value="payload.existencia_modo || 'todas'"
            :items="existenciaOptions"
            item-title="label"
            item-value="value"
            label="Existencia"
            density="compact"
            variant="outlined"
            @update:model-value="update('existencia_modo', $event)"
        />
        <div class="agent-hint">
            Controla si el agente toma en cuenta el stock al buscar/cotizar.
        </div>

        <v-select
            :model-value="payload.tone || 'neutral'"
            :items="toneOptions"
            item-title="label"
            item-value="value"
            label="Tono"
            density="compact"
            variant="outlined"
            @update:model-value="update('tone', $event)"
        />
        <div class="agent-hint">
            Como debe sonar el agente. Si tu persona ya describe el tono, deja Neutral.
        </div>

        <v-slider
            :model-value="payload.temperature ?? 0.3"
            label="Temperatura"
            min="0"
            max="1"
            step="0.1"
            thumb-label
            @update:model-value="update('temperature', $event)"
        />

        <v-text-field
            :model-value="payload.max_tool_iters || 6"
            type="number"
            min="1"
            max="12"
            label="Maximo de herramientas por turno"
            density="compact"
            variant="outlined"
            @update:model-value="updateNumber('max_tool_iters', $event)"
        />
        <div class="agent-hint">
            Freno anti-bucle. Al pasarse, sale por 'ai_error'.
        </div>

        <v-text-field
            :model-value="payload.summary_after_messages || 30"
            type="number"
            min="10"
            label="Resumir despues de N mensajes"
            density="compact"
            variant="outlined"
            @update:model-value="updateNumber('summary_after_messages', $event)"
        />
        <div class="agent-hint">
            Cuando el historial supere este numero de mensajes, el agente resume los viejos para no inflar tokens. Default 30.
        </div>

        <v-text-field
            :model-value="payload.summary_keep_recent || 10"
            type="number"
            min="4"
            label="Conservar ultimos N mensajes"
            density="compact"
            variant="outlined"
            @update:model-value="updateNumber('summary_keep_recent', $event)"
        />
        <div class="agent-hint">
            Cuantos turnos recientes se preservan literalmente al resumir. Default 10.
        </div>

        <v-text-field
            :model-value="payload.fallback_text || ''"
            label="Mensaje si la IA falla"
            density="compact"
            variant="outlined"
            @update:model-value="update('fallback_text', $event)"
        />
        <div class="agent-hint">
            Se envia y se sale por 'ai_error' si DeepSeek no responde.
        </div>

        <v-textarea
            :model-value="payload.wait_message || ''"
            label="Mensaje de espera (opcional)"
            placeholder="Ej: Un momento, estoy buscando la información..."
            rows="2"
            auto-grow
            variant="outlined"
            density="compact"
            @update:model-value="update('wait_message', $event)"
        />
        <div class="agent-hint">
            Se envía al cliente antes de que la IA procese su mensaje. Déjalo vacío para omitirlo.
        </div>
    </div>
</template>

<script setup>
import MicrosipResourceSelect from '../shared/MicrosipResourceSelect.vue'
import MicrosipClienteSelect from '../shared/MicrosipClienteSelect.vue'

const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

const defaultTools = [
    'identificar_cliente', 'buscar_articulo', 'consultar_precio', 'consultar_stock',
    'agregar_carrito', 'ver_carrito', 'quitar_carrito', 'crear_pedido',
    'crear_pago', 'mostrar_imagen_articulo',
]
const toolOptions = [
    { value: 'identificar_cliente', label: 'Identificar cliente' },
    { value: 'buscar_articulo', label: 'Buscar articulo' },
    { value: 'consultar_precio', label: 'Consultar precio' },
    { value: 'consultar_stock', label: 'Consultar stock' },
    { value: 'agregar_carrito', label: 'Agregar al carrito' },
    { value: 'ver_carrito', label: 'Ver carrito' },
    { value: 'quitar_carrito', label: 'Quitar del carrito' },
    { value: 'crear_pedido', label: 'Crear pedido (con confirmacion)' },
    { value: 'crear_pago', label: 'Cobrar con Mercado Pago (link)' },
    { value: 'mostrar_imagen_articulo', label: 'Mostrar imagen del articulo' },
]
const existenciaOptions = [
    { value: 'todas', label: 'Mostrar todo (calcula existencia)' },
    { value: 'con', label: 'Solo articulos con existencia' },
    { value: 'no_calcular', label: 'No calcular existencia (mas rapido)' },
]
const toneOptions = [
    { value: 'neutral', label: 'Neutral' },
    { value: 'formal', label: 'Formal' },
    { value: 'friendly', label: 'Amigable' },
    { value: 'sales', label: 'Ventas' },
]

function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
function updateNumber(field, value) {
    const parsed = Number.parseInt(value, 10)
    update(field, Number.isNaN(parsed) ? null : parsed)
}
</script>

<style scoped>
.agent-hint {
    font-size: 12px;
    color: #64748b;
    margin: -2px 0 14px;
    line-height: 1.3;
}
</style>
