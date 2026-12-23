/**
 * Toasts: short messages floating just above the tab bar. Success fades out by itself; an error stays until
 * tapped. Server flashes arrive as `[data-mobile-flash]` in main (so they survive in-place screen swaps).
 * Inline errors (`[data-mobile-flash-error]`) stay where they are, and also toast when they are off-screen.
 */

export const TOAST_MS = 4000;

const TONES = {
    success: 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-950',
    error: 'bg-rose-700 text-white dark:bg-rose-600',
};

/** @type {WeakSet<Document>} */
const initialized = new WeakSet();

/** The incoming cross-document view transition, if this page arrived with one. */
let revealed = Promise.resolve();

if (typeof window !== 'undefined') {
    window.addEventListener('pagereveal', (event) => {
        if (event.viewTransition) {
            revealed = event.viewTransition.finished.catch(() => {});
        }
    });
}

/**
 * Resolves once the page has loaded and stopped moving: a toast shown during a view transition or the page-enter
 * animation is drawn into the animating snapshot and flickers. Endless animations (spinners) are not waited for.
 *
 * @param {Document} doc
 */
async function settled(doc) {
    const win = doc.defaultView;

    if (doc.readyState !== 'complete' && win) {
        await new Promise((resolve) => win.addEventListener('load', resolve, { once: true }));
    }

    await revealed;
    await doc.activeViewTransition?.finished.catch(() => {});

    const moving = (typeof doc.getAnimations === 'function' ? doc.getAnimations() : [])
        .filter((animation) => Number.isFinite(animation.effect?.getComputedTiming().endTime));

    await Promise.allSettled(moving.map((animation) => animation.finished));
    await new Promise((resolve) => (win?.requestAnimationFrame ?? setTimeout)(() => resolve(undefined)));
}

/**
 * @param {Document} doc
 */
function region(doc) {
    let element = doc.querySelector('[data-mobile-toasts]');

    if (!(element instanceof HTMLElement)) {
        element = doc.createElement('div');
        element.className = 'mobile-toasts';
        element.setAttribute('data-mobile-toasts', '');
        element.setAttribute('aria-live', 'polite');
        doc.body.append(element);
    }

    const bar = doc.querySelector('[data-mobile-tab-bar]');

    element.style.setProperty('--mobile-tab-bar-height', `${bar instanceof HTMLElement ? bar.offsetHeight : 0}px`);

    return element;
}

/**
 * @param {HTMLElement} toast
 */
function dismiss(toast) {
    if (toast.dataset.leaving === 'true') {
        return;
    }

    toast.dataset.leaving = 'true';
    toast.dataset.shown = 'false';

    const sliding = typeof toast.getAnimations === 'function' ? toast.getAnimations() : [];

    void Promise.allSettled(sliding.map((animation) => animation.finished)).then(() => toast.remove());
}

/**
 * @param {Document} doc
 * @param {string} message
 * @param {{ tone?: 'success' | 'error', onTap?: (() => void) | null }} [options]
 * @returns {HTMLElement}
 */
export function showToast(doc, message, { tone = 'success', onTap = null } = {}) {
    const toast = doc.createElement('button');

    toast.type = 'button';
    toast.className = `mobile-toast ${TONES[tone]}`;
    toast.dataset.tone = tone;
    toast.dataset.shown = 'false';
    toast.textContent = message;

    if (tone === 'error') {
        toast.setAttribute('role', 'alert');
    }

    toast.addEventListener('click', () => {
        onTap?.();
        dismiss(toast);
    });

    region(doc).append(toast);

    (doc.defaultView?.requestAnimationFrame ?? setTimeout)(() => {
        toast.dataset.shown = 'true';
    });

    if (tone !== 'error') {
        setTimeout(() => dismiss(toast), TOAST_MS);
    }

    return toast;
}

/**
 * Whether the element is fully in view between the sticky header and the tab bar.
 *
 * @param {Document} doc
 * @param {Element} element
 */
export function isInView(doc, element) {
    const box = element.getBoundingClientRect();
    const header = doc.querySelector('header.mobile-header')?.getBoundingClientRect().bottom ?? 0;
    const bar = doc.querySelector('[data-mobile-tab-bar]')?.getBoundingClientRect().top ?? doc.defaultView?.innerHeight ?? 0;

    return box.top >= header && box.bottom <= bar;
}

/**
 * Show this screen's server flashes once, after the screen has settled: run on load and after each screen swap.
 *
 * @param {Document} [doc]
 * @returns {Promise<void>}
 */
export async function showFlashes(doc = document) {
    const messages = [...doc.querySelectorAll('[data-mobile-flash]')].map((flash) => {
        flash.remove();

        return flash.textContent?.trim() ?? '';
    }).filter(Boolean);
    const errors = [...doc.querySelectorAll('[data-mobile-flash-error]:not([data-mobile-flash-seen])')];

    errors.forEach((error) => error.setAttribute('data-mobile-flash-seen', ''));

    if (messages.length === 0 && errors.length === 0) {
        return;
    }

    await settled(doc);

    messages.forEach((message) => showToast(doc, message));
    errors.filter((error) => error.isConnected && !isInView(doc, error)).forEach((error) => {
        showToast(doc, error.textContent?.trim() ?? '', {
            tone: 'error',
            onTap: () => error.scrollIntoView({ block: 'center', behavior: 'smooth' }),
        });
    });
}

/**
 * @param {Document} [doc]
 */
export function initToasts(doc = document) {
    if (initialized.has(doc)) {
        return;
    }

    initialized.add(doc);
    void showFlashes(doc);
}
