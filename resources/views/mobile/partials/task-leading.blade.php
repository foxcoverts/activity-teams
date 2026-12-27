@php
    /** @var array<string, mixed> $task */
    $interactive = (bool) ($interactive ?? true);
    $canComplete = $interactive && ($task['can_complete'] ?? false);
    $assigneeName = $task['assignee_name'] ?? null;
    $assigneeAvatar = $task['assignee_avatar_url'] ?? null;
@endphp

<div class="flex items-start pt-3 pl-3">
    @if ($canComplete)
        <form method="post" action="{{ $task['complete_url'] }}">
            @csrf
            <button type="submit"
                class="flex size-7 shrink-0 items-center justify-center rounded-full border-2 border-zinc-300 text-zinc-400 transition-colors hover:border-emerald-500 hover:text-emerald-600 dark:border-zinc-600 dark:hover:border-emerald-400"
                aria-label="{{ __('Mark complete') }}">
                <x-heroicon-o-check class="size-4" />
            </button>
        </form>
    @elseif (filled($assigneeAvatar) && filled($assigneeName))
        <img src="{{ $assigneeAvatar }}" alt="{{ __('Assigned to :name', ['name' => $assigneeName]) }}"
            title="{{ __('Assigned to :name', ['name' => $assigneeName]) }}"
            class="size-7 shrink-0 rounded-full bg-zinc-100 dark:bg-zinc-800" width="28" height="28">
    @else
        <span
            class="flex size-7 shrink-0 items-center justify-center rounded-full border-2 border-zinc-300 dark:border-zinc-600"
            aria-hidden="true"></span>
    @endif
</div>
