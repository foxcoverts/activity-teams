/*
 * Activity Teams service worker.
 *
 * Precaches the non-personalised `/m/offline` shell and the production asset graph it
 * needs, versioned by the Vite manifest hash in the registration URL (`sw.js?v=…`).
 * Never caches `/m/data/*`, `/m/api/*`, authenticated documents or avatars: private
 * offline data lives in IndexedDB, owned by the signed-in viewer.
 */
const VERSION = new URL(self.location.href).searchParams.get('v') ?? '';
const PREFIX = 'activity-teams-';
const STATIC_CACHE = `${PREFIX}static-v6`;
const SHELL_CACHE = `${PREFIX}shell-${VERSION}`;
const ASSET_CACHE = `${PREFIX}assets`;
const OFFLINE_URL = '/offline.html';
const SHELL_URL = '/m/offline';
const MANIFEST_URL = '/build/manifest.json';
const SHELL_ENTRIES = ['resources/css/mobile.css', 'resources/js/mobile/shell.ts'];
const STATIC = [
    OFFLINE_URL,
    '/site.webmanifest',
    '/favicon.ico',
    '/icon.svg',
    '/icon-dark.svg',
    '/apple-touch-icon.png',
    '/android-chrome-192x192.png',
    '/android-chrome-512x512.png',
];
const SHELL_ROUTES = [
    /^\/m\/?$/,
    /^\/m\/offline\/?$/,
    /^\/m\/bookings\/?$/,
    /^\/m\/bookings\/[^/]+\/?$/,
    /^\/m\/bookings\/[^/]+\/people\/[^/]+\/?$/,
    /^\/m\/tasks\/[^/]+\/?$/,
];

/**
 * @typedef {object} ManifestChunk
 * @property {string} [file]
 * @property {string[]} [css]
 * @property {string[]} [assets]
 * @property {string[]} [imports]
 */

/** @typedef {Record<string, ManifestChunk>} Manifest */

/** @param {string} file */
function buildPath(file) {
    return `/build/${file}`;
}

/**
 * @param {Manifest} manifest
 * @param {string} key
 * @param {Set<string>} files
 * @param {Set<string>} seen
 */
function collectEntry(manifest, key, files, seen) {
    if (seen.has(key)) {
        return;
    }

    seen.add(key);
    const chunk = manifest[key];

    if (!chunk?.file) {
        throw new Error(`Missing build entry ${key}`);
    }

    files.add(buildPath(chunk.file));
    (chunk.css ?? []).forEach(/** @param {string} file */ (file) => files.add(buildPath(file)));
    (chunk.assets ?? []).forEach(/** @param {string} file */ (file) => files.add(buildPath(file)));
    (chunk.imports ?? []).forEach(/** @param {string} import_ */ (import_) => { collectEntry(manifest, import_, files, seen); });
}

/** @param {Manifest} manifest */
function shellAssetsFromManifest(manifest) {
    /** @type {Set<string>} */
    const files = new Set();
    /** @type {Set<string>} */
    const seen = new Set();

    SHELL_ENTRIES.forEach((entry) => { collectEntry(manifest, entry, files, seen); });

    return files;
}

/**
 * @param {string} html
 * @returns {Set<string>}
 */
function buildUrlsInHtml(html) {
    /** @type {Set<string>} */
    const files = new Set();

    for (const match of html.matchAll(/(?:href|src)="([^"]+)"/g)) {
        try {
            const url = new URL((match[1] ?? '').replaceAll('&amp;', '&'), self.location.origin);

            if (url.origin === self.location.origin && url.pathname.startsWith('/build/')) {
                files.add(url.pathname);
            }
        } catch {
            // Not a URL.
        }
    }

    return files;
}

async function fetchManifest() {
    const response = await fetch(MANIFEST_URL, { cache: 'no-store' });

    if (!response.ok) {
        throw new Error('Build manifest unavailable');
    }

    /** @type {unknown} */
    const body = await response.json();

    return /** @type {Manifest} */ (body);
}

async function precacheShell() {
    const manifest = await fetchManifest();
    const files = shellAssetsFromManifest(manifest);
    const shell = await fetch(SHELL_URL, { cache: 'no-store', credentials: 'omit' });

    if (!shell.ok || shell.redirected) {
        throw new Error('Offline shell unavailable');
    }

    buildUrlsInHtml(await shell.clone().text()).forEach((file) => files.add(file));

    const cache = await caches.open(SHELL_CACHE);
    await cache.addAll([...files]);
    await cache.put(SHELL_URL, shell);
}

self.addEventListener('install', (event) => {
    /** @type {ExtendableEvent} */ (event).waitUntil(
        (async () => {
            const statics = await caches.open(STATIC_CACHE);
            await statics.addAll(STATIC);

            // A failed shell install rejects, so the previous worker and its shell stay in charge.
            if (VERSION !== '') {
                await precacheShell();
            }

            await /** @type {ServiceWorkerGlobalScope} */ (/** @type {unknown} */ (self)).skipWaiting();
        })(),
    );
});

async function pruneAssetCache() {
    if (VERSION === '') {
        return;
    }

    try {
        const manifest = await fetchManifest();
        const current = new Set(Object.values(manifest).flatMap((chunk) => [
            chunk.file,
            ...(chunk.css ?? []),
            ...(chunk.assets ?? []),
        ].filter(/** @param {string | undefined} file @returns {file is string} */ (file) => typeof file === 'string').map(buildPath)));
        const cache = await caches.open(ASSET_CACHE);

        for (const request of await cache.keys()) {
            if (!current.has(new URL(request.url).pathname)) {
                await cache.delete(request);
            }
        }
    } catch {
        // Offline while activating: prune next time.
    }
}

self.addEventListener('activate', (event) => {
    /** @type {ExtendableEvent} */ (event).waitUntil(
        (async () => {
            const keep = new Set([STATIC_CACHE, SHELL_CACHE, ASSET_CACHE]);
            const keys = await caches.keys();

            await Promise.all(
                keys
                    .filter((key) => key.startsWith(PREFIX) && !keep.has(key))
                    .map((key) => caches.delete(key)),
            );
            await pruneAssetCache();
            await /** @type {ServiceWorkerGlobalScope} */ (/** @type {unknown} */ (self)).clients.claim();
        })(),
    );
});

/**
 * @param {Request} request
 * @param {URL} url
 */
async function navigate(request, url) {
    try {
        // HTTP responses (sign-in redirects, 403, 404, 5xx) stay authoritative.
        return await fetch(request);
    } catch {
        if (SHELL_ROUTES.some((route) => route.test(url.pathname))) {
            const shell = await caches.match(SHELL_URL);

            if (shell) {
                return shell;
            }
        }

        return (await caches.match(OFFLINE_URL)) ?? Response.error();
    }
}

/** @param {Request} request */
async function buildAsset(request) {
    const cached = await caches.match(request);

    if (cached) {
        return cached;
    }

    const response = await fetch(request);

    if (response.ok) {
        const copy = response.clone();
        void caches.open(ASSET_CACHE).then((cache) => cache.put(request, copy));
    }

    return response;
}

/** @param {Request} request */
async function staticAsset(request) {
    const cached = await caches.match(request);
    const network = fetch(request)
        .then((response) => {
            if (response.ok) {
                const copy = response.clone();
                void caches.open(STATIC_CACHE).then((cache) => cache.put(request, copy));
            }

            return response;
        })
        .catch(() => cached ?? Response.error());

    return cached ?? network;
}

self.addEventListener('fetch', (event) => {
    const fetchEvent = /** @type {FetchEvent} */ (event);
    const { request } = fetchEvent;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        fetchEvent.respondWith(navigate(request, url));

        return;
    }

    if (url.pathname.startsWith('/build/') && url.pathname !== MANIFEST_URL) {
        fetchEvent.respondWith(buildAsset(request));

        return;
    }

    if (STATIC.includes(url.pathname)) {
        fetchEvent.respondWith(staticAsset(request));
    }
});
