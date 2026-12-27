@php
    use App\Support\Palette;

    /** @var list<array<string, mixed>> $tasks */
    $showComplete = (bool) ($showComplete ?? false);
@endphp

<ul
    class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-950/5 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-zinc-900">
    @foreach ($tasks as $task)
        <li class="flex items-stretch">
            @if ($showComplete && ($task['can_complete'] ?? false))
                <form method="post" action="{{ $task['complete_url'] }}" class="flex items-center pl-3">
                    @csrf
                    <button type="submit"
                        class="flex size-7 shrink-0 items-center justify-center rounded-full border-2 border-zinc-300 text-zinc-400 transition-colors hover:border-emerald-500 hover:text-emerald-600 dark:border-zinc-600 dark:hover:border-emerald-400"
                        aria-label="{{ __('Mark complete') }}">
                        <x-heroicon-o-check class="size-4" />
                    </button>
                </form>
            @endif
            <a href="{{ $task['url'] }}"
                @if (! ($task['external'] ?? true)) data-mobile-nav="push" data-mobile-prefetch="never" @endif
                class="flex min-w-0 flex-1 items-start gap-2 px-3 py-3 transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">
                <div class="min-w-0 flex-1 space-y-2">
                    <p class="text-sm font-semibold text-zinc-950 dark:text-white">{{ $task['summary'] }}</p>
                    @if (filled($task['due_label'] ?? null) || filled($task['venue_name'] ?? null) || filled($task['team_name'] ?? null) || filled($task['response_label'] ?? null) || filled($task['assignee_label'] ?? null))
                        <div class="flex flex-wrap items-center gap-2">
                            @if (filled($task['due_label'] ?? null))
                                <x-mobile.chip :color="($task['overdue'] ?? false) ? Palette::destructive() : null">
                                    <x-heroicon-o-clock class="size-3.5 shrink-0" />
                                    {{ $task['due_label'] }}
                                </x-mobile.chip>
                            @endif
                            @if (filled($task['venue_name'] ?? null))
                                <x-mobile.chip>
                                    <x-heroicon-o-map-pin class="size-3.5 shrink-0" />
                                    {{ $task['venue_name'] }}
                                </x-mobile.chip>
                            @endif
                            @if (filled($task['team_name'] ?? null))
                                <x-mobile.chip :color="$task['team_color'] ?? null">
                                    <x-heroicon-o-user-group class="size-3.5 shrink-0" />
                                    {{ $task['team_name'] }}
                                </x-mobile.chip>
                            @endif
                            @if (filled($task['assignee_label'] ?? null))
                                <x-mobile.chip>
                                    <x-heroicon-o-user class="size-3.5 shrink-0" />
                                    {{ $task['assignee_label'] }}
                                </x-mobile.chip>
                            @endif
                            @if (filled($task['response_label'] ?? null))
                                <x-mobile.chip :color="$task['response_color'] ?? null">
                                    {{ $task['response_label'] }}
                                </x-mobile.chip>
                            @endif
                        </div>
                    @endif
                </div>
                @if ($task['external'] ?? true)
                    <x-heroicon-o-arrow-right-start-on-rectangle
                        class="mt-0.5 size-5 shrink-0 text-zinc-400 dark:text-zinc-500" />
                @else
                    <x-heroicon-o-chevron-right
                        class="mt-0.5 size-5 shrink-0 text-zinc-400 dark:text-zinc-500" />
                @endif
            </a>
        </li>
    @endforeach
</ul>
