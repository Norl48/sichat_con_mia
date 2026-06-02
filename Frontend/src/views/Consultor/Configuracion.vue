<template>
    <div class="page-shell">
        <header class="page-header">
            <div class="page-header-text">
                <span class="sichat-brand-pill">
                    <v-icon size="14">mdi-account-circle-outline</v-icon>
                    Mi cuenta
                </span>
                <h1>Configuración</h1>
                <p class="page-header-subtitle">Actualiza tu información personal y contraseña.</p>
            </div>
        </header>

        <div class="config-layout">
            <nav class="config-nav">
                <button
                    type="button"
                    class="config-nav-item"
                    :class="{ 'is-active': tab === 'one' }"
                    @click="tab = 'one'"
                >
                    <v-icon size="20" class="config-nav-icon">mdi-account-outline</v-icon>
                    <div class="config-nav-text">
                        <span class="config-nav-label">Información de usuario</span>
                        <span class="config-nav-description">Nombre y correo</span>
                    </div>
                </button>
                <button
                    type="button"
                    class="config-nav-item"
                    :class="{ 'is-active': tab === 'two' }"
                    @click="tab = 'two'"
                >
                    <v-icon size="20" class="config-nav-icon">mdi-lock-reset</v-icon>
                    <div class="config-nav-text">
                        <span class="config-nav-label">Actualizar contraseña</span>
                        <span class="config-nav-description">Cambiar tu clave</span>
                    </div>
                </button>
            </nav>

            <section class="config-content data-card">
                <header class="config-content-header">
                    <div v-if="tab === 'two'">
                        <h2>Actualizar contraseña</h2>
                        <p>Elige una contraseña segura. Mínimo 8 caracteres.</p>
                    </div>
                    <div v-else>
                        <h2>Información de usuario</h2>
                        <p>Tu información de identificación en la plataforma.</p>
                    </div>
                    <v-icon size="22" color="sibot">{{ tab === 'two' ? 'mdi-lock-reset' : 'mdi-account-outline' }}</v-icon>
                </header>

                <div class="config-content-body">
                    <div v-show="tab === 'one'">
                        <v-form ref="form" @submit.prevent="">
                            <v-text-field
                                label="Usuario"
                                prepend-inner-icon="mdi-account-outline"
                                v-model="consultor.name"
                                :rules="required"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                class="mb-3"
                                :base-color="colorForm"
                            />
                            <v-text-field
                                label="Email"
                                prepend-inner-icon="mdi-email-outline"
                                v-model="consultor.email"
                                :rules="email"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                :base-color="colorForm"
                            />
                        </v-form>
                    </div>

                    <div v-show="tab === 'two'">
                        <v-form ref="form2" @submit.prevent="">
                            <v-text-field
                                label="Contraseña"
                                prepend-inner-icon="mdi-lock-outline"
                                v-model="consultor.pass"
                                :type="showPassword ? 'text' : 'password'"
                                :append-inner-icon="showPassword ? 'mdi-eye' : 'mdi-eye-off'"
                                @click:append-inner="showPassword = !showPassword"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                class="mb-3"
                                :base-color="colorForm2"
                            />
                            <v-text-field
                                label="Confirmar contraseña"
                                prepend-inner-icon="mdi-lock-check-outline"
                                :type="showPasswordConfirm ? 'text' : 'password'"
                                v-model="consultor.passConfirm"
                                :append-inner-icon="showPasswordConfirm ? 'mdi-eye' : 'mdi-eye-off'"
                                @click:append-inner="showPasswordConfirm = !showPasswordConfirm"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                :base-color="colorForm2"
                            />
                        </v-form>
                    </div>

                    <div class="config-actions">
                        <v-btn class="sichat-primary-action" rounded="lg" block size="large" elevation="0" @click="saveData()">
                            <v-icon start>mdi-content-save-outline</v-icon>
                            Guardar información
                        </v-btn>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import ConsultorService from '@/services/ConsultorService';
import UserStore from '@/stores/UserStore';
import { showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs';
import { email, required } from '@/Utils/Rules';
const userStore = UserStore()
const tab = ref()
const consultor = ref({})
const loading = ref(false)
const showPassword = ref(false)
const showPasswordConfirm = ref(false)
const form = ref(null)
const colorForm = ref(null)
const form2 = ref(null)
const colorForm2 = ref(null)
onMounted(() => {
    loadConsultor()
})

const loadConsultor = async () => {
    try {

        loading.value = true
        const response = await ConsultorService.getByConsul(userStore.user.id)
        consultor.value = response.data.dataset
    } catch (error) {
        showErrorDialogTemprary(error)
    } finally {
        loading.value = true
    }
}
const saveData = async () => {
    try {
        colorForm.value = ''
        colorForm2.value = ''
        const { valid } = await form.value.validate()
        if (!valid) {
            colorForm.value = 'red'
            return
        }
        loading.value = true
        if (consultor.value.pass && (consultor.value.passConfirm != consultor.value.pass)) {
            colorForm2.value = 'red'
            showErrorDialogTemprary('Las contraseñas deben de ser iguales')
            return
        }
        const response = await ConsultorService.editarUsuario(consultor.value, userStore.user.id)
        showSuccessDialog('Configuracion guardada correctamente')
        loadConsultor()
    } catch (error) {
        showErrorDialogTemprary(error)
    } finally {
        loading.value = true
    }
}


</script>
