<details
    class="group/guest overflow-hidden rounded-xl border border-zinc-950/5 bg-white open:shadow-sm dark:border-white/10 dark:bg-zinc-900"
    data-mobile-keys-today>
    <summary
        class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
        <x-heroicon-o-chevron-right
            class="size-4 shrink-0 text-zinc-400 transition-transform group-open/guest:rotate-90 dark:text-zinc-500" />
        <span class="min-w-0 flex-1 truncate">{{ __('Key holders') }}</span>
        <span @class([
            'text-xs font-normal',
            'text-amber-950 dark:text-amber-100' => $keysToday['missing'],
            'text-zinc-500 dark:text-zinc-400' => ! $keysToday['missing'],
        ])>
            {{ $keysToday['count'] }}
        </span>
    </summary>
    @if ($keysToday['missing'])
        <p class="border-t border-zinc-200 px-3 py-2.5 text-sm font-medium text-amber-950 dark:border-white/10 dark:text-amber-100">
            {{ $keysToday['summary'] }}
        </p>
    @else
        <ul class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-white/10 dark:border-white/10">
            @foreach ($keysToday['people'] as $person)
                @php
                    $rowClass = 'flex items-center gap-3 px-3 py-2.5';
                    $meta = collect([$person['status_label'], $person['keys_label']])->filter()->implode(' · ');
                @endphp
                <li>
                    @if ($person['can_open'] && filled($person['url']))
                        <a href="{{ $person['url'] }}" data-mobile-nav="push"
                            class="{{ $rowClass }} transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">
                            <img src="{{ $person['avatar_url'] }}" alt=""
                                class="size-8 shrink-0 rounded-full bg-zinc-100 dark:bg-zinc-800"
                                width="32" height="32">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-zinc-950 dark:text-white">
                                    {{ $person['name'] }}
                                </p>
                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $meta }}
                                </p>
                            </div>
                            <x-heroicon-o-chevron-right
                                class="size-5 shrink-0 text-zinc-400 dark:text-zinc-500" />
                        </a>
                    @else
                        <div class="{{ $rowClass }}">
                            <img src="{{ $person['avatar_url'] }}" alt=""
                                class="size-8 shrink-0 rounded-full bg-zinc-100 dark:bg-zinc-800"
                                width="32" height="32">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-zinc-950 dark:text-white">
                                    {{ $person['name'] }}
                                </p>
                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $meta }}
                                </p>
                            </div>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</details>
