<x-mobile.layout :title="$title" :tab="$tab" :headerAction="$headerAction" ptr="inbox">
    @if (session('status'))
        <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-100"
            role="status">
            {{ session('status') }}
        </p>
    @endif

    <div data-mobile-inbox data-mobile-inbox-url="{{ route('mobile.data.inbox') }}"
        data-mobile-inbox-unread-label="{{ __('Unread') }}">
        <template data-mobile-inbox-empty>
            <section class="space-y-3">
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    {{ __('Nothing in your inbox right now.') }}
                </p>
                <a href="{{ $filamentUrl }}"
                    class="inline-flex items-center gap-2 text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
                    <span>{{ __('Open on full site') }}</span>
                    <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
                </a>
            </section>
        </template>

        @if ($notifications->isEmpty())
            <section class="space-y-3">
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    {{ __('Nothing in your inbox right now.') }}
                </p>
                <a href="{{ $filamentUrl }}"
                    class="inline-flex items-center gap-2 text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
                    <span>{{ __('Open on full site') }}</span>
                    <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
                </a>
            </section>
        @else
            <ul class="space-y-2">
                @foreach ($rows as $row)
                    <li>
                        <a href="{{ $row['open_url'] }}"
                            @if ($row['opens_on_mobile']) data-mobile-nav="push" @endif
                            @class([
                                'flex gap-3 rounded-xl border px-3 py-3 transition-colors',
                                'border-slate-200 bg-white hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:hover:bg-slate-800/80' => $row['unread'],
                                'border-slate-200 bg-slate-100 hover:bg-slate-200/70 dark:border-slate-800 dark:bg-slate-900/70 dark:hover:bg-slate-900' => ! $row['unread'],
                            ])>
                            <div class="relative mt-0.5 size-2.5 shrink-0">
                                @if ($row['unread'])
                                    <span class="absolute inset-0 rounded-full bg-sky-600 dark:bg-sky-400"
                                        aria-hidden="true"></span>
                                    <span class="sr-only">{{ __('Unread') }}</span>
                                @endif
                            </div>
                            <div class="min-w-0 flex-1 space-y-1">
                                <p @class([
                                    'text-sm text-slate-900 dark:text-slate-100',
                                    'font-semibold' => $row['unread'],
                                    'font-medium' => ! $row['unread'],
                                ])>
                                    {{ $row['title'] }}
                                </p>
                                @if (filled($row['context']))
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $row['context'] }}</p>
                                @endif
                                @if (filled($row['body']))
                                    <p class="line-clamp-2 text-sm text-slate-600 dark:text-slate-300">{{ $row['body'] }}
                                    </p>
                                @endif
                                @if (filled($row['when_label']))
                                    <p class="text-xs text-slate-400 dark:text-slate-500">{{ $row['when_label'] }}</p>
                                @endif
                            </div>
                            @if ($row['opens_on_mobile'])
                                <x-heroicon-o-chevron-right
                                    class="mt-0.5 size-5 shrink-0 text-slate-400 dark:text-slate-500" />
                            @else
                                <x-heroicon-o-arrow-right-start-on-rectangle
                                    class="mt-0.5 size-5 shrink-0 text-slate-400 dark:text-slate-500" />
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-mobile.layout>
