import ContactosService from '@/services/ContactosService';
import { showErrorDialogTemprary } from '@/Utils/Dialogs';
import { nextTick, ref } from 'vue'

export function useLocation() {
    const linkUbicacion = ref(''); // Link para ubicaciones
    const tipoUbicacion = ref(''); // Tipo de ubicación

    const sendLocationMessage = async (loadMensajes, contactos, scrollToBottom, contactoSeleccionado) => {
        if (!navigator.geolocation) {
            showErrorDialogTemprary("La geolocalización no está soportada en este navegador.");
            return;
        }
    
        const options = {
            enableHighAccuracy: true,
            timeout: 10000,
            maximumAge: 0
        };
    
        navigator.geolocation.getCurrentPosition(
            async (position) => {
                const { latitude, longitude } = position.coords;
                console.log('latitude',position.coords.latitude);
                console.log('longitude',position.coords.longitude);
    
                const payload = {
                    phone: contactoSeleccionado.phone,
                    latitude,
                    longitude,
                    name: "Mi ubicación actual",
                    address: `https://www.google.com/maps?q=${latitude},${longitude}`
                };
    
                try {
                    const response = await ContactosService.enviarUbicacion(payload);
    
                    if (response.status === 200) {
                        loadMensajes(contactos);
                        await nextTick();
                        scrollToBottom();
                    } else {
                        showErrorDialogTemprary("Error al enviar la ubicación.");
                    }
                } catch (e) {
                    showErrorDialogTemprary("Error al intentar enviar la ubicación: " + e.message);
                }
            },
            (error) => {
                const errorMessage = {
                    1: "Permiso denegado para acceder a la ubicación.",
                    2: "La ubicación no está disponible.",
                    3: "El tiempo de espera para obtener la ubicación ha expirado."
                };
                showErrorDialogTemprary("No se pudo acceder a la ubicación: " + errorMessage[error.code] || error.message);
            },
            options
        );
    };
    
    
    
   
    const extractCoordinatesFromGoogleMapsLink = (link) => {
        // Expresión regular para obtener las últimas coordenadas en formato !3d<latitude>!4d<longitude>
        let regex = /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/g;
        let match;
        let lastMatch = null;
    
        // Usamos un bucle para capturar la última coincidencia
        while ((match = regex.exec(link)) !== null) {
            lastMatch = match;  // Guarda la última coincidencia encontrada
        }
    
        if (lastMatch) {
            const latitude = parseFloat(lastMatch[1]);
            const longitude = parseFloat(lastMatch[2]);
            return { latitude, longitude };
        }
    
        // Si no hay coincidencias, mostrar error
        showErrorDialogTemprary("Enlace de Google Maps inválido.");
        return null;
    };
    

    const expandShortUrl = async (shortUrl) => {
        try {
            const response = await fetch(shortUrl, {
                method: "HEAD",
                redirect: "follow",
            });
            const longUrl = response.url;
            return extractCoordinatesFromGoogleMapsLink(longUrl); 
        } catch (error) {
            showErrorDialogTemprary("No se pudo expandir el enlace abreviado: " + error.message);
            return null;
        }
    };

    // Función para enviar ubicación desde enlace de Google Maps
    const sendLocationFromLink = async (scrollToBottom, contactoSeleccionado, messages) => {
        const location = extractCoordinatesFromGoogleMapsLink(linkUbicacion.value);

        if (location) {
            const payload = {
                phone: contactoSeleccionado.phone,
                latitude: location.latitude,
                longitude: location.longitude,
                name: '',
                address: "Dirección",
            };
            try {
                const response = await ContactosService.enviarUbicacion(payload); 
                tipoUbicacion.value = '';
                linkUbicacion.value = ''

                if (response.status === 200) {
                    messages.push({
                        phone: contactoSeleccionado.phone,
                        header_location: {
                            name: payload.name,
                            address: payload.address,
                            latitude: payload.latitude,
                            longitude: payload.longitude,
                        },
                        created_at: new Date().toISOString(),
                        is_message_by_contact: false,
                    });

                    // await nextTick(); 
                    // scrollToBottom(); 
                } else {
                    showErrorDialogTemprary("Error al enviar la ubicación."); // Mostrar error
                }
            } catch (e) {
                showErrorDialogTemprary(e); // Mostrar error
            }
        }
    };


    return {
        linkUbicacion,
        tipoUbicacion,
        sendLocationMessage,
        extractCoordinatesFromGoogleMapsLink,
        expandShortUrl,
        sendLocationFromLink
    }
}