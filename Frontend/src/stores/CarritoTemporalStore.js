import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { showErrorDialogTemprary, showSuccessDialog, showConfirmDialog, showCobrarEnvioDialog } from '@/Utils/Dialogs'
import ArticulosService from '@/services/Carrito/ArticulosService'
import { useChatStore } from './ChatStore'

export const useCarritoTemporalStore = defineStore('CarritoTemporalStore', () => {
    const chatStore = useChatStore()

    // items: [{ articulo_id, clave, nombre, precio, cantidad, mostrar_imagen }]
    const items = ref([])
    const conPago = ref(false)
    const envio = ref(0) // costo de envio manual; 0 = sin envio
    const loading = ref(false)

    const subtotal = computed(() =>
        items.value.reduce((acc, it) => acc + Number(it.precio) * Number(it.cantidad), 0)
    )
    const total = computed(() => subtotal.value + (Number(envio.value) || 0))
    const count = computed(() =>
        items.value.reduce((acc, it) => acc + Number(it.cantidad), 0)
    )

    // Agrega un articulo del panel (formato Microsip: NOMBRE, CLAVE_ARTICULO,
    // PRECIO_IMPUESTO, ARTICULO_ID/articulo_id). Si ya existe, suma cantidad.
    function agregar(articulo) {
        const articuloId = articulo.ARTICULO_ID ?? articulo.articulo_id ?? articulo.id
        const existente = items.value.find(it => it.articulo_id === articuloId)
        if (existente) {
            existente.cantidad += 1
            return
        }
        items.value.push({
            articulo_id: articuloId,
            clave: articulo.CLAVE_ARTICULO ?? '',
            nombre: articulo.NOMBRE ?? 'Articulo',
            precio: Number(articulo.PRECIO_IMPUESTO ?? 0),
            cantidad: 1,
            mostrar_imagen: articulo.mostrar_imagen ?? true,
        })
    }

    function quitar(articuloId) {
        items.value = items.value.filter(it => it.articulo_id !== articuloId)
    }

    function setCantidad(articuloId, cantidad) {
        const it = items.value.find(i => i.articulo_id === articuloId)
        if (it) it.cantidad = Math.max(1, Number(cantidad) || 1)
    }

    function vaciar() {
        items.value = []
        conPago.value = false
        envio.value = 0
    }

    async function enviarCarrito() {
        if (!items.value.length) {
            showErrorDialogTemprary('El carrito está vacío.')
            return
        }
        if (!chatStore.contactoSeleccionado) {
            showErrorDialogTemprary('No hay un cliente seleccionado.')
            return
        }

        // Preguntar si se cobra envio (y cuanto) antes de mandar.
        const montoEnvio = await showCobrarEnvioDialog(envio.value)
        if (montoEnvio === null) return // cancelo
        envio.value = montoEnvio

        const tipo = conPago.value ? 'con link de pago' : 'sin pago (solo aceptar/cancelar)'
        const ok = await showConfirmDialog(`¿Enviar este carrito al cliente ${tipo}? Total: $${total.value.toFixed(2)}`)
        if (!ok) return

        try {
            loading.value = true
            await ArticulosService.enviarCarrito({
                phone: chatStore.contactoSeleccionado.phone,
                con_pago: conPago.value,
                envio: Number(envio.value) || 0,
                items: items.value.map(it => ({
                    articulo_id: it.articulo_id,
                    clave: it.clave,
                    nombre: it.nombre,
                    precio: it.precio,
                    cantidad: it.cantidad,
                })),
            })
            showSuccessDialog('Carrito enviado al cliente correctamente.')
            vaciar()
        } catch (error) {
            showErrorDialogTemprary(error)
        } finally {
            loading.value = false
        }
    }

    return {
        items, conPago, envio, loading, subtotal, total, count,
        agregar, quitar, setCantidad, vaciar, enviarCarrito,
    }
})
