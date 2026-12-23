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
 * Show this screen's server flashes once: run on load and after each screen swap.
 *
 * @param {Document} [doc]
 */
export function showFlashes(doc = document) {
    doc.querySelectorAll('[data-mobile-flash]').forEach((flash) => {
        const message = flash.textContent?.trim() ?? '';

        flash.remove();

        if (message) {
            showToast(doc, message);
        }
    });

    doc.querySelectorAll('[data-mobile-flash-error]:not([data-mobile-flash-seen])').forEach((error) => {
        error.setAttribute('data-mobile-flash-seen', '');

        if (!isInView(doc, error)) {
            showToast(doc, error.textContent?.trim() ?? '', {
                tone: 'error',
                onTap: () => error.scrollIntoView({ block: 'center', behavior: 'smooth' }),
            });
        }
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
    showFlashes(doc);
}
