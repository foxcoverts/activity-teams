@php
    use App\Support\Palette;
@endphp

<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl">
    @if ($posts === [])
        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('No news has been published yet.') }}</p>
    @else
        <ul class="space-y-2">
            @foreach ($posts as $post)
                <li>
                    <a href="{{ $post['url'] }}" data-mobile-nav="push" data-mobile-prefetch="never"
                        class="flex gap-3 rounded-xl border border-zinc-950/5 bg-white px-3 py-3 transition-colors hover:bg-zinc-50 dark:border-white/10 dark:bg-zinc-900 dark:hover:bg-zinc-800">
                        <div class="min-w-0 flex-1 space-y-2">
                            <div class="space-y-0.5">
                                <p class="text-sm font-semibold text-zinc-950 dark:text-white">{{ $post['title'] }}</p>
                                @if (filled($post['byline']))
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $post['byline'] }}</p>
                                @endif
                            </div>
                            @if ($post['is_new'] || filled($post['team_name']))
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($post['is_new'])
                                        <x-mobile.chip :color="Palette::informative()">{{ __('New') }}</x-mobile.chip>
                                    @endif
                                    @if (filled($post['team_name']))
                                        <x-mobile.chip :color="$post['team_color']">
                                            <x-heroicon-o-user-group class="size-3.5 shrink-0" />
                                            {{ $post['team_name'] }}
                                        </x-mobile.chip>
                                    @endif
                                </div>
                            @endif
                            <p class="line-clamp-3 text-sm text-zinc-600 dark:text-zinc-300">{{ $post['excerpt'] }}</p>
                        </div>
                        <x-heroicon-o-chevron-right class="mt-0.5 size-5 shrink-0 text-zinc-400 dark:text-zinc-500" />
                    </a>
                </li>
            @endforeach
        </ul>

        @if (filled($next_page_url))
            <div class="mt-6">
                <a href="{{ $next_page_url }}" data-mobile-nav="push"
                    class="inline-flex items-center gap-2 text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
                    {{ __('Older news') }}
                    <x-heroicon-o-chevron-right class="size-5" />
                </a>
            </div>
        @endif
    @endif
</x-mobile.layout>
