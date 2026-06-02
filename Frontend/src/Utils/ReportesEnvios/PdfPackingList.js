import env from '@/env'
import jsPDF from 'jspdf'
import { urlToObject } from './Helpers'
import Boxes from './pdf/Boxes'
import Datasheet from './pdf/Datasheet'
import autoTable from 'jspdf-autotable'

/*
* Este es el archivo pdf del packinglist
*/
export default async (articulos, cajas, envio, english) => {
    const doc = new jsPDF({
        unit: 'pt', // Unidad de medida (puntos)
        format: [1500, 1500] // Tamaño personalizado (ancho x alto)
    })

    const header = await urlToObject(env.IMAGES_URL + 'header.png')
    doc.addImage('data:image/jpeg;base64,' + header, 'jpeg', 298, 0, 904, 143)

    const titles = [
        (!english) ? 'COMPAÑIA' : 'COMPANY',
        (!english) ? 'DIRECCION' : 'ADDRESS',
        (!english) ? 'FECHA' : 'DATE',
        (!english) ? 'CONTACTO' : 'CONTACT',
        (!english) ? 'TELEFONO' : 'PHONE',
        (!english) ? 'E-MAIL' : 'E-MAIL'
    ]

    const titles2 = [
        (!english) ? 'DIRECCION' : 'ADDRESS',
        (!english) ? 'FECHA' : 'DATE',
        (!english) ? 'CONTACTO' : 'CONTACT',
        (!english) ? 'TELEFONO' : 'PHONE',
        (!english) ? 'E-MAIL' : 'E-MAIL'
    ]

    const values1 = [envio.nombre_empresa, envio.direccion, Date(), envio.contactos, envio.telefonos, envio.emails]
    const values2 = [envio.direccion_envio, Date(), envio.contactos_notify, envio.telefonos_notify, envio.emails_notify]
    const data = values1.map((item, index) => [titles[index], item])
    const data2 = values2.map((item, index) => [titles2[index], item])

    autoTable(doc, {
        startY : 170, 
        head: [[{ content: 'DE', colSpan: 2, styles: { halign: 'center', fillColor: [174, 174, 174] } }]],
        headStyles: {
            fillColor: [231, 231, 231],
            textColor: [0, 0, 0]
        },
        body: data,
        styles: {
            cellWidth: 300
        }
    })

    autoTable(doc, {
        startY : 170,
        head: [[{ content: 'A', colSpan: 2, styles: { halign: 'center', fillColor: [174, 174, 174] } }]],
        headStyles: {
            fillColor: [231, 231, 231],
            textColor: [0, 0, 0]
        },
        body: data2,
        styles: {
            cellWidth: 300
        },
        margin: { left: 800 }
    })

    doc.addPage()
    Boxes(doc, cajas, english)
    doc.addPage()
    await Datasheet(doc, articulos, english)

    doc.addPage()

    let x = 10
    let y = 10;
    const legend = [
        "",
        "",
        "SUPPLIER: ETXETAR",
        "",
        "COUNTRY OF ORIGIN: SPAIN",
        "ETXETAR, S.A. TAX ID: A20029336",
        "INCOTERM: CIP, EL PASO",
        "DELIVER TO: SERVICIOS DE COMERCIO INTERNACIONAL-CHIHUAHUA",
        "C. UNIVERSIDAD AUTONOMA DE CHIHUAHUA #9909, COL. RESIDENCIAL UNIVERSIDAD, CHIHUAHUA, CHIH. CP 31125",
        "Saul Valles, 614-421-3221 logistics@scichihuahua.com",
        "SHIP TO:",
        "ETXE-TAR SERVICES SA DE CV",
        "CALLE RUDYARD KIPLING #11517",
        "COMPLEJO INDUSTRIAL CHIHUAHUA",
        "31136-CHIHUAHUA, CHIHUAHUA, MEXICO",
        "",
        "THE EXPORTER OF THE PRODUCTS COVERED BY THIS DOCUMENT (CUSTOMS AUTHORIZATION No. ES/20/0081/08)",
        "DECLARES THAT, EXCEPT WHERE OTHERWISE CLEARLY INDICATED, THESE PRODUCTS ARE OF EU PREFERENTIAL ORIGIN.",
        "",
        "CERTIFICAMOS QUE ESTE MATERIAL ES DE ORIGEN Y FABRICACIÓN CE.",
        "",
        "POR LA PRESENTE Y DE ACUERDO AL REAL DECRETO 2061/2008,",
        "",
        "EN DESARROLLO DE LA LEY 53/2007, Y DEL REGLAMENTO (CE Nº 428/2009), RD 679/2014.",
        "ASI COMO AL REGLAMENTO (UE) 2021/821 DEL PARLAMENTE EUROPEO Y DEL CONSEJO DE 20/5/2021. (BOE 26-08-2014)",
        "MANIFESTAMOS QUE LAS MERCANCIAS AMPARADAS EN LA PRESENTE FACTURA, SON PRODUCTOS QUE DE NINGÚN MODO",
        "PUEDEN CONSIDERARSE TECNOLOGIA DE DOBLE USO.",
        "",
        "Enviado por/Shipment: CIP ETXE-TAR S.A.",
        "",
        "ETXE-TAR S.A., se acoge a la excepción contemplada en el punto 1 de la disposición adicional primera de la Ley 11/1997,",
        "por lo que le comunica que los envases o residuos de envases del producto entregados por ETXE-TAR S.A. deben ser gestionados",
        "por el poseedor final de los envases o residuos de envases (artículo 18.1 del Real Decreto 782/1998).",
        "",
        "According to the Spanish law 11/1997 we inform you that the packaging or packaging waste supplied by ETXE-TAR S.A.",
        "must be managed by the final holder (article 18.1 Spanish Royal Decree 782/1998)."
    ]

    legend.forEach((item) => {
        doc.text(item, x, y)
        y = y + 20
    })


    return doc.output("arraybuffer")
}