<template>
    <div class="wc-buttons">
        <button v-for="button in buttons" :key="button.id || button.title" type="button" :style="{ borderColor: primaryColor, color: primaryColor }" @click="$emit('click', button)">
            {{ button.title }}
        </button>
    </div>
</template>

<script setup>
defineProps({
    buttons: { type: Array, default: () => [] },
    primaryColor: { type: String, default: '#10b981' },
})

defineEmits(['click'])
</script>
