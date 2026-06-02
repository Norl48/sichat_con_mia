import env from "@/env"
import autoTable from 'jspdf-autotable'
import { urlToObject } from "../Helpers"

/*
* Hoja pdf del datasheet
*/
export default async (doc, articulos, english) => {
    let headers = []
    if (!english) headers = ['Item', 'IMAGEN', 'Paquete/Caja', 'Numero de parte/Referencia', 'Marca', 'Numero de serie', 'DESCRIPCION, MODELO, SERIE, ETC…', 'Proyecto', 'Maquina',
        'DONDE SE UTILIZA, COMO, PARA QUE SIRVE.', 'Nuevo/Usado', 'Material Fabricacion', 'Origen', 'CANTIDADES', 'PRECIO UNITARIO', 'MONEDA', 'TOTAL']
    else headers = ['Item', 'Picture', 'Box Number', 'Part Number/Reference', 'Brand', 'Serial Number', 'Description', 'Project', 'Machine',
        'Where, How is it used and What is for', 'New/Used', 'Manufacturing Material', 'Origin', 'Quantity', 'Unitary Price', 'Currency', 'TOTAL']

    let data = articulos.map((item, index) => [index + 1, '', item.tipo_bulto, item.nombre_articulo, item.marca, item.numero_serie,
    item.descripcion, item.nombre_proyecto, item.nombre_maquina, item.donde_se_utiliza, item.estado, item.material,
    item.origen, item.cantidad, item.precio_unitario, item.nombre_moneda, (item.cantidad * item.precio_unitario)])

    let promises = []
    let images = []
    const imagesRoutes = articulos.map(item => item.imagen_articulo) // rutas de las imagenes
    imagesRoutes.forEach(item => {
        const promise = urlToObject(env.IMAGES_URL + 'articulos/' + item).then((img) => {
            images.push(img)
        })

        promises.push(promise)
    })

    await Promise.all(promises) // obtenemos todas las imagenes en base64

    let index = 0

    autoTable(doc, {
        head: [[{ content: (!english) ? 'DESCRIPCIÓN DE MERCANCÍA' : 'Merchandise Description', colSpan: 17, styles: { halign: 'center', fillColor: [174, 174, 174] } }], headers],
        headStyles: {
            fillColor: [231, 231, 231],
            textColor: [0, 0, 0],
            minCellHeight: 20
        },
        body: data,
        styles: {
            cellWidth: 75,
            minCellHeight: 70
        },
        didDrawCell: async (data) => {
            if (data.section === 'body' && data.column.index === 1) {
                doc.addImage('data:image/jpeg;base64,' + images[index++], 'JPEG', data.cell.x, data.cell.y + 10, 50, 50)
            }
        }
    })
}