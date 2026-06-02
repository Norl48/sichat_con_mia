import autoTable from 'jspdf-autotable'

/*
* Hoja pdf de los datos del envío
*/
export default (doc, envio, english) => {
    const headers = !english ? [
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
        envio.contactos_notify + '\n' + envio.telefonos_notify + '\n' + envio.emails_notify,
        envio.bill_number,
        envio.nombre_agente
    ]

    let data = values.map((item, index) => [headers[index], item])
    data = data.filter(item => item[1] !== undefined && item[1] !== null) // filtramos el valor opcional de agente aduanal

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
        startY: 20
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
        startY: 20,
        margin: { left: 500 }
    })
}