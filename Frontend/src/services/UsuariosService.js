import axios from "axios"

export default {
    get() {
        return axios.get('/usuarios')
    },
    post(data) {
        return axios.post('/usuarios', data)
    },
    put(data) {
        return axios.put('/usuarios', data)
    },
    delete(data) {
        return axios.post(`/usuarios/delete`,data)
    },
    getPermissions(id) {
        return axios.post('/usuario/permisos', id)
    },
}