import axios from 'axios'

const BASE = '/admin/microsip-bitacora'

export default {
    list(params = {}) {
        return axios.get(BASE, { params })
    },
    show(id) {
        return axios.get(`${BASE}/${id}`)
    },
}
