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

<body class="font-sans antialiased bg-zinc-50 text-zinc-950 overscroll-y-contain dark:bg-zinc-950 dark:text-white"
    data-mobile-ptr-mode="{{ $offline ? 'offline' : $ptr }}"
    @if ($offline) data-mobile-offline-shell @else data-mobile-viewer="{{ auth()->id() }}" @endif>
    <div class="mobile-nav-progress" data-mobile-nav-progress hidden aria-hidden="true"></div>
    <template data-mobile-nav-loading>
        <div class="flex flex-col items-center justify-center gap-3 py-16 text-zinc-500 dark:text-zinc-400" role="status">
            <x-heroicon-o-arrow-path class="size-6 animate-spin motion-reduce:animate-none" />
            <p class="text-sm font-medium">{{ __('Loading…') }}</p>
        </div>
    </template>
    <template data-mobile-directions-sheet>
        <dialog aria-labelledby="mobile-directions-heading" data-directions-sheet
            class="mx-auto mt-auto mb-0 w-full max-w-lg rounded-t-2xl bg-white p-4 pb-[calc(1rem+env(safe-area-inset-bottom))] text-zinc-950 shadow-xl backdrop:bg-zinc-950/40 dark:bg-zinc-900 dark:text-white">
            <h2 id="mobile-directions-heading" class="text-base font-semibold">{{ __('Get directions with') }}</h2>
            <ul class="mt-3 divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-950/5 dark:divide-white/10 dark:border-white/10">
                @foreach (\App\Support\Mobile\Directions::appLabels() as $app => $label)
                    <li>
                        <a data-directions-app="{{ $app }}"
                            class="flex items-center justify-between gap-3 px-4 py-3 text-sm font-medium transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">
                            {{ $label }}
                            <x-heroicon-o-chevron-right class="size-4 text-zinc-400 dark:text-zinc-500" />
                        </a>
                    </li>
                @endforeach
                <li>
                    <button type="button" data-directions-copy data-label-copied="{{ __('Address copied') }}"
                        class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left text-sm font-medium transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">
                        <span data-directions-copy-label>{{ __('Copy address') }}</span>
                        <x-heroicon-o-clipboard-document class="size-4 text-zinc-400 dark:text-zinc-500" />
                    </button>
                </li>
            </ul>
            <label class="mt-3 flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" data-directions-remember
                    class="size-4 rounded border-zinc-300 text-sky-600 dark:border-white/20 dark:bg-zinc-800">
                {{ __('Remember my choice') }}
            </label>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('You can change this in Settings.') }}</p>
            <button type="button" data-directions-cancel
                class="mt-4 w-full rounded-lg bg-zinc-100 px-3 py-2.5 text-sm font-semibold text-zinc-700 transition-colors hover:bg-zinc-200 dark:bg-white/5 dark:text-zinc-200 dark:hover:bg-white/10">
                {{ __('Cancel') }}
            </button>
        </dialog>
    </template>
    <div class="flex min-h-dvh flex-col">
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
                @if (is_array($headerAction) && filled($headerAction['url'] ?? null))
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

        <main class="mobile-main mx-auto w-full max-w-lg flex-1 px-4 pt-4 pb-[calc(6rem+env(safe-area-inset-bottom))]">
            {{ $slot }}
        </main>

        @include('mobile.partials.tab-bar', ['tab' => $tab])
    </div>
</body>

</html>
