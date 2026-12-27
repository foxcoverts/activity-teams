@php
    /** @var array{summary: string, items: list<array<string, mixed>>, hidden_past_count?: int} $related */
    $hiddenPast = (int) ($related['hidden_past_count'] ?? 0);
@endphp

<details data-mobile-related-bookings
    class="group/related overflow-hidden rounded-xl border border-zinc-950/5 bg-white open:shadow-sm dark:border-white/10 dark:bg-zinc-900">
    <summary
        class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
        <x-heroicon-o-chevron-right
            class="size-4 shrink-0 text-zinc-400 transition-transform group-open/related:rotate-90 dark:text-zinc-500" />
        <span class="min-w-0 flex-1">{{ $related['summary'] }}</span>
    </summary>
    <div class="border-t border-zinc-200 dark:border-white/10">
        @if ($hiddenPast > 0)
            <div class="px-3 pt-3">
                <button type="button" data-mobile-show-past
                    class="text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
                    <span data-mobile-show-past-label>{{ __('Show past') }}</span>
                    <span data-mobile-hide-past-label hidden>{{ __('Hide past') }}</span>
                </button>
            </div>
        @endif
        <ul class="divide-y divide-zinc-200 dark:divide-white/10">
            @foreach ($related['items'] as $item)
                <li @if ($item['past'] ?? false) data-mobile-past-booking hidden @endif>
                    <a href="{{ $item['url'] }}" data-mobile-nav="push"
                        class="flex items-center gap-3 px-3 py-2.5 transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">
                        <p class="min-w-0 flex-1 text-sm font-medium text-zinc-950 dark:text-white">
                            {{ $item['label'] }}
                            @if ($item['past'] ?? false)
                                <span class="font-normal text-zinc-500 dark:text-zinc-400">({{ __('past') }})</span>
                            @endif
                        </p>
                        <x-heroicon-o-chevron-right
                            class="size-5 shrink-0 text-zinc-400 dark:text-zinc-500" />
                    </a>
                </li>
            @endforeach
        </ul>
        @if ($hiddenPast > 0 && collect($related['items'])->every(fn (array $item): bool => (bool) ($item['past'] ?? false)))
            <p class="px-3 py-3 text-sm text-zinc-600 dark:text-zinc-400" data-mobile-no-upcoming>
                {{ __('No upcoming related bookings.') }}
            </p>
        @endif
    </div>
</details>
