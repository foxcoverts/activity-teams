@php
    use App\Enums\TaskAttendeeStatus;
    use App\Support\Mobile\MobileUrl;
    use App\Support\Palette;

    $markdown = 'space-y-2 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300 [&_p]:my-0 [&_ul]:my-0 [&_ul]:list-disc [&_ul]:space-y-1.5 [&_ul]:pl-5 [&_ol]:my-0 [&_ol]:list-decimal [&_ol]:space-y-1.5 [&_ol]:pl-5 [&_li]:my-0';
    $filamentUrl = MobileUrl::fullSite($detail['filament_url']);
    $own = filled($detail['own_response']) ? TaskAttendeeStatus::tryFrom($detail['own_response']) : null;
    $responseButtons = [
        TaskAttendeeStatus::Accepted->value => 'bg-emerald-600 text-white hover:bg-emerald-500',
        TaskAttendeeStatus::Tentative->value => 'bg-amber-500 text-white hover:bg-amber-400',
        TaskAttendeeStatus::Declined->value => 'bg-rose-600 text-white hover:bg-rose-500',
    ];
    $responseIcons = [
        TaskAttendeeStatus::Accepted->value => 'text-emerald-600 dark:text-emerald-400',
        TaskAttendeeStatus::Tentative->value => 'text-amber-500 dark:text-amber-400',
        TaskAttendeeStatus::Declined->value => 'text-rose-600 dark:text-rose-400',
    ];
@endphp

<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl" :share="$detail['share']">
    <div class="space-y-6" data-mobile-task data-mobile-task-url="{{ $detail['data_url'] }}">
        <section class="space-y-3 rounded-xl border border-zinc-950/5 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
            <div class="flex items-center gap-3">
                @if ($detail['can_complete'])
                    <form method="post" action="{{ $detail['complete_url'] }}">
                        @csrf
                        <button type="submit"
                            class="flex size-7 shrink-0 items-center justify-center rounded-full border-2 {{ $detail['can_reopen'] ? 'border-emerald-500 bg-emerald-500 text-white' : 'border-zinc-300 text-zinc-400 hover:border-emerald-500 hover:text-emerald-600 dark:border-zinc-600' }}"
                            aria-label="{{ $detail['can_reopen'] ? __('Mark incomplete') : __('Mark complete') }}">
                            <x-heroicon-o-check class="size-4" />
                        </button>
                    </form>
                @endif
                @include('mobile.partials.enum-icon', [
                    'icon' => $detail['priority_icon'] ?? null,
                    'label' => $detail['priority_label'] ?? null,
                    'color' => $detail['priority_color'] ?? null,
                ])
                <p class="min-w-0 flex-1 text-base font-semibold text-zinc-950 dark:text-white">
                    {{ $detail['summary'] }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <x-mobile.chip :color="$detail['overdue'] ? Palette::destructive() : $detail['status_color']">
                    @if ($detail['overdue'])
                        <x-heroicon-o-clock class="size-3.5 shrink-0" />
                    @elseif (filled($detail['status_icon']))
                        <x-filament::icon :icon="$detail['status_icon']" class="size-3.5 shrink-0" />
                    @endif
                    {{ $detail['overdue'] ? __('Overdue') : $detail['status_label'] }}
                </x-mobile.chip>
                @if (filled($detail['team_name']))
                    <x-mobile.chip :color="$detail['team_color']">
                        <x-heroicon-o-user-group class="size-3.5 shrink-0" />
                        {{ $detail['team_name'] }}
                    </x-mobile.chip>
                @endif
                @if (filled($detail['own_response_label']))
                    <x-mobile.chip :color="$detail['own_response_color']">
                        @if (filled($detail['own_response_icon']))
                            <x-filament::icon :icon="$detail['own_response_icon']" class="size-3.5 shrink-0" />
                        @endif
                        {{ $detail['own_response_label'] }}
                    </x-mobile.chip>
                @endif
            </div>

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

            @if (filled($detail['started_label']) || filled($detail['due_label']) || filled($detail['completed_label']))
                <dl class="space-y-2 text-sm text-zinc-700 dark:text-zinc-300">
                    @if (filled($detail['started_label']))
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                                {{ __('Started') }}
                            </dt>
                            <dd>{{ $detail['started_label'] }}</dd>
                        </div>
                    @endif
                    @if (filled($detail['due_label']))
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                                {{ __('Due') }}
                            </dt>
                            <dd>{{ $detail['due_label'] }}</dd>
                        </div>
                    @endif
                    @if (filled($detail['completed_label']))
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                                {{ __('Completed') }}
                            </dt>
                            <dd>{{ $detail['completed_label'] }}</dd>
                        </div>
                    @endif
                </dl>
            @endif

            @if (filled($detail['assignee_name']))
                <x-mobile.person-fact
                    :label="__('Assignee')"
                    :name="$detail['assignee_name']"
                    :avatar-url="$detail['assignee_avatar_url']"
                />
            @endif
        </section>

        @error('response')
            <p class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-100"
                role="alert" data-mobile-flash-error>
                {{ $message }}
            </p>
        @enderror
        @error('status')
            <p class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-100"
                role="alert" data-mobile-flash-error>
                {{ $message }}
            </p>
        @enderror

        @if ($detail['can_start'] || $detail['can_mark_complete'] || $detail['can_reopen'])
            <section class="grid gap-2">
                @if ($detail['can_start'])
                    <form method="post" action="{{ $detail['start_url'] }}">
                        @csrf
                        <button type="submit"
                            class="flex w-full items-center justify-center rounded-xl bg-sky-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-sky-500">
                            {{ __('Start') }}
                        </button>
                    </form>
                @endif
                @if ($detail['can_mark_complete'])
                    <form method="post" action="{{ $detail['complete_url'] }}">
                        @csrf
                        <button type="submit"
                            class="flex w-full items-center justify-center rounded-xl bg-emerald-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-emerald-500">
                            {{ __('Complete') }}
                        </button>
                    </form>
                @endif
                @if ($detail['can_reopen'])
                    <form method="post" action="{{ $detail['complete_url'] }}">
                        @csrf
                        <button type="submit"
                            class="flex w-full items-center justify-center rounded-xl border border-zinc-300 bg-white px-3 py-2.5 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:hover:bg-white/5">
                            {{ __('Reopen') }}
                        </button>
                    </form>
                @endif
            </section>
        @endif

        @if ($detail['can_respond'])
            <section class="space-y-3">
                <h2 class="text-sm font-semibold text-zinc-950 dark:text-white">
                    {{ __('Your response') }}
                </h2>

                @if ($own instanceof TaskAttendeeStatus && $own !== TaskAttendeeStatus::NeedsAction)
                    <button type="button" data-mobile-sheet-open="response"
                        @class([
                            'flex w-full items-center gap-3 rounded-xl border px-3 py-3 text-left text-sm transition-colors',
                            'border-emerald-200 bg-emerald-50 text-emerald-950 active:bg-emerald-100 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-100' => $own === TaskAttendeeStatus::Accepted,
                            'border-amber-200 bg-amber-50 text-amber-950 active:bg-amber-100 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-100' => in_array($own, [TaskAttendeeStatus::Tentative, TaskAttendeeStatus::InProcess], true),
                            'border-rose-200 bg-rose-50 text-rose-950 active:bg-rose-100 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-100' => $own === TaskAttendeeStatus::Declined,
                            'border-zinc-200 bg-white text-zinc-950 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white' => $own === TaskAttendeeStatus::Completed,
                        ])>
                        <span class="min-w-0 flex-1 font-medium">{{ $detail['own_response_sentence'] }}</span>
                        <span class="inline-flex shrink-0 items-center gap-1 text-xs font-semibold uppercase tracking-wide opacity-80">
                            {{ __('Change') }}
                            <x-heroicon-o-chevron-right class="size-3.5" />
                        </span>
                    </button>

                    <x-mobile.sheet name="response" :heading="__('Change your response')" :intro="$detail['own_response_sentence']">
                        @foreach ($detail['responses'] as $response)
                            @php
                                $choice = TaskAttendeeStatus::from($response['value']);
                            @endphp
                            <x-mobile.sheet-item type="submit" form="mobile-task-response-form" name="response"
                                :value="$choice->value" data-needs-connection :icon="$choice->getIcon()"
                                :icon-class="$responseIcons[$choice->value] ?? ''">
                                {{ $response['label'] }}
                            </x-mobile.sheet-item>
                        @endforeach

                        <x-slot:footer>
                            <form id="mobile-task-response-form" method="post" action="{{ $detail['respond_url'] }}" hidden>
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
                            <form method="post" action="{{ $detail['respond_url'] }}">
                                @csrf
                                <input type="hidden" name="response" value="{{ $response['value'] }}">
                                <button type="submit"
                                    class="flex w-full items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold transition-colors {{ $responseButtons[$response['value']] ?? 'bg-zinc-800 text-white' }}">
                                    <x-filament::icon
                                        :icon="TaskAttendeeStatus::from($response['value'])->getIcon()"
                                        class="size-5 shrink-0" />
                                    {{ $response['label'] }}
                                </button>
                            </form>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif

        @if (is_array($comments = $detail['comments']))
            @include('mobile.partials.comments', ['comments' => $comments])
        @endif

        @if (is_array($related = $detail['related_bookings']))
            @include('mobile.partials.related-bookings', ['related' => $related])
        @endif

        <a href="{{ $filamentUrl }}"
            class="inline-flex items-center gap-2 text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300">
            <span>{{ __('Open on full site') }}</span>
            <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
        </a>
    </div>
</x-mobile.layout>
