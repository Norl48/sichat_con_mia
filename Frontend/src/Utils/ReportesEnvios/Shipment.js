/*
* Hoja excel del shipment info
*/
export default (workbook, sheet, envio, english, hideStartColumns = true) => {
    // Estilos de la hoja
    const borderStyle = {
        style: 'thin',
        color: { argb: '00000000' }
    }

    const border = {
        top: borderStyle,
        left: borderStyle,
        bottom: borderStyle,
        right: borderStyle
    }

    // Establecer estilo para celdas combinadas
    const combinedCellStyle = {
        alignment: {
            horizontal: 'center',
            vertical: 'middle'
        },
        font: {
            name: 'Calibri',
            size: 12
        },
        border: border,
        wrapText: true
    }

    const style = {
        alignment: {
            horizontal: 'center',
            vertical: 'middle',
            wrapText: true
        },
        font: {
            name: 'Calibri',
            size: 12
        },
        border: border,
        wrapText: true
    }

    // COMBINAR Y CENTRAR CELDAS
    sheet.mergeCells('E1:F1') // Celdas combinadas para el titulo 'información de contacto'
    sheet.mergeCells('H1:I1') // Celdas combinadas para el titulo 'información del envío'

    sheet.getCell('E1').style = combinedCellStyle
    sheet.getCell('H1').style = combinedCellStyle

    // Aplicar bordes a las celdas combinadas
    sheet.getCell('E1').border = border
    sheet.getCell('F1').border = border
    sheet.getCell('H1').border = border
    sheet.getCell('I1').border = border

    // Estilos para los headers de la información de contacto
    sheet.getCell('E2').style = style
    sheet.getCell('E3').style = style
    sheet.getCell('E4').style = style
    sheet.getCell('E5').style = style
    sheet.getCell('E6').style = style

    // Estilos para los headers de la información de envío
    sheet.getCell('H1').style = style
    sheet.getCell('H2').style = style
    sheet.getCell('H3').style = style
    sheet.getCell('H4').style = style
    sheet.getCell('H5').style = style
    sheet.getCell('H6').style = style
    sheet.getCell('H7').style = style
    sheet.getCell('H8').style = style
    if (envio.nombre_agente) sheet.getCell('H9').style = style

    // Estilos para los valores de la información de contacto
    sheet.getCell('F2').style = style
    sheet.getCell('F3').style = style
    sheet.getCell('F4').style = style
    sheet.getCell('F5').style = style
    sheet.getCell('F6').style = style

    // Estilos para los valores de la información de envío
    sheet.getCell('I2').style = style
    sheet.getCell('I3').style = style
    sheet.getCell('I4').style = style
    sheet.getCell('I5').style = style
    sheet.getCell('I6').style = style
    sheet.getCell('I7').style = style
    sheet.getCell('I8').style = style
    if (envio.nombre_agente) sheet.getCell('I9').style = style

    // HEADERS
    sheet.getCell('E1').value = !english ? 'DATOS DEL CONTACTO' : 'CONTACT INFO'
    sheet.getCell('E2').value = !english ? 'NOMBRE DE LA EMPRESA' : 'ENTERPRISE NAME'
    sheet.getCell('E3').value = !english ? 'DIRECCIÓN' : 'ADDRESS'
    sheet.getCell('E4').value = !english ? 'NOMBRE DEL CONTACTO' : 'CONTACT NAME'
    sheet.getCell('E5').value = !english ? 'TELEFONO' : 'PHONE'
    sheet.getCell('E6').value = !english ? 'EMAIL' : 'EMAIL'

    sheet.getCell('H1').value = !english ? 'DATOS DEL ENVIO' : 'SHIPMENT INFO'
    sheet.getCell('H2').value = !english ? 'Direccion de Origen donde se recolecta la mercancía' : 'COLLECTING ADDRESS'
    sheet.getCell('H3').value = !english ? 'Direccion a donde se envia (SHIP TO)' : 'ADDRESS TO SHIP'
    sheet.getCell('H4').value = !english ? 'Direccion de destino a entregar la mercancía (DELIVER TO)' : 'ADDRESS TO DELIVER'
    sheet.getCell('H5').value = !english ? 'Direccion de Venta de la mercancía (SOLD TO)' : 'ADDRESS TO SOLD TO'
    sheet.getCell('H6').value = !english ? 'Consigne' : 'CONSIGNE'
    sheet.getCell('H7').value = !english ? 'Notify' : 'NOTIFY'
    sheet.getCell('H8').value = envio.bill_number_type
    if (envio.nombre_agente) sheet.getCell('H9').value = !english ? 'Agente Aduanal en USA (Para Transportista Savina)' : 'CUSTOM AGENT'

    // VALUES
    sheet.getCell('F2').value = envio.nombre_empresa
    sheet.getCell('F3').value = envio.direccion
    sheet.getCell('F4').value = envio.contactos
    sheet.getCell('F5').value = envio.telefonos
    sheet.getCell('F6').value = envio.emails

    sheet.getCell('I2').value = envio.direccion_origen
    sheet.getCell('I3').value = envio.direccion_envio
    sheet.getCell('I4').value = envio.direccion_destino
    sheet.getCell('I5').value = envio.direccion_venta
    sheet.getCell('I6').value = envio.consigne
    sheet.getCell('I7').value = envio.contactos_notify + '\n' + envio.telefonos_notify + '\n' + envio.emails_notify
    sheet.getCell('I8').value = envio.bill_number
    if (envio.nombre_agente) sheet.getCell('I9').value = envio.nombre_agente

    for (let i = 1; i <= 10; i++) {
        const row = sheet.getRow(i)
        row.height = row.height * 20 / row.width
    }

    if (hideStartColumns) {
        sheet.getColumn('A').width = 0
        sheet.getColumn('B').width = 0
        sheet.getColumn('C').width = 0
        sheet.getColumn('D').width = 0
    }

    sheet.getColumn('E').width = 20
    sheet.getColumn('F').width = 30
    sheet.getColumn('H').width = 22
    sheet.getColumn('I').width = 70
}