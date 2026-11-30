@php($previewLimit = \App\Support\MemberDashboard::PREVIEW_LIMIT)
@php($showTeam ??= true)
@php($tasks ??= collect())
@php($tasksTotal ??= 0)
<x-filament-widgets::widget
    :class="!$failed && ($awaiting->isEmpty() && $maybe->isEmpty() && $tasks->isEmpty()) ? 'hidden' : ''">
    @if ($failed)
        @include('filament.member.widgets.failed')
    @elseif (!($awaiting->isEmpty() && $maybe->isEmpty() && $tasks->isEmpty()))
        <div {{ new \Illuminate\View\ComponentAttributeBag(\App\Tours\TourTarget::attributes('member.dashboard.needs-response')) }}>
            <x-filament::section :heading="__('Needs your response')" :icon="\Filament\Support\Icons\Heroicon::OutlinedQuestionMarkCircle">
                @if ($awaiting->isNotEmpty())
                    <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold">
                        {{ __('Awaiting response') }}
                        <x-filament::badge size="sm" :color="\App\Support\Palette::neutral()">{{ $awaitingTotal }}</x-filament::badge>
                    </h3>
                    @include('filament.member.widgets.booking-days', [
                        'bookings' => $awaiting,
                        'showResponse' => true,
                        'showStatus' => false,
                        'showTeam' => $showTeam,
                        'tourRespond' => true,
                    ])
                    @if ($awaitingTotal > $previewLimit)
                        <x-filament::link :href="$invitesUrl"
                            class="mt-2">{{ __('See all :count invites', ['count' => $awaitingTotal]) }}</x-filament::link>
                    @endif
                @endif

                @if ($maybe->isNotEmpty())
                    <h3
                        class="@if ($awaiting->isNotEmpty()) mt-8 @endif mb-3 flex items-center gap-2 text-sm font-semibold">
                        {{ __('Maybe') }}
                        <x-filament::badge size="sm" :color="\App\Support\Palette::uncertain()">{{ $maybeTotal }}</x-filament::badge>
                    </h3>
                    @include('filament.member.widgets.booking-days', [
                        'bookings' => $maybe,
                        'showResponse' => true,
                        'showStatus' => false,
                        'showTeam' => $showTeam,
                        'tourRespond' => $awaiting->isEmpty(),
                    ])
                    @if ($maybeTotal > $previewLimit)
                        <x-filament::link :href="$invitesUrl" class="mt-2">{{ __('See all invites') }}</x-filament::link>
                    @endif
                @endif

                @if ($tasks->isNotEmpty())
                    <h3
                        class="@if ($awaiting->isNotEmpty() || $maybe->isNotEmpty()) mt-8 @endif mb-3 flex items-center gap-2 text-sm font-semibold">
                        {{ __('Tasks') }}
                        <x-filament::badge size="sm" :color="\App\Support\Palette::neutral()">{{ $tasksTotal }}</x-filament::badge>
                    </h3>
                    <ul class="space-y-3">
                        <li
                            class="rounded-xl bg-gray-50 p-4 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
                            <ul class="divide-y divide-gray-200 dark:divide-white/10">
                                @foreach ($tasks as $task)
                                    @include('filament.member.widgets.task-invite-row', [
                                        'task' => $task,
                                        'showTeam' => $showTeam,
                                        'viewUrl' => ($viewTaskUrl)($task),
                                    ])
                                @endforeach
                            </ul>
                        </li>
                    </ul>
                    @if ($tasksTotal > $previewLimit)
                        <x-filament::link :href="$tasksUrl" class="mt-2">
                            {{ __('All tasks') }}
                        </x-filament::link>
                    @endif
                @endif
            </x-filament::section>
        </div>
        <x-filament-actions::modals />
    @endif
</x-filament-widgets::widget>
