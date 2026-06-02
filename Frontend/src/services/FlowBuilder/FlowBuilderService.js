import axios from 'axios'

const BASE = '/admin/flow-builder'

export default {
    listFlows(params = {}) {
        return axios.get(`${BASE}/flows`, { params })
    },
    getFlow(id) {
        return axios.get(`${BASE}/flows/${id}`)
    },
    createFlow(data) {
        return axios.post(`${BASE}/flows`, data)
    },
    updateFlow(id, data) {
        return axios.put(`${BASE}/flows/${id}`, data)
    },
    deleteFlow(id) {
        return axios.delete(`${BASE}/flows/${id}`)
    },
    toggleActive(id) {
        return axios.patch(`${BASE}/flows/${id}/toggle-active`)
    },
    getNodeTypes() {
        return axios.get(`${BASE}/node-types`)
    },
    getPurposes() {
        return axios.get(`${BASE}/purposes`)
    },
    listTriggers(flowId) {
        return axios.get(`${BASE}/flows/${flowId}/triggers`)
    },
    createTrigger(flowId, data) {
        return axios.post(`${BASE}/flows/${flowId}/triggers`, data)
    },
    updateTrigger(triggerId, data) {
        return axios.put(`${BASE}/triggers/${triggerId}`, data)
    },
    deleteTrigger(triggerId) {
        return axios.delete(`${BASE}/triggers/${triggerId}`)
    },
    aiGenerate(description) {
        return axios.post(`${BASE}/ai/generate`, { description })
    },
    aiIterate(flowId, instruction) {
        return axios.post(`${BASE}/flows/${flowId}/ai/iterate`, { instruction })
    },
    simulationStart(flowId, options = {}) {
        return axios.post(`${BASE}/flows/${flowId}/simulation/start`, options)
    },
    simulationStep(executionId, input) {
        return axios.post(`${BASE}/simulation/step`, { execution_id: executionId, input })
    },
    simulationReset(executionId) {
        return axios.post(`${BASE}/simulation/reset`, { execution_id: executionId })
    },
}
