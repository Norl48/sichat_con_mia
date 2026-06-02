import env from "@/env"
import { urlToObject } from "../Helpers"

/*
* Hoja excel del datasheet
*/
export default async (workbook, sheet, articulos, english, envio, aranceles) => {
    // ADD INVOICE DATA
    const invoiceHeaders = sheet.addRow([
        'INVOICE NUMBER',
        'INVOICE DATE',
        'YOUR P.O NUMBER',
        'P.O DATE',
        'OUR P.O NUMBER',
        'OUR REF'])

    invoiceHeaders.height = 25
    invoiceHeaders.eachCell((cell) => {
        cell.border = {
            bottom: { style: 'thin' },
        }

        cell.alignment = {
            vertical: 'middle',
            horizontal: 'center'
        }

        cell.fill = {
            type: 'pattern',
            pattern: 'solid',
            fgColor: { argb: 'bfbfbf' }
        }
    })

    const invoiceValues = sheet.addRow([
        envio.invoice_number,
        new Date().toLocaleDateString('es-ES'),
        envio.your_po_number,
        new Date().toLocaleDateString('es-ES'),
        envio.our_po_number,
        envio.our_ref])

    invoiceValues.height = 25
    invoiceValues.eachCell((cell) => {
        cell.alignment = {
            vertical: 'middle',
            horizontal: 'center'
        }
    })

    sheet.addRow([])

    // Add header label
    let row = 0
    sheet.addRow(['']).eachCell((cell) => { row = cell.row })
    sheet.mergeCells('A' + row + ':V' + row)
    const headerLabelCell = sheet.getCell('A' + row)
    headerLabelCell.alignment = { horizontal: 'center' }
    headerLabelCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'bfbfbf' } }
    headerLabelCell.border = { top: { style: 'thin' }, left: { style: 'thin' }, bottom: { style: 'thin' }, right: { style: 'thin' } }
    headerLabelCell.value = english ? 'MERCHANDISE DESCRIPTION' : 'DESCRIPCIÓN DE MERCANCÍA'

    // ADD TABLE HEADERS
    if (!english) {
        const headerRow = sheet.addRow([
            'Item',
            'IMAGEN',
            'Paquete/Caja',
            'Numero de parte/Referencia',
            'Marca',
            'Numero de serie',
            'DESCRIPCION, MODELO, SERIE, ETC…',
            'Proyecto',
            'Maquina',
            'DONDE SE UTILIZA, COMO, PARA QUE SIRVE.',
            'Alto paquete',
            'Largo paquete',
            'Ancho paquete',
            'Peso unitario',
            'Peso total',
            'Nuevo/Usado',
            'Material Fabricacion',
            'Origen',
            'CANTIDADES',
            'PRECIO UNITARIO',
            'MONEDA',
            'TOTAL',
            'Aranceles'])
            //.concat(aranceles.flatMap(item => item.aranceles.map(arancel => arancel.arancel_clave))))

        headerRow.height = 35
        headerRow.eachCell((cell, col) => applyCellHeaderStyles(sheet, cell, col))
    }
    else {
        const headerRow = sheet.addRow([
            'Item',
            'Picture',
            'Box Number',
            'Part Number/Reference',
            'Brand',
            'Serial Number',
            'Description',
            'Project',
            'Machine',
            'Where, How is it used and What is for',
            'Package high',
            'Package large',
            'Package width',
            'Unitary weight',
            'Total weight',
            'New/Used',
            'Manufacturing Material',
            'Origin',
            'Quantity',
            'Unitary Price',
            'Currency',
            'TOTAL',
            'TARIFS'])
            //.concat(aranceles.flatMap(item => item.aranceles.map(arancel => arancel.arancel_clave))))

        headerRow.height = 35
        headerRow.eachCell((cell, col) => applyCellHeaderStyles(sheet, cell, col))
    }

    const images = articulos.map(item => item.imagen_articulo)
    articulos = articulos.map((item, index) => [index + 1, '', item.tipo_bulto, item.nombre_articulo, item.marca, item.numero_serie,
    item.descripcion, item.nombre_proyecto, item.nombre_maquina, item.donde_se_utiliza, item.medidas_bulto?.split('x')[0],
    item.medidas_bulto?.split('x')[1], item.medidas_bulto?.split('x')[2], item.peso_unitario, (item.peso_unitario * item.cantidad), item.estado, item.material, item.origen,
    item.cantidad, item.precio_unitario, item.nombre_moneda, (item.cantidad * item.precio_unitario)]
    .concat(item.aranceles?.map((ar) => ar.arancel_nombre)))

    // ADD DATA
    let promises = []
    articulos.forEach((art, index) => {
        const d = art.map(item => {
            if(item === undefined || item === null)
                item = ''

            return item
        }) 

        const row = sheet.addRow(d)

        let times = 0
        row.height = 80
        row.eachCell((cell) => {
            if(cell.value === 'blank') {
                cell.value = ''
                return
            }

            cell.border = {
                top: { style: 'thin' },
                left: { style: 'thin' },
                bottom: { style: 'thin' },
                right: { style: 'thin' }
            }

            cell.alignment = {
                vertical: 'middle',
                horizontal: 'center'
            }

            if(times === 0) {
                const promise = urlToObject(env.IMAGES_URL + 'articulos/' + images[index]).then((file) => {
                    console.log('it');
    
                    const imageId2 = workbook.addImage({
                        base64: file,
                        extension: 'png',
                    })
    
                    sheet.addImage(imageId2, {
                        tl: { col: 1.9, row: cell.row - 0.9 },
                        ext: { width: 90, height: 90 }
                    })
                })
    
                promises.push(promise)
            }

            times++

        })
    })

    await Promise.all(promises)
}

function applyCellHeaderStyles(sheet, cell, col) {
    if (!cell.value) return

    cell.border = {
        top: { style: 'thin' },
        left: { style: 'thin' },
        bottom: { style: 'thin' },
        right: { style: 'thin' }
    }

    cell.fill = {
        type: 'pattern',
        pattern: 'solid',
        fgColor: { argb: 'e7e6e6' }
    }

    cell.alignment = {
        vertical: 'middle',
        horizontal: 'center'
    }

    sheet.getColumn(col).width = 22
}