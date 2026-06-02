import jsPDF from 'jspdf'
import FacturaDatasheet from './pdf/FacturaDatasheet'

/*
* Este es el archivo pdf de la factura, contiene solamente el datasheet de la misma
*/
export default async (articulos, cajas, envio, english) => {
    const doc = new jsPDF({
        unit: 'pt', // Unidad de medida (puntos)
        format: [1500, 1500] // Tamaño personalizado (ancho x alto)
    })    

    await FacturaDatasheet(doc, articulos, envio, cajas, english)
    
    return doc.output("arraybuffer")
}