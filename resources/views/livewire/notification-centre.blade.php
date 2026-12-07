@php
    use App\Support\Palette;
    use App\Tours\TourTarget;
@endphp

<div
    class="relative"
    x-data="{ open: @entangle('open') }"
    @keydown.escape.window="if (open) { open = false; $wire.close() }"
>
    <div {{ new \Illuminate\View\ComponentAttributeBag(TourTarget::attributes('member.header.inbox')) }} class="inline-flex">
        <x-filament::icon-button
            :badge="$unreadCount > 0 ? (string) $unreadCount : null"
            :badge-color="Palette::informative()"
            :color="$unreadCount > 0 ? 'primary' : 'gray'"
            :href="$inboxUrl"
            :icon="$bellIcon"
            icon-size="lg"
            :label="$unreadCount > 0
                ? trans_choice(':count unread notification|:count unread notifications', $unreadCount, ['count' => $unreadCount])
                : __('Notifications')"
            :spa-mode="false"
            tag="a"
            wire:click.prevent="toggle"
            x-bind:aria-expanded="open"
            @class(['fi-inbox-bell-unread' => $unreadCount > 0])
        />
    </div>

    <div
        x-cloak
        x-show="open"
        x-transition.origin.top.right
        @click.outside="
            if ($event.target.closest('.fi-dropdown-panel')) {
                return
            }

            open = false
            $wire.close()
        "
        class="absolute end-0 z-50 mt-2 flex w-96 max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-xl bg-white shadow-lg ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 max-sm:fixed max-sm:inset-x-0 max-sm:top-16 max-sm:bottom-0 max-sm:mt-0 max-sm:w-auto max-sm:max-w-none max-sm:rounded-none max-sm:shadow-none max-sm:ring-0 max-sm:pb-[env(safe-area-inset-bottom)]"
        role="dialog"
        aria-label="{{ __('Notifications') }}"
        {{ new \Illuminate\View\ComponentAttributeBag(TourTarget::attributes('member.header.inbox-panel')) }}
    >
        <div class="flex shrink-0 items-center justify-between gap-2 border-b border-gray-200 px-3 py-2 dark:border-white/10">
            <p class="text-sm font-semibold">{{ __('Notifications') }}</p>
            <div class="flex items-center gap-2">
                @if ($unreadCount > 0)
                    <span {{ new \Illuminate\View\ComponentAttributeBag(TourTarget::attributes('member.header.inbox-mark-all-read')) }}>
                        <x-filament::link tag="button" size="sm" wire:click="markAllRead">
                            {{ __('Mark all read') }}
                        </x-filament::link>
                    </span>
                @endif
            </div>
        </div>

        <div class="flex shrink-0 items-center gap-2 border-b border-gray-200 px-2 py-2 dark:border-white/10">
            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-1">
                <x-filament::button
                    size="xs"
                    :color="$tab === 'all' ? 'primary' : 'gray'"
                    wire:click="setTab('all')"
                >{{ __('All') }}</x-filament::button>
                <x-filament::button
                    size="xs"
                    :color="$tab === 'unread' ? 'primary' : 'gray'"
                    wire:click="setTab('unread')"
                >
                    <span class="inline-flex items-center gap-1.5">
                        {{ __('Unread') }}
                        @if ($unreadCount > 0)
                            <span
                                class="size-1.5 shrink-0 rounded-full bg-primary-600 dark:bg-primary-400"
                                aria-hidden="true"
                            ></span>
                        @endif
                    </span>
                </x-filament::button>

                @if ($group !== 'all' && filled($groupLabel))
                    <x-filament::button
                        size="xs"
                        color="primary"
                        wire:click="clearGroup"
                        :aria-label="__('Clear :filter filter', ['filter' => $groupLabel])"
                    >
                        <span class="inline-flex max-w-full items-center gap-1">
                            <span class="truncate">{{ $groupLabel }}</span>
                            <x-filament::icon
                                :icon="$clearIcon"
                                class="size-3.5 shrink-0"
                            />
                        </span>
                    </x-filament::button>
                @endif
            </div>

            @if ($groups->isNotEmpty())
                <x-filament::dropdown
                    placement="bottom-end"
                    width="xs"
                    :flip="false"
                    :teleport="true"
                >
                    <x-slot name="trigger">
                        <x-filament::icon-button
                            :icon="$funnelIcon"
                            :label="__('Filter')"
                            :color="$group !== 'all' ? 'primary' : 'gray'"
                            size="sm"
                        />
                    </x-slot>

                    <x-filament::dropdown.list>
                        @foreach ($groups as $mailGroup)
                            <x-filament::dropdown.list.item
                                wire:click="setGroup('{{ $mailGroup->value }}')"
                                :icon="$group === $mailGroup->value ? \Filament\Support\Icons\Heroicon::OutlinedCheck : null"
                            >
                                {{ $mailGroup->getLabel() }}
                            </x-filament::dropdown.list.item>
                        @endforeach
                    </x-filament::dropdown.list>
                </x-filament::dropdown>
            @endif
        </div>

        <div
            class="min-h-0 flex-1 space-y-2 overflow-y-auto p-2 max-sm:min-h-0 sm:max-h-[28rem] sm:flex-none"
            {{ new \Illuminate\View\ComponentAttributeBag(TourTarget::attributes('member.header.inbox-list')) }}
        >
            @forelse ($notifications as $notification)
                @php
                    $actor = $notification->actorId() ? $actors->get($notification->actorId()) : null;
                    $viewUrl = \App\Filament\Member\Resources\Inbox\InboxResource::getUrl('view', ['record' => $notification], panel: 'member');
                @endphp
                <div wire:key="centre-{{ $notification->getKey() }}">
                    <x-inbox.row
                        :notification="$notification"
                        :actor="$actor"
                        :url="$viewUrl"
                        :show-actions="$this->canShowBookingRespond($notification) || $this->canShowTaskRespond($notification)"
                    >
                        <x-slot:actions>
                            @if ($this->bookingHasResponded($notification))
                                {!! $this->bookingRespondGroupFor($notification)->toHtml() !!}
                            @elseif ($this->canShowBookingRespond($notification))
                                @foreach ($this->bookingResponsesFor($notification) as $response)
                                    <x-filament::button
                                        size="xs"
                                        :color="$response->getColor()"
                                        wire:click="bookingRespondMount('{{ $notification->getKey() }}', '{{ $response->value }}')"
                                    >
                                        {{ $response->getLabel() }}
                                    </x-filament::button>
                                @endforeach
                            @endif

                            @if ($this->taskHasResponded($notification))
                                {!! $this->taskRespondGroupFor($notification)->toHtml() !!}
                            @elseif ($this->canShowTaskRespond($notification))
                                @foreach ($this->taskStatusesFor($notification) as $status)
                                    <x-filament::button
                                        size="xs"
                                        :color="\App\Filament\Tasks\TaskResponseChoices::color($status)"
                                        wire:click="taskRespondMount('{{ $notification->getKey() }}', '{{ $status->value }}')"
                                    >
                                        {{ \App\Filament\Tasks\TaskResponseChoices::label($status) }}
                                    </x-filament::button>
                                @endforeach
                            @endif
                        </x-slot:actions>
                    </x-inbox.row>
                </div>
            @empty
                <p class="px-3 py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                    @if ($tab === 'unread' && $group !== 'all')
                        {{ __('No unread :filter notifications', ['filter' => $groupLabel]) }}
                    @elseif ($tab === 'unread')
                        {{ __('No unread notifications') }}
                    @elseif ($group !== 'all')
                        {{ __('No :filter notifications', ['filter' => $groupLabel]) }}
                    @else
                        {{ __('No notifications') }}
                    @endif
                </p>
            @endforelse
        </div>

        <div
            class="shrink-0 border-t border-gray-200 px-3 py-2 dark:border-white/10"
            {{ new \Illuminate\View\ComponentAttributeBag(TourTarget::attributes('member.header.inbox-open')) }}
        >
            <x-filament::link :href="$inboxUrl" size="sm">{{ __('Open inbox') }}</x-filament::link>
        </div>
    </div>

    <x-filament-actions::modals />
</div>
