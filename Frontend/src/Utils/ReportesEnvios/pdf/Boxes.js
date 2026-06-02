import autoTable from 'jspdf-autotable'

/*
* Hoja pdf de las cajas
*/
export default (doc, cajas, english) => {
    let headers = []

    if (!english) headers = ['TIPO DE BULTO', 'DESCRIPCION', 'NO. DE BULTOS', 'MEDIDAS DEL BULTO', 'PESO DEL BULTO (KG)', 'TOTAL (KG)']
    else headers = ['Box type', 'Description', 'Number of Boxes', 'Box dimensions (M)', 'Box Weight (KG)', 'Total (KG)']

    let data = cajas.map(item => [item.tipo_bulto, item.descripcion_bulto, item.no_bultos, item.medidas_bulto, item.peso_bulto, item.no_bultos * item.peso_bulto])
    let sum = 0
    data.forEach(item => sum += item[5])
    data.push(['', '', '', '', '', sum]) // fila con la suma total de kg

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
}