import Pusher from 'pusher-js'

let pusherInstance = null
let channelInstance = null

export function useWebChatRealtime() {
    function subscribe({ key, cluster, channel, authEndpoint, visitorUuid, onMessage }) {
        unsubscribe()

        pusherInstance = new Pusher(key, {
            cluster,
            authEndpoint,
            auth: {
                params: { visitor_uuid: visitorUuid },
            },
        })

        channelInstance = pusherInstance.subscribe(channel)
        channelInstance.bind('message.sent', (payload) => {
            try {
                onMessage(payload)
            } catch (e) {
                console.error('[Sichat WebChat] Error al procesar mensaje:', e)
            }
        })
        channelInstance.bind('pusher:subscription_error', (err) => {
            console.warn('[Sichat WebChat] Pusher subscription error:', err)
        })
    }

    function unsubscribe() {
        try {
            channelInstance?.unbind_all()
            pusherInstance?.disconnect()
        } catch (e) {
            console.warn('[Sichat WebChat] Error al cerrar Pusher:', e)
        }
        pusherInstance = null
        channelInstance = null
    }

    return { subscribe, unsubscribe }
}
