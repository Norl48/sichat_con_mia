<template>
    <div>
        <div class="d-flex align-center mb-2">
            <span class="text-body-2 font-weight-medium">Secciones ({{ sections.length }}/10)</span>
            <v-spacer />
            <v-btn size="x-small" variant="tonal" prepend-icon="mdi-plus" :disabled="sections.length >= 10 || totalRows >= 10" @click="addSection">
                Agregar seccion
            </v-btn>
        </div>

        <div v-for="(section, sectionIndex) in sections" :key="sectionIndex" class="section-row mb-2 pa-2">
            <div class="d-flex align-center mb-2">
                <span class="text-caption text-grey">Seccion {{ sectionIndex + 1 }}</span>
                <v-spacer />
                <v-btn icon="mdi-close" size="x-small" variant="text" color="error" :disabled="sections.length <= 1" @click="removeSection(sectionIndex)" />
            </div>

            <v-text-field
                :model-value="section.title"
                label="Titulo de seccion"
                density="compact"
                variant="outlined"
                maxlength="24"
                :counter="24"
                @update:model-value="updateSection(sectionIndex, 'title', $event)"
            />

            <div class="d-flex align-center mb-2">
                <span class="text-caption text-grey">Filas ({{ totalRows }}/10)</span>
                <v-spacer />
                <v-btn size="x-small" variant="tonal" prepend-icon="mdi-plus" :disabled="totalRows >= 10" @click="addRow(sectionIndex)">
                    Agregar fila
                </v-btn>
            </div>

            <div v-for="(row, rowIndex) in section.rows || []" :key="rowIndex" class="row-item pa-2 mb-2">
                <div class="d-flex align-center mb-1">
                    <span class="text-caption text-grey">Fila {{ rowIndex + 1 }}</span>
                    <v-spacer />
                    <v-btn icon="mdi-close" size="x-small" variant="text" color="error" :disabled="totalRows <= 1" @click="removeRow(sectionIndex, rowIndex)" />
                </div>
                <v-text-field :model-value="row.id" label="ID interno" density="compact" variant="outlined" @update:model-value="updateRow(sectionIndex, rowIndex, 'id', $event)" />
                <v-text-field :model-value="row.title" label="Titulo" density="compact" variant="outlined" maxlength="24" :counter="24" @update:model-value="updateRow(sectionIndex, rowIndex, 'title', $event)" />
                <v-text-field :model-value="row.description" label="Descripcion" density="compact" variant="outlined" maxlength="72" :counter="72" @update:model-value="updateRow(sectionIndex, rowIndex, 'description', $event)" />
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    modelValue: { type: Array, default: () => [] },
})
const emit = defineEmits(['update:modelValue'])

const sections = computed(() => props.modelValue?.length ? props.modelValue : [{ title: 'Seccion', rows: [{ id: 'row_1', title: 'Opcion 1', description: '' }] }])
const totalRows = computed(() => sections.value.reduce((total, section) => total + (section.rows?.length || 0), 0))

function commit(nextSections) {
    emit('update:modelValue', nextSections)
}

function addSection() {
    if (sections.value.length >= 10 || totalRows.value >= 10) return
    const number = sections.value.length + 1
    commit([...sections.value, { title: `Seccion ${number}`, rows: [{ id: `row_${totalRows.value + 1}`, title: `Opcion ${totalRows.value + 1}`, description: '' }] }])
}

function removeSection(sectionIndex) {
    if (sections.value.length <= 1) return
    commit(sections.value.filter((_, index) => index !== sectionIndex))
}

function updateSection(sectionIndex, field, value) {
    commit(sections.value.map((section, index) => (index === sectionIndex ? { ...section, [field]: value } : section)))
}

function addRow(sectionIndex) {
    if (totalRows.value >= 10) return
    commit(sections.value.map((section, index) => {
        if (index !== sectionIndex) return section
        const number = totalRows.value + 1
        return { ...section, rows: [...(section.rows || []), { id: `row_${number}`, title: `Opcion ${number}`, description: '' }] }
    }))
}

function removeRow(sectionIndex, rowIndex) {
    if (totalRows.value <= 1) return
    commit(sections.value.map((section, index) => (index === sectionIndex ? { ...section, rows: (section.rows || []).filter((_, itemIndex) => itemIndex !== rowIndex) } : section)))
}

function updateRow(sectionIndex, rowIndex, field, value) {
    commit(sections.value.map((section, index) => {
        if (index !== sectionIndex) return section
        return {
            ...section,
            rows: (section.rows || []).map((row, itemIndex) => (itemIndex === rowIndex ? { ...row, [field]: value } : row)),
        }
    }))
}
</script>

<style scoped>
.section-row {
    border: 1px solid #e5e7eb;
    border-radius: 6px;
    background: #f9fafb;
}

.row-item {
    border: 1px dashed #cbd5e1;
    border-radius: 6px;
    background: #fff;
}
</style>
