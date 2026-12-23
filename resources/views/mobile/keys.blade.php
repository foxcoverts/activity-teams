<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl">
    <div class="space-y-6">
        @if ($keys === [])
            <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('No keys recorded.') }}</p>
        @else
            <ul
                class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-950/5 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-zinc-900">
                @foreach ($keys as $key)
                    <li>
                        <a href="{{ $key['url'] }}" data-mobile-nav="push"
                            class="flex items-center gap-3 px-4 py-3.5 transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">
                            <x-heroicon-o-key class="size-5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                            <span class="min-w-0 flex-1 space-y-0.5">
                                <span class="block truncate text-sm font-medium text-zinc-950 dark:text-white">{{ $key['name'] }}</span>
                                @if (filled($key['unlocks']))
                                    <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $key['unlocks'] }}</span>
                                @endif
                            </span>
                            <x-heroicon-o-chevron-right class="size-5 shrink-0 text-zinc-400 dark:text-zinc-500" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        <a href="{{ $filamentUrl }}"
            class="inline-flex items-center gap-2 text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
            <span>{{ __('Open on full site') }}</span>
            <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
        </a>
    </div>
</x-mobile.layout>
