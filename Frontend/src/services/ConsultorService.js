import axios from "axios"

export default {
    get() {
        return axios.get('/consultores')
    },
    getAdministradores() {
        return axios.get('/administradores')
    },
    getByConsul(id) {
        return axios.get(`/getByConsul/configuracion/${id}`)
    },
    editarUsuario(data,id) {
        return axios.post(`/editarUsuario/configuracion/${id}`,data)
    },
    post(data) {
        return axios.post('/usuarios', data)
    },
    actualizarUltimaConexion(data) {
        return axios.post('/actualizar-ultima', data)
    },
    put(data) {
        return axios.put('/usuarios', data)
    },
    delete(data) {
        return axios.post(`/deleteConsultor${data.id}`)
    },
    reasignar(data){
        return axios.post('/reasignarConsultor', data)
    },
    darAltaBaja(data){
        return axios.post('/toggleStatusUser', data)
    }
}