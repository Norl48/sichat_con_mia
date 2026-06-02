import axios from 'axios'

const BASE = '/admin/microsip-articulos'

export default {
    buscar(data) {
        return axios.post(`${BASE}/buscar`, data)
    },
    asignadas(q = '') {
        return axios.get(`${BASE}/asignadas`, { params: { q } })
    },
    actualizarNombres(claves) {
        return axios.post(`${BASE}/actualizar-nombres`, { claves })
    },
    subirImagen(clave, imagen, nombre, precio) {
        return axios.post(`${BASE}/imagen`, { clave, imagen, nombre, precio })
    },
    eliminarImagen(clave) {
        return axios.delete(`${BASE}/imagen`, { data: { clave } })
    },
    buscarImagenesWeb(query) {
        return axios.post(`${BASE}/imagen-web`, { query })
    },
    asignarDesdeUrl(clave, url, nombre, precio) {
        return axios.post(`${BASE}/imagen-url`, { clave, url, nombre, precio })
    },
}
