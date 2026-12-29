@php
    $markdown = 'space-y-3 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300 [&_p]:my-0 [&_ul]:my-0 [&_ul]:list-disc [&_ul]:space-y-1.5 [&_ul]:pl-5 [&_ol]:my-0 [&_ol]:list-decimal [&_ol]:space-y-1.5 [&_ol]:pl-5 [&_li]:my-0 [&_h1]:font-semibold [&_h2]:font-semibold [&_h3]:font-semibold [&_a]:text-sky-700 [&_a]:underline dark:[&_a]:text-sky-400';
@endphp

<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl" :share="$post['share']">
    <article class="space-y-4 rounded-xl border border-zinc-950/5 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
        <header class="space-y-2">
            <h2 class="text-base font-semibold text-zinc-950 dark:text-white">{{ $post['title'] }}</h2>
            @if (filled($post['byline']))
                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $post['byline'] }}</p>
            @endif
            @if (filled($post['team_name']))
                <div class="flex flex-wrap items-center gap-2">
                    <x-mobile.chip :color="$post['team_color']">
                        <x-heroicon-o-user-group class="size-3.5 shrink-0" />
                        {{ $post['team_name'] }}
                    </x-mobile.chip>
                </div>
            @endif
        </header>
        <div class="{{ $markdown }} border-t border-zinc-200 pt-4 dark:border-white/10" data-mobile-news-body>
            {!! $post['body_html'] !!}
        </div>
    </article>
</x-mobile.layout>
