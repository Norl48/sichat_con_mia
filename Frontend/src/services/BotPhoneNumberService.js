import axios from 'axios';

const BASE = '/admin/bot-phone-numbers';

export default {
    list() {
        return axios.get(BASE);
    },
    create(data) {
        return axios.post(BASE, data);
    },
    update(id, data) {
        return axios.put(`${BASE}/${id}`, data);
    },
    delete(id) {
        return axios.delete(`${BASE}/${id}`);
    },
    test(id) {
        return axios.post(`${BASE}/${id}/test`);
    },
};
