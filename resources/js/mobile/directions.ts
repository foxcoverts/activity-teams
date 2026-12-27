import { dropItem, openSheet, wireCopy } from './sheet.js';

export const DIRECTIONS_KEY = 'mobile.directions';

const initialized: WeakSet<Document> = new WeakSet();

const LONG_PRESS_MS = 500;
const LONG_PRESS_SLOP_PX = 10;

export type DirectionsApp = 'google' | 'waze' | 'apple' | 'geo';
export type Platform = 'apple' | 'android' | 'other';

/** Apple Maps opens only on Apple devices, and `geo:` links (Android's own app chooser) only on Android. */
export function detectPlatform(nav: { userAgent?: string } = globalThis.navigator): Platform {
    const agent = nav?.userAgent ?? '';

    if (/Android/i.test(agent)) {
        return 'android';
    }

    return /iPhone|iPad|iPod|Macintosh/.test(agent) ? 'apple' : 'other';
}

export function availableApps(platform: Platform): DirectionsApp[] {
    return [
        'google',
        'waze',
        ...(platform === 'apple' ? ['apple' as const] : []),
        ...(platform === 'android' ? ['geo' as const] : []),
    ];
}

/** The stored choice, if this device can still open it. Otherwise the sheet asks again. */
function isDirectionsApp(value: string | null): value is DirectionsApp {
    return value === 'google' || value === 'waze' || value === 'apple' || value === 'geo';
}

export function rememberedApp(stored: string | null, platform: Platform): DirectionsApp | null {
    return isDirectionsApp(stored) && availableApps(platform).includes(stored) ? stored : null;
}

export function getDirectionsChoice(): string | null {
    try {
        return localStorage.getItem(DIRECTIONS_KEY);
    } catch {
        return null;
    }
}

export function setDirectionsChoice(app: DirectionsApp | null) {
    try {
        if (app === null) {
            localStorage.removeItem(DIRECTIONS_KEY);
        } else {
            localStorage.setItem(DIRECTIONS_KEY, app);
        }
    } catch {
        // Private mode / blocked storage: ask every time.
    }
}

function pointAt(link: HTMLAnchorElement, url: string) {
    link.href = url;

    if (url.startsWith('geo:')) {
        link.removeAttribute('target');
    } else {
        link.target = '_blank';
        link.rel = 'noopener';
    }
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function linksOf(trigger: Element): Partial<Record<DirectionsApp, string>> {
    try {
        const parsed: unknown = JSON.parse(trigger.getAttribute('data-directions') ?? '{}');

        if (!isRecord(parsed)) {
            return {};
        }

        const links: Partial<Record<DirectionsApp, string>> = {};

        for (const app of ['google', 'waze', 'apple', 'geo'] as const) {
            if (typeof parsed[app] === 'string') {
                links[app] = parsed[app];
            }
        }

        return links;
    } catch {
        return {};
    }
}

function openSheetFor(doc: Document, trigger: Element) {
    const links = linksOf(trigger);
    const apps = availableApps(detectPlatform(doc.defaultView?.navigator));

    openSheet(doc, 'directions', (dialog) => {
        dialog.querySelectorAll('a[data-directions-app]').forEach((option) => {
            const app = option.getAttribute('data-directions-app');
            const href = isDirectionsApp(app) ? links[app] : undefined;

            if (!(option instanceof HTMLAnchorElement) || !isDirectionsApp(app) || !apps.includes(app) || href === undefined) {
                dropItem(option);

                return;
            }

            pointAt(option, href);
            option.addEventListener('click', () => {
                const remember = dialog.querySelector('input[data-directions-remember]');

                if (remember instanceof HTMLInputElement && remember.checked) {
                    setDirectionsChoice(app);
                    syncDirectionsControls(doc);
                }

                dialog.close();
            });
        });

        wireCopy(dialog, trigger.getAttribute('data-directions-address') ?? '');
    });
}

/**
 * A long press on the venue always opens the sheet, with Copy address, even when an app is remembered.
 * Touch uses a timer (iOS sends no `contextmenu` for links); mouse and Android also arrive as `contextmenu`.
 */
function initLongPress(doc: Document) {

    let timer: ReturnType<typeof setTimeout> | null = null;
    let startX = 0;
    let startY = 0;
    let swallowClick = false;

    const cancel = () => {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    };
    const triggerOf = (event: Event) => (event.target instanceof Element
        ? event.target.closest('a[data-mobile-directions]')
        : null);

    doc.addEventListener('pointerdown', (event) => {
        swallowClick = false;
        cancel();

        const trigger = triggerOf(event);

        if (!trigger || event.pointerType === 'mouse') {
            return;
        }

        startX = event.clientX;
        startY = event.clientY;
        timer = setTimeout(() => {
            timer = null;
            swallowClick = true;
            openSheetFor(doc, trigger);
        }, LONG_PRESS_MS);
    });
    doc.addEventListener('pointermove', (event) => {
        if (timer !== null && Math.hypot(event.clientX - startX, event.clientY - startY) > LONG_PRESS_SLOP_PX) {
            cancel();
        }
    });
    doc.addEventListener('pointerup', cancel);
    doc.addEventListener('pointercancel', cancel);
    doc.addEventListener('contextmenu', (event) => {
        const trigger = triggerOf(event);

        if (!trigger) {
            return;
        }

        event.preventDefault();
        cancel();
        openSheetFor(doc, trigger);
    });
    doc.addEventListener('click', (event) => {
        if (swallowClick) {
            swallowClick = false;
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);
}

/** Settings: show only the apps this device can open, and mark the stored choice. */
export function syncDirectionsControls(doc: Document = document) {
    const platform = detectPlatform(doc.defaultView?.navigator);
    const apps = availableApps(platform);
    const selected = rememberedApp(getDirectionsChoice(), platform) ?? 'ask';

    doc.querySelectorAll('[data-mobile-directions-setting] [data-directions-choice]').forEach((button) => {
        if (!(button instanceof HTMLElement)) {
            return;
        }

        const choice = button.dataset.directionsChoice ?? '';
        const isSelected = choice === selected;

        button.hidden = choice !== 'ask' && !(isDirectionsApp(choice) && apps.includes(choice));
        button.setAttribute('aria-checked', isSelected ? 'true' : 'false');
        button.dataset.selected = isSelected ? 'true' : 'false';
    });
}

export function initDirections(doc: Document = document) {
    syncDirectionsControls(doc);

    if (initialized.has(doc)) {
        return;
    }

    initialized.add(doc);
    initLongPress(doc);

    doc.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const trigger = target?.closest('a[data-mobile-directions]');

        if (trigger instanceof HTMLAnchorElement) {
            const platform = detectPlatform(doc.defaultView?.navigator);
            const links = linksOf(trigger);
            const app = rememberedApp(getDirectionsChoice(), platform);
            const href = app === null ? undefined : links[app];

            if (app !== null && href !== undefined) {
                pointAt(trigger, href);

                return;
            }

            event.preventDefault();
            openSheetFor(doc, trigger);

            return;
        }

        const choice = target?.closest('[data-mobile-directions-setting] [data-directions-choice]');

        if (choice instanceof HTMLElement) {
            const value = choice.dataset.directionsChoice ?? null;

            setDirectionsChoice(value === 'ask' || !isDirectionsApp(value) ? null : value);
            syncDirectionsControls(doc);
        }
    });
}
