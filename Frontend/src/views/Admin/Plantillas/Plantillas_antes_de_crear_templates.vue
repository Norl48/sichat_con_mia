<script setup>
import { ref } from 'vue'
import { showErrorDialogTemprary } from '@/Utils/Dialogs.js'
import PlantillasService from '@/services/Plantilas-CampaniasService'
import UserStore from '@/stores/UserStore'; 
import { anchoPantalla, tamañoTitulos } from '@/Utils/Helpers';


const userStore = UserStore(); 

const headers = [
    { title: 'Nombre', key: 'name', align: 'center' },
    { title: 'Categoria', key: 'category', align: 'center' },
    { title: 'Idioma', key: 'language', align: 'center' },
    { title: 'Acciones', key: 'acciones', align: 'center' },
]

const dialog = ref(false)
const selectedTemplate = ref(null) // Plantilla seleccionada para el preview
const plantillas = ref([])
const loading = ref(false)
const search = ref('') // Campo de búsqueda
const imagePreview = ref(null) // Imagen seleccionada para la vista previa

const fetchPlantillas = async () => {
    loading.value = true;

    try {
        const response = await PlantillasService.getPlantillasFromWhatsapp();
        loadPlantillas()
    } catch (e) {
        showErrorDialogTemprary(e);
    } finally {
        loading.value = false;
    }
};

const loadPlantillas = async () => {
    loading.value = true;

    try {
        const response = await PlantillasService.getPlantillas();

        if (response.data && response.data.dataset) {
            console.log(response);
            plantillas.value = response.data.dataset.data.map(item => ({
                name: item.name,
                category: item.category || 'N/A',
                language: item.language || 'N/A',
                components: item.components || [], // Los componentes del mensaje para mostrar el preview
            }));
        } else {
            showErrorDialogTemprary("No se encontraron plantillas");
        }
    } catch (e) {
        showErrorDialogTemprary(e);
    } finally {
        loading.value = false;
    }
};

const previewTemplate = (template) => {
    selectedTemplate.value = template
    dialog.value = true // Abre el diálogo
}

const handleImageUpload = (event) => {
    const selectedFile = event.target.files[0]
    if (selectedFile) {
        const reader = new FileReader()
        reader.onload = () => {
            imagePreview.value = reader.result
        }
        reader.readAsDataURL(selectedFile)
    }
}

// Cargar plantillas al montar el componente
loadPlantillas()

const getSearchValue = (object, string) => {
    const parts = string.split('.')
    let value = object
    for (let part of parts) {
        if (!value) return undefined
        value = value[part]
    }
    return value
}

</script>

<template>
    <div class="mx-4">
        <v-card elevation="12" rounded="xl" class="bg-primary mt-6">
            <v-card-title class="d-flex align-center justify-center text-h5 mt-4">
                <div>Plantillas</div>
                <div class="ms-4 mb-1">
                    <v-icon>mdi-file-document-outline</v-icon>
                </div>
            </v-card-title>
            <v-card-text>
                <v-data-table :items="plantillas" :search="search" :loading="loading" :headers="headers"
                    class="bg-primary" :items-per-page="10" :items-per-page-options="[10, 25, 50]" :mobile="$vuetify.display.mobile">
                    
                    <template v-slot:top>
                        <v-toolbar flat class="bg-transparent mt-4">
                            <div class="pb-3 px-2 ">
                                <v-btn   v-if="anchoPantalla() < 725" @click="fetchPlantillas" elevation="8" class="bg-sidevOscuro me-n12 ">
                                    <v-icon><i class="bi bi-arrow-clockwise me-2"></i></v-icon>
                                    Cargar plantillas
                                </v-btn>
                                <v-btn  v-else @click="fetchPlantillas" elevation="8" class="bg-sidevOscuro ms-2">
                                    <v-icon><i class=" ms-2 bi bi-arrow-clockwise me-2"></i></v-icon>
                                    Cargar plantillas desde whatsapp
                                </v-btn>
                            </div>
                            <v-spacer v-if="!$vuetify.display.mobile"></v-spacer>
                            <v-toolbar-title>
                                <v-autocomplete :class="anchoPantalla() > 725 ? '' : ' me-n16'" label="Buscar" :items="plantillas.map(item => getSearchValue(item, 'name'))"
                                    v-model="search" hide-no-data solo-inverted dense clearable></v-autocomplete>
                            </v-toolbar-title>
                        </v-toolbar>
                    </template>

                    <template v-slot:loading>
                        <v-skeleton-loader type="table-row@5" class="bg-primary"></v-skeleton-loader>
                    </template>

                    <template v-slot:no-data>
                        <p class="mt-6 mb-4">No se encontraron datos</p>
                    </template>

                    <template v-slot:item.acciones="{ item }">
                        <v-btn flat icon class="my-1 bg-transparent" @click="previewTemplate(item)">
                            <v-icon>mdi-eye</v-icon>
                        </v-btn>
                    </template>
                </v-data-table>
            </v-card-text>
        </v-card>

        <v-dialog v-model="dialog" max-width="500px">
            <v-card class="bg-primary" rounded="xl">
                <v-card-title class="text-h5 text-center">Preview</v-card-title>
                <v-card-text class="body">
                    <v-col :class="userStore.modo == 1 ? 'bg-whatsapp' : 'bg-whatsapp-dark'">
                        <div v-for="(component, index) in selectedTemplate.components" :key="index" class="mb-4">
                            <div v-if="component.type == 'HEADER' && component.format == 'DOCUMENT'">
                                <v-img :src="'/wpbox/imagenDocumento.jpeg'" width="100%" height="200" frameborder="0"></v-img>
                            </div>

                            <div v-if="component.type == 'HEADER' && component.format == 'IMAGE'">
                                <v-img :src="'/wpbox/imagenEjemplo.jpeg'" class="card-img-top" alt="Imagen cargada" width="100%" />
                            </div>

                            <div v-if="component.type == 'HEADER' && component.format == 'TEXT'">
                                <h4 class="card-title mb-2">{{ component.text }}</h4>
                            </div>

                            <div v-if="component.type == 'BODY'">
                                <p class="card-text">{{ component.text }}</p>
                            </div>

                            <div v-if="component.type == 'FOOTER'">
                                <p class="card-text">{{ component.text }}</p>
                            </div>
                        </div>
                    </v-col>
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn text @click="dialog = false">Cerrar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>

.preview-container {
    border-radius: 10px;
    padding: 15px;
    max-width: 350px;
    margin: 0 auto;
    background-size: cover;
}

.card-img-top {
    width: 100%;
    height: auto;
    border-radius: 10px 10px 0 0;
}

.card-body {
    padding: 10px;
}

.card-title {
    font-weight: bold;
    font-size: 1.2rem;
    margin-bottom: 10px;
}

.card-text {
    font-size: 1rem;
    color: #4a4a4a;
    margin-bottom: 15px;
}

.text-xs {
    font-size: 0.8rem;
    color: #7a7a7a;
}
.bg-whatsapp {
  background: url("https://i.ibb.co/JFTdbBs/Default-Whats-App-background-for-people-who-lost-it-Requested-by-u-Marvin-der-kuhle.jpg");
  background-size: cover;
}

.bg-whatsapp-dark {
  background: url("https://i.pinimg.com/236x/0a/75/5a/0a755a111030c39fca13d9fa38931f20.jpg?nii=t");
}
</style>
