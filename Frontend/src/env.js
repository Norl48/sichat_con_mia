// ============================================================
//  Configuración del frontend.
//
//  En PRODUCCIÓN se lee desde `Frontend/.env.production`:
//     VITE_BASE_URL=https://api.tu-dominio.com/
//
//  En DESARROLLO basta con copiar `.env.example` a `.env` y dejarlo apuntando
//  al backend local (por defecto http://127.0.0.1:8000/).
//
//  Si VITE_BASE_URL falta en build de producción, Vite aborta (vite.config.js).
// ============================================================

const BASE_URL = import.meta.env.VITE_BASE_URL || 'http://127.0.0.1:8000/'

export default Object.freeze({
  // true = agente de ventas (se conecta con Microsip); false = agente de soporte.
  AGENTE_DE_VENTAS: true,

  API_URL: BASE_URL + 'api',
  IMAGES_URL: BASE_URL + 'images/',
  PDFs_URL: BASE_URL + 'PDFs/',
  document: BASE_URL + 'documentsWhatsapp/',
  base_url: BASE_URL,
  video_url: BASE_URL + 'videosWhatsapp/',
  audio_url: BASE_URL + 'audiosWhatsapp/',
  articulosUrl: BASE_URL + 'imagenesArticulos/',
  imgWhatsapp_url: BASE_URL + 'imagesWhatsapp/',
})
