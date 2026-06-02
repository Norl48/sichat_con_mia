<script setup>
import { computed } from 'vue'

const props = defineProps({
    snapshot: { type: Object, default: null },
})

const contextRows = computed(() => Object.entries(props.snapshot?.context || {}))
const cartItems = computed(() => props.snapshot?.cart?.items || [])
const cartTotal = computed(() => props.snapshot?.cart?.total || 0)
</script>

<template>
    <div class="state-tab">
        <section class="state-section">
            <h3>Ejecucion</h3>
            <dl>
                <div>
                    <dt>Status</dt>
                    <dd>{{ snapshot?.status || '-' }}</dd>
                </div>
                <div>
                    <dt>Nodo actual</dt>
                    <dd>{{ snapshot?.current_node_id || '-' }}</dd>
                </div>
            </dl>
        </section>

        <section class="state-section">
            <h3>Contexto</h3>
            <v-table density="compact">
                <tbody>
                    <tr v-if="!contextRows.length">
                        <td colspan="2">Sin variables.</td>
                    </tr>
                    <tr v-for="[key, value] in contextRows" :key="key">
                        <td class="state-key">{{ key }}</td>
                        <td>{{ typeof value === 'object' ? JSON.stringify(value) : value }}</td>
                    </tr>
                </tbody>
            </v-table>
        </section>

        <section class="state-section">
            <h3>Carrito</h3>
            <v-table density="compact">
                <tbody>
                    <tr v-if="!cartItems.length">
                        <td>Sin articulos.</td>
                    </tr>
                    <tr v-for="(item, index) in cartItems" :key="index">
                        <td>{{ item.cantidad || 1 }}x {{ item.nombre || item.articulo_id }}</td>
                        <td class="text-right">${{ Number(item.precio || 0).toFixed(2) }}</td>
                    </tr>
                    <tr v-if="cartItems.length">
                        <td class="state-key">Total</td>
                        <td class="text-right">${{ Number(cartTotal).toFixed(2) }}</td>
                    </tr>
                </tbody>
            </v-table>
        </section>
    </div>
</template>

<style scoped>
.state-tab {
    display: grid;
    gap: 12px;
    padding: 12px;
}

.state-section {
    display: grid;
    gap: 8px;
}

h3 {
    font-size: 13px;
    font-weight: 700;
    color: #334155;
}

dl {
    display: grid;
    gap: 6px;
}

dl > div {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    font-size: 13px;
}

dt,
.state-key {
    font-weight: 700;
    color: #475569;
}
</style>
