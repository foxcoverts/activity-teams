@php
    use App\Enums\BookingAttendeeStatus;
    use App\Enums\BookingStatus;
    use App\Filament\Member\Resources\Bookings\BookingResource;
    use App\Support\BookingAttendanceBar;

    $viewer = auth()->user();
    $own = $booking->attendees->firstWhere('id', $viewer?->getKey())?->attendance?->status;
    $isLead = $viewer !== null && $booking->isLead($viewer);
    $attendanceClasses = $viewer !== null
        ? BookingAttendanceBar::forViewer($booking, $viewer)
        : [];
    $viewUrl = BookingResource::viewUrl($booking);

    $start = localDate($booking->start_at, $booking->timezone);
    $end = localDate($booking->end_at, $booking->timezone);
    $time = $start->isSameDay($end)
        ? $start->isoFormat('HH:mm') . ' – ' . $end->isoFormat('HH:mm')
        : $start->isoFormat('HH:mm') . ' – ' . $end->isoFormat('ddd D MMM HH:mm');

    $chip = 'inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-700 dark:bg-white/10 dark:text-slate-300';

    $responseIcon = match (true) {
        $own === BookingAttendeeStatus::Accepted, $own === BookingAttendeeStatus::Tentative => 'heroicon-o-check-circle',
        $own === BookingAttendeeStatus::Declined => 'heroicon-o-x-circle',
        $own === BookingAttendeeStatus::NeedsAction => 'heroicon-o-question-mark-circle',
        default => null,
    };
@endphp

<li>
    <a href="{{ $viewUrl }}"
        @class(array_merge([
            'mobile-booking-row relative block rounded-r-xl border border-slate-200 border-s-0 bg-white px-3 py-3 transition-colors hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:hover:bg-slate-800/80',
        ], $attendanceClasses))>
        <div class="flex items-start gap-2">
            <div class="min-w-0 flex-1 space-y-2">
                <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                    {{ $booking->activityTitle() }}
                    @if (filled($context = $booking->contextLabel()))
                        <span class="font-normal text-slate-500 dark:text-slate-400">· {{ $context }}</span>
                    @endif
                </p>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="{{ $chip }}">
                        <x-heroicon-o-clock class="size-3.5 shrink-0" />
                        {{ $time }}
                    </span>
                    @if ($booking->venue)
                        <span class="{{ $chip }}">
                            <x-heroicon-o-map-pin class="size-3.5 shrink-0" />
                            {{ $booking->venue->name }}
                        </span>
                    @endif
                    @if ($booking->team)
                        <span class="{{ $chip }}">
                            <x-heroicon-o-user-group class="size-3.5 shrink-0" />
                            {{ $booking->team->name }}
                        </span>
                    @endif
                    @if ($booking->status === BookingStatus::Tentative)
                        <span class="{{ $chip }}">
                            <x-heroicon-o-question-mark-circle class="size-3.5 shrink-0" />
                            {{ $booking->status->getLabel() }}
                        </span>
                    @endif
                    @if ($isLead)
                        <span class="{{ $chip }}">
                            <x-heroicon-o-star class="size-3.5 shrink-0" />
                            {{ __('Lead instructor') }}
                        </span>
                    @endif
                    @if ($own instanceof BookingAttendeeStatus && $responseIcon !== null)
                        <span class="{{ $chip }}">
                            <x-dynamic-component :component="$responseIcon" class="size-3.5 shrink-0" />
                            {{ $own->getLabel() }}
                        </span>
                    @endif
                </div>
            </div>
            <x-heroicon-o-arrow-right-start-on-rectangle class="mt-0.5 size-5 shrink-0 text-slate-400 dark:text-slate-500" />
        </div>
    </a>
</li>
