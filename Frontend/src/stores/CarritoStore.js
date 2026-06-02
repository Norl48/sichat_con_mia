import { computed, ref } from "vue";
import { defineStore } from "pinia";
import axios from "axios";
import ContactosService from "@/services/ContactosService";
import { showErrorDialogTemprary } from "@/Utils/Dialogs";
import UserStore from "./UserStore";
const userStore = UserStore();

export const useCarritoStore = defineStore(
  "CarritoStore",
  () => {
    // Variables
    const articulos = ref([]);

    return {
      articulos
    };
  }
  // {
  //   persist: {
  //     key: "chat-store",
  //     storage: localStorage,
  //     paths: [],
  //   },
  // }
);
