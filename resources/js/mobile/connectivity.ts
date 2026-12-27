import { syncComments } from './comments.js';
import { flushAudit, mirrorOnlineGrant } from './cache/acknowledgements.js';
import { TransportError, createHttp } from './cache/http.js';
import { parseProbePayload, parseWarmMeta } from './cache/payloads.js';
import { claimOwner, invalidate, metaValue, prune } from './cache/repository.js';
import { openStore } from './cache/store.js';
import { SessionLost, ViewerChanged, warmAgenda } from './cache/warm.js';

let chromeRefresh: () => Promise<void> = () => Promise.resolve();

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
 */
export async function shellCached({
    serviceWorker = globalThis.navigator.serviceWorker,
    cacheStorage = globalThis.caches,
    waitMs = SHELL_WAIT_MS,
}: { serviceWorker?: { ready: Promise<unknown> } | null, cacheStorage?: { match: (url: string) => Promise<unknown> } | null, waitMs?: number } = {}) {
    try {
        if (serviceWorker != null) {
            await Promise.race([serviceWorker.ready, new Promise((resolve) => setTimeout(resolve, waitMs))]);
        }

        return Boolean(cacheStorage != null && await cacheStorage.match(SHELL_URL));
    } catch {
        return false;
    }
}

/** Disable POST forms in the page body while offline, re-enabling only those this disabled. */
export function setOfflineState(doc: Document, offline: boolean) {
    const pill = doc.querySelector('[data-mobile-offline-pill]');

    if (pill instanceof HTMLElement) {
        pill.hidden = !offline;
    }

    doc.querySelectorAll('main form').forEach((form) => {
        if ((form.getAttribute('method') ?? '').toLowerCase() !== 'post') {
            return;
        }

        form.querySelectorAll('button, input, select, textarea').forEach((control) => {
            if (!(control instanceof HTMLButtonElement || control instanceof HTMLInputElement || control instanceof HTMLSelectElement || control instanceof HTMLTextAreaElement)) {
                return;
            }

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
 */
export function setSyncState(doc: Document, { saving = false, offline = false, warm = null }: { saving?: boolean, offline?: boolean, warm?: { status?: string } | null }) {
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
        if (node instanceof HTMLElement) {
            node.hidden = node.dataset.mobileSyncState !== shown;
        }
    });
    sync.hidden = shown === null;
}

export function renderOfflineStatus(node: HTMLElement, warm: { status?: string, at?: number } | null) {
    const at = warm?.at;
    const time = typeof at === 'number' && Number.isFinite(at)
        ? new Intl.DateTimeFormat('en-GB', { weekday: 'short', hour: '2-digit', minute: '2-digit' }).format(at)
        : '';
    const label = {
        complete: node.dataset.labelComplete,
        partial: node.dataset.labelPartial,
    }[warm?.status ?? ''] ?? node.dataset.labelNone;

    node.textContent = (label ?? '').replace(':time', time);
}

/**
 * Keep the signed-in viewer's offline copy fresh from online `/m` pages and send any
 * offline acknowledgements. Failures here never break the online page.
 */
export async function initConnectivity(doc: Document = document) {
    const viewer = doc.body.dataset.mobileViewer;

    if (!viewer) {
        return;
    }

    setOfflineState(doc, !navigator.onLine);

    let store = null;

    try {
        store = await openStore();
        await claimOwner(store, viewer);
        await prune(store, Date.now());
    } catch {
        store = null;
    }

    const sync: { saving: boolean, offline: boolean, warm: { status?: string, at?: number } | null } = { saving: false, offline: !navigator.onLine, warm: null };
    const showStatus = async () => {
        const status = doc.querySelector('[data-mobile-offline-status]');

        if (!store) {
            if (status instanceof HTMLElement) {
                status.textContent = status.dataset.labelUnavailable ?? '';
            }

            return;
        }

        sync.warm = parseWarmMeta(await metaValue(store, 'warm'));
        setSyncState(doc, sync);

        if (status instanceof HTMLElement) {
            renderOfflineStatus(status, sync.warm);
        }
    };

    chromeRefresh = async () => {
        setOfflineState(doc, !navigator.onLine);
        await showStatus();
    };
    const setOffline = (offline: boolean) => {
        sync.offline = offline;
        setOfflineState(doc, offline);

        if (store) {
            setSyncState(doc, sync);
        }
    };

    await showStatus();

    if (!store) {
        window.addEventListener('offline', () => { setOfflineState(doc, true); });
        window.addEventListener('online', () => { setOfflineState(doc, false); });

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
    let running: Promise<void> | null = null;

    const reconcile = (force = false) => {
        running ??= (async () => {
            try {
                const last = parseWarmMeta(await metaValue(store, 'warm'));

                if (force || !Number.isFinite(last?.at) || Date.now() - (last?.at ?? 0) >= WARM_INTERVAL_MS) {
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
            probe = parseProbePayload(await http.getJson(PROBE_URL));
        } catch (error) {
            if (error instanceof TransportError) {
                return;
            }

            await invalidate(store, null);
            window.location.reload();

            return;
        }

        if (probe?.viewer.id !== viewer) {
            await invalidate(store, null);
            window.location.reload();

            return;
        }

        setOffline(false);
        await reconcile(true);
        window.location.reload();
    };

    window.addEventListener('offline', () => { setOffline(true); });
    window.addEventListener('online', () => void recover());
    doc.addEventListener('mobile:warm', () => void reconcile(true));
    doc.addEventListener('visibilitychange', () => {
        if (doc.visibilityState === 'visible' && navigator.onLine) {
            void prune(store, Date.now()).then(() => reconcile());
        }
    });

    if (navigator.onLine) {
        void reconcile(mirror instanceof HTMLElement);
    }
}
