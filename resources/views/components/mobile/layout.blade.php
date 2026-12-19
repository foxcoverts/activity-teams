@props([
    'title',
    'tab' => null,
    'backUrl' => null,
    'ptr' => 'reload',
    'headerAction' => null,
    'offline' => false,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#f8fafc">
    <title>{{ $title . ' — ' . config('app.name') }}</title>
    <script>
        (() => {
            try {
                const stored = localStorage.getItem('mobile.appearance');
                const appearance = stored === 'light' || stored === 'dark' || stored === 'system' ? stored : 'system';
                const dark = appearance === 'dark' ||
                    (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dark);
                document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
                const theme = document.querySelector('meta[name="theme-color"]');
                if (theme) {
                    theme.setAttribute('content', dark ? '#0f172a' : '#f8fafc');
                }
            } catch (_) {
                // Private mode / blocked storage — stay on light until shell.js runs.
            }
        })();
    </script>
    @include('partials.browser-icons', ['mobileViewerGuard' => ! $offline])
    @vite(['resources/css/mobile.css', 'resources/js/mobile/shell.js'])
</head>

<body class="font-sans antialiased bg-slate-50 text-slate-900 overscroll-y-contain dark:bg-slate-950 dark:text-slate-100"
    data-mobile-ptr-mode="{{ $offline ? 'offline' : $ptr }}"
    @if ($offline) data-mobile-offline-shell @else data-mobile-viewer="{{ auth()->id() }}" @endif>
    <div class="mx-auto flex min-h-dvh max-w-lg flex-col">
        <div class="mobile-ptr" data-mobile-ptr hidden data-ready="false" data-refreshing="false" aria-live="polite">
            <div class="mobile-ptr__inner">
                <x-heroicon-o-arrow-path class="mobile-ptr__icon size-5" />
                <span class="mobile-ptr__label text-xs font-medium"
                    data-mobile-ptr-label
                    data-label-pull="{{ __('Pull to refresh') }}"
                    data-label-release="{{ __('Release to refresh') }}"
                    data-label-refreshing="{{ __('Refreshing…') }}">{{ __('Pull to refresh') }}</span>
            </div>
        </div>

        <header
            class="mobile-header sticky top-0 z-20 border-b border-slate-200 bg-white/95 px-4 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-950/95">
            <div class="flex items-center gap-3">
                @if (filled($backUrl) || $offline)
                    <a href="{{ $backUrl ?? route('mobile.bookings') }}" data-mobile-nav="back" data-mobile-back
                        @if (blank($backUrl)) hidden @endif
                        class="inline-flex items-center justify-center rounded-lg p-1.5 text-slate-600 transition-colors hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                        aria-label="{{ __('Back') }}">
                        <x-heroicon-o-chevron-left class="size-6" />
                    </a>
                @endif
                <h1 class="min-w-0 flex-1 truncate text-lg font-semibold tracking-tight" data-mobile-title>
                    {{ $title }}
                </h1>
                <x-mobile.chip data-mobile-offline-pill :hidden="! $offline" role="status">
                    <x-heroicon-o-signal-slash class="size-3.5 shrink-0" />
                    {{ __('Offline') }}
                </x-mobile.chip>
                @unless ($offline)
                    <a href="{{ route('mobile.settings') }}" data-mobile-nav="push" data-mobile-sync hidden
                        role="status" class="shrink-0">
                        <span data-mobile-sync-state="saving" hidden
                            class="inline-flex items-center p-1.5 text-slate-400 dark:text-slate-500">
                            <x-heroicon-o-arrow-path class="size-4 animate-spin motion-reduce:animate-none" />
                            <span class="sr-only">{{ __('Saving for offline…') }}</span>
                        </span>
                        <x-mobile.chip data-mobile-sync-state="partial" hidden :color="\App\Support\Palette::uncertain()">
                            <x-heroicon-o-exclamation-triangle class="size-3.5 shrink-0" />
                            {{ __('Partly saved') }}
                        </x-mobile.chip>
                        <x-mobile.chip data-mobile-sync-state="none" hidden :color="\App\Support\Palette::uncertain()">
                            <x-heroicon-o-exclamation-triangle class="size-3.5 shrink-0" />
                            {{ __('Not saved') }}
                        </x-mobile.chip>
                    </a>
                @endunless
                @if (is_array($headerAction) && filled($headerAction['url'] ?? null))
                    <a href="{{ $headerAction['url'] }}"
                        @if (! ($headerAction['external'] ?? false)) data-mobile-nav="push" @endif
                        class="inline-flex items-center justify-center rounded-lg p-1.5 text-slate-600 transition-colors hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                        aria-label="{{ $headerAction['label'] ?? __('Settings') }}">
                        @if (filled($headerAction['icon'] ?? null))
                            <x-dynamic-component :component="$headerAction['icon']" class="size-6" />
                        @else
                            <x-heroicon-o-cog-6-tooth class="size-6" />
                        @endif
                    </a>
                @endif
            </div>
        </header>

        @include('mobile.partials.tab-bar', ['tab' => $tab])

        <main class="mobile-main flex-1 px-4 py-4 pb-24">
            {{ $slot }}
        </main>
    </div>
</body>

</html>
