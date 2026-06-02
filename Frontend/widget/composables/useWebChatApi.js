export function useWebChatApi(baseUrl) {
    async function jsonFetch(method, path, body = null) {
        const options = {
            method,
            headers: { Accept: 'application/json' },
        }

        if (body !== null) {
            options.headers['Content-Type'] = 'application/json'
            options.body = JSON.stringify(body)
        }

        const response = await fetch(baseUrl + path, options)
        if (!response.ok) {
            const text = await response.text()
            throw new Error(`HTTP ${response.status}: ${text.slice(0, 200)}`)
        }

        return response.json()
    }

    return {
        async getConfig(slug) {
            try {
                const response = await jsonFetch('GET', `/api/webchat/config/${slug}`)
                return response.data
            } catch (e) {
                console.error('[Sichat WebChat] Config fetch failed:', e.message)
                return null
            }
        },
        init(visitorUuid) {
            return jsonFetch('POST', '/api/webchat/init', {
                visitor_uuid: visitorUuid || null,
                origin: window.location.origin,
                referer: window.location.href,
                language: navigator.language,
            })
        },
        message(visitorUuid, payload) {
            return jsonFetch('POST', '/api/webchat/message', {
                visitor_uuid: visitorUuid,
                ...payload,
            })
        },
        history(visitorUuid) {
            return jsonFetch('GET', `/api/webchat/history/${visitorUuid}`)
        },
    }
}
