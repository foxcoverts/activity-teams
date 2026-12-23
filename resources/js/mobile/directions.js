export const DIRECTIONS_KEY = 'mobile.directions';

/** @type {WeakSet<Document>} */
const initialized = new WeakSet();

const LONG_PRESS_MS = 500;
const LONG_PRESS_SLOP_PX = 10;

/** @typedef {'google' | 'waze' | 'apple' | 'geo'} DirectionsApp */
/** @typedef {'apple' | 'android' | 'other'} Platform */

/**
 * Apple Maps opens only on Apple devices, and `geo:` links (Android's own app chooser) only on Android.
 *
 * @param {{ userAgent?: string }} [nav]
 * @returns {Platform}
 */
export function detectPlatform(nav = globalThis.navigator) {
    const agent = nav?.userAgent ?? '';

    if (/Android/i.test(agent)) {
        return 'android';
    }

    return /iPhone|iPad|iPod|Macintosh/.test(agent) ? 'apple' : 'other';
}

/**
 * @param {Platform} platform
 * @returns {DirectionsApp[]}
 */
export function availableApps(platform) {
    return [
        'google',
        'waze',
        ...(platform === 'apple' ? ['apple'] : []),
        ...(platform === 'android' ? ['geo'] : []),
    ];
}

/**
 * The stored choice, if this device can still open it. Otherwise the sheet asks again.
 *
 * @param {string | null} stored
 * @param {Platform} platform
 * @returns {DirectionsApp | null}
 */
export function rememberedApp(stored, platform) {
    return availableApps(platform).includes(/** @type {DirectionsApp} */ (stored))
        ? /** @type {DirectionsApp} */ (stored)
        : null;
}

/**
 * @returns {string | null}
 */
export function getDirectionsChoice() {
    try {
        return localStorage.getItem(DIRECTIONS_KEY);
    } catch {
        return null;
    }
}

/**
 * @param {DirectionsApp | null} app Null asks every time.
 */
export function setDirectionsChoice(app) {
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

/**
 * @param {HTMLAnchorElement} link
 * @param {string} url
 */
function pointAt(link, url) {
    link.href = url;

    if (url.startsWith('geo:')) {
        link.removeAttribute('target');
    } else {
        link.target = '_blank';
        link.rel = 'noopener';
    }
}

/**
 * @param {Element} trigger
 * @returns {Partial<Record<DirectionsApp, string>>}
 */
function linksOf(trigger) {
    try {
        return JSON.parse(trigger.getAttribute('data-directions') ?? '{}') ?? {};
    } catch {
        return {};
    }
}

/**
 * @param {Document} doc
 * @param {Partial<Record<DirectionsApp, string>>} links
 * @param {Platform} platform
 * @param {string} address Offered as Copy address when the clipboard is available.
 */
function openSheet(doc, links, platform, address) {
    const template = doc.querySelector('template[data-mobile-directions-sheet]');

    if (!(template instanceof HTMLTemplateElement)) {
        return;
    }

    const fragment = /** @type {DocumentFragment} */ (template.content.cloneNode(true));
    const dialog = fragment.querySelector('dialog');

    if (!(dialog instanceof HTMLDialogElement)) {
        return;
    }

    const apps = availableApps(platform);

    dialog.querySelectorAll('a[data-directions-app]').forEach((option) => {
        const app = /** @type {DirectionsApp} */ (option.getAttribute('data-directions-app'));

        if (!(option instanceof HTMLAnchorElement) || !apps.includes(app) || !links[app]) {
            option.closest('li')?.remove();

            return;
        }

        pointAt(option, links[app]);
    });

    const copy = dialog.querySelector('[data-directions-copy]');
    const clipboard = doc.defaultView?.navigator.clipboard;

    if (copy instanceof HTMLElement && (!address || !clipboard)) {
        copy.closest('li')?.remove();
    } else if (copy instanceof HTMLElement && clipboard) {
        copy.addEventListener('click', () => {
            clipboard.writeText(address).then(() => {
                const label = copy.querySelector('[data-directions-copy-label]');

                if (label) {
                    label.textContent = copy.dataset.labelCopied ?? label.textContent;
                }

                setTimeout(() => dialog.close(), 700);
            }, () => dialog.close());
        });
    }

    dialog.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const option = target?.closest('a[data-directions-app]');

        if (option) {
            const remember = dialog.querySelector('input[data-directions-remember]');

            if (remember instanceof HTMLInputElement && remember.checked) {
                setDirectionsChoice(/** @type {DirectionsApp} */ (option.getAttribute('data-directions-app')));
                syncDirectionsControls(doc);
            }

            dialog.close();

            return;
        }

        if (target === dialog || target?.closest('[data-directions-cancel]')) {
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => setTimeout(() => dialog.remove(), 0));

    doc.body.append(dialog);
    dialog.showModal();
}

/**
 * @param {Document} doc
 * @param {Element} trigger
 */
function openSheetFor(doc, trigger) {
    if (doc.querySelector('body > dialog[data-directions-sheet][open]')) {
        return;
    }

    openSheet(doc, linksOf(trigger), detectPlatform(doc.defaultView?.navigator), trigger.getAttribute('data-directions-address') ?? '');
}

/**
 * A long press on the venue always opens the sheet, with Copy address, even when an app is remembered.
 * Touch uses a timer (iOS sends no `contextmenu` for links); mouse and Android also arrive as `contextmenu`.
 *
 * @param {Document} doc
 */
function initLongPress(doc) {
    /** @type {ReturnType<typeof setTimeout> | null} */
    let timer = null;
    let startX = 0;
    let startY = 0;
    let swallowClick = false;

    const cancel = () => {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    };
    const triggerOf = (/** @type {Event} */ event) => (event.target instanceof Element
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

/**
 * Settings: show only the apps this device can open, and mark the stored choice.
 *
 * @param {Document} [doc]
 */
export function syncDirectionsControls(doc = document) {
    const platform = detectPlatform(doc.defaultView?.navigator);
    const apps = availableApps(platform);
    const selected = rememberedApp(getDirectionsChoice(), platform) ?? 'ask';

    doc.querySelectorAll('[data-mobile-directions-setting] [data-directions-choice]').forEach((button) => {
        if (!(button instanceof HTMLElement)) {
            return;
        }

        const choice = button.dataset.directionsChoice ?? '';
        const isSelected = choice === selected;

        button.hidden = choice !== 'ask' && !apps.includes(/** @type {DirectionsApp} */ (choice));
        button.setAttribute('aria-checked', isSelected ? 'true' : 'false');
        button.dataset.selected = isSelected ? 'true' : 'false';
    });
}

/**
 * @param {Document} [doc]
 */
export function initDirections(doc = document) {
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

            if (app !== null && links[app]) {
                pointAt(trigger, links[app]);

                return;
            }

            event.preventDefault();
            openSheetFor(doc, trigger);

            return;
        }

        const choice = target?.closest('[data-mobile-directions-setting] [data-directions-choice]');

        if (choice instanceof HTMLElement) {
            const value = choice.dataset.directionsChoice;

            setDirectionsChoice(value === 'ask' ? null : /** @type {DirectionsApp} */ (value));
            syncDirectionsControls(doc);
        }
    });
}
