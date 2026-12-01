@php($leadTourOpenId ??= null)
<x-filament-widgets::widget :class="!$failed && $rows->isEmpty() ? 'hidden' : ''">
    @if ($failed)
        @include('filament.member.widgets.failed')
    @elseif (!$rows->isEmpty())
        <div {{ new \Illuminate\View\ComponentAttributeBag(\App\Tours\TourTarget::attributes('member.dashboard.next-led')) }}>
            <x-filament::section :heading="__('Next booking you lead')" :icon="\Filament\Support\Icons\Heroicon::OutlinedStar">
                @include('filament.member.widgets.booking-days', [
                    'bookings' => $rows,
                    'showStatus' => false,
                    'showTeam' => $showTeam ?? true,
                    'warnings' => $warnings,
                    'tourOpenBookingId' => $leadTourOpenId,
                    'tourOpenTarget' => 'member.dashboard.lead-open',
                ])
            </x-filament::section>
        </div>
    @endif
</x-filament-widgets::widget>
