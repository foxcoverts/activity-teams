<x-mobile.layout :title="$title" :tab="$tab" :back-url="$backUrl">
    <section class="space-y-4">
        <p class="text-sm text-zinc-600 dark:text-zinc-400">
            {{ __('App settings for this phone client. Preferences stay on this device.') }}
        </p>

        <ul
            class="divide-y divide-zinc-200 overflow-hidden rounded-2xl border border-zinc-950/5 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-zinc-900">
            <li class="space-y-3 px-4 py-3.5">
                <div>
                    <p class="text-sm font-medium text-zinc-950 dark:text-white">{{ __('Appearance') }}</p>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                        {{ __('Choose light, dark, or follow this device.') }}
                    </p>
                </div>

                <div role="radiogroup" aria-label="{{ __('Appearance') }}" data-mobile-appearance
                    class="grid grid-cols-3 gap-1 rounded-xl bg-zinc-100 p-1 dark:bg-zinc-950">
                    @foreach ([
                        'system' => __('System'),
                        'light' => __('Light'),
                        'dark' => __('Dark'),
                    ] as $value => $label)
                        <button type="button" role="radio" data-appearance="{{ $value }}" data-selected="false"
                            aria-checked="false"
                            class="rounded-lg px-2 py-2 text-center text-sm font-medium text-zinc-600 transition-colors data-[selected=true]:bg-white data-[selected=true]:text-zinc-950 data-[selected=true]:shadow-sm dark:text-zinc-300 dark:data-[selected=true]:bg-zinc-800 dark:data-[selected=true]:text-zinc-100">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </li>
            <li class="space-y-3 px-4 py-3.5">
                <div>
                    <p class="text-sm font-medium text-zinc-950 dark:text-white">{{ __('Directions app') }}</p>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                        {{ __('Which app opens when you tap Directions on a booking.') }}
                    </p>
                </div>

                <div role="radiogroup" aria-label="{{ __('Directions app') }}" data-mobile-directions-setting
                    class="grid gap-1 rounded-xl bg-zinc-100 p-1 dark:bg-zinc-950">
                    @foreach (['ask' => __('Ask every time'), ...\App\Support\Mobile\Directions::appLabels()] as $value => $label)
                        <button type="button" role="radio" data-directions-choice="{{ $value }}" data-selected="false"
                            aria-checked="false" @if ($value !== 'ask') hidden @endif
                            class="rounded-lg px-3 py-2 text-left text-sm font-medium text-zinc-600 transition-colors data-[selected=true]:bg-white data-[selected=true]:text-zinc-950 data-[selected=true]:shadow-sm dark:text-zinc-300 dark:data-[selected=true]:bg-zinc-800 dark:data-[selected=true]:text-zinc-100">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </li>
            <li class="space-y-1 px-4 py-3.5">
                <p class="text-sm font-medium text-zinc-950 dark:text-white">{{ __('Offline') }}</p>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">
                    {{ __('Bookings for today and tomorrow are saved on this phone so you can open them without a connection.') }}
                </p>
                <p class="text-sm text-zinc-600 dark:text-zinc-400" role="status" data-mobile-offline-status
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
