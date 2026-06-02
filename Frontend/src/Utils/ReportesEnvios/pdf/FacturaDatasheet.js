import Datasheet from "./Datasheet"
import autoTable from 'jspdf-autotable'
import { urlToObject } from "../Helpers"
import env from "@/env"

/*
* Hoja pdf de la factura
*/
export default async (doc, articulos, envio, cajas, english) => {
    const header = await urlToObject(env.IMAGES_URL + 'factura_header.png')
    doc.addImage('data:image/jpeg;base64,' + header, 'jpeg', 0, 0, 370, 235)

    let headers = !english ? [
        'NOMBRE DE LA EMPRESA',
        'DIRECCIÓN',
        'NOMBRE DEL CONTACTO',
        'TELEFONO',
        'EMAIL',
        'Direccion de Origen donde se recolecta la mercancía',
        'Direccion a donde se envia (SHIP TO)',
        'Direccion de destino a entregar la mercancía (DELIVER TO)',
        'Direccion de Venta de la mercancía (SOLD TO)',
        'Consigne',
        'Notify',
        envio.bill_number_type,
        'INCOTERMS',
        'Agente Aduanal en USA (Para Transportista Savina)'
    ] : [
        'ENTERPRISE NAME',
        'ADDRESS',
        'CONTACT NAME',
        'PHONE',
        'EMAIL',
        'COLLECTING ADDRESS',
        'ADDRESS TO SHIP',
        'ADDRESS TO DELIVER',
        'ADDRESS TO SOLD TO',
        'CONSIGNE',
        'NOTIFY',
        envio.bill_number_type,
        'INCOTERMS',
        'CUSTOM AGENT'
    ];

    const values = [
        envio.nombre_empresa,
        envio.direccion,
        envio.contactos,
        envio.telefonos,
        envio.emails,
        envio.direccion_origen,
        envio.direccion_envio,
        envio.direccion_destino,
        envio.direccion_venta,
        envio.consigne,
        envio.notify,
        envio.bill_number,
        envio.incoterms,
        envio.agente_aduanal
    ]
    let data = values.map((item, index) => [headers[index], item])
    data = data.filter(item => item[1] !== undefined)

    autoTable(doc, {
        head: [[{ content: (!english) ? 'DATOS DEL CONTACTO' : 'CONTACT INFO', colSpan: 2, styles: { halign: 'center', fillColor: [174, 174, 174] } }]],
        headStyles: {
            fillColor: [231, 231, 231],
            textColor: [0, 0, 0]
        },
        body: data.slice(0, 5),
        styles: {
            cellWidth: 200
        },
        startY: 250
    })

    autoTable(doc, {
        head: [[{ content: (!english) ? 'DATOS DEL ENVIO' : 'SHIPMENT INFO', colSpan: 2, styles: { halign: 'center', fillColor: [174, 174, 174] } }]],
        headStyles: {
            fillColor: [231, 231, 231],
            textColor: [0, 0, 0]
        },
        body: data.slice(5),
        styles: {
            cellWidth: 200
        },
        startY: 250,
        margin: { left: 500 }
    })

    // Añadimos eldatasheet
    await Datasheet(doc, articulos, english)

    // Añadimos las cajas
    doc.addPage()
    if (!english) headers = ['TIPO DE BULTO', 'DESCRIPCION', 'NO. DE BULTOS', 'MEDIDAS DEL BULTO', 'PESO DEL BULTO (KG)', 'TOTAL (KG)']
    else headers = ['Box type', 'Description', 'Number of Boxes', 'Box dimensions (M)', 'Box Weight (KG)', 'Total (KG)']

    data = cajas.map(item => [item.tipo_bulto, item.descripcion_bulto, item.no_bultos, item.medidas_bulto, item.peso_bulto, item.no_bultos * item.peso_bulto])
    let sum = 0
    data.forEach(item => sum += item[5])
    data.push(['', '', '', '', '', sum]) // Suma con el total de kg

    autoTable(doc, {
        head: [[{ content: (!english) ? 'DESCRIPCIÓN DE ENVIO' : 'SHIPMENT DESCRIPTION', colSpan: 6, styles: { halign: 'center', fillColor: [174, 174, 174] } }], headers],
        headStyles: {
            fillColor: [231, 231, 231],
            textColor: [0, 0, 0]
        },
        body: data,
        styles: {
            cellWidth: 80
        }
    })

    // LEYENDA
    doc.addPage()
    doc.text('CERTIFICAMOS QUE ESTE MATERIAL ES DE ORIGEN Y FABRICACIÓN  CE. POR LA PRESENTE  Y DE ACUERDO AL REAL DECRETO  2061/2008, EN', 10, 25)
    doc.text('DESARROLLO DE LA LEY 53/2007, Y DEL REGLAMENTO (UE Nº 821/2021), RD 679/2014 (BOE 26-08-2014), MANIFESTAMOS QUE LAS MERCANCÍAS ', 10, 50)
    doc.text('AMPARADAS EN LA PRESENTE FACTURA, SON PRODUCTOS QUE DE NINGÚN MODO PUEDEN CONSIDERARSE TECNOLOGIA DE DOBLE USO Y MATERIAL DE DEFENSA.', 10, 75)
    doc.text('', 10, 100)
    doc.text('THE EXPORTER OF THE PRODUCTS COVERED BY THIS DOCUMENT (CUSTOMS AUTHORIZATION No. ES/20/0081/08) DECLARES THAT,', 10, 125)
    doc.text('EXCEPT WHERE OTHERWISE CLEARLY INDICATED, THESE PRODUCTS ARE OF EU PREFERENTIAL ORIGIN.', 10, 150)
    doc.text('', 10, 172)
    doc.text('HS CODE: 84669360', 10, 175)
    doc.text('INCOTERM: CIP, EL PASO', 10, 200)
    doc.text('', 10, 225)
    doc.text('NET WEIGHT: ' + sum + ' KG', 10, 250)
    doc.text('PACKING LIST: N424-0201 ' + cajas.length + ' BOXES', 10, 275)
    doc.text('DIMENSIONS: ACCORDING TO PACKING LIST ', 10, 300)
}