<x-mobile.layout :title="$title" :tab="$tab">
    {{-- Temporary until MVP: protect members who install early. Remove this notice when the member-phone MVP ships. --}}
    <section
        class="rounded-2xl border border-sky-200 bg-sky-50 px-4 py-5 text-sky-950 dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-50"
        data-mobile-dev-notice>
        <h2 class="text-base font-semibold">{{ __('The mobile app is in development') }}</h2>
        <p class="mt-2 text-sm leading-relaxed text-sky-900/90 dark:text-sky-100/90">
            {{ __('You can look around this shell, but day-to-day bookings, inbox, and account tools still live on the full site for now.') }}
        </p>
        <a href="{{ route('mobile.full-site') }}"
            class="mt-4 inline-flex items-center gap-2 rounded-xl bg-sky-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-sky-500 dark:bg-sky-500 dark:hover:bg-sky-400">
            <span>{{ __('Open full site') }}</span>
            <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
        </a>
    </section>
</x-mobile.layout>
