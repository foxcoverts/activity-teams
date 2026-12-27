@php
    $defaultVisible = \App\Support\MemberDashboard::TASKS_DEFAULT_VISIBLE;
    $showTeam ??= true;
    $poolCount = $overdue->count();
    $tourTaskId = $overdue->first(
        fn (\App\Models\Task $task): bool => $task->attendance?->status === \App\Enums\TaskAttendeeStatus::NeedsAction,
    )?->getKey();
@endphp
<x-filament-widgets::widget :class="!$failed && $overdue->isEmpty() ? 'hidden' : ''">
    @if ($failed)
        @include('filament.member.widgets.failed')
    @elseif ($overdue->isNotEmpty())
        <x-filament::section :heading="__('Overdue')" :icon="\Filament\Support\Icons\Heroicon::OutlinedClipboardDocumentList">
            <div
                x-data="{ expanded: false, defaultVisible: {{ $defaultVisible }} }"
                @if ($tourTaskId !== null)
                    {{ new \Illuminate\View\ComponentAttributeBag(\App\Tours\TourTarget::attributes('member.dashboard.task-invites')) }}
                @endif
            >
                <ul class="divide-y divide-gray-200 dark:divide-white/10">
                    @foreach ($overdue as $offset => $task)
                        @if ($task->attendance?->status === \App\Enums\TaskAttendeeStatus::NeedsAction)
                            @include('filament.member.widgets.task-invite-row', [
                                'task' => $task,
                                'showTeam' => $showTeam,
                                'viewUrl' => ($viewUrl)($task),
                                'tourRespond' => $tourTaskId !== null && $task->getKey() === $tourTaskId,
                                'rowShow' => "expanded || {$offset} < defaultVisible",
                                'rowCloak' => $offset >= $defaultVisible,
                            ])
                        @else
                            @include('filament.member.widgets.task-row', [
                                'task' => $task,
                                'showTeam' => $showTeam,
                                'canToggle' => ($canToggle)($task),
                                'viewUrl' => ($viewUrl)($task),
                                'rowShow' => "expanded || {$offset} < defaultVisible",
                                'rowCloak' => $offset >= $defaultVisible,
                            ])
                        @endif
                    @endforeach
                </ul>

                @if ($poolCount > $defaultVisible || $overdueTotal > $poolCount)
                    <div
                        class="mt-4 flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-4 dark:border-white/10"
                        x-show="!expanded || {{ $overdueTotal > $poolCount ? 'true' : 'false' }}"
                        @if ($overdueTotal <= $poolCount)
                            x-cloak
                        @endif
                    >
                        @if ($poolCount > $defaultVisible)
                            <button
                                type="button"
                                class="text-sm font-medium text-primary-600 hover:underline dark:text-primary-400"
                                x-show="!expanded"
                                x-on:click="expanded = true"
                            >
                                {{ __('Show more') }}
                            </button>
                        @endif
                        @if ($overdueTotal > $poolCount)
                            <x-filament::link :href="$tasksUrl" :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowRight"
                                icon-position="after">{{ __('All tasks') }}</x-filament::link>
                        @endif
                    </div>
                @endif
            </div>
        </x-filament::section>
        <x-filament-actions::modals />
    @endif
</x-filament-widgets::widget>
