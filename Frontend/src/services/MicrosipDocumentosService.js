import axios from 'axios'

const BASE = '/admin/microsip-documentos'

export default {
    list(params = {}) {
        return axios.get(BASE, { params })
    },
    show(id) {
        return axios.get(`${BASE}/${id}`)
    },
    retry(id) {
        return axios.post(`${BASE}/${id}/retry`)
    },
    discard(id) {
        return axios.delete(`${BASE}/${id}`)
    },
}
