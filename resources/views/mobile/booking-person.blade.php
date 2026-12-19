@php
    use App\Enums\BookingAttendeeStatus;
    use App\Support\Palette;

    $contact = $detail['contact'];
    $status = BookingAttendeeStatus::tryFrom((string) ($detail['status'] ?? ''));
    $tel = static fn (?string $number): string => 'tel:'.preg_replace('/[^\d+]/', '', (string) $number);
@endphp

<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl">
    @if (is_array($acknowledged ?? null))
        <div hidden data-mobile-ack-mirror
            data-viewer="{{ $acknowledged['viewer'] }}"
            data-subject="{{ $acknowledged['subject'] }}"
            data-section="{{ $acknowledged['section'] }}"
            data-acknowledged-at="{{ $acknowledged['acknowledged_at'] }}"
            data-expires-at="{{ $acknowledged['expires_at'] }}"
            data-server-now="{{ $acknowledged['server_now'] }}"></div>
    @endif
    <div class="space-y-6" data-mobile-person data-mobile-person-booking="{{ $booking->getKey() }}"
        data-mobile-person-id="{{ $person->getKey() }}">
        <section class="space-y-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-start gap-3">
                <img src="{{ $detail['avatar_url'] }}" alt=""
                    class="size-12 shrink-0 rounded-full bg-slate-100 dark:bg-slate-800" width="48" height="48">
                <div class="min-w-0 flex-1 space-y-2">
                    <p class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $detail['name'] }}</p>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($status instanceof BookingAttendeeStatus)
                            <x-mobile.chip :color="$status->getColor()">
                                <x-filament::icon :icon="$status->getIcon()" class="size-3.5 shrink-0" />
                                {{ $status->getLabel() }}
                            </x-mobile.chip>
                        @endif
                        @if ($detail['is_lead'])
                            <x-mobile.chip :color="Palette::manager()">
                                <x-heroicon-o-star class="size-3.5 shrink-0" />
                                {{ __('Lead instructor') }}
                            </x-mobile.chip>
                        @endif
                        @if ($detail['guest'])
                            <x-mobile.chip>{{ __('Guest') }}</x-mobile.chip>
                        @endif
                        @if ($detail['is_parent'])
                            <x-mobile.chip>{{ __('Parent') }}</x-mobile.chip>
                        @endif
                        @if ($detail['under_18'])
                            <x-mobile.chip>{{ __('Under 18') }}</x-mobile.chip>
                        @endif
                    </div>
                </div>
            </div>
        </section>

        @if ($detail['show_contact'])
            <section class="space-y-3">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ __('Contact') }}</h2>

                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                    @if ($contact['phone_on_file'])
                        <details id="phone" class="group/phone border-b border-slate-200 dark:border-slate-800">
                            <summary
                                class="flex cursor-pointer list-none items-center gap-2 px-3 py-3 text-sm font-medium text-slate-900 marker:content-none dark:text-slate-100 [&::-webkit-details-marker]:hidden">
                                <x-heroicon-o-chevron-right
                                    class="size-4 shrink-0 text-slate-400 transition-transform group-open/phone:rotate-90 dark:text-slate-500" />
                                {{ __('Phone') }}
                            </summary>
                            <div class="space-y-3 px-3 pb-3 text-sm text-slate-700 dark:text-slate-300">
                                @if ($contact['needs_phone_gate'])
                                    <p>
                                        <strong class="text-slate-900 dark:text-slate-100">{{ __('Notice:') }}</strong>
                                        {{ __('You may only use these details to contact team members regarding legitimate team matters. Any other use of these contact details, no matter how well intended, will be in breach of UK data protection laws.') }}
                                    </p>
                                    <form method="post" action="{{ $contact['acknowledge_url'] }}" class="space-y-3">
                                        @csrf
                                        <input type="hidden" name="section"
                                            value="{{ $contact['contact_details_section'] }}">
                                        <label class="flex items-start gap-2">
                                            <input type="checkbox" name="confirm" value="1" required
                                                class="mt-0.5 size-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 dark:border-slate-600 dark:bg-slate-900">
                                            <span>{{ __('I have a legitimate reason to view these details') }}</span>
                                        </label>
                                        <button type="submit"
                                            class="inline-flex items-center justify-center rounded-lg bg-sky-600 px-3 py-2 text-sm font-medium text-white hover:bg-sky-500">
                                            {{ __('Continue') }}
                                        </button>
                                    </form>
                                @elseif ($contact['phone_acknowledged'] && filled($contact['phone']))
                                    <a href="{{ $tel($contact['phone']) }}"
                                        class="inline-flex items-center gap-2 font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
                                        <x-heroicon-o-phone class="size-4 shrink-0" />
                                        {{ $contact['phone'] }}
                                    </a>
                                @endif
                            </div>
                        </details>
                    @endif

                    @if ($contact['emergency_allowed'])
                        <details id="emergency" class="group/emergency">
                            <summary
                                class="flex cursor-pointer list-none items-center gap-2 px-3 py-3 text-sm font-medium text-slate-900 marker:content-none dark:text-slate-100 [&::-webkit-details-marker]:hidden">
                                <x-heroicon-o-chevron-right
                                    class="size-4 shrink-0 text-slate-400 transition-transform group-open/emergency:rotate-90 dark:text-slate-500" />
                                {{ __('Emergency contact') }}
                            </summary>
                            <div class="space-y-3 px-3 pb-3 text-sm text-slate-700 dark:text-slate-300">
                                @if ($contact['needs_emergency_gate'])
                                    <p>
                                        <strong class="text-slate-900 dark:text-slate-100">{{ __('Notice:') }}</strong>
                                        {{ __('You may only use these details to contact team members regarding legitimate team matters. Any other use of these contact details, no matter how well intended, will be in breach of UK data protection laws.') }}
                                    </p>
                                    <form method="post" action="{{ $contact['acknowledge_url'] }}" class="space-y-3">
                                        @csrf
                                        <input type="hidden" name="section"
                                            value="{{ $contact['emergency_contact_section'] }}">
                                        <label class="flex items-start gap-2">
                                            <input type="checkbox" name="confirm" value="1" required
                                                class="mt-0.5 size-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 dark:border-slate-600 dark:bg-slate-900">
                                            <span>{{ __('I have a legitimate reason to view these details') }}</span>
                                        </label>
                                        <button type="submit"
                                            class="inline-flex items-center justify-center rounded-lg bg-sky-600 px-3 py-2 text-sm font-medium text-white hover:bg-sky-500">
                                            {{ __('Continue') }}
                                        </button>
                                    </form>
                                @elseif ($contact['emergency_on_file'] && $contact['emergency_acknowledged'])
                                    <dl class="space-y-2">
                                        @if (filled($contact['emergency_name']))
                                            <div>
                                                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                                    {{ __('Name') }}
                                                </dt>
                                                <dd>{{ $contact['emergency_name'] }}</dd>
                                            </div>
                                        @endif
                                        <div>
                                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                                {{ __('Phone') }}
                                            </dt>
                                            <dd>
                                                <a href="{{ $tel($contact['emergency_phone']) }}"
                                                    class="inline-flex items-center gap-2 font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
                                                    <x-heroicon-o-phone class="size-4 shrink-0" />
                                                    {{ $contact['emergency_phone'] }}
                                                </a>
                                            </dd>
                                        </div>
                                    </dl>
                                @elseif (! $contact['emergency_on_file'])
                                    @if ($contact['is_manager'])
                                        <p>{{ __('No emergency contact on file.') }}</p>
                                    @else
                                        <p>
                                            {{ __('No emergency contact on file. Ask a team manager — they may hold alternative details.') }}
                                        </p>
                                        @if (filled($contact['leaders_url']))
                                            <a href="{{ $contact['leaders_url'] }}"
                                                class="inline-flex items-center gap-2 font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
                                                <x-heroicon-o-star class="size-4 shrink-0" />
                                                {{ __('Team leaders') }}
                                            </a>
                                        @endif
                                    @endif
                                @endif
                            </div>
                        </details>
                    @endif
                </div>
            </section>
        @endif

        @if ($detail['show_qualifications'] && is_array($detail['qualifications']))
            <section class="space-y-3">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ __('Qualifications') }}</h2>
                <div class="space-y-2">
                    @forelse ($detail['qualifications']['relevant'] as $qualification)
                        @include('mobile.partials.qualification-card', ['qualification' => $qualification])
                    @empty
                        <p class="text-sm text-slate-600 dark:text-slate-400">
                            {{ __('No qualifications meet this activity.') }}
                        </p>
                    @endforelse
                </div>

                @if ($detail['qualifications']['other'] !== [])
                    <details class="group/other">
                        <summary
                            class="cursor-pointer list-none text-sm font-medium text-sky-700 marker:content-none hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300 [&::-webkit-details-marker]:hidden">
                            <span class="group-open/other:hidden">{{ __('Show other qualifications') }}</span>
                            <span class="hidden group-open/other:inline">{{ __('Hide other qualifications') }}</span>
                        </summary>
                        <div class="mt-2 space-y-2">
                            @foreach ($detail['qualifications']['other'] as $qualification)
                                @include('mobile.partials.qualification-card', ['qualification' => $qualification])
                            @endforeach
                        </div>
                    </details>
                @endif
            </section>
        @endif

        @if ($detail['show_keys'] && is_array($detail['keys']))
            <section class="space-y-3">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ __('Keys') }}</h2>
                <div class="space-y-2">
                    @forelse ($detail['keys']['rings'] as $ring)
                        <section
                            class="space-y-1 rounded-xl border border-slate-200 bg-white px-3 py-3 dark:border-slate-800 dark:bg-slate-900">
                            <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $ring['name'] }}</h3>
                            <ul class="list-disc space-y-1 ps-5 text-sm text-slate-700 dark:text-slate-300">
                                @foreach ($ring['keys'] as $key)
                                    <li>{{ $key }}</li>
                                @endforeach
                            </ul>
                        </section>
                    @empty
                        <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('No keys recorded.') }}</p>
                    @endforelse
                </div>
            </section>
        @endif
    </div>

    <script>
        (() => {
            const id = window.location.hash.slice(1);
            if (id !== 'phone' && id !== 'emergency') {
                return;
            }

            const panel = document.getElementById(id);
            if (panel instanceof HTMLDetailsElement) {
                panel.open = true;
            }
        })();
    </script>
</x-mobile.layout>
