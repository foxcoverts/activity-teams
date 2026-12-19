@php
    use App\Support\MemberDashboard;
    use App\Support\Palette;

    $previewLimit = MemberDashboard::PREVIEW_LIMIT;
    $heading = 'text-sm font-semibold text-slate-900 dark:text-slate-100';
    $subheading = 'flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400';
    $link = 'inline-flex items-center gap-2 text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300';
    $card = 'rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900';
    $needs = $needs_response;
    $hasNeeds = $needs['awaiting']->isNotEmpty() || $needs['maybe']->isNotEmpty() || $needs['tasks'] !== [];
    $hasTasks = $assigned_tasks['overdue'] !== [] || $assigned_tasks['assigned'] !== [];
@endphp

<x-mobile.layout :title="$title" :tab="$tab">
    <div class="space-y-8" data-mobile-home>
        @if ($debriefs['rows']->isNotEmpty())
            <section class="space-y-3" data-mobile-home-section="debriefs">
                <h2 class="{{ $heading }}">{{ __('Debriefs due') }}</h2>
                @include('mobile.partials.booking-days', [
                    'bookings' => $debriefs['rows'],
                    'urlFor' => $presenter->debriefUrl(...),
                ])
                @if ($debriefs['total'] > $previewLimit)
                    <p class="text-sm text-slate-600 dark:text-slate-400">
                        {{ __('Showing :shown of :total debriefs due.', ['shown' => $previewLimit, 'total' => $debriefs['total']]) }}
                    </p>
                @endif
            </section>
        @endif

        @if ($this_week['rows']->isNotEmpty())
            <section class="space-y-3" data-mobile-home-section="this-week">
                <h2 class="{{ $heading }}">{{ __('This week') }}</h2>
                @include('mobile.partials.booking-days', ['bookings' => $this_week['rows']])
                @if ($this_week['total'] > $previewLimit)
                    <a href="{{ $this_week['see_all_url'] }}" data-mobile-nav="tab" class="{{ $link }}">
                        {{ __('See all :count on your rota', ['count' => $this_week['total']]) }}
                    </a>
                @endif
            </section>
        @endif

        @if ($hasNeeds)
            <section class="space-y-4" data-mobile-home-section="needs-response">
                <h2 class="{{ $heading }}">{{ __('Needs your response') }}</h2>

                @if ($needs['awaiting']->isNotEmpty())
                    <div class="space-y-3">
                        <h3 class="{{ $subheading }}">
                            {{ __('Awaiting response') }}
                            <x-mobile.chip>{{ $needs['awaitingTotal'] }}</x-mobile.chip>
                        </h3>
                        @include('mobile.partials.booking-days', ['bookings' => $needs['awaiting']])
                        @if ($needs['awaitingTotal'] > $previewLimit)
                            <a href="{{ $needs['invites_url'] }}" class="{{ $link }}">
                                {{ __('See all :count invites', ['count' => $needs['awaitingTotal']]) }}
                                <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
                            </a>
                        @endif
                    </div>
                @endif

                @if ($needs['maybe']->isNotEmpty())
                    <div class="space-y-3">
                        <h3 class="{{ $subheading }}">
                            {{ __('Maybe') }}
                            <x-mobile.chip :color="Palette::uncertain()">{{ $needs['maybeTotal'] }}</x-mobile.chip>
                        </h3>
                        @include('mobile.partials.booking-days', ['bookings' => $needs['maybe']])
                        @if ($needs['maybeTotal'] > $previewLimit)
                            <a href="{{ $needs['invites_url'] }}" class="{{ $link }}">
                                {{ __('See all invites') }}
                                <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
                            </a>
                        @endif
                    </div>
                @endif

                @if ($needs['tasks'] !== [])
                    <div class="space-y-3">
                        <h3 class="{{ $subheading }}">
                            {{ __('Tasks') }}
                            <x-mobile.chip>{{ $needs['tasksTotal'] }}</x-mobile.chip>
                        </h3>
                        @include('mobile.partials.task-rows', ['tasks' => $needs['tasks']])
                        @if ($needs['tasksTotal'] > $previewLimit)
                            <a href="{{ $needs['tasks_url'] }}" class="{{ $link }}">
                                {{ __('All tasks') }}
                                <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
                            </a>
                        @endif
                    </div>
                @endif
            </section>
        @endif

        @if ($hasTasks)
            <section class="space-y-4" data-mobile-home-section="tasks">
                <h2 class="{{ $heading }}">{{ __('Your tasks') }}</h2>

                @if ($assigned_tasks['overdue'] !== [])
                    <div class="space-y-3">
                        <h3 class="{{ $subheading }}">
                            {{ __('Overdue') }}
                            <x-mobile.chip :color="Palette::destructive()">{{ $assigned_tasks['overdue_total'] }}</x-mobile.chip>
                        </h3>
                        @include('mobile.partials.task-rows', ['tasks' => $assigned_tasks['overdue']])
                    </div>
                @endif

                @if ($assigned_tasks['assigned'] !== [])
                    <div class="space-y-3">
                        <h3 class="{{ $subheading }}">
                            {{ __('Assigned') }}
                            <x-mobile.chip>{{ $assigned_tasks['assigned_total'] }}</x-mobile.chip>
                        </h3>
                        @include('mobile.partials.task-rows', ['tasks' => $assigned_tasks['assigned']])
                    </div>
                @endif

                @if ($assigned_tasks['overdue_total'] + $assigned_tasks['assigned_total'] > count($assigned_tasks['overdue']) + count($assigned_tasks['assigned']))
                    <a href="{{ $assigned_tasks['tasks_url'] }}" class="{{ $link }}">
                        {{ __('All tasks') }}
                        <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
                    </a>
                @endif
            </section>
        @endif

        @if ($next_led['rows']->isNotEmpty())
            <section class="space-y-3" data-mobile-home-section="next-led">
                <h2 class="{{ $heading }}">{{ __('Next booking you lead') }}</h2>
                @include('mobile.partials.booking-days', [
                    'bookings' => $next_led['rows'],
                    'warnings' => $next_led['warnings'],
                ])
            </section>
        @endif

        @if ($caught_up)
            <section class="space-y-1 {{ $card }} p-4" data-mobile-home-section="caught-up">
                <p class="flex items-center gap-2 {{ $heading }}">
                    <x-heroicon-o-check-circle class="size-5 shrink-0 text-emerald-600 dark:text-emerald-400" />
                    {{ __('You\'re all caught up') }}
                </p>
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    {{ __('Nothing needs your attention right now.') }}
                    @if ($teams !== [])
                        {{ __('Open a team below to get started.') }}
                    @endif
                </p>
            </section>
        @elseif ($inbox_prompt)
            <section class="space-y-2 {{ $card }} p-4" data-mobile-home-section="inbox">
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    {{ __('You have unread notices in your inbox.') }}
                </p>
                <a href="{{ route('mobile.inbox') }}" data-mobile-nav="tab" class="{{ $link }}">
                    {{ __('Open inbox') }}
                </a>
            </section>
        @endif

        @if ($teams !== [])
            <section class="space-y-3" data-mobile-home-section="teams">
                <h2 class="{{ $heading }}">{{ __('My Teams') }}</h2>
                <ul class="divide-y divide-slate-200 overflow-hidden {{ $card }} dark:divide-slate-800">
                    @foreach ($teams as $team)
                        <li>
                            <a href="{{ $team['url'] }}"
                                class="flex items-center gap-3 px-3 py-3 transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/80">
                                <img src="{{ $team['avatar_url'] }}" alt=""
                                    class="size-8 shrink-0 rounded-lg bg-slate-100 dark:bg-slate-800" width="32"
                                    height="32">
                                <div class="min-w-0 flex-1 space-y-1">
                                    <p class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                        {{ $team['name'] }}
                                    </p>
                                    @if ($team['role'])
                                        <x-mobile.chip :color="$team['role']->getColor()">
                                            <x-filament::icon :icon="$team['role']->getIcon()" class="size-3.5 shrink-0" />
                                            {{ $team['role']->getLabel() }}
                                        </x-mobile.chip>
                                    @endif
                                </div>
                                <x-heroicon-o-arrow-right-start-on-rectangle
                                    class="size-5 shrink-0 text-slate-400 dark:text-slate-500" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($news)
            <section class="space-y-3" data-mobile-home-section="news">
                <h2 class="{{ $heading }}">{{ __('Latest news') }}</h2>
                <article class="space-y-3 {{ $card }} p-4">
                    <div class="space-y-1">
                        <a href="{{ $news['url'] }}"
                            class="text-base font-semibold text-slate-900 hover:text-sky-700 dark:text-slate-100 dark:hover:text-sky-400">
                            {{ $news['title'] }}
                        </a>
                        @if (filled($news['byline']))
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $news['byline'] }}</p>
                        @endif
                    </div>
                    @if ($news['is_new'] || filled($news['team_name']))
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($news['is_new'])
                                <x-mobile.chip :color="Palette::informative()">{{ __('New') }}</x-mobile.chip>
                            @endif
                            @if (filled($news['team_name']))
                                <x-mobile.chip :color="$news['team_color']">
                                    <x-heroicon-o-user-group class="size-3.5 shrink-0" />
                                    {{ $news['team_name'] }}
                                </x-mobile.chip>
                            @endif
                        </div>
                    @endif
                    <p class="text-sm text-slate-700 dark:text-slate-300">{{ $news['excerpt'] }}</p>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-3 dark:border-slate-800">
                        <a href="{{ $news['url'] }}" class="{{ $link }}">
                            {{ __('Read more...') }}
                            <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
                        </a>
                        <a href="{{ $news['all_url'] }}" class="{{ $link }}">
                            {{ __('All news') }}
                            <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" />
                        </a>
                    </div>
                </article>
            </section>
        @endif
    </div>
</x-mobile.layout>
