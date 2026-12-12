<x-mobile.layout :title="$title" :tab="$tab">
    <section class="space-y-3">
        <p class="text-sm text-slate-600 dark:text-slate-400">
            {{ __('Your bookings agenda will appear here.') }}
        </p>
        <a href="{{ $filamentUrl }}"
            class="inline-flex items-center gap-2 text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
            <span>{{ __('Open on full site') }}</span>
            <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
        </a>
    </section>
</x-mobile.layout>
