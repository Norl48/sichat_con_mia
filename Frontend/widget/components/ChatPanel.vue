<template>
    <div class="wc-panel" :data-mode="mode">
        <header class="wc-header" :style="headerStyle">
            <img v-if="config.avatar_url" :src="config.avatar_url" class="wc-avatar" alt="" />
            <div class="wc-header-text">
                <div class="wc-header-title">{{ config.display_name }}</div>
                <div class="wc-header-subtitle">{{ config.welcome_subtitle || 'En linea' }}</div>
            </div>
            <button v-if="mode === 'embedded'" class="wc-close-btn" type="button" :style="{ color: config.text_color_on_primary }" @click="$emit('close')">
                x
            </button>
        </header>

        <div ref="messagesEl" class="wc-messages">
            <div v-if="messages.length === 0" class="wc-empty">
                <div class="wc-empty-title">{{ config.welcome_title }}</div>
                <div v-if="config.welcome_subtitle" class="wc-empty-subtitle">{{ config.welcome_subtitle }}</div>
            </div>

            <template v-for="message in messages" :key="message.id">
                <MessageBubble :message="message" :primary-color="config.primary_color" :text-color="config.text_color_on_primary" />
                <ButtonInteractive
                    v-if="message.type === 'buttons' && message.buttons"
                    :buttons="message.buttons"
                    :primary-color="config.primary_color"
                    @click="$emit('click-button', $event)"
                />
                <ListInteractive
                    v-if="message.type === 'list' && message.list_sections"
                    :sections="message.list_sections"
                    :button-label="message.list_button"
                    :primary-color="config.primary_color"
                    @select="$emit('select-list', $event)"
                />
            </template>

            <TypingIndicator v-if="isTyping" />
        </div>

        <form class="wc-input" @submit.prevent="onSubmit">
            <input ref="inputEl" v-model="inputText" :placeholder="config.input_placeholder" :disabled="isLoading" type="text" maxlength="2000" />
            <button type="submit" :disabled="isLoading || !inputText.trim()" :style="{ backgroundColor: config.primary_color, color: config.text_color_on_primary }">
                >
            </button>
        </form>
    </div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import MessageBubble from './MessageBubble.vue'
import ButtonInteractive from './ButtonInteractive.vue'
import ListInteractive from './ListInteractive.vue'
import TypingIndicator from './TypingIndicator.vue'

const props = defineProps({
    config: { type: Object, required: true },
    messages: { type: Array, default: () => [] },
    isTyping: { type: Boolean, default: false },
    isLoading: { type: Boolean, default: false },
    mode: { type: String, default: 'embedded' },
})

const emit = defineEmits(['send-text', 'click-button', 'select-list', 'close'])

const inputText = ref('')
const messagesEl = ref(null)
const inputEl = ref(null)

const headerStyle = computed(() => ({
    backgroundColor: props.config.primary_color,
    color: props.config.text_color_on_primary,
}))

function onSubmit() {
    const text = inputText.value.trim()
    if (!text) return
    emit('send-text', text)
    inputText.value = ''
}

function scrollToBottom() {
    nextTick(() => {
        if (messagesEl.value) {
            messagesEl.value.scrollTop = messagesEl.value.scrollHeight
        }
    })
}

watch(() => props.messages.length, scrollToBottom)
watch(() => props.isTyping, scrollToBottom)

onMounted(() => {
    nextTick(() => inputEl.value?.focus())
    scrollToBottom()
})
</script>
