@php
    /** @var array{summary: string, open: bool, items: list<array<string, mixed>>} $tasks */
@endphp

<details data-mobile-booking-tasks{{ ($tasks['open'] ?? false) ? ' open' : '' }}
    class="group/tasks overflow-hidden rounded-xl border border-zinc-950/5 bg-white open:shadow-sm dark:border-white/10 dark:bg-zinc-900">
    <summary
        class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
        <x-heroicon-o-chevron-right
            class="size-4 shrink-0 text-zinc-400 transition-transform group-open/tasks:rotate-90 dark:text-zinc-500" />
        <span class="min-w-0 flex-1">{{ $tasks['summary'] }}</span>
    </summary>
    <ul class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-white/10 dark:border-white/10">
        @foreach ($tasks['items'] as $task)
            <li class="flex items-stretch">
                @include('mobile.partials.task-leading', ['task' => $task])
                <a href="{{ $task['url'] }}" data-mobile-nav="push" data-mobile-prefetch="never"
                    class="flex min-w-0 flex-1 items-start gap-2 px-3 py-3 transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">
                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="flex min-h-7 items-center gap-2">
                            @include('mobile.partials.enum-icon', [
                                'icon' => $task['priority_icon'] ?? null,
                                'label' => $task['priority_label'] ?? null,
                                'color' => $task['priority_color'] ?? null,
                            ])
                            <p class="min-w-0 text-sm font-semibold text-zinc-950 dark:text-white">{{ $task['summary'] }}</p>
                        </div>
                        @php
                            $showAssigneeChip = filled($task['assignee_name'] ?? null)
                                && ($task['can_complete'] ?? false)
                                && ! ($task['assigned_to_viewer'] ?? false);
                        @endphp
                        @if (($task['overdue'] ?? false) || $showAssigneeChip)
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($task['overdue'] ?? false)
                                    <x-mobile.chip :color="\App\Support\Palette::destructive()">
                                        {{ __('Overdue') }}
                                    </x-mobile.chip>
                                @endif
                                @if ($showAssigneeChip)
                                    <x-mobile.chip>
                                        <x-heroicon-o-user class="size-3.5 shrink-0" />
                                        {{ $task['assignee_name'] }}
                                    </x-mobile.chip>
                                @endif
                            </div>
                        @endif
                    </div>
                    <span class="flex h-7 shrink-0 items-center">
                        <x-heroicon-o-chevron-right
                            class="size-5 text-zinc-400 dark:text-zinc-500" />
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</details>
