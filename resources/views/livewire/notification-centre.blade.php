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
            :icon="$bellIcon"
            icon-size="lg"
            :label="$unreadCount > 0
                ? trans_choice(':count unread notification|:count unread notifications', $unreadCount, ['count' => $unreadCount])
                : __('Notifications')"
            tag="button"
            type="button"
            wire:click="toggle"
            x-bind:aria-expanded="open"
            @class(['fi-inbox-bell-unread' => $unreadCount > 0])
        />
    </div>

    <div
        x-cloak
        x-show="open"
        x-transition.origin.top.right
        @click.outside="open = false; $wire.close()"
        class="absolute end-0 z-50 mt-2 w-[min(24rem,calc(100vw-2rem))] overflow-hidden rounded-xl bg-white shadow-lg ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
        role="dialog"
        aria-label="{{ __('Notifications') }}"
        {{ new \Illuminate\View\ComponentAttributeBag(TourTarget::attributes('member.header.inbox-panel')) }}
    >
        <div class="flex items-center justify-between gap-2 border-b border-gray-200 px-3 py-2 dark:border-white/10">
            <p class="text-sm font-semibold">{{ __('Notifications') }}</p>
            <div class="flex items-center gap-2">
                @if ($unreadCount > 0)
                    <span {{ new \Illuminate\View\ComponentAttributeBag(TourTarget::attributes('member.header.inbox-mark-all-read')) }}>
                        <x-filament::link tag="button" size="sm" wire:click="markAllRead">
                            {{ __('Mark all read') }}
                        </x-filament::link>
                    </span>
                @endif
                <x-filament::link :href="$inboxUrl" size="sm">{{ __('Open inbox') }}</x-filament::link>
            </div>
        </div>

        <div class="flex gap-1 overflow-x-auto border-b border-gray-200 px-2 py-2 dark:border-white/10">
            <x-filament::button
                size="xs"
                :color="$tab === 'unread' ? 'primary' : 'gray'"
                wire:click="setTab('unread')"
            >{{ __('Unread') }}</x-filament::button>
            <x-filament::button
                size="xs"
                :color="$tab === 'all' ? 'primary' : 'gray'"
                wire:click="setTab('all')"
            >{{ __('All') }}</x-filament::button>
            @foreach ($groups as $mailGroup)
                <x-filament::button
                    size="xs"
                    :color="$group === $mailGroup->value ? 'primary' : 'gray'"
                    wire:click="setGroup('{{ $mailGroup->value }}')"
                >{{ $mailGroup->getLabel() }}</x-filament::button>
            @endforeach
            @if ($group !== 'all')
                <x-filament::button size="xs" color="gray" wire:click="setGroup('all')">
                    {{ __('Clear filter') }}
                </x-filament::button>
            @endif
        </div>

        <div
            class="max-h-[28rem] space-y-2 overflow-y-auto p-2"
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
                    {{ $tab === 'unread' ? __('No unread notifications') : __('No notifications') }}
                </p>
            @endforelse
        </div>
    </div>

    <x-filament-actions::modals />
</div>
