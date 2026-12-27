@php
    $heading = 'text-sm font-semibold text-zinc-950 dark:text-white';
    $sectionLabel = 'text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400';
    $remaining = $scope === 'all' ? $open : $assigned;
    $remainingHeading = $scope === 'all' ? __('Open') : __('Assigned');
    $empty = $invites === [] && $overdue === [] && $remaining === [];
    $emptyCopy = $scope === 'all'
        ? __('No open tasks right now.')
        : __('No tasks assigned to you right now.');
@endphp

<x-mobile.layout
    :title="$title"
    :tab="$tab"
    :backUrl="$backUrl"
    :headerAction="[
        'sheet' => 'task-filters',
        'label' => __('Filters'),
        'icon' => 'heroicon-o-funnel',
        'active' => $filters['active'],
    ]"
>
    <div class="space-y-6" data-mobile-tasks>
        @if ($empty)
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                {{ $emptyCopy }}
            </p>
        @else
            @if ($overdue !== [])
                <section class="space-y-3">
                    <h2 class="{{ $heading }}">{{ __('Overdue') }}</h2>
                    @include('mobile.partials.task-rows', ['tasks' => $overdue, 'showComplete' => true])
                </section>
            @endif

            @if ($invites !== [])
                <section class="space-y-3">
                    <h2 class="{{ $heading }}">{{ __('Needs your response') }}</h2>
                    @include('mobile.partials.task-rows', ['tasks' => $invites, 'showComplete' => true])
                </section>
            @endif

            @if ($remaining !== [])
                <section class="space-y-3">
                    <h2 class="{{ $heading }}">{{ $remainingHeading }}</h2>
                    @include('mobile.partials.task-rows', ['tasks' => $remaining, 'showComplete' => true])
                </section>
            @endif
        @endif
    </div>

    <x-mobile.sheet name="task-filters" :heading="__('Filters')">
        <x-slot:footer>
            <div class="mt-3 space-y-4">
                <div class="space-y-2">
                    <p class="{{ $sectionLabel }}">{{ __('Scope') }}</p>
                    <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-950/5 dark:divide-white/10 dark:border-white/10">
                        @foreach ($filters['scope_choices'] as $choice)
                            <x-mobile.sheet-item
                                as="a"
                                href="{{ $choice['url'] }}"
                                :icon="$choice['selected'] ? 'heroicon-o-check' : 'heroicon-o-chevron-right'"
                            >
                                {{ $choice['label'] }}
                            </x-mobile.sheet-item>
                        @endforeach
                    </ul>
                </div>

                @if ($filters['team_mode'] === 'group')
                    <div class="space-y-2">
                        <p class="{{ $sectionLabel }}">{{ __('Team') }}</p>
                        <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-950/5 dark:divide-white/10 dark:border-white/10">
                            <x-mobile.sheet-item
                                as="a"
                                href="{{ $filters['all_teams']['url'] }}"
                                :icon="$filters['all_teams']['selected'] ? 'heroicon-o-check' : 'heroicon-o-chevron-right'"
                            >
                                {{ $filters['all_teams']['label'] }}
                            </x-mobile.sheet-item>
                            @foreach ($filters['teams'] as $choice)
                                <x-mobile.sheet-item
                                    as="a"
                                    href="{{ $choice['url'] }}"
                                    :icon="$choice['selected'] ? 'heroicon-o-check' : 'heroicon-o-chevron-right'"
                                >
                                    <span class="flex items-center gap-2">
                                        <img src="{{ $choice['avatar_url'] }}" alt="" class="size-6 rounded-md">
                                        {{ $choice['label'] }}
                                    </span>
                                </x-mobile.sheet-item>
                            @endforeach
                        </ul>
                    </div>
                @elseif ($filters['team_mode'] === 'picker')
                    <div class="space-y-2">
                        <p class="{{ $sectionLabel }}">{{ __('Team') }}</p>
                        <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-950/5 dark:divide-white/10 dark:border-white/10">
                            <x-mobile.sheet-item data-mobile-sheet-open="task-teams">
                                {{ $filters['team_label'] }}
                            </x-mobile.sheet-item>
                        </ul>
                    </div>
                @endif
            </div>
        </x-slot:footer>
    </x-mobile.sheet>

    @if ($filters['team_mode'] === 'picker')
        <x-mobile.sheet name="task-teams" :heading="__('Team')" cancelSheet="task-filters">
            <x-slot:footer>
                <label class="mt-3 block">
                    <span class="sr-only">{{ __('Search teams') }}</span>
                    <input
                        type="search"
                        data-mobile-picker-search
                        placeholder="{{ __('Search teams') }}"
                        class="block w-full rounded-lg border border-zinc-950/10 bg-white px-3 py-2.5 text-sm text-zinc-950 focus:border-sky-600 focus:ring-2 focus:ring-sky-600/20 focus:outline-none dark:border-white/10 dark:bg-zinc-900 dark:text-white"
                    >
                </label>
                <ul class="mt-3 max-h-72 divide-y divide-zinc-200 overflow-y-auto overflow-x-hidden rounded-xl border border-zinc-950/5 dark:divide-white/10 dark:border-white/10">
                    <x-mobile.sheet-item
                        as="a"
                        href="{{ $filters['all_teams']['url'] }}"
                        data-mobile-picker-option
                        data-mobile-picker-label="{{ $filters['all_teams']['label'] }}"
                        :icon="$filters['all_teams']['selected'] ? 'heroicon-o-check' : 'heroicon-o-chevron-right'"
                    >
                        {{ $filters['all_teams']['label'] }}
                    </x-mobile.sheet-item>
                    @foreach ($filters['teams'] as $choice)
                        <x-mobile.sheet-item
                            as="a"
                            href="{{ $choice['url'] }}"
                            data-mobile-picker-option
                            data-mobile-picker-label="{{ $choice['label'] }}"
                            :icon="$choice['selected'] ? 'heroicon-o-check' : 'heroicon-o-chevron-right'"
                        >
                            <span class="flex items-center gap-2">
                                <img src="{{ $choice['avatar_url'] }}" alt="" class="size-6 rounded-md">
                                {{ $choice['label'] }}
                            </span>
                        </x-mobile.sheet-item>
                    @endforeach
                </ul>
            </x-slot:footer>
        </x-mobile.sheet>
    @endif
</x-mobile.layout>
