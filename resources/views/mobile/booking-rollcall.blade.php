@php
    use App\Support\BookingWhen;
@endphp

<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl">
    <div class="space-y-6">
        <section class="space-y-1">
            <h1 class="text-base font-semibold text-zinc-950 dark:text-white">{{ __('Confirm attendees') }}</h1>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                {{ $booking->activityTitle() }} · {{ BookingWhen::format($booking) }}
            </p>
        </section>

        <form method="post" action="{{ route('mobile.booking.rollcall.store', $booking) }}" class="space-y-6">
            @csrf
            @include('mobile.partials.rollcall', [
                'rollcallState' => $rollcallState,
                'addableOptions' => $addableOptions,
                'markOptions' => $markOptions,
            ])
            <div class="grid gap-2">
                <button type="submit" name="intent" value="save"
                    class="w-full rounded-xl bg-sky-600 px-3 py-3 text-sm font-semibold text-white hover:bg-sky-500">
                    {{ __('Save attendance') }}
                </button>
                <a href="{{ route('mobile.booking', $booking) }}" data-mobile-nav="back"
                    class="flex w-full items-center justify-center rounded-xl border border-zinc-300 bg-white px-3 py-2.5 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                    {{ __('Cancel') }}
                </a>
            </div>
        </form>
    </div>
</x-mobile.layout>
