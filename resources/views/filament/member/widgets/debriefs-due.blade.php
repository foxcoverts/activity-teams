@php($previewLimit = \App\Support\MemberDashboard::PREVIEW_LIMIT)
<x-filament-widgets::widget :class="!$failed && $rows->isEmpty() ? 'hidden' : ''">
    @if ($failed)
        @include('filament.member.widgets.failed')
    @elseif ($rows->isNotEmpty())
        <div {{ new \Illuminate\View\ComponentAttributeBag(\App\Tours\TourTarget::attributes('member.dashboard.debriefs-due')) }}>
            <x-filament::section :heading="$heading" :icon="$icon" :icon-color="$iconColor">
                @include('filament.member.widgets.booking-days', [
                    'bookings' => $rows,
                    'showResponse' => false,
                    'showStatus' => true,
                    'dimPast' => false,
                    'tourOpen' => true,
                ])
                @if ($total > $previewLimit)
                    <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('Showing :shown of :total debriefs due.', [
                            'shown' => $previewLimit,
                            'total' => $total,
                        ]) }}
                    </p>
                @endif
            </x-filament::section>
        </div>
    @endif
</x-filament-widgets::widget>
