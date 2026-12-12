<x-mobile.layout :title="$title" :tab="$tab" :back-url="$backUrl">
    <section class="space-y-4">
        <p class="text-sm text-slate-600 dark:text-slate-400">
            {{ __('App settings for this phone client. Preferences and diagnostics will collect here as the mobile app grows.') }}
        </p>

        <ul
            class="divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            <li class="px-4 py-3.5">
                <p class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ __('Appearance') }}</p>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                    {{ __('Follows your device light or dark setting for now. A manual toggle can live here later.') }}
                </p>
            </li>
        </ul>
    </section>
</x-mobile.layout>
