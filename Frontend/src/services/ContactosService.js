import axios from "axios";

export default {
  getAll(page = 1, search) {
    return axios.get(`/contacts?page=${page}&per_page=10&search=${search}`);
  },
  getAllChat(page = 1, channel = 'all', botPhoneId = 'all') {
    return axios.get(`/contacts/chat?page=${page}&channel=${channel}&bot_phone_id=${botPhoneId}`);
  },
  getAllReportes() {
    return axios.get(`/contacts/reportes`);
  },
  getByConsultor(consultor) {
    return axios.post("/consultores/contactos", consultor);
  },
  getContact(id) {
    return axios.get(`/contacts/${id}`);
  },
  create(data) {
    return axios.post("/contacts", data);
  },
  edit(id, data) {
    return axios.put(`/contacts/${id}`, data);
  },
  delete(id) {
    return axios.delete(`/contacts/${id}`);
  },
  getMensajesConversacion(data) {
    return axios.post("/conversaciones/mensajes-activos", data);
  },
  enviarMensaje(data) {
    return axios.post("/send-message", data);
  },
  enviarAudio(data) {
    return axios.post("/send-audio", data);
  },
  enviarImagen(data) {
    return axios.post("/send-imagen", data);
  },
  iniciarConversacion(data) {
    return axios.post("/conversaciones/iniciar", data);
  },
  finalizarConversacion(data) {
    return axios.post("/conversaciones/terminar", data);
  },
  enviarUbicacion(data) {
    return axios.post("/send-location", data);
  },
  enviarDocumento(data) {
    return axios.post("/send-document", data);
  },
  mensajesPendientes() {
    return axios.get("/mensajes-no-leidos");
  },
  importContacts(formData) {
    return axios.post("/contacts/import", formData);
  },
  excelEjemplo() {
    return axios.get("/download-excel-example", {
      responseType: "blob",
    });
  },
  async downloadExcelWithErrors(payload) {
    return await axios.post("download-errors-pdf", payload, {
      responseType: "blob",
    });
  },
};
