import { fileToBase64 } from "../Helpers"

/*
* Esta función convierte un recurso fetch a base64
*/
export const urlToObject = async (image) => {
    const response = await fetch(image)
    const blob = await response.blob()
    const file = new File([blob], 'image.jpg', { type: blob.type })

    return fileToBase64(file)
}

/*
* Esta función convierte un recurso fetch a un buffer de bytes
*/
export const urlToBuffer = async (file) => {
    const response = await fetch(file)
    const arrayBuffer = await response.arrayBuffer()

    return arrayBuffer
}