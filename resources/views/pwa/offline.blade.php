<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" media="(prefers-color-scheme: light)" content="#ffffff">
    <meta name="theme-color" media="(prefers-color-scheme: dark)" content="#18181b">
    <title>{{ __('Offline') }} — {{ config('app.name') }}</title>
    <style>
        :root {
            color-scheme: light dark;
            --offline-page: #fafafa;
            --offline-ink: #09090b;
            --offline-card: #ffffff;
            --offline-shadow: 0 1px 3px rgb(9 9 11 / 0.12);
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --offline-page: #09090b;
                --offline-ink: #ffffff;
                --offline-card: #18181b;
                --offline-shadow: 0 0 0 1px rgb(255 255 255 / 0.1);
            }
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: var(--offline-page);
            color: var(--offline-ink);
            padding: 1.5rem;
        }

        .card {
            max-width: 28rem;
            width: 100%;
            background: var(--offline-card);
            color: var(--offline-ink);
            border-radius: 0.75rem;
            padding: 1.5rem;
            box-shadow: var(--offline-shadow);
        }

        h1 {
            margin: 0 0 0.75rem;
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--offline-ink);
        }

        p {
            margin: 0;
            font-size: 0.95rem;
            line-height: 1.5;
            color: var(--offline-ink);
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 1rem;
            margin-top: 1.25rem;
        }

        a {
            color: #0284c7;
            font-weight: 600;
        }

        button {
            appearance: none;
            border: 0;
            border-radius: 0.5rem;
            background: #0ea5e9;
            color: #ffffff;
            font: inherit;
            font-weight: 600;
            padding: 0.6rem 1rem;
            cursor: pointer;
        }
    </style>
</head>
<body>
    <main class="card">
        <h1>You are offline</h1>
        <p>
            {{ config('mobile.app_name') }} needs a network connection for this page.
            Bookings for today and tomorrow that were saved on this phone are still available.
        </p>
        <p class="actions">
            <button type="button" id="offline-retry">Try again</button>
            <a href="/m/bookings">Open saved bookings</a>
        </p>
    </main>
    <script>
        (() => {
            const FALLBACK_URL = '/m';
            const OK_URL = '/m/api/ok';
            const UP_URL = '/up';
            const POLL_MS = 15000;
            let returning = false;

            // SW serves this body for the failed navigate, so the address bar
            // usually still holds the intended URL. Only fall back to /m when
            // the document itself is /offline.html.
            function returnUrl() {
                const path = window.location.pathname;

                if (path === '/offline.html' || path.endsWith('/offline.html')) {
                    return FALLBACK_URL;
                }

                return window.location.href;
            }

            async function networkIsBack() {
                try {
                    const response = await fetch(OK_URL, {
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        cache: 'no-store',
                    });

                    if (response.ok || response.status === 401 || response.status === 419) {
                        return true;
                    }
                } catch {
                    // Fall through to /up
                }

                try {
                    const up = await fetch(UP_URL, { cache: 'no-store' });

                    return up.ok;
                } catch {
                    return false;
                }
            }

            async function maybeReturn() {
                if (returning) {
                    return;
                }

                if (! await networkIsBack()) {
                    return;
                }

                returning = true;
                window.location.replace(returnUrl());
            }

            document.getElementById('offline-retry')?.addEventListener('click', () => {
                void maybeReturn().then(() => {
                    if (! returning) {
                        window.location.reload();
                    }
                });
            });

            window.addEventListener('online', () => {
                void maybeReturn();
            });

            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') {
                    void maybeReturn();
                }
            });

            window.setInterval(() => {
                void maybeReturn();
            }, POLL_MS);

            if (navigator.onLine) {
                void maybeReturn();
            }
        })();
    </script>
</body>
</html>
