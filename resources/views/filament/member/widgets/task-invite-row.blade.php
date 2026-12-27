@php
    use Filament\Support\Icons\Heroicon;

    $showTeam ??= true;
    $tourRespond ??= false;
    $rowShow ??= null;
    $rowCloak ??= false;
    $overdue = $task->isOverdue();
    $chip =
        'inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-1 text-sm text-gray-700 dark:bg-white/10 dark:text-gray-300';
    $overdueChip =
        'inline-flex items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-1 text-sm text-red-700 dark:bg-red-400/10 dark:text-red-400';
    $colorChip =
        'inline-flex items-center gap-1.5 rounded-full bg-color-50 px-2.5 py-1 text-sm text-color-600 dark:bg-color-400/10 dark:text-color-400';
    $due = $task->due_at !== null
        ? localDate($task->due_at, auth()->user()?->timezoneName() ?? (string) config('app.timezone'))->isoFormat('ddd D MMM HH:mm')
        : null;
@endphp

<li
    class="relative flex flex-col gap-4 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center"
    wire:key="task-invite-{{ $task->getKey() }}"
    @if (filled($rowShow))
        x-show="{{ $rowShow }}"
        @if ($rowCloak)
            x-cloak
        @endif
    @endif
    x-data="{ open: false }"
    x-on:mousedown="open = $event.target.closest('.fi-dropdown') !== null"
    x-on:click.outside="open = false"
    x-on:keydown.escape.window="open = false"
    x-bind:style="open ? 'z-index: 50' : null"
>
    <div class="relative min-w-0 flex-1 space-y-2">
        <p class="flex min-w-0 flex-wrap items-center gap-2 text-base font-semibold">
            @include('filament.tasks.priority-icon', ['priority' => $task->priority])
            <a href="{{ $viewUrl }}"
                class="hover:underline after:absolute after:inset-0 after:z-0 after:content-['']">{{ $task->summary }}</a>
        </p>

        <div class="flex flex-wrap items-center gap-2">
            @if ($due)
                <span class="{{ $overdue ? $overdueChip : $chip }}"><x-filament::icon :icon="Heroicon::OutlinedClock"
                        class="size-4" />{{ $due }}</span>
            @endif
            @if ($task->venue)
                <span class="{{ $chip }}"><x-filament::icon :icon="Heroicon::OutlinedMapPin"
                        class="size-4" />{{ $task->venue->name }}</span>
            @endif
            @if ($showTeam && $task->team)
                <span
                    class="{{ $colorChip }}"
                    @style([
                        \Filament\Support\get_color_css_variables(
                            $task->team->brandColor()->getColor(),
                            shades: [50, 400, 600],
                        ),
                    ])
                >
                    <x-filament::icon :icon="Heroicon::OutlinedUserGroup" class="size-4" />{{ $task->team->name }}
                </span>
            @endif
        </div>
    </div>

    <div class="relative z-10 flex shrink-0 flex-col items-start gap-2 sm:items-end">
        <p class="text-sm text-gray-600 dark:text-gray-400">
            {{ __('Can you take this on?') }}
        </p>
        {!! $this->taskRespondGroupFor($task, $tourRespond)->toHtml() !!}
    </div>
</li>
