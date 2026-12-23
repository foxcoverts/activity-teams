<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
<link rel="icon" href="{{ asset('icon.svg') }}" type="image/svg+xml" class="js-site-favicon" data-icon-light="{{ asset('icon.svg') }}" data-icon-dark="{{ asset('icon-dark.svg') }}">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
<link rel="manifest" href="{{ route('mobile.manifest') }}">
<link rel="mask-icon" href="{{ asset('safari-pinned-tab.svg') }}" color="#7815d2">
<meta name="theme-color" content="#ffffff">
@php
    // The worker re-caches the manifest and offline pages only when this version changes.
    $serviceWorkerBuild = \Illuminate\Support\Facades\Vite::manifestHash();
    $serviceWorkerNames = substr(md5(config('app.name') . '|' . config('mobile.app_name') . '|' . config('mobile.app_short_name')), 0, 8);
    $serviceWorkerUrl = asset('sw.js') . (filled($serviceWorkerBuild) ? '?v=' . $serviceWorkerBuild . '-' . $serviceWorkerNames : '');
@endphp
<script>
    (() => {
        @if ($mobileViewerGuard ?? true)
            // Offline /m data belongs to one signed-in person. A different (or no) viewer
            // clears private snapshots and grants; unsent acknowledgement audits stay.
            const viewer = @js((string) (auth()->id() ?? ''));
            try {
                if (localStorage.getItem('mobile.viewer') !== viewer) {
                    localStorage.setItem('mobile.viewer', viewer);
                    if ('indexedDB' in window) {
                        const request = indexedDB.open('activity-teams-mobile');
                        request.onupgradeneeded = () => request.transaction?.abort();
                        request.onsuccess = () => {
                            const db = request.result;
                            const stores = [...db.objectStoreNames].filter((name) => name !== 'audit');
                            if (stores.length === 0) {
                                db.close();
                                return;
                            }
                            const tx = db.transaction(stores, 'readwrite');
                            stores.forEach((name) => tx.objectStore(name).clear());
                            tx.oncomplete = () => db.close();
                        };
                    }
                    if ('BroadcastChannel' in window) {
                        const channel = new BroadcastChannel('mobile-viewer');
                        channel.postMessage({ viewer });
                        channel.close();
                    }
                }
            } catch (_) {
                // Storage blocked: nothing can have been saved offline either.
            }
        @endif

        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register(@js($serviceWorkerUrl)).catch(() => {
                // Service worker optional; ignore registration failures.
            });
        }

        const link = document.querySelector('link.js-site-favicon');

        if (! (link instanceof HTMLLinkElement)) {
            return;
        }

        const light = link.dataset.iconLight;
        const dark = link.dataset.iconDark;

        if (! light || ! dark || ! window.matchMedia) {
            return;
        }

        const media = window.matchMedia('(prefers-color-scheme: dark)');

        const apply = () => {
            const href = media.matches ? dark : light;

            document.querySelectorAll('link[rel="icon"]').forEach((el) => {
                if (! (el instanceof HTMLLinkElement)) {
                    return;
                }

                const current = el.getAttribute('href') ?? '';
                const type = el.getAttribute('type') ?? '';

                if (type !== 'image/svg+xml' && ! current.includes('icon.svg') && ! current.includes('icon-dark.svg')) {
                    return;
                }

                el.type = 'image/svg+xml';
                el.href = href;
            });
        };

        apply();

        if (typeof media.addEventListener === 'function') {
            media.addEventListener('change', apply);
        } else if (typeof media.addListener === 'function') {
            media.addListener(apply);
        }
    })();
</script>
