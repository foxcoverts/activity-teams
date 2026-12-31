@php
    use App\Enums\BookingAttendeeStatus;
    use App\Support\BookingWhen;
    use App\Support\Mobile\MobileUrl;
    use App\Support\Palette;

    $markdown = 'space-y-2 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300 [&_p]:my-0 [&_ul]:my-0 [&_ul]:list-disc [&_ul]:space-y-1.5 [&_ul]:pl-5 [&_ol]:my-0 [&_ol]:list-decimal [&_ol]:space-y-1.5 [&_ol]:pl-5 [&_li]:my-0';
    $own = $booking->attendees->firstWhere('id', auth()->id())?->attendance?->status;
    $filamentUrl = MobileUrl::fullSite($detail['filament_url']);
@endphp

<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl" :share="$detail['share']">
    <div class="space-y-6" data-mobile-booking data-mobile-booking-url="{{ route('mobile.data.booking', $booking) }}">
        <section class="space-y-3 rounded-xl border border-zinc-950/5 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
            <div class="space-y-1">
                <p class="text-base font-semibold text-zinc-950 dark:text-white">
                    {{ $booking->activityTitle() }}
                    @if (filled($context = $booking->contextLabel()))
                        <span class="font-normal text-zinc-500 dark:text-zinc-400">· {{ $context }}</span>
                    @endif
                </p>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">
                    {{ BookingWhen::format($booking) }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <x-mobile.chip :color="$booking->status->getColor()">
                    <x-filament::icon :icon="$booking->status->getIcon()" class="size-3.5 shrink-0" />
                    {{ $booking->status->getLabel() }}
                </x-mobile.chip>
                @if ($booking->team)
                    <x-mobile.chip :color="$booking->team->brandColor()->getColor()">
                        <x-heroicon-o-user-group class="size-3.5 shrink-0" />
                        {{ $booking->team->name }}
                    </x-mobile.chip>
                @endif
                @if ($detail['is_lead'])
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
                @if ($detail['is_past'])
                    <x-mobile.chip>{{ __('Ended') }}</x-mobile.chip>
                @endif
            </div>

            @if (filled($detail['location_name']) || $detail['address_lines'] !== [])
                @php
                    $directions = $detail['directions'];
                @endphp
                <{{ $directions !== null ? 'a' : 'div' }}
                    @if ($directions !== null)
                        href="{{ $directions['google'] }}" target="_blank" rel="noopener"
                        data-mobile-directions data-directions="{{ json_encode($directions) }}"
                        data-directions-address="{{ implode(', ', array_filter([$detail['location_name'], ...$detail['address_lines']])) }}"
                    @endif
                    @class([
                        'flex items-start justify-between gap-3',
                        '-mx-2 select-none rounded-lg px-2 py-1.5 transition-colors [-webkit-touch-callout:none] hover:bg-zinc-50 active:bg-zinc-100 dark:hover:bg-white/5 dark:active:bg-white/10' => $directions !== null,
                    ])>
                    <div class="min-w-0 space-y-1 text-sm text-zinc-700 dark:text-zinc-300">
                        <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                            {{ __('Where') }}
                        </p>
                        @if (filled($detail['location_name']))
                            <p class="font-medium">{{ $detail['location_name'] }}</p>
                        @endif
                        @foreach ($detail['address_lines'] as $line)
                            <p>{{ $line }}</p>
                        @endforeach
                    </div>
                    @if ($directions !== null)
                        <span class="mt-0.5 shrink-0 text-zinc-400 dark:text-zinc-500">
                            <x-heroicon-o-map class="size-5" />
                            <span class="sr-only">{{ __('Directions') }}</span>
                        </span>
                    @endif
                </{{ $directions !== null ? 'a' : 'div' }}>
            @endif

            @if (is_array($weather = $detail['weather']))
                @include('mobile.partials.booking-weather', ['weather' => $weather])
            @endif

            @if (filled($detail['audience_name']))
                <div class="text-sm text-zinc-700 dark:text-zinc-300">
                    <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Audience') }}
                    </p>
                    <p>{{ $detail['audience_name'] }}</p>
                </div>
            @endif

            @if (filled($detail['group_name']))
                <div class="text-sm text-zinc-700 dark:text-zinc-300">
                    <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Group') }}
                    </p>
                    <p>{{ $detail['group_name'] }}</p>
                </div>
            @endif

            @if (filled($detail['lead_instructor_name']))
                <x-mobile.person-fact
                    :label="__('Lead instructor')"
                    :name="$detail['lead_instructor_name']"
                    :avatar-url="$detail['lead_instructor_avatar_url']"
                />
            @endif

            @if (filled($detail['notes_html']))
                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Notes') }}
                    </p>
                    <div class="{{ $markdown }}">
                        {!! $detail['notes_html'] !!}
                    </div>
                </div>
            @endif

            @if ($canSeeLeadNotes && filled($detail['lead_instructor_notes_html']))
                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Lead instructor notes') }}
                    </p>
                    <div class="{{ $markdown }}">
                        {!! $detail['lead_instructor_notes_html'] !!}
                    </div>
                </div>
            @endif
        </section>

        @error('response')
            <p class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-100"
                role="alert" data-mobile-flash-error>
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
                $responseIcons = [
                    'yes' => 'text-emerald-600 dark:text-emerald-400',
                    'maybe' => 'text-amber-500 dark:text-amber-400',
                    'no' => 'text-rose-600 dark:text-rose-400',
                ];
                $isLead = $booking->isLead(auth()->user());
                $stepsDown = fn (\App\Enums\BookingAttendeeResponse $choice): bool => $isLead
                    && $choice->toStatus() !== BookingAttendeeStatus::Accepted;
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
                        <a href="{{ route('mobile.booking', $booking) }}" data-mobile-nav="back"
                            class="flex flex-1 items-center justify-center rounded-xl border border-zinc-300 bg-white px-3 py-2.5 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                            {{ __('Cancel') }}
                        </a>
                    </div>
                </section>
            @else
                <section class="space-y-3">
                    <h2 class="text-sm font-semibold text-zinc-950 dark:text-white">
                        {{ __('Your response') }}
                    </h2>

                    @if ($own instanceof BookingAttendeeStatus && $own !== BookingAttendeeStatus::NeedsAction)
                        <button type="button" data-mobile-sheet-open="response"
                            @class([
                                'flex w-full items-center gap-3 rounded-xl border px-3 py-3 text-left text-sm transition-colors',
                                'border-emerald-200 bg-emerald-50 text-emerald-950 active:bg-emerald-100 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-100' => $own === BookingAttendeeStatus::Accepted,
                                'border-amber-200 bg-amber-50 text-amber-950 active:bg-amber-100 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-100' => $own === BookingAttendeeStatus::Tentative,
                                'border-rose-200 bg-rose-50 text-rose-950 active:bg-rose-100 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-100' => $own === BookingAttendeeStatus::Declined,
                            ])>
                            <span class="min-w-0 flex-1 font-medium">{{ $own->responseSentence() }}</span>
                            <span class="inline-flex shrink-0 items-center gap-1 text-xs font-semibold uppercase tracking-wide opacity-80">
                                {{ __('Change') }}
                                <x-heroicon-o-chevron-right class="size-3.5" />
                            </span>
                        </button>

                        <x-mobile.sheet name="response" :heading="__('Change your response')" :intro="$own->responseSentence()">
                            @foreach ($detail['responses'] as $response)
                                @php
                                    $choice = \App\Enums\BookingAttendeeResponse::from($response['value']);
                                @endphp
                                <x-mobile.sheet-item type="submit" form="mobile-response-form" name="response"
                                    :value="$choice->value" data-needs-connection :icon="$choice->getIcon()"
                                    :icon-class="$responseIcons[$choice->value] ?? ''"
                                    :data-mobile-sheet-open="$stepsDown($choice) ? 'step-down-'.$choice->value : null">
                                    {{ $response['label'] }}
                                </x-mobile.sheet-item>
                            @endforeach

                            <x-slot:footer>
                                <form id="mobile-response-form" method="post" action="{{ route('mobile.booking.respond', $booking) }}" hidden>
                                    @csrf
                                </form>
                                <p data-sheet-offline-note hidden class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ __('Changing your response needs a connection.') }}
                                </p>
                            </x-slot:footer>
                        </x-mobile.sheet>
                    @else
                        <div class="grid gap-2">
                            @foreach ($detail['responses'] as $response)
                                <form method="post" action="{{ route('mobile.booking.respond', $booking) }}">
                                    @csrf
                                    <input type="hidden" name="response" value="{{ $response['value'] }}">
                                    <button type="submit"
                                        @if ($stepsDown(\App\Enums\BookingAttendeeResponse::from($response['value']))) data-mobile-sheet-open="step-down-{{ $response['value'] }}" @endif
                                        @class([
                                            'flex w-full items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold transition-colors',
                                            $responseButtons[$response['value']] ?? 'bg-zinc-800 text-white',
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

                    @foreach ($detail['responses'] as $response)
                        @php
                            $choice = \App\Enums\BookingAttendeeResponse::from($response['value']);
                        @endphp
                        @if ($stepsDown($choice))
                            <x-mobile.sheet :name="'step-down-'.$choice->value" :heading="__('Step down as lead instructor?')"
                                :intro="\App\Support\LeadAttendanceWarning::message($booking, $choice->toStatus())">
                                <x-mobile.sheet-item type="submit" :form="'mobile-step-down-'.$choice->value" data-needs-connection
                                    :icon="$choice->getIcon()" :icon-class="$responseIcons[$choice->value] ?? ''">
                                    {{ __('Yes, step down') }}
                                </x-mobile.sheet-item>

                                <x-slot:footer>
                                    <form id="mobile-step-down-{{ $choice->value }}" method="post" action="{{ route('mobile.booking.respond', $booking) }}" hidden>
                                        @csrf
                                        <input type="hidden" name="response" value="{{ $choice->value }}">
                                        <input type="hidden" name="confirmed" value="1">
                                    </form>
                                    <p data-sheet-offline-note hidden class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ __('Changing your response needs a connection.') }}
                                    </p>
                                </x-slot:footer>
                            </x-mobile.sheet>
                        @endif
                    @endforeach
                </section>
            @endif
        @endif

        @if ($canConfirmAttendance || $canCompleteDebrief)
            <section class="space-y-3">
                <h2 class="text-sm font-semibold text-zinc-950 dark:text-white">{{ __('On the day') }}</h2>
                <div class="grid gap-2">
                    @if ($canConfirmAttendance)
                        <a href="{{ route('mobile.booking.rollcall', $booking) }}" data-mobile-nav="push"
                            class="flex items-center justify-between gap-3 rounded-xl border border-zinc-950/5 bg-white px-4 py-3 text-sm font-semibold text-zinc-950 transition-colors hover:bg-zinc-50 dark:border-white/10 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                            <span class="flex items-center gap-2">
                                <x-heroicon-o-clipboard-document-check class="size-5 text-sky-600 dark:text-sky-400" />
                                {{ __('Confirm attendees') }}
                            </span>
                            <x-heroicon-o-chevron-right class="size-5 text-zinc-400 dark:text-zinc-500" />
                        </a>
                    @endif
                    @if ($canCompleteDebrief)
                        <a href="{{ route('mobile.booking.debrief', $booking) }}" data-mobile-nav="push"
                            class="flex items-center justify-between gap-3 rounded-xl border border-zinc-950/5 bg-white px-4 py-3 text-sm font-semibold text-zinc-950 transition-colors hover:bg-zinc-50 dark:border-white/10 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                            <span class="flex items-center gap-2">
                                <x-heroicon-o-document-check class="size-5 text-emerald-600 dark:text-emerald-400" />
                                {{ __('Complete debrief') }}
                            </span>
                            <x-heroicon-o-chevron-right class="size-5 text-zinc-400 dark:text-zinc-500" />
                        </a>
                    @endif
                </div>
            </section>
        @endif

        @if ($canSeeGuestList && is_array($detail['guest_list']))
            <section class="space-y-3">
                <h2 class="text-sm font-semibold text-zinc-950 dark:text-white">
                    {{ __('Guest list') }}
                </h2>

                @forelse ($detail['guest_list']['groups'] as $group)
                    <details
                        class="group/guest overflow-hidden rounded-xl border border-zinc-950/5 bg-white open:shadow-sm dark:border-white/10 dark:bg-zinc-900"
                        @if ($group['open'] ?? false) open @endif>
                        <summary
                            class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
                            <x-heroicon-o-chevron-right
                                class="size-4 shrink-0 text-zinc-400 transition-transform group-open/guest:rotate-90 dark:text-zinc-500" />
                            <span class="min-w-0 flex-1 truncate">{{ $group['label'] }}</span>
                            <span class="text-xs font-normal text-zinc-500 dark:text-zinc-400">
                                {{ count($group['people']) }}
                            </span>
                        </summary>
                        <ul class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-white/10 dark:border-white/10">
                            @foreach ($group['people'] as $person)
                                @php
                                    $meta = collect([
                                        $person['guest'] ? __('Guest') : null,
                                        $person['under_18'] ? __('Under 18') : null,
                                        ($person['is_parent'] && ! $person['qualified']) ? __('Parent') : null,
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
                                            class="{{ $rowClass }} transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">
                                            <img src="{{ $person['avatar_url'] }}" alt=""
                                                class="size-8 shrink-0 rounded-full bg-zinc-100 dark:bg-zinc-800"
                                                width="32" height="32">
                                            <div class="min-w-0 flex-1">
                                                <p
                                                    class="truncate text-sm font-medium text-zinc-950 dark:text-white">
                                                    {{ $person['name'] }}
                                                </p>
                                                @if ($meta->isNotEmpty())
                                                    <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                                        {{ $meta->implode(' · ') }}
                                                    </p>
                                                @endif
                                            </div>
                                            <x-heroicon-o-chevron-right
                                                class="size-5 shrink-0 text-zinc-400 dark:text-zinc-500" />
                                        </a>
                                    @else
                                        <div class="{{ $rowClass }}">
                                            <img src="{{ $person['avatar_url'] }}" alt=""
                                                class="size-8 shrink-0 rounded-full bg-zinc-100 dark:bg-zinc-800"
                                                width="32" height="32">
                                            <div class="min-w-0 flex-1">
                                                <p
                                                    class="truncate text-sm font-medium text-zinc-950 dark:text-white">
                                                    {{ $person['name'] }}
                                                </p>
                                                @if ($meta->isNotEmpty())
                                                    <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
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
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">
                        {{ __('No one on the guest list yet.') }}
                    </p>
                @endforelse

                @if (is_array($detail['keys_today']))
                    @include('mobile.partials.booking-key-holders', ['keysToday' => $detail['keys_today']])
                @endif
            </section>
        @elseif (is_array($detail['keys_today']))
            <section class="space-y-3">
                @include('mobile.partials.booking-key-holders', ['keysToday' => $detail['keys_today']])
            </section>
        @endif

        @if (is_array($comments = $detail['comments']))
            @include('mobile.partials.comments', ['comments' => $comments])
        @endif

        @if (is_array($tasks = $detail['tasks']))
            @include('mobile.partials.booking-tasks', ['tasks' => $tasks])
        @endif

        @if (is_array($related = $detail['related_bookings']))
            @include('mobile.partials.related-bookings', ['related' => $related])
        @endif

        @if (is_array($debrief = $detail['debrief']))
            <details data-mobile-debrief
                class="group/debrief overflow-hidden rounded-xl border border-zinc-950/5 bg-white open:shadow-sm dark:border-white/10 dark:bg-zinc-900">
                <summary
                    class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
                    <x-heroicon-o-chevron-right
                        class="size-4 shrink-0 text-zinc-400 transition-transform group-open/debrief:rotate-90 dark:text-zinc-500" />
                    <span class="min-w-0 flex-1">{{ $debrief['summary'] }}</span>
                </summary>
                <dl class="space-y-3 border-t border-zinc-200 px-3 py-3 text-sm text-zinc-700 dark:border-white/10 dark:text-zinc-300">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Operating hours') }}</dt>
                        <dd>{{ $debrief['hours'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Participant numbers') }}</dt>
                        <dd>{{ $debrief['participant_count'] }}</dd>
                    </div>
                    @if (filled($debrief['weather_label']))
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Weather') }}</dt>
                            <dd>{{ $debrief['weather_label'] }}</dd>
                        </div>
                    @endif
                    @if (filled($debrief['notes']))
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Notes') }}</dt>
                            <dd class="whitespace-pre-line">{{ $debrief['notes'] }}</dd>
                        </div>
                    @endif
                    @if ($debrief['equipment'] !== [])
                        <div class="space-y-1">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Equipment used') }}</dt>
                            <dd class="flex flex-wrap gap-2">
                                @foreach ($debrief['equipment'] as $set)
                                    <x-mobile.chip>{{ $set }}</x-mobile.chip>
                                @endforeach
                            </dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Completed') }}</dt>
                        <dd>{{ $debrief['completed_at_label'] }}</dd>
                    </div>
                    @if (filled($debrief['completed_by_name']))
                        <x-mobile.person-fact
                            definition
                            :label="__('Completed by')"
                            :name="$debrief['completed_by_name']"
                            :avatar-url="$debrief['completed_by_avatar_url']"
                        >
                            @if (filled($debrief['completed_by_role']))
                                <span class="text-zinc-500 dark:text-zinc-400">· {{ $debrief['completed_by_role'] }}</span>
                            @endif
                        </x-mobile.person-fact>
                    @endif
                </dl>
            </details>
        @endif

        @if (is_array($timeline = $detail['timeline']))
            @include('mobile.partials.booking-timeline', ['timeline' => $timeline])
        @endif

        <a href="{{ $filamentUrl }}"
            class="inline-flex items-center gap-2 text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
            <x-heroicon-o-computer-desktop class="size-5" />
            <span>{{ __('Open on full site') }}</span>
        </a>
    </div>
</x-mobile.layout>
