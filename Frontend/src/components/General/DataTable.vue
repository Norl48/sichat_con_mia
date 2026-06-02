<script setup>
import { onBeforeMount, ref } from 'vue'
import { showDataTableDeleteConfirmDialog } from '../../Utils/Dialogs'

const props = defineProps(['title', 'headers', 'items', 'loading', 'search_field', 'btn_text', 'img_route'])
const emit = defineEmits(['updateOrNewItem', 'deleteItem', 'refreshItems'])

const search = ref('')

const deleteItemConfirm = async (item) => {
    const isConfirmed = await showDataTableDeleteConfirmDialog()
    if (isConfirmed) emit('deleteItem', item)
}

const clickOnImage = (src) => {
    window.open(src)
}

function getSearchValue(object, string) {
    const parts = string.split('.')
    let value = object

    for (let i = 0; i < parts.length; i++) {
        if (value == null) return undefined
        value = value[parts[i]]
    }

    return value
}

const formatText = (text) => {
    return text.replace(/\n/g, '<br>')
}

onBeforeMount(() => emit('refreshItems'))
</script>
<template>
    <section class="data-card">
        <div class="data-card__toolbar">
            <div class="data-card__toolbar-left">
                <v-btn
                    v-if="btn_text"
                    class="sichat-primary-action"
                    rounded="lg"
                    size="large"
                    elevation="0"
                    @click="$emit('updateOrNewItem')"
                >
                    <v-icon start>mdi-plus</v-icon>
                    {{ btn_text }}
                </v-btn>
                <button
                    class="action-btn action-btn--view"
                    type="button"
                    @click="$emit('refreshItems')"
                    aria-label="Actualizar"
                >
                    <v-icon size="18">mdi-refresh</v-icon>
                </button>
            </div>
            <div class="data-card__toolbar-right">
                <v-text-field
                    v-model="search"
                    prepend-inner-icon="mdi-magnify"
                    placeholder="Buscar…"
                    variant="outlined"
                    density="compact"
                    hide-details
                    rounded="lg"
                    clearable
                />
            </div>
        </div>

        <v-data-table
            :items="items"
            :search="search"
            :loading="loading"
            :headers="headers"
            :items-per-page="10"
            :items-per-page-options="[10, 25, 50]"
        >
            <template v-slot:loading>
                <v-skeleton-loader type="table-row@5" />
            </template>

            <template
                v-for="(header, index) in headers.filter(h => h.key !== 'imagen' && h.key !== 'acciones')"
                :key="index"
                v-slot:[`item.${header.key}`]="{ item }"
            >
                <span v-if="typeof item[header.key] === 'string'" v-html="formatText(item[header.key])"></span>
                <span v-else>{{ item[header.key] }}</span>
            </template>

            <template v-slot:item.imagen="{ item }">
                <button
                    class="datatable-thumb"
                    type="button"
                    @click="clickOnImage(img_route + item.imagen)"
                    aria-label="Ver imagen"
                >
                    <v-img :src="img_route + item.imagen" height="64" width="64" cover />
                </button>
            </template>

            <template v-slot:item.acciones="{ item }">
                <button class="action-btn action-btn--edit" type="button" @click="$emit('updateOrNewItem', item)" aria-label="Editar">
                    <v-icon size="18">mdi-pencil-outline</v-icon>
                </button>
                <button class="action-btn action-btn--danger" type="button" @click="deleteItemConfirm(item)" aria-label="Eliminar">
                    <v-icon size="18">mdi-trash-can-outline</v-icon>
                </button>
            </template>

            <template v-slot:no-data>
                <div class="empty-state">
                    <v-icon size="32" color="surface-variant">mdi-database-search-outline</v-icon>
                    <span>No se encontraron datos.</span>
                </div>
            </template>
        </v-data-table>
    </section>
</template>

<style scoped>
.swal2-container {
    z-index: 20000 !important;
}

.datatable-thumb {
    background: transparent;
    border: 1px solid var(--sichat-border);
    border-radius: var(--radius-md);
    cursor: pointer;
    overflow: hidden;
    padding: 0;
    transition: border-color var(--duration-base) var(--ease-out),
                box-shadow var(--duration-base) var(--ease-out);
}

.datatable-thumb:hover {
    border-color: var(--sichat-border-strong);
    box-shadow: var(--shadow-sm);
}
</style>
