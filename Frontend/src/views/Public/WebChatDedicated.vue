<template>
    <div class="dedicated-root">
        <iframe v-if="ready" :src="iframeSrc" frameborder="0" class="dedicated-iframe" />
        <div v-else class="loading">Cargando...</div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import env from '@/env'

const route = useRoute()
const ready = ref(false)
const slug = computed(() => route.params.slug)
const backendBaseUrl = computed(() => env.base_url.replace(/\/$/, ''))
const iframeSrc = computed(() => `${backendBaseUrl.value}/widget-dedicated.html?company=${encodeURIComponent(slug.value)}`)

onMounted(() => {
    ready.value = true
})
</script>

<style scoped>
.dedicated-root {
    width: 100vw;
    height: 100vh;
    margin: 0;
    padding: 0;
}

.dedicated-iframe {
    width: 100%;
    height: 100%;
    border: none;
    display: block;
}

.loading {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 100vh;
    color: #6b7280;
}
</style>
