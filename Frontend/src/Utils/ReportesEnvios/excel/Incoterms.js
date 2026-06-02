import env from "@/env"
import { urlToObject } from "../Helpers"

/*
* Hoja excel de los incoterms
*/
export default async (workbook, incotermsWorksheet, incoterms) => {
    const promises = []

    let count = 0
    let x = 0
    let y = 0

    incoterms = [incoterms]

    incoterms.forEach(incoterm => {
        const promise = urlToObject(env.IMAGES_URL + 'incoterms/' + incoterm.imagen).then((file) => {
            const imageId2 = workbook.addImage({
                base64: file,
                extension: 'png',
            });

            incotermsWorksheet.addImage(imageId2, {
                tl: { col: x, row: y },
                ext: { width: 450, height: 350 }
            });

            count++
            x += 7
            if (count === 3) {
                x = 0
                y += 17
            }
        })

        promises.push(promise);
    })

    await Promise.all(promises)
}