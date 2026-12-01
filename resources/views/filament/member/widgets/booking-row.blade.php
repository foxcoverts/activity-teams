@php
    use App\Enums\BookingAttendeeStatus;
    use App\Enums\BookingStatus;
    use App\Filament\Member\Resources\Bookings\BookingResource;
    use Filament\Support\Icons\Heroicon;

    $own = $booking->attendees->first()?->attendance?->status;
    $isLead = $booking->isLead(auth()->user());
    $showStatus ??= true;
    $showResponse ??= false;
    $showTeam ??= true;
    $tourRespond ??= false;
    $tourOpen ??= false;
    $tourOpenTarget ??= 'member.dashboard.debrief-open';
    $dimPast ??= true;
    $warning ??= null;

    $start = localDate($booking->start_at, $booking->timezone);
    $end = localDate($booking->end_at, $booking->timezone);
    $time = $start->isSameDay($end)
        ? $start->isoFormat('HH:mm') . ' – ' . $end->isoFormat('HH:mm')
        : $start->isoFormat('HH:mm') . ' – ' . $end->isoFormat('ddd D MMM HH:mm');
    $needsAnswer =
        $showResponse
        && $booking->acceptsInvites()
        && $own !== null
        && collect(BookingAttendeeStatus::outstanding())->contains(
            fn (BookingAttendeeStatus $status): bool => $own->isSame($status),
        );
    $chip =
        'inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-1 text-sm text-gray-700 dark:bg-white/10 dark:text-gray-300';
    $colorChip =
        'inline-flex items-center gap-1.5 rounded-full bg-color-50 px-2.5 py-1 text-sm text-color-600 dark:bg-color-400/10 dark:text-color-400';
@endphp

<li
    {{ (new \Illuminate\View\ComponentAttributeBag($tourOpen ? \App\Tours\TourTarget::attributes($tourOpenTarget) : []))->class([
        'relative flex flex-col gap-4 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center',
        'opacity-60' => $dimPast && $booking->isPast(),
    ]) }}
    wire:key="booking-{{ $booking->getKey() }}"
    @if ($needsAnswer)
        x-data="{ open: false }"
        x-on:mousedown="open = $event.target.closest('.fi-dropdown') !== null"
        x-on:click.outside="open = false"
        x-on:keydown.escape.window="open = false"
        x-bind:style="open ? 'z-index: 50' : null"
    @endif
>
    <div class="relative min-w-0 flex-1 space-y-2">
        <p class="text-base font-semibold">
            <a href="{{ BookingResource::viewUrl($booking) }}"
                class="hover:underline after:absolute after:inset-0 after:z-0 after:content-['']">{{ $booking->activityTitle() }}</a>
            @if (filled($context = $booking->contextLabel()))
                <span class="font-normal text-gray-500 dark:text-gray-400">· {{ $context }}</span>
            @endif
        </p>

        <div class="flex flex-wrap items-center gap-2">
            <span class="{{ $chip }}"><x-filament::icon :icon="Heroicon::OutlinedClock"
                    class="size-4" />{{ $time }}</span>
            @if ($booking->venue)
                <span class="{{ $chip }}"><x-filament::icon :icon="Heroicon::OutlinedMapPin"
                        class="size-4" />{{ $booking->venue->name }}</span>
            @endif
            @if ($showTeam && $booking->team)
                <span
                    class="{{ $colorChip }}"
                    @style([
                        \Filament\Support\get_color_css_variables(
                            $booking->team->brandColor()->getColor(),
                            shades: [50, 400, 600],
                        ),
                    ])
                >
                    <x-filament::icon :icon="Heroicon::OutlinedUserGroup" class="size-4" />{{ $booking->team->name }}
                </span>
            @endif
            @if ($booking->status === BookingStatus::Tentative)
                <span
                    class="{{ $colorChip }}"
                    @style([
                        \Filament\Support\get_color_css_variables(
                            $booking->status->getColor(),
                            shades: [50, 400, 600],
                        ),
                    ])
                >
                    <x-filament::icon :icon="$booking->status->getIcon()" class="size-4" />{{ $booking->status->getLabel() }}
                </span>
            @endif
            @if ($isLead)
                <span
                    class="{{ $colorChip }}"
                    @style([
                        \Filament\Support\get_color_css_variables(
                            \App\Support\Palette::manager(),
                            shades: [50, 400, 600],
                        ),
                    ])
                >
                    <x-filament::icon :icon="Heroicon::OutlinedStar" class="size-4" />{{ __('Lead instructor') }}
                </span>
            @endif
            @if ($showStatus && $own)
                <span
                    class="{{ $colorChip }}"
                    @style([
                        \Filament\Support\get_color_css_variables(
                            $own->getColor(),
                            shades: [50, 400, 600],
                        ),
                    ])
                >
                    <x-filament::icon :icon="$own->getIcon()" class="size-4" />{{ $own->getLabel() }}
                </span>
            @endif
        </div>

        @if ($warning)
            <p class="text-sm text-amber-700 dark:text-amber-400">{{ $warning }}</p>
        @endif
    </div>

    @if ($needsAnswer)
        <div class="relative flex shrink-0 flex-col items-start gap-2 sm:items-end">
            <p class="text-sm text-gray-600 dark:text-gray-400">
                {{ $own->isSame(BookingAttendeeStatus::Tentative) ? __('Please confirm if you can make it') : __('Can you help with this?') }}
            </p>
            {!! $this->respondGroupFor($booking, $tourRespond)->toHtml() !!}
        </div>
    @endif
</li>
