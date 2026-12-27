export const APPEARANCE_KEY = 'mobile.appearance';

export type Appearance = 'system' | 'light' | 'dark';

export function getAppearance(): Appearance {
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

export function setAppearance(appearance: Appearance) {
    try {
        localStorage.setItem(APPEARANCE_KEY, appearance);
    } catch {
        // ignore
    }

    applyAppearance(appearance);
    syncAppearanceControls(appearance);
}

export function applyAppearance(appearance: Appearance = getAppearance()) {
    const dark =
        appearance === 'dark' ||
        (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);

    document.documentElement.classList.toggle('dark', dark);
    document.documentElement.style.colorScheme = dark ? 'dark' : 'light';

    const theme = document.querySelector('meta[name="theme-color"]');
    if (theme instanceof HTMLMetaElement) {
        theme.content = dark ? '#18181b' : '#ffffff';
    }
}

export function syncAppearanceControls(appearance: Appearance) {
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

    document.addEventListener('click', (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-appearance]') : null;
        const root = button instanceof Element ? button.closest('[data-mobile-appearance]') : null;

        if (!(button instanceof HTMLButtonElement) || !(root instanceof HTMLElement)) {
            return;
        }

        const value = button.dataset.appearance;

        if (value === 'system' || value === 'light' || value === 'dark') {
            setAppearance(value);
        }
    });
}
