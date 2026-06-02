<template>
    <div class="wc-list">
        <button type="button" class="wc-list-toggle" :style="{ borderColor: primaryColor, color: primaryColor }" @click="isOpen = !isOpen">
            {{ buttonLabel || 'Ver opciones' }}
        </button>
        <div v-if="isOpen" class="wc-list-menu">
            <section v-for="section in sections" :key="section.title || section.id" class="wc-list-section">
                <div v-if="section.title" class="wc-list-title">{{ section.title }}</div>
                <button v-for="row in section.rows || []" :key="row.id" type="button" class="wc-list-row" @click="select(row)">
                    <span>{{ row.title }}</span>
                    <small v-if="row.description">{{ row.description }}</small>
                </button>
            </section>
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue'

defineProps({
    sections: { type: Array, default: () => [] },
    buttonLabel: { type: String, default: 'Ver opciones' },
    primaryColor: { type: String, default: '#10b981' },
})

const emit = defineEmits(['select'])
const isOpen = ref(false)

function select(row) {
    isOpen.value = false
    emit('select', { id: row.id, title: row.title })
}
</script>
