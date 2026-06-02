import jsPDF from 'jspdf'
import Boxes from './pdf/Boxes'
import Datasheet from './pdf/Datasheet'
import Shipment from './pdf/Shipment'

/*
* Este es el archivo pdf del envío, contiene el datasheet, las cajas
* y el shipment info
*/
export default async (articulos, cajas, envio, english) => {
    const doc = new jsPDF({
        unit: 'pt', // Unidad de medida (puntos)
        format: [1500, 1500] // Tamaño personalizado (ancho x alto)
    })

    await Datasheet(doc, articulos, english)
    doc.addPage()
    Boxes(doc, cajas, english)
    doc.addPage()
    Shipment(doc, envio, english)    

    return doc.output("arraybuffer")
}