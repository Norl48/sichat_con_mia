import { createApp, h } from 'vue'
import WebChatWidget from './WebChatWidget.vue'
import widgetCss from './widget.css?inline'

(function () {
    const currentScript = document.currentScript || document.querySelector('script[src*="widget.js"]')

    if (!currentScript) {
        console.error('[Sichat WebChat] No se pudo detectar el script tag')
        return
    }

    const scriptUrl = new URL(currentScript.src)
    const baseUrl = scriptUrl.origin
    const companySlug = scriptUrl.searchParams.get('company')
    const mode = scriptUrl.searchParams.get('mode') === 'dedicated' ? 'dedicated' : 'embedded'

    if (!companySlug) {
        console.error('[Sichat WebChat] Falta param ?company=<slug> en el src del script')
        return
    }

    if (window.__sichatWidgetMounted) {
        console.warn('[Sichat WebChat] Widget ya montado, ignorando segundo intento')
        return
    }
    window.__sichatWidgetMounted = true

    const host = document.createElement('div')
    host.id = 'sichat-widget-host'
    document.body.appendChild(host)

    const shadow = host.attachShadow({ mode: 'open' })
    const mountPoint = document.createElement('div')
    const style = document.createElement('style')
    style.textContent = widgetCss

    shadow.appendChild(style)
    shadow.appendChild(mountPoint)

    const app = createApp({
        render() {
            return h(WebChatWidget, {
                baseUrl,
                companySlug,
                mode,
            })
        },
    })

    app.mount(mountPoint)
})()
