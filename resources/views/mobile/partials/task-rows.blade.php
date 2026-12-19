@php
    use App\Support\Palette;

    /** @var list<array{summary: string, due_label: ?string, overdue: bool, venue_name: ?string, team_name: ?string, team_color: mixed, url: string}> $tasks */
@endphp

<ul
    class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
    @foreach ($tasks as $task)
        <li>
            <a href="{{ $task['url'] }}"
                class="flex items-start gap-2 px-3 py-3 transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/80">
                <div class="min-w-0 flex-1 space-y-2">
                    <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $task['summary'] }}</p>
                    @if (filled($task['due_label']) || filled($task['venue_name']) || filled($task['team_name']))
                        <div class="flex flex-wrap items-center gap-2">
                            @if (filled($task['due_label']))
                                <x-mobile.chip :color="$task['overdue'] ? Palette::destructive() : null">
                                    <x-heroicon-o-clock class="size-3.5 shrink-0" />
                                    {{ $task['due_label'] }}
                                </x-mobile.chip>
                            @endif
                            @if (filled($task['venue_name']))
                                <x-mobile.chip>
                                    <x-heroicon-o-map-pin class="size-3.5 shrink-0" />
                                    {{ $task['venue_name'] }}
                                </x-mobile.chip>
                            @endif
                            @if (filled($task['team_name']))
                                <x-mobile.chip :color="$task['team_color']">
                                    <x-heroicon-o-user-group class="size-3.5 shrink-0" />
                                    {{ $task['team_name'] }}
                                </x-mobile.chip>
                            @endif
                        </div>
                    @endif
                </div>
                <x-heroicon-o-arrow-right-start-on-rectangle
                    class="mt-0.5 size-5 shrink-0 text-slate-400 dark:text-slate-500" />
            </a>
        </li>
    @endforeach
</ul>
