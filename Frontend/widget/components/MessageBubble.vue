<template>
    <div class="wc-msg" :class="message.from === 'visitor' ? 'wc-msg-visitor' : 'wc-msg-bot'">
        <div class="wc-msg-content" :style="contentStyle">
            <img v-if="isImage" :src="message.media_url" class="wc-msg-media" alt="" />
            <a v-else-if="message.media_url" class="wc-msg-file" :href="message.media_url" target="_blank" rel="noopener">
                Abrir archivo
            </a>
            <div v-if="message.text" class="wc-msg-text">{{ message.text }}</div>
        </div>
        <div v-if="message.sent_at" class="wc-msg-time">{{ formattedTime }}</div>
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    message: { type: Object, required: true },
    primaryColor: { type: String, default: '#10b981' },
    textColor: { type: String, default: '#ffffff' },
})

const isVisitor = computed(() => props.message.from === 'visitor')
const isImage = computed(() => props.message.type === 'image' && props.message.media_url)
const contentStyle = computed(() => isVisitor.value ? {
    backgroundColor: props.primaryColor,
    color: props.textColor,
} : {})
const formattedTime = computed(() => {
    const date = new Date(props.message.sent_at)
    if (Number.isNaN(date.getTime())) return ''
    return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
})
</script>
