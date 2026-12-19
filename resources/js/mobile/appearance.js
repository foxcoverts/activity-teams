export const APPEARANCE_KEY = 'mobile.appearance';

/** @typedef {'system' | 'light' | 'dark'} Appearance */

/**
 * @returns {Appearance}
 */
export function getAppearance() {
    try {
        const stored = localStorage.getItem(APPEARANCE_KEY);

        if (stored === 'light' || stored === 'dark' || stored === 'system') {
            return stored;
        }
    } catch {
        // Private mode / blocked storage.
    }

    return 'system';
}

/**
 * @param {Appearance} appearance
 */
export function setAppearance(appearance) {
    try {
        localStorage.setItem(APPEARANCE_KEY, appearance);
    } catch {
        // ignore
    }

    applyAppearance(appearance);
    syncAppearanceControls(appearance);
}

/**
 * @param {Appearance} [appearance]
 */
export function applyAppearance(appearance = getAppearance()) {
    const dark =
        appearance === 'dark' ||
        (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);

    document.documentElement.classList.toggle('dark', dark);
    document.documentElement.style.colorScheme = dark ? 'dark' : 'light';

    const themeColor = dark ? '#0f172a' : '#f8fafc';

    document.querySelectorAll('meta[name="theme-color"]').forEach((meta) => {
        if (meta instanceof HTMLMetaElement) {
            meta.content = themeColor;
            meta.removeAttribute('media');
        }
    });
}

/**
 * @param {Appearance} appearance
 */
export function syncAppearanceControls(appearance) {
    document.querySelectorAll('[data-mobile-appearance]').forEach((root) => {
        if (!(root instanceof HTMLElement)) {
            return;
        }

        root.querySelectorAll('[data-appearance]').forEach((button) => {
            if (!(button instanceof HTMLButtonElement)) {
                return;
            }

            const selected = button.dataset.appearance === appearance;
            button.setAttribute('aria-checked', selected ? 'true' : 'false');
            button.dataset.selected = selected ? 'true' : 'false';
        });
    });
}

export function initAppearance() {
    applyAppearance();
    syncAppearanceControls(getAppearance());

    const media = window.matchMedia('(prefers-color-scheme: dark)');
    const onSystemChange = () => {
        if (getAppearance() === 'system') {
            applyAppearance('system');
        }
    };

    if (typeof media.addEventListener === 'function') {
        media.addEventListener('change', onSystemChange);
    } else if (typeof media.addListener === 'function') {
        media.addListener(onSystemChange);
    }

    document.querySelectorAll('[data-mobile-appearance]').forEach((root) => {
        if (!(root instanceof HTMLElement)) {
            return;
        }

        root.addEventListener('click', (event) => {
            const button = event.target instanceof Element ? event.target.closest('[data-appearance]') : null;

            if (!(button instanceof HTMLButtonElement) || !root.contains(button)) {
                return;
            }

            const value = button.dataset.appearance;

            if (value === 'system' || value === 'light' || value === 'dark') {
                setAppearance(value);
            }
        });
    });
}
