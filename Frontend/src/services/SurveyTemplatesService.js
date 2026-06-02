import axios from 'axios'

const BASE = '/admin/survey-templates'

export default {
    list(params = {}) {
        return axios.get(BASE, { params })
    },
    show(id) {
        return axios.get(`${BASE}/${id}`)
    },
    create(data) {
        return axios.post(BASE, data)
    },
    update(id, data) {
        return axios.put(`${BASE}/${id}`, data)
    },
    remove(id) {
        return axios.delete(`${BASE}/${id}`)
    },
    toggleActive(id) {
        return axios.post(`${BASE}/${id}/toggle-active`)
    },
    analytics(id, params = {}) {
        return axios.get(`${BASE}/${id}/analytics`, { params })
    },
    responses(id, params = {}) {
        return axios.get(`${BASE}/${id}/responses`, { params })
    },
    drilldown(id, params = {}) {
        return axios.get(`${BASE}/${id}/drilldown`, { params })
    },
}
