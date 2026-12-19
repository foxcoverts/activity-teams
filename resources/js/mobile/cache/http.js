/** The request never reached the server (offline, DNS, aborted). Not an empty answer. */
export class TransportError extends Error {
    constructor(cause) {
        super('Network unavailable');
        this.name = 'TransportError';
        this.cause = cause;
    }
}

/** The server answered with a status the caller must respect (401, 403, 404, 419, 5xx). */
export class HttpError extends Error {
    /**
     * @param {number} status
     */
    constructor(status) {
        super(`Request failed (${status})`);
        this.name = 'HttpError';
        this.status = status;
    }

    get sessionLost() {
        return this.status === 401 || this.status === 419;
    }

    get denied() {
        return this.status === 403 || this.status === 404;
    }
}

/**
 * Same-origin JSON requests for `/m/data/*`. Never cached by the browser or the worker.
 *
 * @param {typeof fetch} fetchImpl
 */
export function createHttp(fetchImpl = (...args) => globalThis.fetch(...args)) {
    async function send(url, init) {
        let response;

        try {
            response = await fetchImpl(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                ...init,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(init.headers ?? {}),
                },
            });
        } catch (error) {
            throw new TransportError(error);
        }

        if (!response.ok || response.redirected) {
            throw new HttpError(response.redirected ? 401 : response.status);
        }

        return response.json();
    }

    return {
        /** @param {string} url */
        getJson: (url) => send(url, { method: 'GET' }),
        /**
         * @param {string} url
         * @param {unknown} body
         * @param {string} csrfToken
         */
        postJson: (url, body, csrfToken) => send(url, {
            method: 'POST',
            body: JSON.stringify(body),
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        }),
    };
}
