@php
    $heading = 'text-sm font-semibold text-zinc-950 dark:text-white';
    $empty = $invites === [] && $overdue === [] && $assigned === [];
@endphp

<x-mobile.layout :title="$title" :tab="$tab" :backUrl="$backUrl">
    <div class="space-y-6" data-mobile-tasks>
        @if ($empty)
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                {{ __('No tasks assigned to you right now.') }}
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

            @if ($assigned !== [])
                <section class="space-y-3">
                    <h2 class="{{ $heading }}">{{ __('Assigned') }}</h2>
                    @include('mobile.partials.task-rows', ['tasks' => $assigned, 'showComplete' => true])
                </section>
            @endif
        @endif
    </div>
</x-mobile.layout>
