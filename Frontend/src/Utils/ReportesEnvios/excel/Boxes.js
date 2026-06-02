/*
* Hoja excel de las cajas
*/
export default (workbook, sheet, cajas, english) => {
    // Add header label
    let row = 0
    sheet.addRow(['']).eachCell((cell) => { row = cell.row })
    sheet.mergeCells('A' + row + ':H' + row)
    const headerLabelCell = sheet.getCell('A' + row)
    headerLabelCell.alignment = { horizontal: 'center' }
    headerLabelCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'bfbfbf' } }
    headerLabelCell.border = { top: { style: 'thin' }, left: { style: 'thin' }, bottom: { style: 'thin' }, right: { style: 'thin' } }
    headerLabelCell.value = english ? 'SHIPMENT DESCRIPTION' : 'DESCRIPCIÓN ENVÍO'

    // ADD TABLE HEADERS
    if (!english) {
        const headerRow = sheet.addRow([
            'Tipo bulto',
            'Descripción',
            'No. bultos',
            'Largo paquete',
            'Ancho paquete',
            'Alto paquete',
            'Peso bulto',
            'Total'])

        headerRow.height = 35
        headerRow.eachCell((cell, col) => applyCellHeaderStyles(sheet, cell, col))
    }
    else {
        const headerRow = sheet.addRow([
            'Package type',
            'Description',
            'Packages',
            'Package length',
            'Package width',
            'Package high',
            'Package weight',
            'Total'])

        headerRow.height = 65
        headerRow.eachCell((cell, col) => applyCellHeaderStyles(sheet, cell, col))
    }

    cajas = cajas.map(item => [item.tipo_bulto, item.descripcion_bulto, item.no_bultos, item.medidas_bulto.split('x')[0],
    item.medidas_bulto.split('x')[1], item.medidas_bulto.split('x')[2], item.peso_bulto, (item.no_bultos * item.peso_bulto)])

    const sumaPesosTotales = cajas.reduce((acumulador, item) => acumulador + (item[7]), 0)
    cajas.push(['', '', '', '', '', '', '', sumaPesosTotales])

    cajas.forEach((box) => {
        const row = sheet.addRow(box)

        row.height = 25
        row.eachCell((cell) => {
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
        })
    })
}

function applyCellHeaderStyles(sheet, cell, col) {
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