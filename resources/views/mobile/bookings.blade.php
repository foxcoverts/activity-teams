@php
    $days = $bookings->groupBy(
        fn ($booking) => localDate($booking->start_at, $booking->timezone)->toDateString(),
    );
@endphp

<x-mobile.layout :title="$title" :tab="$tab" ptr="bookings">
    <div data-mobile-bookings data-mobile-bookings-url="{{ route('mobile.data.bookings') }}"
        data-mobile-bookings-lead-label="{{ __('Lead instructor') }}">
        <template data-mobile-bookings-empty>
            <section class="space-y-3">
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    {{ __('Nothing on your rota right now.') }}
                </p>
                <a href="{{ $filamentUrl }}"
                    class="inline-flex items-center gap-2 text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
                    <span>{{ __('Open on full site') }}</span>
                    <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
                </a>
            </section>
        </template>

        @if ($bookings->isEmpty())
            <section class="space-y-3">
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    {{ __('Nothing on your rota right now.') }}
                </p>
                <a href="{{ $filamentUrl }}"
                    class="inline-flex items-center gap-2 text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
                    <span>{{ __('Open on full site') }}</span>
                    <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
                </a>
            </section>
        @else
            <div class="space-y-6">
                @foreach ($days as $date => $dayBookings)
                    @php
                        $heading = localDate($dayBookings->first()->start_at, $dayBookings->first()->timezone);
                    @endphp
                    <section class="space-y-2">
                        <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                            {{ $heading->isoFormat('ddd D MMM') }}
                        </h2>
                        <ul class="space-y-2">
                            @foreach ($dayBookings as $booking)
                                @include('mobile.partials.booking-row', ['booking' => $booking])
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        @endif
    </div>
</x-mobile.layout>
