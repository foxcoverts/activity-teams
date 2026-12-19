<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl ?? null">
    @if (($rows ?? []) === [] && filled($empty ?? null))
        <p class="text-sm text-slate-600 dark:text-slate-400">{{ $empty }}</p>
    @else
        <ul
            class="divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            @foreach ($rows as $row)
                <li>
                    <a href="{{ $row['url'] }}"
                        @if (! ($row['external'] ?? false)) data-mobile-nav="push" @endif
                        class="flex items-center gap-3 px-4 py-3.5 text-sm font-medium text-slate-900 transition-colors hover:bg-slate-50 dark:text-slate-100 dark:hover:bg-slate-800/80">
                        @if (filled($row['avatar_url'] ?? null))
                            <img src="{{ $row['avatar_url'] }}" alt=""
                                class="size-8 shrink-0 rounded-lg bg-slate-100 dark:bg-slate-800" width="32"
                                height="32">
                        @elseif (filled($row['icon'] ?? null) && str_contains((string) $row['icon'], '-'))
                            <x-dynamic-component :component="$row['icon']"
                                class="size-5 shrink-0 text-slate-500 dark:text-slate-400" />
                        @elseif (filled($row['icon'] ?? null))
                            <x-filament::icon :icon="$row['icon']"
                                class="size-5 shrink-0 text-slate-500 dark:text-slate-400" />
                        @endif
                        <span class="min-w-0 flex-1 truncate">{{ $row['label'] }}</span>
                        @if ($row['external'] ?? false)
                            <x-heroicon-o-arrow-right-start-on-rectangle
                                class="size-5 shrink-0 text-slate-400 dark:text-slate-500" />
                        @else
                            <x-heroicon-o-chevron-right class="size-5 shrink-0 text-slate-400 dark:text-slate-500" />
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-mobile.layout>
