@props([
    'name',
    'heading',
    'intro' => null,
    'footer' => null,
    'cancelSheet' => null,
])

{{-- Cloned by resources/js/mobile/sheet.ts: shared sheets live in the layout body (mobile.partials.sheets), page-specific ones in main. --}}
<template data-mobile-sheet="{{ $name }}">
    <dialog aria-labelledby="mobile-sheet-{{ $name }}-heading" data-mobile-sheet="{{ $name }}"
        {{ $attributes->class('mobile-sheet mx-auto mt-auto mb-0 w-full max-w-lg rounded-t-2xl bg-white p-4 pb-[calc(1rem+env(safe-area-inset-bottom))] text-zinc-950 shadow-xl dark:bg-zinc-900 dark:text-white') }}>
        <h2 id="mobile-sheet-{{ $name }}-heading" class="text-base font-semibold">{{ $heading }}</h2>
        @if (filled($intro))
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $intro }}</p>
        @endif
        @unless ($slot->isEmpty())
            <ul class="mt-3 divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-950/5 dark:divide-white/10 dark:border-white/10">
                {{ $slot }}
            </ul>
        @endunless
        {{ $footer }}
        <button type="button"
            @if (filled($cancelSheet)) data-mobile-sheet-open="{{ $cancelSheet }}" @else data-mobile-sheet-cancel @endif
            class="mt-4 w-full rounded-lg bg-zinc-100 px-3 py-2.5 text-sm font-semibold text-zinc-700 transition-colors hover:bg-zinc-200 dark:bg-white/5 dark:text-zinc-200 dark:hover:bg-white/10">
            {{ __('Cancel') }}
        </button>
    </dialog>
</template>
