<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl ?? null">
    @if (($rows ?? []) === [] && filled($empty ?? null))
        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $empty }}</p>
    @else
        <ul
            class="divide-y divide-zinc-200 overflow-hidden rounded-2xl border border-zinc-950/5 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-zinc-900">
            @foreach ($rows as $row)
                <li>
                    <a href="{{ $row['url'] }}"
                        @if (! ($row['external'] ?? false)) data-mobile-nav="push" data-mobile-prefetch="menu" @endif
                        class="flex items-center gap-3 px-4 py-3.5 text-sm font-medium text-zinc-950 transition-colors hover:bg-zinc-50 dark:text-white dark:hover:bg-white/5">
                        @if (filled($row['avatar_url'] ?? null))
                            <img src="{{ $row['avatar_url'] }}" alt=""
                                class="size-8 shrink-0 rounded-lg bg-zinc-100 dark:bg-zinc-800" width="32"
                                height="32">
                        @elseif (filled($row['icon'] ?? null) && str_contains((string) $row['icon'], '-'))
                            <x-dynamic-component :component="$row['icon']"
                                class="size-5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                        @elseif (filled($row['icon'] ?? null))
                            <x-filament::icon :icon="$row['icon']"
                                class="size-5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                        @endif
                        <span class="min-w-0 flex-1 truncate">{{ $row['label'] }}</span>
                        @if ($row['external'] ?? false)
                            <x-heroicon-o-arrow-right-start-on-rectangle
                                class="size-5 shrink-0 text-zinc-400 dark:text-zinc-500" />
                        @else
                            <x-heroicon-o-chevron-right class="size-5 shrink-0 text-zinc-400 dark:text-zinc-500" />
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

    @if (filled($signOutUrl ?? null))
        <form method="post" action="{{ $signOutUrl }}" data-mobile-sign-out
            class="mt-6 overflow-hidden rounded-2xl border border-zinc-950/5 bg-white dark:border-white/10 dark:bg-zinc-900">
            @csrf
            <button type="submit"
                class="flex w-full items-center gap-3 px-4 py-3.5 text-left text-sm font-medium text-zinc-950 transition-colors hover:bg-zinc-50 dark:text-white dark:hover:bg-white/5">
                <x-heroicon-o-arrow-right-start-on-rectangle class="size-5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                <span class="min-w-0 flex-1 truncate">{{ __('Sign out') }}</span>
            </button>
        </form>
    @endif
</x-mobile.layout>
