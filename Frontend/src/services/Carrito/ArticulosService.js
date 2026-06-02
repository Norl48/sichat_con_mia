import axios from "axios"

export default {
    buscarArticulos(data) {
        return axios.post('/microsip/articulos', data)
    },
    enviarArticulos(data) {
        return axios.post('/send-articulos', data)
    },
    enviarCarrito(data) {
        return axios.post('/cart-orders/enviar', data)
    },
}