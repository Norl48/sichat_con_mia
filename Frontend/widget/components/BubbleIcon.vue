<template>
    <svg v-if="name === 'help'" viewBox="0 0 24 24" aria-hidden="true">
        <path :fill="color" d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm0 17a1.2 1.2 0 1 1 0-2.4 1.2 1.2 0 0 1 0 2.4Zm1.1-5.4c-.1.1-.1.4-.1.8h-2c0-.9.1-1.5.5-2 .3-.4.7-.7 1.2-1 .6-.4 1-.7 1-1.4 0-.8-.6-1.3-1.6-1.3-.9 0-1.5.5-1.8 1.4l-1.9-.7c.6-1.7 1.9-2.6 3.8-2.6 2.2 0 3.6 1.2 3.6 3.1 0 1.5-.8 2.2-1.9 2.9-.4.3-.7.5-.8.8Z" />
    </svg>
    <svg v-else-if="name === 'message'" viewBox="0 0 24 24" aria-hidden="true">
        <path :fill="color" d="M3 5.5C3 4.1 4.1 3 5.5 3h13C19.9 3 21 4.1 21 5.5v9c0 1.4-1.1 2.5-2.5 2.5H8.2L4 20.5V17H3V5.5Zm3 1.7 6 4.1 6-4.1-.9-1.4-5.1 3.5-5.1-3.5L6 7.2Z" />
    </svg>
    <svg v-else viewBox="0 0 24 24" aria-hidden="true">
        <path :fill="color" d="M4 5.5C4 4.1 5.1 3 6.5 3h11C18.9 3 20 4.1 20 5.5v8C20 14.9 18.9 16 17.5 16H9l-5 4V5.5Zm4 2v2h8v-2H8Zm0 4v2h6v-2H8Z" />
    </svg>
</template>

<script setup>
defineProps({
    name: { type: String, default: 'chat' },
    color: { type: String, default: '#ffffff' },
})
</script>
