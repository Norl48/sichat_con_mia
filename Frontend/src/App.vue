<script setup>
import {RouterView } from 'vue-router'
import { onBeforeUnmount, onMounted } from 'vue';
import { initializePusher } from '@/plugins/pusher'; // Importación de Pusher para tiempo real
import UserStore from './stores/UserStore';

const userStore = UserStore()

onMounted(() => {
  userStore.loadUserData()
  // initializePusher(); // Llama a la función para inicializar Pusher
});
</script>

<template>
  <RouterView />
</template>

<style scoped>

.swal2-container {
    z-index: 10000;
}


</style>
