import { computed, ref } from "vue";
import { defineStore } from "pinia";
import axios from "axios";
import ContactosService from "@/services/ContactosService";
import { showErrorDialogTemprary, showSuccessDialog } from "@/Utils/Dialogs";
import UserStore from "./UserStore";
import ArticulosService from "@/services/Carrito/ArticulosService";
import { useChatStore } from "./ChatStore";
const userStore = UserStore();
const chatStore = useChatStore();
export const useArticulosStore = defineStore(
  "ArticulosStore",
  () => {
    // Variables
    const loading = ref(false);
    const articulos = ref([]);
    const switchBuscarPor = ref(false); // esta es la declaracion de porque se va ha buscar true = Nombre false = Clave
    const buscar = ref("");
    const draggingArticulo = ref(null); // articulo que se esta arrastrando hacia el chat

    const articulosSeleccionados = computed(() => {
      return articulos.value.filter((articulo) => articulo.selected);
    }, []);

    const buscarPor = computed(() => {
      if (switchBuscarPor.value == true) {
        return "Nombre";
      }
      return "Clave";
    });

    const buscarArticulo = async () => {
      try {
        const data = {
          buscar: buscar.value,
          buscarPor: buscarPor.value,
          almacen_id: 19,
        };

        const response = await ArticulosService.buscarArticulos(data);
        articulos.value = response.data.dataset.map((a) => {
          a.mostrar_imagen = true;
          return a;
        });
      } catch (error) {
        showErrorDialogTemprary(error);
      }
    };
    const toggleSelection = (index) => {
      if (!articulos.value[index].selected) {
        articulos.value[index].selected = true;
      } else {
        articulos.value[index].selected = false;
      }
    };

    const isSelected = (index) => {
      return articulos.value[index].selected || false;
    };

    const getTooltipText = (index) => {
      return isSelected(index)
        ? "Eliminar selección."
        : "Seleccionar articulo.";
    };
    const enviarArticulos = async () => {
      try {
        loading.value = true;
        if (articulosSeleccionados.value.length > 0) {
          const data = {
            articulos: articulosSeleccionados.value,
            phone: chatStore.contactoSeleccionado.phone,
          };
          console.log(data);

          const response = await ArticulosService.enviarArticulos(data);
          articulos.value = [];
          showSuccessDialog("Articulos enviados correctamente");
        }
      } catch (error) {
        showErrorDialogTemprary(error);
      } finally {
        loading.value = false;
      }
    };

    // Envia un solo articulo (usado por drag & drop hacia el chat). A diferencia
    // de enviarArticulos no limpia la lista, para poder arrastrar varios seguidos.
    const enviarArticulo = async (articulo) => {
      if (!articulo || !chatStore.contactoSeleccionado) return;
      try {
        loading.value = true;
        const data = {
          articulos: [articulo],
          phone: chatStore.contactoSeleccionado.phone,
        };
        await ArticulosService.enviarArticulos(data);
        showSuccessDialog("Articulo enviado correctamente");
      } catch (error) {
        showErrorDialogTemprary(error);
      } finally {
        loading.value = false;
      }
    };

    return {
      loading,
      articulos,
      articulosSeleccionados,
      buscar,
      buscarPor,
      switchBuscarPor,
      draggingArticulo,
      buscarArticulo,
      isSelected,
      getTooltipText,
      toggleSelection,
      enviarArticulos,
      enviarArticulo,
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
