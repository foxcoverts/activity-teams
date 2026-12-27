/** The request never reached the server (offline, DNS, aborted). Not an empty answer. */
export class TransportError extends Error {
    constructor(cause: unknown) {
        super('Network unavailable');
        this.name = 'TransportError';
        this.cause = cause;
    }
}

/** The server answered with a status the caller must respect (401, 403, 404, 419, 5xx). */
export class HttpError extends Error {
    status: number;

    constructor(status: number) {
        super(`Request failed (${String(status)})`);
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

export interface HttpClient {
    getJson(url: string): Promise<unknown>;
    postJson(url: string, body: unknown, csrfToken: string): Promise<unknown>;
}

function headerRecord(headers: HeadersInit | undefined): Record<string, string> {
    if (!headers) {
        return {};
    }

    if (headers instanceof Headers) {
        return Object.fromEntries(headers.entries());
    }

    if (Array.isArray(headers)) {
        return Object.fromEntries(headers);
    }

    return { ...headers };
}

/** Same-origin JSON requests for `/m/data/*`. Never cached by the browser or the worker. */
export function createHttp(fetchImpl: typeof fetch = (...args) => globalThis.fetch(...args)): HttpClient {
    async function send(url: string, init: RequestInit = {}): Promise<unknown> {
        let response: Response;

        try {
            response = await fetchImpl(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                ...init,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...headerRecord(init.headers),
                },
            });
        } catch (error) {
            throw new TransportError(error);
        }

        if (!response.ok || response.redirected) {
            throw new HttpError(response.redirected ? 401 : response.status);
        }

        const body: unknown = await response.json();

        return body;
    }

    return {
        getJson: (url: string) => send(url, { method: 'GET' }),
        postJson: (url: string, body: unknown, csrfToken: string) => send(url, {
            method: 'POST',
            body: JSON.stringify(body),
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        }),
    };
}
