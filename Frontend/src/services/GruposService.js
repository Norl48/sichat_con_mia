import axios from "axios"

export default {
    getAll() {
        return axios.get('/grupos')
    },
    post(data) {
        return axios.post('/grupos',data)
    },
    put(id,data) {
        return axios.put(`/grupos/${id}`,data)
    },
    delete(id) {
        return axios.delete(`/grupos/${id}`)
    },
}