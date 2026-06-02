import env from "@/env"
import ArancelService from "@/services/CatalogsService/ArancelService"
import ArticuloService from "@/services/CatalogsService/ArticuloService"
import EnvioService from "@/services/ShipmentsServices/EnvioService"
import { useEnvioStore } from "@/stores/shipments/EnvioStore"
import JSZip from "jszip"
import { showErrorDialog } from "../Dialogs"
import ExcelEnvio from "./ExcelEnvio"
import { urlToBuffer } from "./Helpers"
import PdfEnvio from "./PdfEnvio"
import PdfFactura from "./PdfFactura"
import PdfPackingList from "./PdfPackingList"

/*
* Esta función se encarga de generar todo el archivo zip con los datos del envío,
* incluyendo los archivos PDF y Excel de los documentos de envío, packing list y factura.
* No recibe nada cómo parámetro ya que los datos del envío los saca directamente del store
* eso quiere decir que generara el reporte del envío actualmente seleccionado
* Para obtener todos los datos necesario consulta a la api con el método reportEnvio
*/
export default async () => {
    const envioStore = useEnvioStore()
    let articulos = null
    let cajas = null
    let envio = null
    let incoterms = null
    let arancelesArticulos = null

    try {
        const response = await EnvioService.reportEnvio({envio_id : envioStore.envio.envio_id})        

        articulos = await response.data.dataset.articulos
        cajas = await response.data.dataset.cajas
        envio = await response.data.dataset.envio
        incoterms = await response.data.dataset.incoterms

        const responseArancelesArticulos = await ArticuloService.getArancelesArticulos()
        arancelesArticulos = await responseArancelesArticulos.data.dataset
    } catch (e) {
        showErrorDialog(e)
        return
    }
    if(!envio.nombre_envio){
        showErrorDialog('Cannot download an empty shipment')
        return;
    } 
    articulos = articulos.map((art) => {
        const arancelF = arancelesArticulos.find((ar) => ar.articulo_id === art.articulo_id)

        if(arancelF)
            art.aranceles = arancelF.aranceles

        return art
    })

    const ingles = envioStore.envio.ingles
    const ficha_tecnica = envioStore.envio.ficha_tecnica

    const zip = new JSZip()

    // EXCEL 
    const buffer1 = await ExcelEnvio(articulos, cajas, envio, incoterms, arancelesArticulos, ingles)

    // PDF
    const buffer4 = PdfEnvio(articulos, cajas, envio, ingles)
    const buffer5 = PdfPackingList(articulos, cajas, envio, ingles)
    const buffer6 = PdfFactura(articulos, cajas, envio, ingles)

    const files = [
        // EXCEL
        { fileName: envioStore.envio.nombre_envio + '.xlsx', buffer: buffer1 },
        // PDF
        { fileName: envioStore.envio.nombre_envio + '.pdf', buffer: buffer4 },
        { fileName: envioStore.envio.nombre_envio + ' - Packing List.pdf', buffer: buffer5 },
        { fileName: envioStore.envio.nombre_envio + ' - Factura.pdf', buffer: buffer6 },
    ]

    files.forEach(file => {
        zip.file(file.fileName, file.buffer)
    })

    // Añadimos las fotos de los articulos
    const articulosFolder = zip.folder('Fotos')

    let promises = []
    articulos.forEach((item, index) => {
        const promise = urlToBuffer(env.IMAGES_URL + 'articulos/' + item.imagen_articulo).then((file) => {
            articulosFolder.file('ITEM_' + (index + 1) + '_' + item.nombre_articulo + '.png', file)
        })

        promises.push(promise)
    })
    await Promise.all(promises)

    // Añadimos las fotos de las cajas
    promises = []
    cajas.forEach((item, index) => {
        const promise = urlToBuffer(env.IMAGES_URL + 'cajas/' + item.imagen).then((file) => {
            articulosFolder.file('BOX_' + (index + 1) + '_' + item.tipo_bulto + '.png', file)
        })

        promises.push(promise)
    })
    await Promise.all(promises)

    // Añadimos las fotos de las series
    promises = []
    articulos.forEach((item, index) => {
        if (item.imagen_numero_serie) {
            const promise = urlToBuffer(env.IMAGES_URL + 'series/' + item.imagen_numero_serie).then((file) => {
                articulosFolder.file('ITEM_' + (index + 1) + '_' + item.nombre_articulo + '_serie.png', file)
            })

            promises.push(promise)
        }
    })

    await Promise.all(promises)

    // Añadimos las fichas técnicas
    if (ficha_tecnica) {
        let promises = []
        const fichasFolder = zip.folder('Fichas Tecnicas')
        articulos.forEach((item, index) => {
            if (item.ficha_tecnica) {
                const promise = urlToBuffer(env.PDFs_URL + 'articulos/' + item.ficha_tecnica).then((file) => {
                    fichasFolder.file('ITEM_' + (index + 1) + '_' + item.nombre_articulo + '_ficha_tecnica.pdf', file)
                })

                promises.push(promise)
            }

            if (item.ficha_tecnica_plano) {
                const promise2 = urlToBuffer(env.PDFs_URL + 'articulos/' + item.ficha_tecnica_plano).then((file) => {
                    fichasFolder.file('ITEM_' + (index + 1) + '_' + item.nombre_articulo + '_ficha_tecnica_plano.pdf', file)
                })

                promises.push(promise2)
            }
        })

        await Promise.all(promises)
    }

    zip.generateAsync({ type: 'blob' })
        .then(zipBlob => {
            const url = window.URL.createObjectURL(zipBlob)
            const a = document.createElement('a')
            a.href = url
            a.download = 'reporte.zip'
            a.click()
            window.URL.revokeObjectURL(url)
        })
        .catch(e => {
            console.log(e)
            showErrorDialog(e)
        })
}