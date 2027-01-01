@php
    /** @var \Illuminate\Support\Collection<int, \App\Models\Booking> $bookings */
    $urlFor ??= null;
    $rowExternal ??= false;
    $warnings ??= [];
    $days = $bookings->groupBy(
        fn ($booking) => localDate($booking->start_at, $booking->timezone)->toDateString(),
    );
@endphp

<div class="space-y-4">
    @foreach ($days as $dayBookings)
        <section class="space-y-2">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                {{ localDate($dayBookings->first()->start_at, $dayBookings->first()->timezone)->isoFormat('ddd D MMM') }}
            </h3>
            <ul class="space-y-2">
                @foreach ($dayBookings as $booking)
                    @include('mobile.partials.booking-row', [
                        'booking' => $booking,
                        'rowUrl' => $urlFor !== null ? $urlFor($booking) : null,
                        'rowExternal' => $rowExternal,
                    ])
                    @if (filled($warnings[$booking->getKey()] ?? null))
                        <li>
                            <p class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-100"
                                role="note">
                                {{ $warnings[$booking->getKey()] }}
                            </p>
                        </li>
                    @endif
                @endforeach
            </ul>
        </section>
    @endforeach
</div>
