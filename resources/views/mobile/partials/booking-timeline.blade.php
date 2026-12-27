@php
    /** @var array{summary: string, items: list<array{id: string, when_label: string, html: string}>} $timeline */
@endphp

<details data-mobile-timeline
    class="group/timeline overflow-hidden rounded-xl border border-zinc-950/5 bg-white open:shadow-sm dark:border-white/10 dark:bg-zinc-900">
    <summary
        class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
        <x-heroicon-o-chevron-right
            class="size-4 shrink-0 text-zinc-400 transition-transform group-open/timeline:rotate-90 dark:text-zinc-500" />
        <span class="min-w-0 flex-1">{{ $timeline['summary'] }}</span>
    </summary>
    <ol class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-white/10 dark:border-white/10">
        @foreach ($timeline['items'] as $item)
            <li class="space-y-1 px-3 py-2.5">
                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $item['when_label'] }}</p>
                <div class="text-sm leading-relaxed text-zinc-700 dark:text-zinc-300 [&_ul]:mt-1 [&_ul]:list-disc [&_ul]:space-y-1 [&_ul]:pl-5">
                    {!! $item['html'] !!}
                </div>
            </li>
        @endforeach
    </ol>
</details>
