import axios from 'axios'

const BASE = '/admin/microsip-autorizadores'

export default {
    list(params = {}) {
        return axios.get(BASE, { params })
    },
    create(payload) {
        return axios.post(BASE, payload)
    },
    update(id, payload) {
        return axios.put(`${BASE}/${id}`, payload)
    },
    toggle(id) {
        return axios.patch(`${BASE}/${id}/toggle`)
    },
    destroy(id) {
        return axios.delete(`${BASE}/${id}`)
    },
    getBotPhones() {
        return axios.get('/admin/microsip-bot-phones')
    },
}
