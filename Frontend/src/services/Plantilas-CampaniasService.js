import axios from "axios";

export default {
  getPlantillas() {
    return axios.get("/whatsapp-templates");
  },
  getPlantillasFromWhatsapp() {
    return axios.get("/whatsapp-templates-load-from-db");
  },
  create_template(formData) {
    return axios.post("/create-template", formData, {
      headers: { "Content-Type": "multipart/form-data" },
    });
  },
  delete_template(id) {
    return axios.delete(`/whatsapp-templates/${id}`);
  },
  update_template(id, formData) {
    return axios.post(`/whatsapp-templates/${id}/update`, formData, {
      headers: { "Content-Type": "multipart/form-data" },
    });
  },
  getCampaigns() {
    return axios.get("/campaigns");
  },
  getInfoCampaign(id) {
    return axios.get(`/campaigns/${id}`);
  },
  newCampaigns(data) {
    return axios.post("/campaigns", data);
  },
  sendTemplate(data) {
    return axios.post("/sendTemplateToContact", data);
  },
};
