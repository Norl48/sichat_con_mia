<template>
    <div class="webchat-preview">
        <div class="preview-page">
            <div class="preview-line preview-line-wide" />
            <div class="preview-line" />
            <div class="preview-card" />
        </div>

        <div class="preview-widget" :class="positionClass">
            <div class="preview-panel">
                <div class="preview-header" :style="headerStyle">
                    <div class="preview-avatar">
                        <img v-if="config.avatar_url" :src="config.avatar_url" alt="" />
                        <span v-else>{{ iconLabel }}</span>
                    </div>
                    <div>
                        <div class="preview-title">{{ config.display_name || 'Sichat' }}</div>
                        <div class="preview-subtitle">{{ config.welcome_title || 'Necesitas ayuda?' }}</div>
                    </div>
                </div>
                <div class="preview-body">
                    <div class="message bot">
                        {{ config.welcome_subtitle || 'Hola, estamos listos para atenderte.' }}
                    </div>
                    <div class="message visitor">Hola</div>
                    <div class="preview-input">{{ config.input_placeholder || 'Escribe tu mensaje...' }}</div>
                </div>
            </div>

            <button type="button" class="preview-bubble" :style="bubbleStyle">
                {{ iconLabel }}
            </button>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    config: {
        type: Object,
        required: true,
    },
})

const positionClass = computed(() => props.config.position === 'bottom-left' ? 'is-left' : 'is-right')
const headerStyle = computed(() => ({
    backgroundColor: props.config.primary_color || '#10b981',
    color: props.config.text_color_on_primary || '#ffffff',
}))
const bubbleStyle = computed(() => ({
    backgroundColor: props.config.primary_color || '#10b981',
    color: props.config.text_color_on_primary || '#ffffff',
}))
const iconLabel = computed(() => {
    if (props.config.bubble_icon === 'help') return '?'
    if (props.config.bubble_icon === 'message') return 'M'
    return 'C'
})
</script>

<style scoped>
.webchat-preview {
    position: relative;
    min-height: 400px;
    overflow: hidden;
    background: #eef2f7;
}

.preview-page {
    padding: 28px;
}

.preview-line,
.preview-card {
    background: #d8dee8;
    border-radius: 6px;
}

.preview-line {
    width: 58%;
    height: 12px;
    margin-bottom: 12px;
}

.preview-line-wide {
    width: 78%;
}

.preview-card {
    width: 70%;
    height: 120px;
    margin-top: 22px;
}

.preview-widget {
    position: absolute;
    bottom: 18px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.preview-widget.is-right {
    right: 18px;
    align-items: flex-end;
}

.preview-widget.is-left {
    left: 18px;
    align-items: flex-start;
}

.preview-panel {
    width: min(320px, calc(100vw - 56px));
    border-radius: 8px;
    overflow: hidden;
    background: #ffffff;
    box-shadow: 0 18px 50px rgba(15, 23, 42, 0.18);
}

.preview-header {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px;
}

.preview-avatar {
    width: 36px;
    height: 36px;
    border-radius: 999px;
    display: grid;
    place-items: center;
    background: rgba(255, 255, 255, 0.2);
    font-weight: 700;
    overflow: hidden;
}

.preview-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.preview-title {
    font-weight: 700;
    line-height: 1.2;
}

.preview-subtitle {
    font-size: 12px;
    opacity: 0.9;
}

.preview-body {
    padding: 14px;
}

.message {
    max-width: 78%;
    padding: 9px 11px;
    border-radius: 8px;
    margin-bottom: 10px;
    font-size: 13px;
}

.message.bot {
    background: #f1f5f9;
    color: #1f2937;
}

.message.visitor {
    margin-left: auto;
    background: #dbeafe;
    color: #1e3a8a;
}

.preview-input {
    border: 1px solid #d1d5db;
    border-radius: 8px;
    color: #6b7280;
    font-size: 13px;
    padding: 10px 12px;
}

.preview-bubble {
    width: 58px;
    height: 58px;
    border: 0;
    border-radius: 999px;
    box-shadow: 0 16px 40px rgba(15, 23, 42, 0.24);
    font-weight: 800;
    font-size: 20px;
}
</style>
