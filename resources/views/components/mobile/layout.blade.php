@props([
    'title',
    'tab' => null,
    'backUrl' => null,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0ea5e9">
    <title>{{ $title . ' — ' . config('app.name') }}</title>
    @include('partials.browser-icons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="font-sans antialiased bg-slate-50 text-slate-900">
    <div class="mx-auto flex min-h-dvh max-w-lg flex-col">
        <header class="sticky top-0 z-20 border-b border-slate-200 bg-white/95 px-4 py-3 backdrop-blur">
            <div class="flex items-center gap-3">
                @if (filled($backUrl))
                    <a href="{{ $backUrl }}"
                        class="inline-flex items-center justify-center rounded-lg p-1.5 text-slate-600 hover:bg-slate-100"
                        aria-label="{{ __('Back') }}">
                        <x-heroicon-o-chevron-left class="size-6" />
                    </a>
                @endif
                <h1 class="min-w-0 flex-1 truncate text-lg font-semibold tracking-tight">
                    {{ $title }}
                </h1>
            </div>
        </header>

        <main class="flex-1 px-4 py-4 pb-24">
            {{ $slot }}
        </main>

        @include('mobile.partials.tab-bar', ['tab' => $tab])
    </div>
</body>

</html>
