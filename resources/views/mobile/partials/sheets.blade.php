<x-mobile.sheet name="directions" :heading="__('Get directions with')">
    @foreach (\App\Support\Mobile\Directions::appLabels() as $app => $label)
        <x-mobile.sheet-item as="a" :data-directions-app="$app">{{ $label }}</x-mobile.sheet-item>
    @endforeach
    <x-mobile.sheet-item data-sheet-copy data-label-copied="{{ __('Address copied') }}" icon="heroicon-o-clipboard-document">
        {{ __('Copy address') }}
    </x-mobile.sheet-item>

    <x-slot:footer>
        <label class="mt-3 flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
            <input type="checkbox" data-directions-remember
                class="size-4 rounded border-zinc-300 text-sky-600 dark:border-white/20 dark:bg-zinc-800">
            {{ __('Remember my choice') }}
        </label>
        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('You can change this in Settings.') }}</p>
    </x-slot:footer>
</x-mobile.sheet>

<x-mobile.sheet name="share" :heading="__('Share')">
    <x-mobile.sheet-item data-sheet-copy data-label-copied="{{ __('Link copied') }}" icon="heroicon-o-link">
        {{ __('Copy link') }}
    </x-mobile.sheet-item>
    <x-mobile.sheet-item data-share-send icon="heroicon-o-paper-airplane">
        {{ __('Send to someone') }}
    </x-mobile.sheet-item>
    <x-mobile.sheet-item as="a" data-share-calendar data-needs-connection icon="heroicon-o-calendar-days">
        {{ __('Add to calendar') }}
    </x-mobile.sheet-item>
    <x-mobile.sheet-item type="submit" form="mobile-share-email-invite" data-share-email-invite data-needs-connection icon="heroicon-o-envelope">
        {{ __('Email me the invite') }}
    </x-mobile.sheet-item>

    <x-slot:footer>
        <form id="mobile-share-email-invite" method="post" hidden>
            @unless ($offline)
                @csrf
            @endunless
        </form>
        <p data-sheet-offline-note hidden class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
            {{ __('Calendar options need a connection.') }}
        </p>
    </x-slot:footer>
</x-mobile.sheet>

<x-mobile.sheet name="select" heading="">
    <x-slot:footer>
        <label class="mt-3 block" data-mobile-select-search-wrap hidden>
            <span class="sr-only">{{ __('Search') }}</span>
            <input
                type="search"
                data-mobile-picker-search
                placeholder="{{ __('Search') }}"
                class="block w-full rounded-lg border border-zinc-950/10 bg-white px-3 py-2.5 text-sm text-zinc-950 focus:border-sky-600 focus:ring-2 focus:ring-sky-600/20 focus:outline-none dark:border-white/10 dark:bg-zinc-900 dark:text-white"
            >
        </label>
        <ul class="mt-3 max-h-72 divide-y divide-zinc-200 overflow-y-auto overflow-x-hidden rounded-xl border border-zinc-950/5 dark:divide-white/10 dark:border-white/10" data-mobile-select-list></ul>
    </x-slot:footer>
</x-mobile.sheet>
