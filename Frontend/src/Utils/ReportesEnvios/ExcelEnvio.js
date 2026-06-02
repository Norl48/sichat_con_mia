import ExcelJS from 'exceljs'
import datasheet from './excel/Datasheet'
import boxes from './excel/Boxes'
import shipment from './Shipment'
import Incoterms from './excel/Incoterms'
import env from '@/env'
import { urlToObject } from './Helpers'

/*
* Este es el archivo excel principal del envío, contiene el datasheet, las cajas
* y el shipment info además de los incoterms
*/
export default async (articulos, cajas, envio, incoterms, aranceles, english) => {
    const workbook = new ExcelJS.Workbook()

    // DATASHEET
    const datasheetWorksheet = workbook.addWorksheet('DATASHEET')
    await datasheet(workbook, datasheetWorksheet, articulos, english, envio, aranceles)

    // BOXES INFO
    const boxesWorksheet = workbook.addWorksheet('BOXES INFO')
    boxes(workbook, boxesWorksheet, cajas, english)

    // SHIPMENT INFO
    const shipmentWorksheet = workbook.addWorksheet('SHIPMENT')
    shipment(workbook, shipmentWorksheet, envio, english)

    // INCOTERMS
    const incotermsWorksheet = workbook.addWorksheet('INCOTERMS')
    await Incoterms(workbook, incotermsWorksheet, incoterms)

    // ETX CUSTOM INVOICE
    const etx_invoice = workbook.addWorksheet('ETX CUSTOM INVOICE')

    let file = await urlToObject(env.IMAGES_URL + 'factura_header.png')
    let imageId2 = workbook.addImage({
        base64: file,
        extension: 'png',
    })

    etx_invoice.addImage(imageId2, {
        tl: { col: 0, row: 0.1 },
        ext: { width: 600, height: 300 }
    })

    shipment(workbook, etx_invoice, envio, english, false)

    addBreakLine(etx_invoice, 3)

    await datasheet(workbook, etx_invoice, articulos, english, envio, aranceles)
    addBreakLine(etx_invoice, 3)
    etx_invoice.addRow(['CERTIFICAMOS QUE ESTE MATERIAL ES DE ORIGEN Y FABRICACIÓN  CE. POR LA PRESENTE  Y DE ACUERDO AL REAL DECRETO  2061/2008, EN'])
    etx_invoice.addRow(['DESARROLLO DE LA LEY 53/2007, Y DEL REGLAMENTO (UE Nº 821/2021), RD 679/2014 (BOE 26-08-2014), MANIFESTAMOS QUE LAS MERCANCÍAS'])
    etx_invoice.addRow(['AMPARADAS EN LA PRESENTE FACTURA, SON PRODUCTOS QUE DE NINGÚN MODO PUEDEN CONSIDERARSE TECNOLOGIA DE DOBLE USO Y MATERIAL DE DEFENSA.'])
    addBreakLine(etx_invoice)
    etx_invoice.addRow(['THE EXPORTER OF THE PRODUCTS COVERED BY THIS DOCUMENT (CUSTOMS AUTHORIZATION No. ES/20/0081/08) DECLARES THAT,'])
    etx_invoice.addRow(['EXCEPT WHERE OTHERWISE CLEARLY INDICATED, THESE PRODUCTS ARE OF EU PREFERENTIAL ORIGIN.'])
    addBreakLine(etx_invoice, 2)

    boxes(workbook, etx_invoice, cajas, english)

    etx_invoice.getColumn('E').width = 20
    etx_invoice.getColumn('F').width = 30
    etx_invoice.getColumn('H').width = 22
    etx_invoice.getColumn('I').width = 70

    // PACKING LIST
    const packingList = workbook.addWorksheet('PACKING LIST')

    file = await urlToObject(env.IMAGES_URL + 'header.png')
    imageId2 = workbook.addImage({
        base64: file,
        extension: 'png',
    })

    packingList.addImage(imageId2, {
        tl: { col: 0, row: 0 },
        ext: { width: 904, height: 143 }
    })

    addBreakLine(packingList, 12)

    // Estilos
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

    packingList.mergeCells('A11:B11') // Celda combinada para el header 'DE'
    packingList.mergeCells('C11:D11') // Celda combinada para el header 'A'

    packingList.getCell('A11').style = style // estilo para el header 'DE'
    packingList.getCell('C11').style = style // estilo para el header 'A'

    packingList.getCell('A11:B11').value = english ? 'FROM' : 'DE'
    packingList.getCell('C11:D11').value = english ? 'TO' : 'A'

    packingList.getCell('B11').border = border // borde para el header 'DE'
    packingList.getCell('D11').border = border // borde para el header 'A'

    // Headers de la tabla 'de'
    packingList.getCell('A12').value = (!english) ? 'COMPAÑIA' : 'COMPANY'
    packingList.getCell('A13').value = (!english) ? 'DIRECCION' : 'ADDRESS'
    packingList.getCell('A14').value = (!english) ? 'FECHA' : 'DATE'
    packingList.getCell('A15').value = (!english) ? 'CONTACTO' : 'CONTACT'
    packingList.getCell('A16').value = (!english) ? 'TELEFONO' : 'PHONE'
    packingList.getCell('A17').value = (!english) ? 'E-MAIL' : 'E-MAIL'

    // Estilos de la tabla 'de'
    packingList.getCell('A12').style = style
    packingList.getCell('A13').style = style
    packingList.getCell('A14').style = style
    packingList.getCell('A15').style = style
    packingList.getCell('A16').style = style
    packingList.getCell('A17').style = style

    // valores de la tabla 'de'
    packingList.getCell('B12').value = envio.nombre_empresa
    packingList.getCell('B13').value = envio.direccion
    packingList.getCell('B14').value = Date()
    packingList.getCell('B15').value = envio.contactos
    packingList.getCell('B16').value = envio.telefonos
    packingList.getCell('B17').value = envio.emails

    // Estilos de los valores de la tabla 'de'
    packingList.getCell('B12').style = style
    packingList.getCell('B13').style = style
    packingList.getCell('B14').style = style
    packingList.getCell('B15').style = style
    packingList.getCell('B16').style = style
    packingList.getCell('B17').style = style

    // Headers de la tabla 'a'
    packingList.getCell('C12').value = (!english) ? 'DIRECCION' : 'ADDRESS'
    packingList.getCell('C13').value = (!english) ? 'FECHA' : 'DATE'
    packingList.getCell('C14').value = (!english) ? 'CONTACTO' : 'CONTACT'
    packingList.getCell('C15').value = (!english) ? 'TELEFONO' : 'PHONE'
    packingList.getCell('C16').value = (!english) ? 'E-MAIL' : 'E-MAIL'

    // Estilos de la tabla 'a'
    packingList.getCell('C12').style = style
    packingList.getCell('C13').style = style
    packingList.getCell('C14').style = style
    packingList.getCell('C15').style = style
    packingList.getCell('C16').style = style

    // Valores de la tabla 'a'
    packingList.getCell('D12').value = envio.direccion_envio
    packingList.getCell('D13').value = Date()
    packingList.getCell('D14').value = envio.contactos_notify
    packingList.getCell('D15').value = envio.telefonos_notify
    packingList.getCell('D16').value = envio.emails_notify

    // Estilos de los valores de la tabla 'a'
    packingList.getCell('D12').style = style
    packingList.getCell('D13').style = style
    packingList.getCell('D14').style = style
    packingList.getCell('D15').style = style
    packingList.getCell('D16').style = style

    addBreakLine(packingList, 4)

    await datasheet(workbook, packingList, articulos, english, envio, aranceles)

    addBreakLine(packingList, 3)
    boxes(workbook, packingList, cajas, english)

    addBreakLine(packingList, 3)

    // LEYENDA
    packingList.addRow(['SUPPLIER: ETXETAR'])
    addBreakLine(packingList)
    packingList.addRow(['COUNTRY OF ORIGIN: SPAIN'])
    packingList.addRow(['ETXETAR, S.A. TAX ID: A20029336'])
    packingList.addRow(['INCOTERM: CIP, EL PASO'])
    packingList.addRow(['DELIVER TO: SERVICIOS DE COMERCIO INTERNACIONAL-CHIHUAHUA'])
    packingList.addRow(['C. UNIVERSIDAD AUTONOMA DE CHIHUAHUA #9909, COL. RESIDENCIAL UNIVERSIDAD, CHIHUAHUA, CHIH. CP 31125'])
    packingList.addRow(['Saul Valles, 614-421-3221 logistics@scichihuahua.com'])
    packingList.addRow(['SHIP TO:'])
    packingList.addRow(['ETXE-TAR SERVICES SA DE CV'])
    packingList.addRow(['CALLE RUDYARD KIPLING #11517'])
    packingList.addRow(['COMPLEJO INDUSTRIAL CHIHUAHUA'])
    packingList.addRow(['31136-CHIHUAHUA, CHIHUAHUA, MEXICO'])
    addBreakLine(packingList)
    packingList.addRow(['THE EXPORTER OF THE PRODUCTS COVERED BY THIS DOCUMENT (CUSTOMS AUTHORIZATION No. ES/20/0081/08)'])
    packingList.addRow(['DECLARES THAT, EXCEPT WHERE OTHERWISE CLEARLY INDICATED, THESE PRODUCTS ARE OF EU PREFERENTIAL ORIGIN.'])
    addBreakLine(packingList)
    packingList.addRow(['CERTIFICAMOS QUE ESTE MATERIAL ES DE ORIGEN Y FABRICACIÓN CE.'])
    addBreakLine(packingList)
    packingList.addRow(['POR LA PRESENTE Y DE ACUERDO AL REAL DECRETO 2061/2008,'])
    addBreakLine(packingList)
    packingList.addRow(['EN DESARROLLO DE LA LEY 53/2007, Y DEL REGLAMENTO (CE Nº 428/2009), RD 679/2014.'])
    packingList.addRow(['ASI COMO AL REGLAMENTO (UE) 2021/821 DEL PARLAMENTE EUROPEO Y DEL CONSEJO DE 20/5/2021. (BOE 26-08-2014)'])
    packingList.addRow(['MANIFESTAMOS QUE LAS MERCANCIAS AMPARADAS EN LA PRESENTE FACTURA, SON PRODUCTOS QUE DE NINGÚN MODO'])
    packingList.addRow(['PUEDEN CONSIDERARSE TECNOLOGIA DE DOBLE USO.'])
    addBreakLine(packingList)
    packingList.addRow(['Enviado por/Shipment: CIP                   ETXE-TAR S.A.'])
    addBreakLine(packingList)
    packingList.addRow(['ETXE-TAR S.A., se acoge a la excepción contemplada en el punto 1 de la disposición adicional primera de la Ley 11/1997, '])
    packingList.addRow(['por lo que le comunica que los envases o residuos de envases del producto entregados por ETXE-TAR S.A. deben ser gestionados'])
    packingList.addRow(['por el poseedor final de los envases o residuos de envases (artículo 18.1 del Real Decreto 782/1998).'])
    addBreakLine(packingList)
    packingList.addRow(['According to the Spanish law 11/1997 we inform you that the packaging or packaging waste supplied by ETXE-TAR S.A.'])
    packingList.addRow(['must be managed by the final holder (article 18.1 Spanish Royal Decree 782/1998).'])

    return await workbook.xlsx.writeBuffer()
}

function addBreakLine(sheet, count = 0) {
    for (let i = 0; i < count; i++) {
        sheet.addRow([''])
    }
}