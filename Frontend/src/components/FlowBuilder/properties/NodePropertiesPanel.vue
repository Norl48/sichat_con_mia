<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore'
import FlowBuilderService from '@/services/FlowBuilder/FlowBuilderService'
import BotPhoneNumberService from '@/services/BotPhoneNumberService'
import TriggersDialog from './TriggersDialog.vue'

import EmptyForm from './forms/EmptyForm.vue'
import EndForm from './forms/EndForm.vue'
import TextMessageForm from './forms/TextMessageForm.vue'
import WaitInputForm from './forms/WaitInputForm.vue'
import MediaWithCaptionForm from './forms/MediaWithCaptionForm.vue'
import AudioForm from './forms/AudioForm.vue'
import DelayForm from './forms/DelayForm.vue'
import InteractiveButtonsForm from './forms/InteractiveButtonsForm.vue'
import InteractiveListForm from './forms/InteractiveListForm.vue'
import ConditionForm from './forms/ConditionForm.vue'
import SendPaymentLinkForm from './forms/SendPaymentLinkForm.vue'
import AiMessageForm from './forms/AiMessageForm.vue'
import AiCollectForm from './forms/AiCollectForm.vue'
import AiClassifyForm from './forms/AiClassifyForm.vue'
import AiAgentForm from './forms/AiAgentForm.vue'
import MiaAgentForm from './forms/MiaAgentForm.vue'
import SurveyForm from './forms/SurveyForm.vue'
import MicrosipArticuloPickerForm from './forms/MicrosipArticuloPickerForm.vue'
import MicrosipBuscarArticuloForm from './forms/MicrosipBuscarArticuloForm.vue'
import MicrosipMostrarArticuloForm from './forms/MicrosipMostrarArticuloForm.vue'
import MicrosipAgregarCarritoForm from './forms/MicrosipAgregarCarritoForm.vue'
import MicrosipShowCartForm from './forms/MicrosipShowCartForm.vue'
import MicrosipQuitarCarritoForm from './forms/MicrosipQuitarCarritoForm.vue'
import MicrosipVaciarCarritoForm from './forms/MicrosipVaciarCarritoForm.vue'
import MicrosipIdentificarClienteForm from './forms/MicrosipIdentificarClienteForm.vue'
import MicrosipConsultaSaldoForm from './forms/MicrosipConsultaSaldoForm.vue'
import MicrosipCheckStockForm from './forms/MicrosipCheckStockForm.vue'
import MicrosipCrearPedidoForm from './forms/MicrosipCrearPedidoForm.vue'
import MicrosipCrearRemisionForm from './forms/MicrosipCrearRemisionForm.vue'
import MicrosipCrearFacturaForm from './forms/MicrosipCrearFacturaForm.vue'
import MicrosipVentaMostradorForm from './forms/MicrosipVentaMostradorForm.vue'
import PayloadJsonFallback from './shared/PayloadJsonFallback.vue'

const props = defineProps({ node: Object })
const store = useFlowBuilderStore()

const FORM_MAP = {
    start: EmptyForm,
    end: EndForm,
    message: TextMessageForm,
    wait_input: WaitInputForm,
    cancel_process: TextMessageForm,
    send_payment_link: SendPaymentLinkForm,
    handoff_human: TextMessageForm,
    location_request: TextMessageForm,
    image: MediaWithCaptionForm,
    video: MediaWithCaptionForm,
    document: MediaWithCaptionForm,
    audio: AudioForm,
    delay: DelayForm,
    interactive_buttons: InteractiveButtonsForm,
    interactive_list: InteractiveListForm,
    condition: ConditionForm,
    ai_message: AiMessageForm,
    ai_collect: AiCollectForm,
    ai_classify: AiClassifyForm,
    ai_agent: AiAgentForm,
    mia_agent: MiaAgentForm,
    survey: SurveyForm,
    microsip_articulo_picker: MicrosipArticuloPickerForm,
    microsip_buscar_articulo: MicrosipBuscarArticuloForm,
    microsip_mostrar_articulo: MicrosipMostrarArticuloForm,
    microsip_agregar_carrito: MicrosipAgregarCarritoForm,
    microsip_show_cart: MicrosipShowCartForm,
    microsip_quitar_carrito: MicrosipQuitarCarritoForm,
    microsip_vaciar_carrito: MicrosipVaciarCarritoForm,
    microsip_identificar_cliente: MicrosipIdentificarClienteForm,
    microsip_consulta_saldo: MicrosipConsultaSaldoForm,
    microsip_check_stock: MicrosipCheckStockForm,
    microsip_crear_pedido: MicrosipCrearPedidoForm,
    microsip_crear_remision: MicrosipCrearRemisionForm,
    microsip_crear_factura: MicrosipCrearFacturaForm,
    microsip_venta_mostrador: MicrosipVentaMostradorForm,
}

const purposeOptions = ref([])
const botPhoneOptions = ref([])
const flowName = ref('')
const flowDescription = ref('')
const flowPurpose = ref('general')
const flowBotPhoneId = ref(null)
const nodeLabel = ref('')
const triggersDialog = ref(false)

const formComponent = computed(() => FORM_MAP[props.node?.data?.nodeType] || PayloadJsonFallback)

onMounted(async () => {
    const { data } = await FlowBuilderService.getPurposes()
    purposeOptions.value = data.data

    try {
        const { data: phones } = await BotPhoneNumberService.list()
        botPhoneOptions.value = phones.data
            .filter(n => n.is_active)
            .map(n => ({ id: n.id, label: `${n.label} (${n.display_number})` }))
    } catch (e) {
        console.error('Error al cargar numeros de WhatsApp:', e)
    }
})

watch(
    () => store.currentFlow,
    flow => {
        if (!flow) return
        flowName.value = flow.name
        flowDescription.value = flow.description || ''
        flowPurpose.value = flow.purpose || 'general'
        flowBotPhoneId.value = flow.bot_phone_id ?? null
    },
    { immediate: true }
)

watch(
    () => props.node,
    node => {
        if (!node) return
        nodeLabel.value = node.data.label || ''
    },
    { immediate: true }
)

const canDelete = computed(() => {
    if (!props.node) return false
    if (props.node.data.nodeType !== 'start') return true

    const startCount = store.nodes.filter(node => node.data.nodeType === 'start').length
    return startCount > 1
})

function commitName() {
    if (store.currentFlow && flowName.value !== store.currentFlow.name) {
        store.updateFlowMeta({ name: flowName.value })
    }
}

function commitDescription() {
    if (store.currentFlow && flowDescription.value !== (store.currentFlow.description || '')) {
        store.updateFlowMeta({ description: flowDescription.value })
    }
}

function commitPurpose() {
    if (store.currentFlow && flowPurpose.value !== store.currentFlow.purpose) {
        store.updateFlowMeta({ purpose: flowPurpose.value })
    }
}

function commitBotPhone() {
    if (store.currentFlow && flowBotPhoneId.value !== store.currentFlow.bot_phone_id) {
        store.updateFlowMeta({ bot_phone_id: flowBotPhoneId.value })
    }
}

function commitLabel() {
    if (props.node && nodeLabel.value !== props.node.data.label) {
        store.updateNodeLabel(props.node.id, nodeLabel.value)
    }
}

function onPayloadUpdate(newPayload) {
    if (props.node) store.updateNodePayload(props.node.id, newPayload)
}

function onDelete() {
    if (!props.node) return
    if (window.confirm('Eliminar este nodo? Sus conexiones tambien se borraran.')) {
        store.removeNode(props.node.id)
    }
}
</script>

<template>
    <aside class="node-properties">
        <template v-if="!node">
            <div class="panel-title">Propiedades del flujo</div>
            <v-text-field v-if="store.currentFlow" v-model="flowName" label="Nombre" density="compact" variant="outlined" @blur="commitName" />
            <v-textarea v-if="store.currentFlow" v-model="flowDescription" label="Descripcion" rows="3" density="compact" variant="outlined" @blur="commitDescription" />
            <v-select
                v-if="store.currentFlow"
                v-model="flowPurpose"
                :items="purposeOptions"
                item-title="label"
                item-value="value"
                label="Proposito"
                density="compact"
                variant="outlined"
                @update:model-value="commitPurpose"
            />
            <v-select
                v-if="store.currentFlow"
                v-model="flowBotPhoneId"
                :items="botPhoneOptions"
                item-title="label"
                item-value="id"
                label="Numero de WhatsApp"
                prepend-inner-icon="mdi-whatsapp"
                density="compact"
                variant="outlined"
                clearable
                hint="Numero en el que opera este flujo. Requerido para activarlo."
                persistent-hint
                :error-messages="!flowBotPhoneId && store.currentFlow.is_active ? ['Requerido para activar el flujo'] : []"
                @update:model-value="commitBotPhone"
            />
            <v-divider class="my-3" />
            <v-btn v-if="store.currentFlow" block prepend-icon="mdi-flash" color="primary_green" variant="flat" @click="triggersDialog = true">
                Configurar triggers
            </v-btn>
        </template>

        <template v-else>
            <div class="node-heading">
                <v-icon :icon="node.data.meta.icon" :color="node.data.meta.color" />
                <div>
                    <div class="panel-title">{{ node.data.meta.label }}</div>
                    <div class="node-type-label">{{ node.data.meta.category }}</div>
                </div>
                <v-spacer />
                <v-btn v-if="canDelete" icon="mdi-delete" size="small" variant="text" color="error" @click="onDelete" />
            </div>

            <v-text-field v-model="nodeLabel" label="Etiqueta" density="compact" variant="outlined" @blur="commitLabel" />

            <v-alert
                v-if="node.data.meta.comingSoon"
                type="info"
                variant="tonal"
                density="compact"
                icon="mdi-clock-outline"
            >
                Este nodo estará disponible próximamente. Aún no se puede configurar ni usar en un flujo.
            </v-alert>

            <component
                v-else
                :is="formComponent"
                :payload="node.data.payload || {}"
                :node-type="node.data.nodeType"
                @update:payload="onPayloadUpdate"
            />

            <div class="meta-line">Tipo: <code>{{ node.data.nodeType }}</code></div>
            <div v-if="node.data.backendId" class="meta-line">ID: {{ node.data.backendId }}</div>
        </template>

        <TriggersDialog v-model="triggersDialog" :flow-id="store.currentFlow?.id" />
    </aside>
</template>

<style scoped>
.node-properties {
    background: #fff;
    padding: 14px;
}

.panel-title {
    color: #0f172a;
    font-size: 16px;
    font-weight: 800;
    margin-bottom: 12px;
}

.node-heading {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 14px;
}

.node-heading .panel-title {
    margin-bottom: 0;
}

.node-type-label,
.meta-line {
    color: #64748b;
    font-size: 12px;
}

.meta-line {
    margin-top: 6px;
}
</style>
