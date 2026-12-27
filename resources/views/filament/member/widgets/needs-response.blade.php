@php($previewLimit = \App\Support\MemberDashboard::PREVIEW_LIMIT)
@php($showTeam ??= true)
@php($tasks ??= collect())
@php($tasksTotal ??= 0)
<x-filament-widgets::widget
    :class="!$failed && ($awaiting->isEmpty() && $maybe->isEmpty() && $tasks->isEmpty()) ? 'hidden' : ''">
    @if ($failed)
        @include('filament.member.widgets.failed')
    @elseif (!($awaiting->isEmpty() && $maybe->isEmpty() && $tasks->isEmpty()))
        <x-filament::section :heading="__('Needs your response')" :icon="\Filament\Support\Icons\Heroicon::OutlinedQuestionMarkCircle">
            @if ($awaiting->isNotEmpty())
                <div {{ new \Illuminate\View\ComponentAttributeBag(\App\Tours\TourTarget::attributes('member.dashboard.needs-action')) }}>
                    <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold">
                        {{ __('Awaiting response') }}
                        <x-filament::badge size="sm" :color="\App\Support\Palette::uncertain()">{{ $awaitingTotal }}</x-filament::badge>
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
                </div>
            @endif

            @if ($maybe->isNotEmpty())
                <div {{ (new \Illuminate\View\ComponentAttributeBag(\App\Tours\TourTarget::attributes('member.dashboard.maybe')))->class(['mt-8' => $awaiting->isNotEmpty()]) }}>
                    <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold">
                        {{ __('Maybe') }}
                        <x-filament::badge size="sm" :color="\App\Support\Palette::uncertain()">{{ $maybeTotal }}</x-filament::badge>
                    </h3>
                    @include('filament.member.widgets.booking-days', [
                        'bookings' => $maybe,
                        'showResponse' => true,
                        'showStatus' => false,
                        'showTeam' => $showTeam,
                    ])
                    @if ($maybeTotal > $previewLimit)
                        <x-filament::link :href="$invitesUrl" class="mt-2">{{ __('See all invites') }}</x-filament::link>
                    @endif
                </div>
            @endif

            @if ($tasks->isNotEmpty())
                @php($tourTaskId = $tasks->first()?->getKey())
                <div {{ (new \Illuminate\View\ComponentAttributeBag(\App\Tours\TourTarget::attributes('member.dashboard.task-invites')))->class([
                    'mt-8' => $awaiting->isNotEmpty() || $maybe->isNotEmpty(),
                ]) }}>
                <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold">
                    {{ __('Tasks') }}
                    <x-filament::badge size="sm" :color="\App\Support\Palette::uncertain()">{{ $tasksTotal }}</x-filament::badge>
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
                                    'tourRespond' => $tourTaskId !== null && $task->getKey() === $tourTaskId,
                                ])
                            @endforeach
                        </ul>
                    </li>
                </ul>
                </div>
                @if ($tasksTotal > $previewLimit)
                    <x-filament::link :href="$tasksUrl" class="mt-2">
                        {{ __('All tasks') }}
                    </x-filament::link>
                @endif
            @endif
        </x-filament::section>
        <x-filament-actions::modals />
    @endif
</x-filament-widgets::widget>
