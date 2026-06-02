import axios from 'axios'

const GRUPOS  = '/admin/microsip-grupos'
const EQUIPOS = '/admin/microsip-equipos'

export default {
    // ── Grupos ───────────────────────────────────────────────────────────────
    listGrupos(params = {}) {
        return axios.get(GRUPOS, { params })
    },
    createGrupo(payload) {
        return axios.post(GRUPOS, payload)
    },
    updateGrupo(id, payload) {
        return axios.put(`${GRUPOS}/${id}`, payload)
    },
    toggleGrupo(id) {
        return axios.patch(`${GRUPOS}/${id}/toggle`)
    },
    destroyGrupo(id) {
        return axios.delete(`${GRUPOS}/${id}`)
    },
    autorizadoresDisponibles() {
        return axios.get(`${GRUPOS}/autorizadores-disponibles`)
    },

    // ── Equipos ──────────────────────────────────────────────────────────────
    listEquipos(params = {}) {
        return axios.get(EQUIPOS, { params })
    },
    createEquipo(payload) {
        return axios.post(EQUIPOS, payload)
    },
    updateEquipo(id, payload) {
        return axios.put(`${EQUIPOS}/${id}`, payload)
    },
    toggleEquipo(id) {
        return axios.patch(`${EQUIPOS}/${id}/toggle`)
    },
    destroyEquipo(id) {
        return axios.delete(`${EQUIPOS}/${id}`)
    },
    desasignarEquipo(id) {
        return axios.patch(`${EQUIPOS}/${id}/desasignar`)
    },
}
