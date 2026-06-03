import axios from "axios"

export default {
    get() {
        return axios.get('/configuracion')
    },
    savePusher(data) {
        return axios.post('/configuracion/savePusher',data)
    },
    saveLicenciaConfiguracion(data) {
        return axios.post('/configuracion/saveLicenciaConfiguracion',data)
    },
    saveSchedules(data) {
        return axios.post('/configuracion/saveSchedules',data)
    },
    saveDefaultMessages(data) {
        return axios.post('/configuracion/saveDefaultMessages',data)
    },
    saveSurveySettings(data) {
        return axios.post('/configuracion/saveSurveySettings',data)
    },
    saveApiMicrosipSettings(data) {
        return axios.post('/configuracion/saveApiMicrosipSettings',data)
    },
    saveConfigMicrosip(data) {
        return axios.post('/configuracion/saveConfigMicrosip',data)
    },
    saveMercadoPagoSettings(data) {
        return axios.post('/configuracion/saveMercadoPago', data)
    },
    getAiSettings() {
        return axios.get('/admin/ai-settings')
    },
    saveAiSettings(data) {
        return axios.put('/admin/ai-settings', data)
    },
    testAiSettings() {
        return axios.post('/admin/ai-settings/test')
    },
    getOpenAiSettings() {
        return axios.get('/admin/ai-settings/openai')
    },
    saveOpenAiSettings(data) {
        return axios.put('/admin/ai-settings/openai', data)
    },
    testOpenAiSettings() {
        return axios.post('/admin/ai-settings/openai/test')
    },
}
