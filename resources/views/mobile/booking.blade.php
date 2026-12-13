@php
    use App\Enums\BookingAttendeeStatus;
    use App\Support\BookingWhen;

    $chip = 'inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-700 dark:bg-white/10 dark:text-slate-300';
    $markdown = 'space-y-2 text-sm leading-relaxed text-slate-700 dark:text-slate-300 [&_p]:my-0 [&_ul]:my-0 [&_ul]:list-disc [&_ul]:space-y-1.5 [&_ul]:pl-5 [&_ol]:my-0 [&_ol]:list-decimal [&_ol]:space-y-1.5 [&_ol]:pl-5 [&_li]:my-0';
    $own = $booking->attendees->firstWhere('id', auth()->id())?->attendance?->status;
    $filamentUrl = $detail['filament_url'];
@endphp

<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl">
    <div class="space-y-6" data-mobile-booking data-mobile-booking-url="{{ route('mobile.data.booking', $booking) }}">
        <section class="space-y-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="space-y-1">
                <p class="text-base font-semibold text-slate-900 dark:text-slate-100">
                    {{ $booking->activityTitle() }}
                    @if (filled($context = $booking->contextLabel()))
                        <span class="font-normal text-slate-500 dark:text-slate-400">· {{ $context }}</span>
                    @endif
                </p>
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    {{ BookingWhen::format($booking) }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="{{ $chip }}">
                    <x-filament::icon :icon="$booking->status->getIcon()" class="size-3.5 shrink-0" />
                    {{ $booking->status->getLabel() }}
                </span>
                @if ($booking->team)
                    <span class="{{ $chip }}">
                        <x-heroicon-o-user-group class="size-3.5 shrink-0" />
                        {{ $booking->team->name }}
                    </span>
                @endif
                @if ($detail['is_lead'])
                    <span class="{{ $chip }}">
                        <x-heroicon-o-star class="size-3.5 shrink-0" />
                        {{ __('Lead instructor') }}
                    </span>
                @endif
                @if ($own instanceof BookingAttendeeStatus)
                    <span class="{{ $chip }}">
                        @if ($own === BookingAttendeeStatus::Declined)
                            <x-heroicon-o-x-circle class="size-3.5 shrink-0" />
                        @elseif ($own === BookingAttendeeStatus::NeedsAction)
                            <x-heroicon-o-question-mark-circle class="size-3.5 shrink-0" />
                        @else
                            <x-heroicon-o-check-circle class="size-3.5 shrink-0" />
                        @endif
                        {{ $own->getLabel() }}
                    </span>
                @endif
                @if ($detail['is_past'])
                    <span class="{{ $chip }}">{{ __('Ended') }}</span>
                @endif
            </div>

            @if (filled($detail['location_name']) || $detail['address_lines'] !== [])
                <div class="space-y-1 text-sm text-slate-700 dark:text-slate-300">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        {{ __('Where') }}
                    </p>
                    @if (filled($detail['location_name']))
                        <p class="font-medium">{{ $detail['location_name'] }}</p>
                    @endif
                    @foreach ($detail['address_lines'] as $line)
                        <p>{{ $line }}</p>
                    @endforeach
                </div>
            @endif

            @if (filled($detail['audience_name']))
                <div class="text-sm text-slate-700 dark:text-slate-300">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        {{ __('Audience') }}
                    </p>
                    <p>{{ $detail['audience_name'] }}</p>
                </div>
            @endif

            @if (filled($detail['group_name']))
                <div class="text-sm text-slate-700 dark:text-slate-300">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        {{ __('Group') }}
                    </p>
                    <p>{{ $detail['group_name'] }}</p>
                </div>
            @endif

            @if (filled($detail['lead_instructor_name']))
                <div class="text-sm text-slate-700 dark:text-slate-300">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        {{ __('Lead instructor') }}
                    </p>
                    <p>{{ $detail['lead_instructor_name'] }}</p>
                </div>
            @endif

            @if (filled($detail['notes_html']))
                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        {{ __('Notes') }}
                    </p>
                    <div class="{{ $markdown }}">
                        {!! $detail['notes_html'] !!}
                    </div>
                </div>
            @endif

            @if ($canSeeLeadNotes && filled($detail['lead_instructor_notes_html']))
                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        {{ __('Lead instructor notes') }}
                    </p>
                    <div class="{{ $markdown }}">
                        {!! $detail['lead_instructor_notes_html'] !!}
                    </div>
                </div>
            @endif
        </section>

        @if (session('status'))
            <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-100"
                role="status">
                {{ session('status') }}
            </p>
        @endif

        @error('response')
            <p class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-100"
                role="alert">
                {{ $message }}
            </p>
        @enderror

        @if ($detail['can_respond'])
            @php
                $pendingConfirm = session('mobile_respond_confirm');
                $confirmMessage = session('mobile_respond_confirm_message');
                $responseButtons = [
                    'yes' => 'bg-emerald-600 text-white hover:bg-emerald-500',
                    'maybe' => 'bg-amber-500 text-white hover:bg-amber-400',
                    'no' => 'bg-rose-600 text-white hover:bg-rose-500',
                ];
            @endphp

            @if (filled($pendingConfirm) && filled($confirmMessage))
                <section class="space-y-3 rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-900/60 dark:bg-amber-950/30">
                    <div class="space-y-1">
                        <h2 class="text-sm font-semibold text-amber-950 dark:text-amber-100">
                            {{ __('Step down as lead instructor?') }}
                        </h2>
                        <p class="text-sm text-amber-900 dark:text-amber-100/90">
                            {{ $confirmMessage }}
                        </p>
                    </div>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <form method="post" action="{{ route('mobile.booking.respond', $booking) }}" class="flex-1">
                            @csrf
                            <input type="hidden" name="response" value="{{ $pendingConfirm }}">
                            <input type="hidden" name="confirmed" value="1">
                            <button type="submit"
                                class="flex w-full items-center justify-center rounded-xl bg-amber-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-amber-500">
                                {{ __('Yes, step down') }}
                            </button>
                        </form>
                        <a href="{{ route('mobile.booking', $booking) }}"
                            class="flex flex-1 items-center justify-center rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-800 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800">
                            {{ __('Cancel') }}
                        </a>
                    </div>
                </section>
            @else
                <section class="space-y-3">
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                        {{ __('Your response') }}
                    </h2>

                    @if ($own instanceof BookingAttendeeStatus && $own !== BookingAttendeeStatus::NeedsAction)
                        <details
                            @class([
                                'group/respond overflow-hidden rounded-xl border text-sm',
                                'border-emerald-200 bg-emerald-50 text-emerald-950 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-100' => $own === BookingAttendeeStatus::Accepted,
                                'border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-100' => $own === BookingAttendeeStatus::Tentative,
                                'border-rose-200 bg-rose-50 text-rose-950 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-100' => $own === BookingAttendeeStatus::Declined,
                            ])>
                            <summary
                                class="flex cursor-pointer list-none items-center gap-3 px-3 py-3 marker:content-none [&::-webkit-details-marker]:hidden">
                                <p class="min-w-0 flex-1 font-medium">{{ $own->responseSentence() }}</p>
                                <span class="inline-flex shrink-0 items-center gap-1 text-xs font-semibold uppercase tracking-wide opacity-80">
                                    {{ __('Change') }}
                                    <x-heroicon-o-chevron-right
                                        class="size-3.5 transition-transform group-open/respond:rotate-90" />
                                </span>
                            </summary>
                            <div class="grid gap-2 border-t border-black/10 p-3 dark:border-white/10">
                                @foreach ($detail['responses'] as $response)
                                    <form method="post" action="{{ route('mobile.booking.respond', $booking) }}">
                                        @csrf
                                        <input type="hidden" name="response" value="{{ $response['value'] }}">
                                        <button type="submit"
                                            @class([
                                                'flex w-full items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold transition-colors',
                                                $responseButtons[$response['value']] ?? 'bg-slate-800 text-white',
                                            ])>
                                            <x-filament::icon
                                                :icon="\App\Enums\BookingAttendeeResponse::from($response['value'])->getIcon()"
                                                class="size-5 shrink-0" />
                                            {{ $response['label'] }}
                                        </button>
                                    </form>
                                @endforeach
                            </div>
                        </details>
                    @else
                        <div class="grid gap-2">
                            @foreach ($detail['responses'] as $response)
                                <form method="post" action="{{ route('mobile.booking.respond', $booking) }}">
                                    @csrf
                                    <input type="hidden" name="response" value="{{ $response['value'] }}">
                                    <button type="submit"
                                        @class([
                                            'flex w-full items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold transition-colors',
                                            $responseButtons[$response['value']] ?? 'bg-slate-800 text-white',
                                        ])>
                                        <x-filament::icon
                                            :icon="\App\Enums\BookingAttendeeResponse::from($response['value'])->getIcon()"
                                            class="size-5 shrink-0" />
                                        {{ $response['label'] }}
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif
        @endif

        @if ($canSeeGuestList && is_array($detail['guest_list']))
            <section class="space-y-3">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                    {{ __('Guest list') }}
                </h2>

                @forelse ($detail['guest_list']['groups'] as $group)
                    <details
                        class="group/guest overflow-hidden rounded-xl border border-slate-200 bg-white open:shadow-sm dark:border-slate-800 dark:bg-slate-900"
                        @if ($group['open'] ?? false) open @endif>
                        <summary
                            class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-slate-900 marker:content-none dark:text-slate-100 [&::-webkit-details-marker]:hidden">
                            <x-heroicon-o-chevron-right
                                class="size-4 shrink-0 text-slate-400 transition-transform group-open/guest:rotate-90 dark:text-slate-500" />
                            <span class="min-w-0 flex-1 truncate">{{ $group['label'] }}</span>
                            <span class="text-xs font-normal text-slate-500 dark:text-slate-400">
                                {{ count($group['people']) }}
                            </span>
                        </summary>
                        <ul class="divide-y divide-slate-200 border-t border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                            @foreach ($group['people'] as $person)
                                @php
                                    $meta = collect([
                                        $person['guest'] ? __('Guest') : null,
                                        ($detail['guest_list']['show_qualified'] && $person['qualified'])
                                            ? __('Qualified')
                                            : null,
                                        ($detail['guest_list']['show_keys'] && ($person['key_badge'] ?? null) === 'holder')
                                            ? __('Key holder')
                                            : null,
                                    ])->filter()->values();
                                    $rowClass = 'flex items-center gap-3 px-3 py-2.5';
                                @endphp
                                <li>
                                    @if ($person['can_open'] && filled($person['url']))
                                        <a href="{{ $person['url'] }}" data-mobile-nav="push"
                                            class="{{ $rowClass }} transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/80">
                                            <img src="{{ $person['avatar_url'] }}" alt=""
                                                class="size-8 shrink-0 rounded-full bg-slate-100 dark:bg-slate-800"
                                                width="32" height="32">
                                            <div class="min-w-0 flex-1">
                                                <p
                                                    class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                                    {{ $person['name'] }}
                                                </p>
                                                @if ($meta->isNotEmpty())
                                                    <p class="truncate text-xs text-slate-500 dark:text-slate-400">
                                                        {{ $meta->implode(' · ') }}
                                                    </p>
                                                @endif
                                            </div>
                                            <x-heroicon-o-chevron-right
                                                class="size-5 shrink-0 text-slate-400 dark:text-slate-500" />
                                        </a>
                                    @else
                                        <div class="{{ $rowClass }}">
                                            <img src="{{ $person['avatar_url'] }}" alt=""
                                                class="size-8 shrink-0 rounded-full bg-slate-100 dark:bg-slate-800"
                                                width="32" height="32">
                                            <div class="min-w-0 flex-1">
                                                <p
                                                    class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                                    {{ $person['name'] }}
                                                </p>
                                                @if ($meta->isNotEmpty())
                                                    <p class="truncate text-xs text-slate-500 dark:text-slate-400">
                                                        {{ $meta->implode(' · ') }}
                                                    </p>
                                                @endif
                                            </div>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @empty
                    <p class="text-sm text-slate-600 dark:text-slate-400">
                        {{ __('No one on the guest list yet.') }}
                    </p>
                @endforelse
            </section>
        @endif

        <a href="{{ $filamentUrl }}"
            class="inline-flex items-center gap-2 text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
            <span>{{ __('Open on full site') }}</span>
            <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
        </a>
    </div>
</x-mobile.layout>
