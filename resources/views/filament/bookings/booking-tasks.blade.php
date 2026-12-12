<div>
    @if ($showPanel)
        <div {{ new \Illuminate\View\ComponentAttributeBag(\App\Tours\TourTarget::attributes('member.booking.tasks')) }}>
        <x-filament::section
            class="booking-tasks-panel"
            :heading="__('Tasks')"
            :has-content-el="false"
        >
            @if ($canManage)
                <x-slot name="afterHeader">
                    {{ $this->addGroup() }}
                </x-slot>
            @endif

            @forelse ($items as $item)
                <div class="task-row" wire:key="booking-task-{{ $item['id'] }}-{{ $item['task']->status->value }}">
                    @include('filament.tasks.complete-control', [
                        'task' => $item['task'],
                        'canToggle' => $item['canToggle'],
                    ])

                    <div class="min-w-0">
                        <div class="flex min-w-0 flex-wrap items-center gap-2">
                            @include('filament.tasks.priority-icon', ['priority' => $item['task']->priority])
                            @if ($item['url'])
                                <a href="{{ $item['url'] }}" class="task-row__title hover:underline">
                                    {{ $item['summary'] }}
                                </a>
                            @else
                                <div class="task-row__title">{{ $item['summary'] }}</div>
                            @endif
                            @if ($item['overdue'])
                                <x-filament::badge :color="\App\Support\Palette::destructive()" size="sm">
                                    {{ __('Overdue') }}
                                </x-filament::badge>
                            @endif
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        @if ($item['assignee'])
                            <x-filament::avatar
                                :src="$item['assignee']->getFilamentAvatarUrl()"
                                :alt="$item['assignee']->name"
                                size="size-5"
                                class="shrink-0"
                                x-tooltip.raw="{{ __('Assigned to: :assignee', ['assignee' => $item['assignee']->name]) }}"
                            />
                        @endif

                        <x-filament::dropdown placement="bottom-end">
                            <x-slot name="trigger">
                                <x-filament::icon-button
                                    icon="heroicon-o-ellipsis-vertical"
                                    :label="__('Actions')"
                                    color="gray"
                                    size="sm"
                                />
                            </x-slot>

                            <x-filament::dropdown.list>
                                @if ($item['url'])
                                    <x-filament::dropdown.list.item :href="$item['url']" tag="a">
                                        {{ __('Open task') }}
                                    </x-filament::dropdown.list.item>
                                @endif
                                @if ($canManage)
                                    <x-filament::dropdown.list.item
                                        wire:click="remove('{{ $item['id'] }}')"
                                        color="danger"
                                    >
                                        {{ __('Remove') }}
                                    </x-filament::dropdown.list.item>
                                @endif
                            </x-filament::dropdown.list>
                        </x-filament::dropdown>
                    </div>
                </div>
            @empty
                <p class="invite-empty">{{ __('No tasks on this booking.') }}</p>
            @endforelse
        </x-filament::section>
        </div>
    @endif

    <x-filament-actions::modals />
</div>
