@php
    use App\Support\Palette;

    /** @var list<array<string, mixed>> $tasks */
    $showComplete = (bool) ($showComplete ?? false);
@endphp

<ul
    class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-950/5 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-zinc-900">
    @foreach ($tasks as $task)
        <li class="flex items-stretch">
            @if ($showComplete)
                @include('mobile.partials.task-leading', ['task' => $task])
            @endif
            <a href="{{ $task['url'] }}"
                @if (! ($task['external'] ?? true)) data-mobile-nav="push" data-mobile-prefetch="never" @endif
                class="flex min-w-0 flex-1 items-start gap-2 px-3 py-3 transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">
                <div class="min-w-0 flex-1 space-y-2">
                    @php
                        $showStatus = (bool) ($task['show_status'] ?? false);
                        $showResponse = filled($task['response_label'] ?? null);
                    @endphp
                    <div class="flex min-h-7 items-center gap-2">
                        @include('mobile.partials.enum-icon', [
                            'icon' => $task['priority_icon'] ?? null,
                            'label' => $task['priority_label'] ?? null,
                            'color' => $task['priority_color'] ?? null,
                        ])
                        <p class="min-w-0 text-sm font-semibold text-zinc-950 dark:text-white">{{ $task['summary'] }}</p>
                        @if ($showStatus)
                            @include('mobile.partials.enum-icon', [
                                'icon' => $task['status_icon'] ?? null,
                                'label' => $task['status_label'] ?? null,
                                'color' => $task['status_color'] ?? null,
                            ])
                        @endif
                    </div>
                    @if (filled($task['due_label'] ?? null) || filled($task['venue_name'] ?? null) || filled($task['team_name'] ?? null) || $showResponse || filled($task['assignee_label'] ?? null))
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
                            @if (filled($task['assignee_label'] ?? null) && (($task['can_complete'] ?? false) || blank($task['assignee_avatar_url'] ?? null)))
                                <x-mobile.chip>
                                    <x-heroicon-o-user class="size-3.5 shrink-0" />
                                    {{ $task['assignee_label'] }}
                                </x-mobile.chip>
                            @endif
                            @if ($showResponse)
                                <x-mobile.chip :color="$task['response_color'] ?? null">
                                    @if (filled($task['response_icon'] ?? null))
                                        <x-filament::icon :icon="$task['response_icon']" class="size-3.5 shrink-0" />
                                    @endif
                                    {{ $task['response_label'] }}
                                </x-mobile.chip>
                            @endif
                        </div>
                    @endif
                </div>
                <span class="flex h-7 shrink-0 items-center">
                    @if ($task['external'] ?? true)
                        <x-heroicon-o-arrow-right-start-on-rectangle
                            class="size-5 text-zinc-400 dark:text-zinc-500" />
                    @else
                        <x-heroicon-o-chevron-right
                            class="size-5 text-zinc-400 dark:text-zinc-500" />
                    @endif
                </span>
            </a>
        </li>
    @endforeach
</ul>
