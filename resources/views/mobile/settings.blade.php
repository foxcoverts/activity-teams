<x-mobile.layout :title="$title" :tab="$tab" :back-url="$backUrl">
    <section class="space-y-4">
        <p class="text-sm text-slate-600 dark:text-slate-400">
            {{ __('App settings for this phone client. Preferences stay on this device.') }}
        </p>

        <ul
            class="divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            <li class="space-y-3 px-4 py-3.5">
                <div>
                    <p class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ __('Appearance') }}</p>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        {{ __('Choose light, dark, or follow this device.') }}
                    </p>
                </div>

                <div role="radiogroup" aria-label="{{ __('Appearance') }}" data-mobile-appearance
                    class="grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-950">
                    @foreach ([
                        'system' => __('System'),
                        'light' => __('Light'),
                        'dark' => __('Dark'),
                    ] as $value => $label)
                        <button type="button" role="radio" data-appearance="{{ $value }}" data-selected="false"
                            aria-checked="false"
                            class="rounded-lg px-2 py-2 text-center text-sm font-medium text-slate-600 transition-colors data-[selected=true]:bg-white data-[selected=true]:text-slate-900 data-[selected=true]:shadow-sm dark:text-slate-300 dark:data-[selected=true]:bg-slate-800 dark:data-[selected=true]:text-slate-100">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </li>
            <li class="space-y-1 px-4 py-3.5">
                <p class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ __('Offline') }}</p>
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    {{ __('Bookings for today and tomorrow are saved on this phone so you can open them without a connection.') }}
                </p>
                <p class="text-sm text-slate-600 dark:text-slate-400" role="status" data-mobile-offline-status
                    data-label-complete="{{ __('Last saved :time.') }}"
                    data-label-partial="{{ __('Partly saved :time. Some details could not be saved.') }}"
                    data-label-none="{{ __('Not saved yet. Open Bookings while online to save them.') }}"
                    data-label-unavailable="{{ __('Offline storage isn’t available in this browser.') }}">
                    {{ __('Not saved yet. Open Bookings while online to save them.') }}
                </p>
            </li>
        </ul>
    </section>
</x-mobile.layout>
