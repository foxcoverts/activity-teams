@props([
    'name',
    'heading',
    'footer' => null,
])

{{-- Cloned by resources/js/mobile/sheet.js. Lives in the layout body, outside main, so it survives screen swaps and the offline shell. --}}
<template data-mobile-sheet="{{ $name }}">
    <dialog aria-labelledby="mobile-sheet-{{ $name }}-heading" data-mobile-sheet="{{ $name }}"
        class="mx-auto mt-auto mb-0 w-full max-w-lg rounded-t-2xl bg-white p-4 pb-[calc(1rem+env(safe-area-inset-bottom))] text-zinc-950 shadow-xl backdrop:bg-zinc-950/40 dark:bg-zinc-900 dark:text-white">
        <h2 id="mobile-sheet-{{ $name }}-heading" class="text-base font-semibold">{{ $heading }}</h2>
        <ul class="mt-3 divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-950/5 dark:divide-white/10 dark:border-white/10">
            {{ $slot }}
        </ul>
        {{ $footer }}
        <button type="button" data-mobile-sheet-cancel
            class="mt-4 w-full rounded-lg bg-zinc-100 px-3 py-2.5 text-sm font-semibold text-zinc-700 transition-colors hover:bg-zinc-200 dark:bg-white/5 dark:text-zinc-200 dark:hover:bg-white/10">
            {{ __('Cancel') }}
        </button>
    </dialog>
</template>
