@props([
    'title',
    'tab' => null,
    'backUrl' => null,
    'ptr' => 'reload',
    'headerAction' => null,
    'share' => null,
    'offline' => false,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="overscroll-y-none">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    @include('partials.browser-icons', ['mobileViewerGuard' => ! $offline])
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
                if (theme && dark) {
                    theme.content = '#18181b';
                }
            } catch (_) {
                // Private mode / blocked storage — stay on light until shell.js runs.
            }
        })();
    </script>
    @vite(['resources/css/mobile.css', 'resources/js/mobile/shell.js'])
</head>

<body class="font-sans antialiased bg-zinc-50 text-zinc-950 overscroll-y-none dark:bg-zinc-950 dark:text-white"
    data-mobile-ptr-mode="{{ $offline ? 'offline' : $ptr }}"
    @if ($offline) data-mobile-offline-shell @else data-mobile-viewer="{{ auth()->id() }}" @endif>
    <div class="mobile-nav-progress" data-mobile-nav-progress hidden aria-hidden="true"></div>
    <template data-mobile-nav-loading>
        <div class="flex flex-col items-center justify-center gap-3 py-16 text-zinc-500 dark:text-zinc-400" role="status">
            <x-heroicon-o-arrow-path class="size-6 animate-spin motion-reduce:animate-none" />
            <p class="text-sm font-medium">{{ __('Loading…') }}</p>
        </div>
    </template>
    @include('mobile.partials.sheets', ['offline' => $offline])
    <div class="flex min-h-dvh flex-col">
        <header
            class="mobile-header sticky top-0 z-20 border-b border-zinc-950/5 bg-white py-3 dark:border-white/10 dark:bg-zinc-900">
            <div class="mx-auto flex max-w-lg items-center gap-3 px-4">
                @if (filled($backUrl) || $offline)
                    <a href="{{ $backUrl ?? route('mobile.bookings') }}" data-mobile-nav="back" data-mobile-back
                        @if (blank($backUrl)) hidden @endif
                        class="inline-flex items-center justify-center rounded-lg p-1.5 text-zinc-600 transition-colors hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-white/5"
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
                            class="inline-flex items-center p-1.5 text-zinc-400 dark:text-zinc-500">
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
                <button type="button" data-mobile-share aria-label="{{ __('Share') }}"
                    @if (is_array($share)) data-share="{{ json_encode($share) }}" @else hidden @endif
                    class="inline-flex items-center justify-center rounded-lg p-1.5 text-zinc-600 transition-colors hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-white/5">
                    <x-heroicon-o-arrow-up-on-square class="size-6" />
                </button>
                @if (is_array($headerAction) && filled($headerAction['sheet'] ?? null))
                    <button type="button" data-mobile-sheet-open="{{ $headerAction['sheet'] }}"
                        data-mobile-filter-button
                        class="relative inline-flex items-center justify-center rounded-lg p-1.5 transition-colors hover:bg-zinc-100 dark:hover:bg-white/5 {{ ($headerAction['active'] ?? false) ? 'text-sky-700 dark:text-sky-400' : 'text-zinc-600 dark:text-zinc-300' }}"
                        aria-label="{{ $headerAction['label'] ?? __('Filters') }}">
                        @if (filled($headerAction['icon'] ?? null))
                            <x-dynamic-component :component="$headerAction['icon']" class="size-6" />
                        @else
                            <x-heroicon-o-funnel class="size-6" />
                        @endif
                        @if ($headerAction['active'] ?? false)
                            <span class="absolute top-1 right-1 size-1.5 rounded-full bg-sky-600 dark:bg-sky-400" aria-hidden="true"></span>
                        @endif
                    </button>
                @elseif (is_array($headerAction) && filled($headerAction['url'] ?? null))
                    <a href="{{ $headerAction['url'] }}"
                        @if (! ($headerAction['external'] ?? false)) data-mobile-nav="push" @endif
                        class="inline-flex items-center justify-center rounded-lg p-1.5 text-zinc-600 transition-colors hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-white/5"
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

        <main class="mobile-main mx-auto w-full max-w-lg flex-1 px-4 pt-4 pb-[calc(6rem+env(safe-area-inset-bottom))]">
            @if (! $offline && filled(session('status')))
                <span hidden data-mobile-flash>{{ session('status') }}</span>
            @endif
            {{ $slot }}
        </main>

        @include('mobile.partials.tab-bar', ['tab' => $tab])
    </div>
</body>

</html>
