<script setup>
import { ref, onMounted, computed } from 'vue'
import { required } from '@/Utils/Rules'
import { showConfirmDialog, showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs';
import ConfiguracionService from '@/services/ConfiguracionService';
import AiSettingsTab from '@/components/Admin/Configuracion/AiSettingsTab.vue';
import BotPhoneNumbersTab from '@/components/Admin/Configuracion/BotPhoneNumbersTab.vue';
import MicrosipResourceSelect from '@/components/FlowBuilder/properties/shared/MicrosipResourceSelect.vue';
import MicrosipArticuloSelect from '@/components/FlowBuilder/properties/shared/MicrosipArticuloSelect.vue';
import MicrosipClienteSelect from '@/components/FlowBuilder/properties/shared/MicrosipClienteSelect.vue';
import { anchoPantalla, tamañoTitulos } from '@/Utils/Helpers';
import env from '@/env';


const tab = ref('whatsapp-numbers')

const tabs = computed(() => {
    const list = [
        { value: 'whatsapp-numbers', label: 'Números de WhatsApp', icon: 'mdi-whatsapp',     description: 'Credenciales y números de WhatsApp Business' },
        { value: 'pusher',     label: 'Pusher',        icon: 'mdi-broadcast',               description: 'Configuración del servicio en tiempo real' },
        { value: 'ia',         label: 'Inteligencia Artificial', icon: 'mdi-brain',          description: 'API key y configuracion de DeepSeek' },
        { value: 'horarios',   label: 'Horarios',      icon: 'mdi-clock-outline',           description: 'Horario de atención del equipo' },
        { value: 'respuestas', label: 'Respuestas',    icon: 'mdi-message-text-outline',    description: 'Mensajes predeterminados' },
    ];
    if (env.AGENTE_DE_VENTAS) {
        list.push({ value: 'api-microsip', label: 'API de Microsip', icon: 'mdi-api', description: 'Conexión con Microsip' });
        list.push({ value: 'config-microsip', label: 'Configuración Microsip', icon: 'mdi-cog-sync-outline', description: 'Parámetros del agente de ventas' });
    }
    list.push({ value: 'mercadopago', label: 'Mercado Pago', icon: 'mdi-credit-card-outline', description: 'Credenciales del checkout y webhook' });
    list.push({ value: 'licencia', label: 'Licencia', icon: 'mdi-shield-key-outline', description: 'Activación del producto' });
    return list;
});

const currentTab = computed(() => tabs.value.find(t => t.value === tab.value) || tabs.value[0]);
const form2 = ref(null)
const form3 = ref(null)
const form4 = ref(null)
const form5 = ref(null)
const form6 = ref(null)
const form7 = ref(null)
const loading = ref(false)

// Pusher data
const pusher = ref({
    PUSHER_APP_ID: '',
    PUSHER_APP_KEY: '',
    PUSHER_APP_SECRET: '',
});

// Respuestas
const respuestas = ref({
    nombre_empresa: '',
    saludo: '',
    agradecimiento: '',
});


const licencia_configuracion = ref({
    licencia: '',
    clave_producto: '',
    hardware_id: '',
});

const CONFIG_MICROSIP = ref({
    cliente_id: null,
    cliente_label: '',
    almacen_id: null,
    sucursal_id: null,
    vendedor_id: null,
    envio_id: null,
    envio_label: '',
    serpapi_key: '',
    serie_carrito: 'PED',
});



// Horarios
const schedules = ref([])
const es24_7 = ref(false)

const horarioLV = ref({
    horaEntrada: '08:30',
    horaEntradaComida: '13:30',
    horaSalidaComida: '15:00',
    horaSalida: '18:00',
})

const horarioSabado = ref({
    horaEntrada: '09:00',
    horaEntradaComida: '13:00',
    horaSalidaComida: '14:00',
    horaSalida: '15:00',
})

const horarioDomingo = ref({
    horaEntrada: '09:00',
    horaEntradaComida: '13:00',
    horaSalidaComida: '14:00',
    horaSalida: '18:00',
    cerrado: true,
})

const survey = ref({
    nameSurvey: '',
    lenguageSurvey: '',
    imagen: null,
});

const API_MICROSIP = ref({
    URL_MICROSIP: '',
    TOKEN_MICROSIP: '',
});

const MERCADO_PAGO = ref({
    mercado_access_token: '',
    mercado_notification_token: '',
    webhook_url: '',
})

onMounted(() => {
    loadConfigurationData()
})

const loadConfigurationData = async () => {
    try {
        loading.value = true
        const response = await ConfiguracionService.get()

        // Cargar datos de Pusher
        pusher.value = response.data.dataset.PUSHER

        // Cargar datos de Horarios
        schedules.value = response.data.dataset.SCHEDULES
        const sc = schedules.value
        const lunes   = sc.find(s => s.id_dia === 1 || s.nombre_dia === 'Lunes')
        const sabado  = sc.find(s => s.id_dia === 6 || s.nombre_dia === 'Sabado' || s.nombre_dia === 'Sábado')
        const domingo = sc.find(s => s.id_dia === 0 || s.nombre_dia === 'Domingo')

        es24_7.value = lunes?.horaEntrada === '00:00' && lunes?.horaSalida === '23:59'

        if (!es24_7.value) {
            if (lunes) {
                horarioLV.value = { horaEntrada: lunes.horaEntrada, horaEntradaComida: lunes.horaEntradaComida, horaSalidaComida: lunes.horaSalidaComida, horaSalida: lunes.horaSalida }
            }
            if (sabado) {
                horarioSabado.value = { horaEntrada: sabado.horaEntrada, horaEntradaComida: sabado.horaEntradaComida, horaSalidaComida: sabado.horaSalidaComida, horaSalida: sabado.horaSalida }
            }
            if (domingo) {
                horarioDomingo.value = {
                    horaEntrada: domingo.horaEntrada || '09:00',
                    horaEntradaComida: domingo.horaEntradaComida || '13:00',
                    horaSalidaComida: domingo.horaSalidaComida || '14:00',
                    horaSalida: domingo.horaSalida || '18:00',
                    cerrado: domingo.cerrado === 'S',
                }
            }
        }


        // Cargar datos de Respuestas
        respuestas.value = {
            nombreEmpresa: response.data.dataset.DEFAULT_MESSAGES.nombreEmpresa,
            respuestaSaludo: response.data.dataset.DEFAULT_MESSAGES.respuestaSaludo,
            respuestaAgradecimiento: response.data.dataset.DEFAULT_MESSAGES.respuestaAgradecimiento
        }

        survey.value = response.data.dataset.SURVEY

        API_MICROSIP.value = response.data.dataset.MICROSIP

        if (response.data.dataset.MERCADO_PAGO) {
            MERCADO_PAGO.value = response.data.dataset.MERCADO_PAGO
        }

        licencia_configuracion.value = response.data.dataset.licencia_configuracion

        if (response.data.dataset.CONFIG_MICROSIP) {
            const cm = response.data.dataset.CONFIG_MICROSIP
            const num = v => (v === null || v === undefined || v === '' ? null : Number(v))
            CONFIG_MICROSIP.value = {
                cliente_id: num(cm.cliente_id),
                cliente_label: cm.cliente_label || '',
                almacen_id: num(cm.almacen_id),
                sucursal_id: num(cm.sucursal_id),
                vendedor_id: num(cm.vendedor_id),
                envio_id: num(cm.envio_id),
                envio_label: cm.envio_label || '',
                serpapi_key: cm.serpapi_key || '',
                serie_carrito: cm.serie_carrito || 'PED',
            }
        }
    } catch (error) {
        showErrorDialogTemprary(error)
    } finally {
        loading.value = false
    }
}

// Guardar datos de Pusher
const savePusher = async () => {
    const { valid } = await form2.value.validate()
    if (!valid) return
    const confirm = await showConfirmDialog('¿Estas seguro de que quieres guardar la información de Pusher?')
    if (confirm) {
        try {
            loading.value = true
            await ConfiguracionService.savePusher(pusher.value)
            loadConfigurationData()
            showSuccessDialog('Configuración de Pusher guardada correctamente')
        } catch (error) {
            showErrorDialogTemprary(error)
        } finally {
            loading.value = false
        }
    }
}
const saveLicenciaConfiguracion = async () => {
    const { valid } = await form7.value.validate()
    if (!valid) return
    const confirm = await showConfirmDialog('¿Estas seguro de que quieres guardar la información de la licencia?')
    if (confirm) {
        try {
            loading.value = true
            await ConfiguracionService.saveLicenciaConfiguracion(licencia_configuracion.value)
            loadConfigurationData()
            showSuccessDialog('Configuración de licencia guardada correctamente')
        } catch (error) {
            showErrorDialogTemprary(error)
        } finally {
            loading.value = false
        }
    }
}

// Guardar datos de Horarios
const saveSchedules = async () => {
    if (!es24_7.value) {
        const { valid } = await form3.value.validate()
        if (!valid) return
    }
    const confirm = await showConfirmDialog('¿Estas seguro de que quieres guardar los horarios?')
    if (!confirm) return

    try {
        loading.value = true

        const diasSemana = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado']
        let horarios

        if (es24_7.value) {
            horarios = diasSemana.map(dia => ({
                nombre_dia: dia,
                horaEntrada: '00:00',
                horaEntradaComida: '00:00',
                horaSalidaComida: '00:00',
                horaSalida: '23:59',
                cerrado: 'N',
            }))
        } else {
            horarios = diasSemana.map((dia, index) => {
                if (index === 0) {
                    return {
                        nombre_dia: dia,
                        horaEntrada: horarioDomingo.value.cerrado ? '' : horarioDomingo.value.horaEntrada,
                        horaEntradaComida: horarioDomingo.value.cerrado ? '' : horarioDomingo.value.horaEntradaComida,
                        horaSalidaComida: horarioDomingo.value.cerrado ? '' : horarioDomingo.value.horaSalidaComida,
                        horaSalida: horarioDomingo.value.cerrado ? '' : horarioDomingo.value.horaSalida,
                        cerrado: horarioDomingo.value.cerrado ? 'S' : 'N',
                    }
                }
                if (index <= 5) {
                    return {
                        nombre_dia: dia,
                        horaEntrada: horarioLV.value.horaEntrada,
                        horaEntradaComida: horarioLV.value.horaEntradaComida,
                        horaSalidaComida: horarioLV.value.horaSalidaComida,
                        horaSalida: horarioLV.value.horaSalida,
                        cerrado: 'N',
                    }
                }
                return {
                    nombre_dia: dia,
                    horaEntrada: horarioSabado.value.horaEntrada,
                    horaEntradaComida: horarioSabado.value.horaEntradaComida,
                    horaSalidaComida: horarioSabado.value.horaSalidaComida,
                    horaSalida: horarioSabado.value.horaSalida,
                    cerrado: 'N',
                }
            })
        }

        await ConfiguracionService.saveSchedules({ horarios })
        loadConfigurationData()
        showSuccessDialog('Horarios guardados correctamente')
    } catch (error) {
        showErrorDialogTemprary(error)
    } finally {
        loading.value = false
    }
}

// Guardar datos de Respuestas
const saveRespuestas = async () => {
    const { valid } = await form4.value.validate()
    if (!valid) return
    const confirm = await showConfirmDialog('¿Estas seguro de que quieres guardar las respuestas predeterminadas?')
    if (confirm) {
        try {
            loading.value = true
            await ConfiguracionService.saveDefaultMessages(respuestas.value)
            loadConfigurationData()
            showSuccessDialog('Respuestas predeterminadas guardadas correctamente')
        } catch (error) {
            showErrorDialogTemprary(error)
        } finally {
            loading.value = false
        }
    }
}

const saveSurveySettings = async () => {
    const { valid } = await form5.value.validate()
    if (!valid) return

    const confirm = await showConfirmDialog('¿Estas seguro de que quieres guardar la configuración de la encuesta?')
    if (!confirm) return

    try {
        loading.value = true

        const formData = new FormData()
        formData.append('nameSurvey', survey.value.nameSurvey)
        formData.append('lenguageSurvey', survey.value.lenguageSurvey)
        formData.append('withImagen', survey.value.withImagen)

        if (survey.value.imagenEncuesta) {
            formData.append('imagenEncuesta', survey.value.imagenEncuesta)
        }

        await ConfiguracionService.saveSurveySettings(formData, true)
        loadConfigurationData()
        showSuccessDialog('Configuración de encuesta guardada correctamente')
    } catch (error) {
        showErrorDialogTemprary(error)
    } finally {
        loading.value = false
    }
}

const saveApiMicrosipSettings = async () => {
    const { valid } = await form6.value.validate()
    if (!valid) return
    const confirm = await showConfirmDialog('¿Estas seguro de que quieres guardar la configuracion del api de microsip?')
    if (confirm) {
        try {
            loading.value = true
            await ConfiguracionService.saveApiMicrosipSettings(API_MICROSIP.value)
            loadConfigurationData()
            showSuccessDialog('Configuracion del api de microsip guardada correctamente')
        } catch (error) {
            showErrorDialogTemprary(error)
        } finally {
            loading.value = false
        }
    }
}

const form_mp = ref(null)
const saveMercadoPagoSettings = async () => {
    const { valid } = await form_mp.value.validate()
    if (!valid) return
    const confirm = await showConfirmDialog('¿Guardar las credenciales de Mercado Pago?')
    if (!confirm) return
    try {
        loading.value = true
        await ConfiguracionService.saveMercadoPagoSettings({
            mercado_access_token: MERCADO_PAGO.value.mercado_access_token,
            mercado_notification_token: MERCADO_PAGO.value.mercado_notification_token,
        })
        loadConfigurationData()
        showSuccessDialog('Credenciales de Mercado Pago guardadas correctamente')
    } catch (error) {
        showErrorDialogTemprary(error)
    } finally {
        loading.value = false
    }
}

const saveConfigMicrosip = async () => {
    const confirm = await showConfirmDialog('¿Guardar los parametros del agente Microsip?')
    if (!confirm) return
    try {
        loading.value = true
        await ConfiguracionService.saveConfigMicrosip(CONFIG_MICROSIP.value)
        loadConfigurationData()
        showSuccessDialog('Parametros del agente Microsip guardados correctamente')
    } catch (error) {
        // Guardar reescribe el .env; eso puede reiniciar el servidor de desarrollo
        // y cortar esta peticion (Network Error) aunque el guardado SI se aplico.
        // Un error con respuesta HTTP del servidor si es real y se muestra.
        if (!error?.response) {
            showSuccessDialog('Configuración aplicada. Recargando para confirmar…')
            setTimeout(loadConfigurationData, 1200)
        } else {
            showErrorDialogTemprary(error)
        }
    } finally {
        loading.value = false
    }
}

const requestPermission = async () => {
    if (!("Notification" in window)) {
        alert("Tu navegador no soporta notificaciones.");
        return;
    }

    // Solicitar permiso si no ha sido concedido
    if (Notification.permission !== "granted") {
        const permission = await Notification.requestPermission();
        if (permission !== "granted") {
            alert("Permiso denegado. No se pueden enviar notificaciones.");
            return;
        }
    }
}
const sendNotificacion = async () => {

    // Enviar notificación si el permiso fue concedido
    new Notification("¡Hola!", {
        body: "Esta es una notificación desde tu página web.",
        icon: "https://sichat.aplicacionesng.com.mx/Backend/public/Sichat.png", // Opcional: URL del ícono
    });
}

</script>

<template>
    <div class="page-shell">
        <header class="page-header">
            <div class="page-header-text">
                <span class="sichat-brand-pill">
                    <v-icon size="14">mdi-cog-outline</v-icon>
                    Sistema
                </span>
                <h1>Configuración</h1>
                <p class="page-header-subtitle">Ajusta integraciones, horarios, plantillas y la licencia del producto.</p>
            </div>
        </header>

        <div class="config-layout">
            <!-- Sidebar nav -->
            <nav class="config-nav">
                <button
                    v-for="t in tabs"
                    :key="t.value"
                    type="button"
                    class="config-nav-item"
                    :class="{ 'is-active': tab === t.value }"
                    @click="tab = t.value"
                >
                    <v-icon size="20" class="config-nav-icon">{{ t.icon }}</v-icon>
                    <div class="config-nav-text">
                        <span class="config-nav-label">{{ t.label }}</span>
                        <span class="config-nav-description">{{ t.description }}</span>
                    </div>
                </button>
            </nav>

            <!-- Content -->
            <section class="config-content data-card">
                <header class="config-content-header">
                    <div>
                        <h2>{{ currentTab.label }}</h2>
                        <p>{{ currentTab.description }}</p>
                    </div>
                    <v-icon size="22" color="sibot">{{ currentTab.icon }}</v-icon>
                </header>

                <v-window v-model="tab" class="config-content-body">
                    <!-- Números de WhatsApp -->
                    <v-window-item value="whatsapp-numbers">
                        <BotPhoneNumbersTab />
                    </v-window-item>

                    <!-- Pusher -->
                    <v-window-item value="pusher">
                        <v-form ref="form2" lazy-validation>
                            <v-text-field
                                label="Pusher App ID"
                                prepend-inner-icon="mdi-identifier"
                                v-model="pusher.PUSHER_APP_ID"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                class="mb-3"
                            />
                            <v-text-field
                                label="Pusher App Key"
                                prepend-inner-icon="mdi-key-outline"
                                v-model="pusher.PUSHER_APP_KEY"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                class="mb-3"
                            />
                            <v-text-field
                                label="Pusher App Secret"
                                prepend-inner-icon="mdi-lock-outline"
                                v-model="pusher.PUSHER_APP_SECRET"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                            />
                            <div class="config-actions">
                                <v-btn class="sichat-primary-action" rounded="lg" block size="large" elevation="0" @click="savePusher" :loading="loading">
                                    <v-icon start>mdi-content-save-outline</v-icon>
                                    Guardar información de Pusher
                                </v-btn>
                            </div>
                        </v-form>
                    </v-window-item>

                    <!-- Inteligencia Artificial -->
                    <v-window-item value="ia">
                        <AiSettingsTab />
                    </v-window-item>

                    <!-- Horarios -->
                    <v-window-item value="horarios">
                        <v-form ref="form3" lazy-validation>

                            <!-- Toggle 24/7 -->
                            <div class="horarios-247-banner" :class="{ 'is-active': es24_7 }">
                                <div class="horarios-247-info">
                                    <v-icon size="20" :color="es24_7 ? 'sibot' : 'grey'">mdi-hours-24</v-icon>
                                    <div>
                                        <div class="horarios-247-label">Atención 24/7</div>
                                        <div class="horarios-247-sub">Sin restricción de horario, los 7 días de la semana</div>
                                    </div>
                                </div>
                                <v-switch v-model="es24_7" color="sibot" hide-details inset density="compact" />
                            </div>

                            <template v-if="!es24_7">
                                <!-- Lunes a Viernes -->
                                <div class="config-section-title">
                                    <v-icon size="18" color="sibot">mdi-calendar-week-outline</v-icon>
                                    <span>Lunes a Viernes</span>
                                </div>
                                <div class="form-grid horarios-grid">
                                    <v-text-field type="time" label="Entrada" prepend-inner-icon="mdi-login" v-model="horarioLV.horaEntrada" variant="outlined" density="comfortable" rounded="lg" />
                                    <v-text-field type="time" label="Entrada comida" prepend-inner-icon="mdi-silverware-fork-knife" v-model="horarioLV.horaEntradaComida" variant="outlined" density="comfortable" rounded="lg" />
                                    <v-text-field type="time" label="Salida comida" prepend-inner-icon="mdi-coffee-outline" v-model="horarioLV.horaSalidaComida" variant="outlined" density="comfortable" rounded="lg" />
                                    <v-text-field type="time" label="Salida" prepend-inner-icon="mdi-logout" v-model="horarioLV.horaSalida" variant="outlined" density="comfortable" rounded="lg" />
                                </div>

                                <!-- Sábado -->
                                <div class="config-section-title">
                                    <v-icon size="18" color="sibot">mdi-calendar-outline</v-icon>
                                    <span>Sábado</span>
                                </div>
                                <div class="form-grid horarios-grid">
                                    <v-text-field type="time" label="Entrada" prepend-inner-icon="mdi-login" v-model="horarioSabado.horaEntrada" variant="outlined" density="comfortable" rounded="lg" />
                                    <v-text-field type="time" label="Entrada comida" prepend-inner-icon="mdi-silverware-fork-knife" v-model="horarioSabado.horaEntradaComida" variant="outlined" density="comfortable" rounded="lg" />
                                    <v-text-field type="time" label="Salida comida" prepend-inner-icon="mdi-coffee-outline" v-model="horarioSabado.horaSalidaComida" variant="outlined" density="comfortable" rounded="lg" />
                                    <v-text-field type="time" label="Salida" prepend-inner-icon="mdi-logout" v-model="horarioSabado.horaSalida" variant="outlined" density="comfortable" rounded="lg" />
                                </div>

                                <!-- Domingo -->
                                <div class="config-section-title">
                                    <v-icon size="18" color="sibot">mdi-calendar-outline</v-icon>
                                    <span>Domingo</span>
                                    <v-chip
                                        size="x-small"
                                        :color="horarioDomingo.cerrado ? 'error' : 'success'"
                                        variant="tonal"
                                        class="ms-2"
                                    >
                                        {{ horarioDomingo.cerrado ? 'Cerrado' : 'Abierto' }}
                                    </v-chip>
                                    <v-switch
                                        v-model="horarioDomingo.cerrado"
                                        :true-value="false"
                                        :false-value="true"
                                        label="Habilitar"
                                        color="sibot"
                                        density="compact"
                                        hide-details
                                        inset
                                        class="ms-auto"
                                    />
                                </div>
                                <div v-if="!horarioDomingo.cerrado" class="form-grid horarios-grid">
                                    <v-text-field type="time" label="Entrada" prepend-inner-icon="mdi-login" v-model="horarioDomingo.horaEntrada" variant="outlined" density="comfortable" rounded="lg" />
                                    <v-text-field type="time" label="Entrada comida" prepend-inner-icon="mdi-silverware-fork-knife" v-model="horarioDomingo.horaEntradaComida" variant="outlined" density="comfortable" rounded="lg" />
                                    <v-text-field type="time" label="Salida comida" prepend-inner-icon="mdi-coffee-outline" v-model="horarioDomingo.horaSalidaComida" variant="outlined" density="comfortable" rounded="lg" />
                                    <v-text-field type="time" label="Salida" prepend-inner-icon="mdi-logout" v-model="horarioDomingo.horaSalida" variant="outlined" density="comfortable" rounded="lg" />
                                </div>
                            </template>

                            <div class="config-actions">
                                <v-btn class="sichat-primary-action" rounded="lg" block size="large" elevation="0" @click="saveSchedules" :loading="loading">
                                    <v-icon start>mdi-content-save-outline</v-icon>
                                    Guardar horarios
                                </v-btn>
                            </div>
                        </v-form>
                    </v-window-item>

                    <!-- Respuestas -->
                    <v-window-item value="respuestas">
                        <v-form ref="form4" lazy-validation>
                            <v-text-field
                                label="Nombre de la empresa"
                                prepend-inner-icon="mdi-office-building-outline"
                                v-model="respuestas.nombreEmpresa"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                class="mb-3"
                            />
                            <v-textarea
                                label="Respuesta de saludo"
                                prepend-inner-icon="mdi-hand-wave-outline"
                                v-model="respuestas.respuestaSaludo"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                rows="3"
                                class="mb-3"
                            />
                            <v-textarea
                                label="Respuesta de agradecimiento"
                                prepend-inner-icon="mdi-heart-outline"
                                v-model="respuestas.respuestaAgradecimiento"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                rows="3"
                            />
                            <div class="config-actions">
                                <v-btn class="sichat-primary-action" rounded="lg" block size="large" elevation="0" @click="saveRespuestas" :loading="loading">
                                    <v-icon start>mdi-content-save-outline</v-icon>
                                    Guardar respuestas
                                </v-btn>
                            </div>
                        </v-form>
                    </v-window-item>

                    <!-- API Microsip -->
                    <v-window-item value="api-microsip">
                        <v-form ref="form6" lazy-validation>
                            <v-text-field
                                label="URL de Microsip"
                                prepend-inner-icon="mdi-link-variant"
                                v-model="API_MICROSIP.URL_MICROSIP"
                                :rules="required"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                class="mb-3"
                            />
                            <v-text-field
                                label="Token de acceso"
                                prepend-inner-icon="mdi-key-outline"
                                v-model="API_MICROSIP.TOKEN_MICROSIP"
                                :rules="required"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                            />
                            <div class="config-actions">
                                <v-btn class="sichat-primary-action" rounded="lg" block size="large" elevation="0" @click="saveApiMicrosipSettings" :loading="loading">
                                    <v-icon start>mdi-content-save-outline</v-icon>
                                    Guardar configuración del API de Microsip
                                </v-btn>
                            </div>
                        </v-form>
                    </v-window-item>

                    <!-- Config Microsip: parametros del agente de ventas -->
                    <v-window-item value="config-microsip">
                        <div>
                            <v-alert type="info" variant="tonal" density="compact" class="mb-4">
                                Cliente, almacen y sucursal por defecto para consultar precios y articulos
                                cuando no hay un flujo (panel de imagenes, consultas del catalogo).
                            </v-alert>
                            <MicrosipClienteSelect
                                :model-value="CONFIG_MICROSIP.cliente_id"
                                :display-label="CONFIG_MICROSIP.cliente_label"
                                label="Cliente por defecto"
                                icon="mdi-account"
                                class="mb-3"
                                @update:model-value="CONFIG_MICROSIP.cliente_id = $event"
                                @update:label="CONFIG_MICROSIP.cliente_label = $event"
                            />
                            <MicrosipResourceSelect
                                :model-value="CONFIG_MICROSIP.almacen_id"
                                endpoint="/microsip/almacenes"
                                label="Almacen por defecto"
                                icon="mdi-warehouse"
                                item-title="nombre"
                                item-value="almacenId"
                                class="mb-3"
                                @update:model-value="CONFIG_MICROSIP.almacen_id = $event"
                            />
                            <MicrosipResourceSelect
                                :model-value="CONFIG_MICROSIP.sucursal_id"
                                endpoint="/microsip/sucursales"
                                label="Sucursal por defecto"
                                icon="mdi-store"
                                item-title="nombre"
                                item-value="sucursalId"
                                @update:model-value="CONFIG_MICROSIP.sucursal_id = $event"
                            />
                            <MicrosipResourceSelect
                                :model-value="CONFIG_MICROSIP.vendedor_id"
                                endpoint="/microsip/vendedores"
                                label="Vendedor por defecto"
                                icon="mdi-account-tie"
                                item-title="nombre"
                                item-value="vendedorId"
                                class="mt-3"
                                @update:model-value="CONFIG_MICROSIP.vendedor_id = $event"
                            />

                            <v-divider class="my-4" />
                            <MicrosipArticuloSelect
                                :model-value="CONFIG_MICROSIP.envio_id"
                                :display-label="CONFIG_MICROSIP.envio_label"
                                label="Artículo de envío"
                                icon="mdi-truck-delivery-outline"
                                hint="Busca y elige el artículo de Microsip que representa el costo de envío. Cuando el carrito admin cobra envío, se agrega como renglón del pedido con este artículo."
                                class="mb-4"
                                @update:model-value="CONFIG_MICROSIP.envio_id = $event"
                                @update:label="CONFIG_MICROSIP.envio_label = $event"
                            />

                            <v-divider class="my-4" />
                            <v-text-field
                                label="Serie para pedidos del carrito (chat)"
                                prepend-inner-icon="mdi-tag-text-outline"
                                v-model="CONFIG_MICROSIP.serie_carrito"
                                placeholder="PED"
                                hint="Serie Microsip que se usa al crear pedidos desde el carrito de compras del chat. Ej: PED, VTA, WEB."
                                persistent-hint
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                class="mb-4"
                                :rules="[v => !v || /^[A-Za-z0-9]{1,10}$/.test(v) || 'Solo letras y números, máx. 10']"
                            />
                            <v-text-field
                                label="SerpAPI Key (busqueda de imagenes en web)"
                                prepend-inner-icon="mdi-image-search"
                                v-model="CONFIG_MICROSIP.serpapi_key"
                                hint="Para buscar imagenes de articulos por nombre/SKU en Google Images. Sin esto, 'Buscar web' no funciona."
                                persistent-hint
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                class="mb-4"
                            />

                            <div class="config-actions">
                                <v-btn class="sichat-primary-action" rounded="lg" block size="large" elevation="0" @click="saveConfigMicrosip" :loading="loading">
                                    <v-icon start>mdi-content-save-outline</v-icon>
                                    Guardar configuración de Microsip
                                </v-btn>
                            </div>
                        </div>
                    </v-window-item>

                    <!-- Mercado Pago -->
                    <v-window-item value="mercadopago">
                        <v-form ref="form_mp" lazy-validation>
                            <v-alert type="info" variant="tonal" density="compact" class="mb-4">
                                Configura el webhook de Mercado Pago apuntando a la URL de abajo.
                                Ambos tokens los encuentras en el panel de Desarrolladores → Credenciales / Webhooks.
                            </v-alert>
                            <v-text-field
                                label="URL del webhook (configura esta URL en Mercado Pago)"
                                prepend-inner-icon="mdi-webhook"
                                :model-value="MERCADO_PAGO.webhook_url"
                                readonly
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                class="mb-3"
                                hint="Copia esta URL al panel de Mercado Pago"
                                persistent-hint
                            />
                            <v-text-field
                                label="Access Token"
                                prepend-inner-icon="mdi-key-outline"
                                v-model="MERCADO_PAGO.mercado_access_token"
                                :rules="required"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                class="mb-3"
                                hint="APP_USR-... (produccion) o TEST-... (sandbox)"
                                persistent-hint
                            />
                            <v-text-field
                                label="Notification Token (firma del webhook)"
                                prepend-inner-icon="mdi-shield-key-outline"
                                v-model="MERCADO_PAGO.mercado_notification_token"
                                :rules="required"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                            />
                            <div class="config-actions">
                                <v-btn class="sichat-primary-action" rounded="lg" block size="large" elevation="0" @click="saveMercadoPagoSettings" :loading="loading">
                                    <v-icon start>mdi-content-save-outline</v-icon>
                                    Guardar configuración de Mercado Pago
                                </v-btn>
                            </div>
                        </v-form>
                    </v-window-item>

                    <!-- Licencia -->
                    <v-window-item value="licencia">
                        <v-form ref="form7" lazy-validation>
                            <v-text-field
                                label="Licencia"
                                prepend-inner-icon="mdi-shield-key-outline"
                                v-model="licencia_configuracion.licencia"
                                :rules="required"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                class="mb-3"
                            />
                            <v-text-field
                                label="Clave del producto"
                                prepend-inner-icon="mdi-barcode"
                                v-model="licencia_configuracion.clave_producto"
                                :rules="required"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                class="mb-3"
                            />
                            <v-text-field
                                label="Hardware ID"
                                prepend-inner-icon="mdi-cpu-64-bit"
                                v-model="licencia_configuracion.hardware_id"
                                :rules="required"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                            />
                            <div class="config-actions">
                                <v-btn class="sichat-primary-action" rounded="lg" block size="large" elevation="0" @click="saveLicenciaConfiguracion" :loading="loading">
                                    <v-icon start>mdi-content-save-outline</v-icon>
                                    Guardar configuración de la licencia
                                </v-btn>
                            </div>
                        </v-form>
                    </v-window-item>
                </v-window>
            </section>
        </div>
    </div>
</template>

<style scoped>
.horarios-grid {
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
}
.horarios-247-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 16px;
    border-radius: 10px;
    border: 1px solid #e5e7eb;
    background: #f9fafb;
    margin-bottom: 20px;
    transition: background 0.2s, border-color 0.2s;
}
.horarios-247-banner.is-active {
    background: #f0fdf4;
    border-color: #86efac;
}
.horarios-247-info {
    display: flex;
    align-items: center;
    gap: 10px;
}
.horarios-247-label {
    font-weight: 600;
    font-size: 14px;
    color: #111827;
}
.horarios-247-sub {
    font-size: 12px;
    color: #6b7280;
}
</style>
