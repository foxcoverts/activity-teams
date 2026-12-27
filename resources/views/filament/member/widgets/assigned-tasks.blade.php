@php
    $defaultVisible = \App\Support\MemberDashboard::TASKS_DEFAULT_VISIBLE;
    $showTeam ??= true;
    $poolCount = $assigned->count();
@endphp
<x-filament-widgets::widget :class="!$failed && $assigned->isEmpty() ? 'hidden' : ''">
    @if ($failed)
        @include('filament.member.widgets.failed')
    @elseif ($assigned->isNotEmpty())
        <x-filament::section :heading="__('Your tasks')" :icon="\Filament\Support\Icons\Heroicon::OutlinedClipboardDocumentList">
            <div x-data="{ expanded: false, defaultVisible: {{ $defaultVisible }} }">
                <ul class="divide-y divide-gray-200 dark:divide-white/10">
                    @foreach ($assigned as $offset => $task)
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

                @if ($poolCount > $defaultVisible || $assignedTotal > $poolCount)
                    <div
                        class="mt-4 flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-4 dark:border-white/10"
                        x-show="!expanded || {{ $assignedTotal > $poolCount ? 'true' : 'false' }}"
                        @if ($assignedTotal <= $poolCount)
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
                        @if ($assignedTotal > $poolCount)
                            <x-filament::link :href="$tasksUrl" :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowRight"
                                icon-position="after">{{ __('All tasks') }}</x-filament::link>
                        @endif
                    </div>
                @endif
            </div>
        </x-filament::section>
    @endif
</x-filament-widgets::widget>
