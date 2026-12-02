@php($previewLimit = \App\Support\MemberDashboard::PREVIEW_LIMIT)
@php($leadTourOpenId ??= null)
<x-filament-widgets::widget :class="!$failed && $rows->isEmpty() ? 'hidden' : ''">
    @if ($failed)
        @include('filament.member.widgets.failed')
    @elseif (!$rows->isEmpty())
        <div {{ new \Illuminate\View\ComponentAttributeBag(\App\Tours\TourTarget::attributes('member.dashboard.this-week')) }}>
            <x-filament::section :heading="__('This week')" :icon="\Filament\Support\Icons\Heroicon::OutlinedCalendarDays">
                @include('filament.member.widgets.booking-days', [
                    'bookings' => $rows,
                    'showResponse' => true,
                    'showTeam' => $showTeam ?? true,
                    'tourOpenBookingId' => $leadTourOpenId,
                    'tourOpenTarget' => 'member.dashboard.lead-open',
                ])
                @if ($total > $previewLimit)
                    <x-filament::link :href="$rotaUrl"
                        class="mt-3">{{ __('See all :count on your rota', ['count' => $total]) }}</x-filament::link>
                @endif
            </x-filament::section>
        </div>
        <x-filament-actions::modals />
    @endif
</x-filament-widgets::widget>
