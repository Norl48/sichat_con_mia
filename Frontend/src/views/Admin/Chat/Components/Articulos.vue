<template>
  <aside v-if="chatStore.viewCarrito && chatStore.contactoSeleccionado" class="chat-card chat-articulos">
    <header class="chat-articulos-header">
      <h2>
        <v-icon size="18" color="sibot" class="me-1">mdi-package-variant-closed</v-icon>
        Artículos
      </h2>
      <div class="d-flex" style="gap: 4px;">
        <button
          type="button"
          class="chat-composer-iconbtn"
          v-tooltip="!articulosStore.switchBuscarPor ? 'Buscar por nombre' : 'Buscar por clave'"
          @click="articulosStore.switchBuscarPor = !articulosStore.switchBuscarPor"
          aria-label="Cambiar modo de búsqueda"
        >
          <v-icon size="18">{{ articulosStore.switchBuscarPor ? 'mdi-text-box-search-outline' : 'mdi-numeric' }}</v-icon>
        </button>
      </div>
    </header>

    <div class="chat-articulos-search">
      <v-text-field
        v-model="articulosStore.buscar"
        :placeholder="articulosStore.switchBuscarPor ? 'Clave del artículo…' : 'Nombre del artículo…'"
        prepend-inner-icon="mdi-magnify"
        variant="outlined"
        density="compact"
        hide-details
        rounded="lg"
        clearable
        @keyup.enter="articulosStore.buscarArticulo"
      />
      <button
        type="button"
        class="chat-composer-iconbtn"
        @click="articulosStore.buscarArticulo"
        aria-label="Buscar"
      >
        <v-icon>mdi-arrow-right</v-icon>
      </button>
    </div>

    <div class="chat-articulos-grid">
      <article
        v-for="(articulo, i) in articulosStore.articulos"
        :key="i"
        class="chat-articulo-card"
        :class="{ 'is-selected': articulosStore.isSelected(i) }"
        draggable="true"
        @click="articulosStore.toggleSelection(i)"
        @dragstart="onDragStart($event, articulo)"
        @dragend="onDragEnd"
      >
        <div class="chat-articulo-image">
          <v-img
            v-if="articulo.mostrar_imagen"
            :src="env.articulosUrl + articulo.CLAVE_ARTICULO + '.png'"
            cover
            height="100%"
            style="background:#f3f4f6"
            @error="ponerImagenDefecto(articulo)"
          />
          <div v-else class="chat-articulo-image-placeholder">
            <img src="/logo_sichat.png" alt="Sin imagen" />
          </div>
          <v-btn
            class="chat-articulo-add"
            icon="mdi-cart-plus"
            size="small"
            color="sibot"
            elevation="2"
            v-tooltip="'Agregar al carrito'"
            @click.stop="carritoTemporal.agregar(articulo)"
          />
        </div>
        <div class="chat-articulo-body">
          <div class="chat-articulo-name">{{ articulo.NOMBRE }}</div>
          <div class="chat-articulo-data">
            <div>
              <span class="chat-articulo-data-label">Precio</span>
              <span class="chat-articulo-data-value">{{ formatearPrecio(articulo.PRECIO_IMPUESTO) }}</span>
            </div>
            <div>
              <span class="chat-articulo-data-label">Existencias</span>
              <span class="chat-articulo-data-value">{{ Math.ceil(articulo.EXISTENCIAS * 100) / 100 }}</span>
            </div>
          </div>
        </div>
      </article>

      <div v-if="!articulosStore.articulos.length" class="empty-state" style="grid-column: 1 / -1; padding: var(--space-8);">
        <v-icon size="32" color="surface-variant">mdi-package-variant</v-icon>
        <span>Busca un artículo por nombre o clave.</span>
      </div>
    </div>

    <section v-if="carritoTemporal.items.length" class="chat-carrito-panel">
      <header class="chat-carrito-header">
        <span><v-icon size="16" class="me-1">mdi-cart</v-icon> Carrito ({{ carritoTemporal.count }})</span>
        <div class="d-flex align-center" style="gap: 4px;">
          <v-btn size="x-small" variant="text" color="sibot" @click="verCarritoCompleto = true">
            <v-icon start size="14">mdi-arrow-expand</v-icon>
            Ver completo
          </v-btn>
          <v-btn size="x-small" variant="text" color="error" @click="carritoTemporal.vaciar">Vaciar</v-btn>
        </div>
      </header>

      <div class="chat-carrito-items">
        <div v-for="it in carritoTemporal.items" :key="it.articulo_id" class="chat-carrito-item">
          <div class="chat-carrito-item-name">{{ it.nombre }}</div>
          <div class="chat-carrito-item-controls">
            <v-text-field
              :model-value="it.cantidad"
              type="number"
              min="1"
              density="compact"
              variant="outlined"
              hide-details
              style="max-width: 80px"
              @update:model-value="carritoTemporal.setCantidad(it.articulo_id, $event)"
            />
            <span class="chat-carrito-item-precio">${{ (it.precio * it.cantidad).toFixed(2) }}</span>
            <v-btn icon="mdi-close" size="x-small" variant="text" @click="carritoTemporal.quitar(it.articulo_id)" />
          </div>
        </div>
      </div>

      <div class="chat-carrito-envio">
        <span>Envío</span>
        <v-text-field
          :model-value="carritoTemporal.envio"
          @update:model-value="carritoTemporal.envio = Number($event) || 0"
          type="number"
          min="0"
          prefix="$"
          density="compact"
          variant="outlined"
          hide-details
          style="max-width: 110px"
        />
      </div>

      <div class="chat-carrito-total">Total: ${{ carritoTemporal.total.toFixed(2) }}</div>

      <v-switch
        v-model="carritoTemporal.conPago"
        label="Enviar con link de pago"
        color="sibot"
        density="compact"
        hide-details
        inset
      />

      <v-btn
        class="sichat-primary-action"
        block
        rounded="lg"
        elevation="0"
        :loading="carritoTemporal.loading"
        @click="carritoTemporal.enviarCarrito"
      >
        <v-icon start>mdi-send-outline</v-icon>
        Enviar carrito al cliente
      </v-btn>
    </section>

    <v-dialog v-model="verCarritoCompleto" max-width="560" scrollable>
      <v-card rounded="lg">
        <v-card-title class="d-flex align-center justify-space-between">
          <span><v-icon size="20" color="sibot" class="me-1">mdi-cart</v-icon> Carrito ({{ carritoTemporal.count }})</span>
          <v-btn icon="mdi-close" size="small" variant="text" @click="verCarritoCompleto = false" />
        </v-card-title>

        <v-card-text class="chat-carrito-dialog-body">
          <div v-for="it in carritoTemporal.items" :key="it.articulo_id" class="chat-carrito-item">
            <div class="chat-carrito-item-name">{{ it.nombre }}</div>
            <div class="chat-carrito-item-controls">
              <v-text-field
                :model-value="it.cantidad"
                type="number"
                min="1"
                density="compact"
                variant="outlined"
                hide-details
                style="max-width: 90px"
                @update:model-value="carritoTemporal.setCantidad(it.articulo_id, $event)"
              />
              <span class="chat-carrito-item-precio">${{ (it.precio * it.cantidad).toFixed(2) }}</span>
              <v-btn icon="mdi-close" size="x-small" variant="text" @click="carritoTemporal.quitar(it.articulo_id)" />
            </div>
          </div>

          <div v-if="!carritoTemporal.items.length" class="empty-state" style="padding: var(--space-8);">
            <v-icon size="32" color="surface-variant">mdi-cart-off</v-icon>
            <span>El carrito está vacío.</span>
          </div>
        </v-card-text>

        <v-divider />

        <v-card-actions class="d-flex flex-column align-stretch" style="gap: var(--space-2); padding: var(--space-4);">
          <div class="chat-carrito-envio">
            <span>Envío</span>
            <v-text-field
              :model-value="carritoTemporal.envio"
              @update:model-value="carritoTemporal.envio = Number($event) || 0"
              type="number"
              min="0"
              prefix="$"
              density="compact"
              variant="outlined"
              hide-details
              style="max-width: 130px"
            />
          </div>
          <div class="chat-carrito-total">Total: ${{ carritoTemporal.total.toFixed(2) }}</div>
          <v-switch
            v-model="carritoTemporal.conPago"
            label="Enviar con link de pago"
            color="sibot"
            density="compact"
            hide-details
            inset
          />
          <v-btn
            class="sichat-primary-action"
            block
            rounded="lg"
            elevation="0"
            :loading="carritoTemporal.loading"
            :disabled="!carritoTemporal.items.length"
            @click="enviarCarritoDesdeDialogo"
          >
            <v-icon start>mdi-send-outline</v-icon>
            Enviar carrito al cliente
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <footer v-if="articulosStore.articulosSeleccionados.length > 0" class="chat-articulos-footer">
      <v-btn
        class="sichat-primary-action flex-grow-1"
        rounded="lg"
        elevation="0"
        :loading="articulosStore.loading"
        :disabled="articulosStore.loading"
        @click="articulosStore.enviarArticulos"
      >
        <v-icon start>mdi-send-outline</v-icon>
        Enviar
        <v-chip size="x-small" class="ms-2" color="white" variant="elevated">{{ articulosStore.articulosSeleccionados.length }}</v-chip>
      </v-btn>
    </footer>
  </aside>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useChatStore } from '@/stores/ChatStore';
import { useArticulosStore } from '@/stores/ArticulosStore';
import { useCarritoTemporalStore } from '@/stores/CarritoTemporalStore';
import env from '@/env';

const chatStore = useChatStore();
const articulosStore = useArticulosStore();
const carritoTemporal = useCarritoTemporalStore();

// Dialogo "Ver completo": muestra el carrito entero cuando el mini panel queda
// corto. Comparte el mismo store, asi que editar aqui o alla es lo mismo.
const verCarritoCompleto = ref(false);

async function enviarCarritoDesdeDialogo() {
  await carritoTemporal.enviarCarrito()
  if (!carritoTemporal.items.length) verCarritoCompleto.value = false
}

const formatearPrecio = (valor, moneda = 'MXN', locale = 'es-MX') => {
  return new Intl.NumberFormat(locale, {
    style: 'currency',
    currency: moneda,
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  }).format(valor);
};

function ponerImagenDefecto(a) {
  a.mostrar_imagen = false
}

// Drag & drop hacia el chat. El articulo viaja en el dataTransfer (vive durante
// todo el arrastre y no depende del orden drop/dragend, que varia por navegador
// y vaciaba el estado antes de enviar). El tipo custom permite a la zona de drop
// distinguir este arrastre de otros (p. ej. pegar imagenes).
function onDragStart(event, articulo) {
  articulosStore.draggingArticulo = articulo
  event.dataTransfer.effectAllowed = 'copy'
  event.dataTransfer.setData('application/x-articulo', JSON.stringify(articulo))
  event.dataTransfer.setData('text/plain', articulo.NOMBRE || '')
}

function onDragEnd() {
  articulosStore.draggingArticulo = null
}


</script>

<style scoped>
@import './../Styles/chat-styles.css';

/* Las filas del grid se ajustan a su contenido (no se estiran para llenar el
   panel). Sin esto, con pocas cards la fila ocupaba todo el alto disponible y
   las cards salian larguisimas con un hueco enorme en medio. */
.chat-articulos-grid {
  align-content: start;
}

/* Cards homogeneas: flex-column para que imagen y body se distribuyan bien.
   height:100% asegura que en un grid de 2 columnas ambas celdas de la fila
   igualen la altura de la más alta (align-items:stretch por defecto). */
.chat-articulo-card {
  cursor: grab;
  display: flex;
  flex-direction: column;
  height: 100%;
  overflow: hidden;
  position: relative;
}

/* Boton de agregar al carrito anclado sobre la imagen de cada card. click.stop
   evita que dispare la seleccion de la card. */
.chat-articulo-add {
  position: absolute;
  right: var(--space-2);
  top: var(--space-2);
  z-index: 2;
}

.chat-articulo-card:active {
  cursor: grabbing;
}

/* Las imagenes no deben iniciar su propio arrastre nativo: el drag tiene que
   salir siempre de la card. Sin esto, arrastrar desde la imagen disparaba el
   drag nativo del navegador (ghost pesado y lento) y dejaba el estado de
   arrastre trabado tras el primer envio, bloqueando el segundo. pointer-events
   pasa el mousedown a la card; el click de seleccion sigue funcionando. */
.chat-articulo-image :deep(img),
.chat-articulo-image-placeholder img {
  -webkit-user-drag: none;
  pointer-events: none;
  user-select: none;
}

/* Área de imagen: altura fija para que todas las cards sean homogéneas.
   flex-shrink:0 evita que se comprima cuando el body crece. */
.chat-articulo-image {
  background: #f3f4f6;
  flex-shrink: 0;
  height: 110px;
  overflow: hidden;
  position: relative;
}

/* Body ocupa el espacio restante y distribuye nombre + datos verticalmente. */
.chat-articulo-body {
  display: flex;
  flex: 1;
  flex-direction: column;
  justify-content: space-between;
}

.chat-articulo-data {
  margin-top: var(--space-2);
}

/* Placeholder cuando no hay imagen: logo Sichat centrado con fondo suave. */
.chat-articulo-image-placeholder {
  align-items: center;
  background: #f3f4f6;
  display: flex;
  height: 100%;
  justify-content: center;
  padding: var(--space-4);
}

.chat-articulo-image-placeholder img {
  max-height: 65%;
  max-width: 65%;
  object-fit: contain;
  opacity: 0.3;
}

/* Mini panel del carrito que el vendedor arma antes de enviarlo al cliente.
   Vive entre el grid y el footer; reutiliza las variables de espaciado y radio
   del resto del panel para mantener la estetica. */
.chat-carrito-panel {
  border-top: 1px solid var(--border-subtle, rgba(0, 0, 0, 0.08));
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  padding: var(--space-4);
}

.chat-carrito-header {
  align-items: center;
  display: flex;
  font-weight: 600;
  justify-content: space-between;
}

/* Lista de items con scroll propio: evita que el panel crezca sin limite y
   empuje el footer fuera de vista cuando hay muchos articulos. */
.chat-carrito-items {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  max-height: 220px;
  overflow-y: auto;
}

.chat-carrito-item {
  align-items: center;
  display: flex;
  gap: var(--space-2);
  justify-content: space-between;
}

/* En el dialogo "Ver completo" la lista usa el alto del viewport disponible
   (v-dialog scrollable ya recorta), con un tope para no ocupar toda la pantalla. */
.chat-carrito-dialog-body {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  max-height: 60vh;
}

.chat-carrito-item-name {
  flex: 1;
  font-size: 0.85rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.chat-carrito-item-controls {
  align-items: center;
  display: flex;
  gap: var(--space-2);
}

.chat-carrito-item-precio {
  font-weight: 600;
  min-width: 64px;
  text-align: right;
}

.chat-carrito-envio {
  align-items: center;
  display: flex;
  gap: var(--space-2);
  justify-content: space-between;
}

.chat-carrito-total {
  font-weight: 700;
  text-align: right;
}
</style>
