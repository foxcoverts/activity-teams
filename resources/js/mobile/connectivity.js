import { syncComments } from './comments.js';
import { flushAudit, mirrorOnlineGrant } from './cache/acknowledgements.js';
import { TransportError, createHttp } from './cache/http.js';
import { claimOwner, invalidate, metaValue, prune } from './cache/repository.js';
import { openStore } from './cache/store.js';
import { SessionLost, ViewerChanged, warmAgenda } from './cache/warm.js';

/** @type {() => Promise<void>} */
let chromeRefresh = async () => {};

/**
 * Re-apply the offline pill, sync chip and form lock after an in-place navigation
 * replaces the header or main content.
 */
export function refreshConnectivityChrome() {
    return chromeRefresh();
}

const PROBE_URL = '/m/api/ok';
const AGENDA_URL = '/m/data/bookings';
const SYNC_URL = '/m/data/acknowledgements';
const SHELL_URL = '/m/offline';
const WARM_INTERVAL_MS = 5 * 60 * 1000;

const SHELL_WAIT_MS = 20 * 1000;

/**
 * Whether the offline shell is cached, waiting first for the service worker to finish
 * installing so a save on first launch does not race the precache.
 *
 * @param {{ serviceWorker?: { ready: Promise<unknown> }, cacheStorage?: { match: (url: string) => Promise<unknown> }, waitMs?: number }} [env]
 */
export async function shellCached({
    serviceWorker = globalThis.navigator?.serviceWorker,
    cacheStorage = globalThis.caches,
    waitMs = SHELL_WAIT_MS,
} = {}) {
    try {
        if (serviceWorker?.ready) {
            await Promise.race([serviceWorker.ready, new Promise((resolve) => setTimeout(resolve, waitMs))]);
        }

        return Boolean(await cacheStorage?.match(SHELL_URL));
    } catch {
        return false;
    }
}

/**
 * Disable POST forms in the page body while offline, re-enabling only those this disabled.
 *
 * @param {Document} doc
 * @param {boolean} offline
 */
export function setOfflineState(doc, offline) {
    const pill = doc.querySelector('[data-mobile-offline-pill]');

    if (pill instanceof HTMLElement) {
        pill.hidden = !offline;
    }

    doc.querySelectorAll('main form').forEach((form) => {
        if ((form.getAttribute('method') ?? '').toLowerCase() !== 'post') {
            return;
        }

        form.querySelectorAll('button, input, select, textarea').forEach((control) => {
            if (offline && !control.disabled) {
                control.disabled = true;
                control.dataset.mobileOfflineDisabled = '';
            } else if (!offline && control.hasAttribute('data-mobile-offline-disabled')) {
                control.disabled = false;
                delete control.dataset.mobileOfflineDisabled;
            }
        });
    });

    syncComments(doc, offline);
}

/**
 * Header sync chip while online: spinner during a save, a warning when the last save was
 * partial or nothing is saved yet, and nothing when the offline copy is complete.
 *
 * @param {Document} doc
 * @param {{ saving?: boolean, offline?: boolean, warm?: { status?: string } | null }} state
 */
export function setSyncState(doc, { saving = false, offline = false, warm = null }) {
    const sync = doc.querySelector('[data-mobile-sync]');

    if (!(sync instanceof HTMLElement)) {
        return;
    }

    let shown = null;

    if (!offline) {
        if (saving) {
            shown = 'saving';
        } else if (warm?.status === 'partial') {
            shown = 'partial';
        } else if (warm?.status !== 'complete') {
            shown = 'none';
        }
    }

    sync.querySelectorAll('[data-mobile-sync-state]').forEach((node) => {
        node.hidden = node.dataset.mobileSyncState !== shown;
    });
    sync.hidden = shown === null;
}

/**
 * @param {HTMLElement} node
 * @param {{ status?: string, at?: number } | null} warm
 */
export function renderOfflineStatus(node, warm) {
    const time = Number.isFinite(warm?.at)
        ? new Intl.DateTimeFormat('en-GB', { weekday: 'short', hour: '2-digit', minute: '2-digit' }).format(warm.at)
        : '';
    const label = {
        complete: node.dataset.labelComplete,
        partial: node.dataset.labelPartial,
    }[warm?.status ?? ''] ?? node.dataset.labelNone;

    node.textContent = String(label ?? '').replace(':time', time);
}

/**
 * Keep the signed-in viewer's offline copy fresh from online `/m` pages and send any
 * offline acknowledgements. Failures here never break the online page.
 *
 * @param {Document} doc
 */
export async function initConnectivity(doc = document) {
    const viewer = doc.body.dataset.mobileViewer;

    if (!viewer) {
        return;
    }

    setOfflineState(doc, navigator.onLine === false);

    let store = null;

    try {
        store = await openStore();
        await claimOwner(store, viewer);
        await prune(store, Date.now());
    } catch {
        store = null;
    }

    const sync = { saving: false, offline: navigator.onLine === false, warm: null };
    const showStatus = async () => {
        const status = doc.querySelector('[data-mobile-offline-status]');

        if (!store) {
            if (status instanceof HTMLElement) {
                status.textContent = status.dataset.labelUnavailable ?? '';
            }

            return;
        }

        sync.warm = await metaValue(store, 'warm');
        setSyncState(doc, sync);

        if (status instanceof HTMLElement) {
            renderOfflineStatus(status, sync.warm);
        }
    };

    chromeRefresh = async () => {
        setOfflineState(doc, navigator.onLine === false);
        await showStatus();
    };
    const setOffline = (offline) => {
        sync.offline = offline;
        setOfflineState(doc, offline);

        if (store) {
            setSyncState(doc, sync);
        }
    };

    await showStatus();

    if (!store) {
        window.addEventListener('offline', () => setOfflineState(doc, true));
        window.addEventListener('online', () => setOfflineState(doc, false));

        return;
    }

    const mirror = doc.querySelector('[data-mobile-ack-mirror]');

    if (mirror instanceof HTMLElement) {
        await mirrorOnlineGrant({
            store,
            viewer,
            deviceNow: Date.now(),
            mirror: {
                viewer: mirror.dataset.viewer ?? '',
                subject: mirror.dataset.subject ?? '',
                section: mirror.dataset.section ?? '',
                acknowledged_at: mirror.dataset.acknowledgedAt ?? '',
                expires_at: mirror.dataset.expiresAt ?? '',
                server_now: mirror.dataset.serverNow ?? '',
            },
        });
    }

    const http = createHttp();
    let running = null;

    const reconcile = (force = false) => {
        running ??= (async () => {
            try {
                const last = await metaValue(store, 'warm');

                if (force || !Number.isFinite(last?.at) || Date.now() - last.at >= WARM_INTERVAL_MS) {
                    sync.saving = true;
                    setSyncState(doc, sync);
                    await warmAgenda({ store, http, viewer, agendaUrl: AGENDA_URL, shellReady: shellCached });
                }

                await flushAudit({ store, http, probeUrl: PROBE_URL, syncUrl: SYNC_URL });
            } catch (error) {
                if (error instanceof SessionLost || error instanceof ViewerChanged) {
                    window.location.reload();
                }
            } finally {
                running = null;
                sync.saving = false;
                await showStatus();
            }
        })();

        return running;
    };

    const recover = async () => {
        let probe;

        try {
            probe = await http.getJson(PROBE_URL);
        } catch (error) {
            if (error instanceof TransportError) {
                return;
            }

            await invalidate(store, null);
            window.location.reload();

            return;
        }

        if (String(probe?.viewer?.id ?? '') !== viewer) {
            await invalidate(store, null);
            window.location.reload();

            return;
        }

        setOffline(false);
        await reconcile(true);
        window.location.reload();
    };

    window.addEventListener('offline', () => setOffline(true));
    window.addEventListener('online', () => void recover());
    doc.addEventListener('mobile:warm', () => void reconcile(true));
    doc.addEventListener('visibilitychange', () => {
        if (doc.visibilityState === 'visible' && navigator.onLine !== false) {
            void prune(store, Date.now()).then(() => reconcile());
        }
    });

    if (navigator.onLine !== false) {
        void reconcile(mirror instanceof HTMLElement);
    }
}
