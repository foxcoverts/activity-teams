@php
    use App\Enums\BookingAttendeeStatus;
    use App\Enums\BookingStatus;
    use App\Support\BookingAttendanceBar;
    use App\Support\Palette;

    $viewer = auth()->user();
    $own = $booking->attendees->firstWhere('id', $viewer?->getKey())?->attendance?->status;
    $isLead = $viewer !== null && $booking->isLead($viewer);
    $attendanceClasses = $viewer !== null
        ? BookingAttendanceBar::forViewer($booking, $viewer)
        : [];
    $detailUrl = $rowUrl ?? route('mobile.booking', $booking);
    $external = $rowExternal ?? false;

    $start = localDate($booking->start_at, $booking->timezone);
    $end = localDate($booking->end_at, $booking->timezone);
    $time = $start->isSameDay($end)
        ? $start->isoFormat('HH:mm') . ' – ' . $end->isoFormat('HH:mm')
        : $start->isoFormat('HH:mm') . ' – ' . $end->isoFormat('ddd D MMM HH:mm');
@endphp

<li>
    <a href="{{ $detailUrl }}" @unless ($external) data-mobile-nav="push" @endunless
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
                    <x-mobile.chip>
                        <x-heroicon-o-clock class="size-3.5 shrink-0" />
                        {{ $time }}
                    </x-mobile.chip>
                    @if ($booking->venue)
                        <x-mobile.chip>
                            <x-heroicon-o-map-pin class="size-3.5 shrink-0" />
                            {{ $booking->venue->name }}
                        </x-mobile.chip>
                    @endif
                    @if ($booking->team)
                        <x-mobile.chip :color="$booking->team->brandColor()->getColor()">
                            <x-heroicon-o-user-group class="size-3.5 shrink-0" />
                            {{ $booking->team->name }}
                        </x-mobile.chip>
                    @endif
                    @if ($booking->status === BookingStatus::Tentative)
                        <x-mobile.chip :color="$booking->status->getColor()">
                            <x-filament::icon :icon="$booking->status->getIcon()" class="size-3.5 shrink-0" />
                            {{ $booking->status->getLabel() }}
                        </x-mobile.chip>
                    @endif
                    @if ($isLead)
                        <x-mobile.chip :color="Palette::manager()">
                            <x-heroicon-o-star class="size-3.5 shrink-0" />
                            {{ __('Lead instructor') }}
                        </x-mobile.chip>
                    @endif
                    @if ($own instanceof BookingAttendeeStatus)
                        <x-mobile.chip :color="$own->getColor()">
                            <x-filament::icon :icon="$own->getIcon()" class="size-3.5 shrink-0" />
                            {{ $own->getLabel() }}
                        </x-mobile.chip>
                    @endif
                </div>
            </div>
            @if ($external)
                <x-heroicon-o-arrow-right-start-on-rectangle class="mt-0.5 size-5 shrink-0 text-slate-400 dark:text-slate-500" />
            @else
                <x-heroicon-o-chevron-right class="mt-0.5 size-5 shrink-0 text-slate-400 dark:text-slate-500" />
            @endif
        </div>
    </a>
</li>
