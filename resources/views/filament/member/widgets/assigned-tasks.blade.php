@php
    $defaultVisible = \App\Support\MemberDashboard::TASKS_DEFAULT_VISIBLE;
    $showTeam ??= true;
    $tasksTotal = $overdueTotal + $assignedTotal;
    $poolCount = $overdue->count() + $assigned->count();
@endphp
<x-filament-widgets::widget :class="!$failed && ($overdue->isEmpty() && $assigned->isEmpty()) ? 'hidden' : ''">
    @if ($failed)
        @include('filament.member.widgets.failed')
    @elseif (!($overdue->isEmpty() && $assigned->isEmpty()))
        <x-filament::section :heading="__('Your tasks')" :icon="\Filament\Support\Icons\Heroicon::OutlinedClipboardDocumentList">
            <div x-data="{ expanded: false, defaultVisible: {{ $defaultVisible }} }">
                @if ($overdue->isNotEmpty())
                    <div x-show="expanded || 0 < defaultVisible">
                        <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold">
                            {{ __('Overdue') }}
                            <x-filament::badge size="sm" :color="\App\Support\Palette::destructive()">{{ $overdueTotal }}</x-filament::badge>
                        </h3>
                        <ul class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($overdue as $offset => $task)
                                @include('filament.member.widgets.task-row', [
                                    'task' => $task,
                                    'showTeam' => $showTeam,
                                    'canToggle' => ($canToggle)($task),
                                    'viewUrl' => ($viewUrl)($task),
                                    'rowShow' => "expanded || {$offset} < defaultVisible",
                                    'rowCloak' => $offset >= $defaultVisible,
                                ])
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($assigned->isNotEmpty())
                    @php($assignedStart = $overdue->count())
                    <div
                        @class([
                            'mt-8' => $overdue->isNotEmpty(),
                        ])
                        x-show="expanded || {{ $assignedStart }} < defaultVisible"
                        @if ($assignedStart >= $defaultVisible)
                            x-cloak
                        @endif
                    >
                        <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold">
                            {{ __('Assigned') }}
                            <x-filament::badge size="sm" :color="\App\Support\Palette::neutral()">{{ $assignedTotal }}</x-filament::badge>
                        </h3>
                        <ul class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($assigned as $offset => $task)
                                @php($index = $assignedStart + $offset)
                                @include('filament.member.widgets.task-row', [
                                    'task' => $task,
                                    'showTeam' => $showTeam,
                                    'canToggle' => ($canToggle)($task),
                                    'viewUrl' => ($viewUrl)($task),
                                    'rowShow' => "expanded || {$index} < defaultVisible",
                                    'rowCloak' => $index >= $defaultVisible,
                                ])
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($poolCount > $defaultVisible || $tasksTotal > $poolCount)
                    <div
                        class="mt-4 flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-4 dark:border-white/10"
                        x-show="!expanded || {{ $tasksTotal > $poolCount ? 'true' : 'false' }}"
                        @if ($tasksTotal <= $poolCount)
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
                        @if ($tasksTotal > $poolCount)
                            <x-filament::link :href="$tasksUrl" :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowRight"
                                icon-position="after">{{ __('All tasks') }}</x-filament::link>
                        @endif
                    </div>
                @endif
            </div>
        </x-filament::section>
    @endif
</x-filament-widgets::widget>
