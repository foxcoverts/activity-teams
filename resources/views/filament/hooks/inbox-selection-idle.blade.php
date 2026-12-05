{{--
    Reserves the same strip as Filament’s selection indicator so selecting rows
    does not jump the table. Hidden via Alpine when any rows are selected.
--}}
<div
    x-cloak
    role="status"
    x-bind:hidden="getSelectedRecordsCount() > 0"
    x-show="getSelectedRecordsCount() === 0"
    class="fi-ta-selection-indicator"
>
    <div>
        <span>{{ __('Select notifications to mark them read or remove them.') }}</span>
    </div>

    <div>
        <div class="fi-ta-selection-indicator-actions-ctn">
            @if ($showMarkAllRead)
                <x-filament::link
                    tag="button"
                    color="primary"
                    wire:click="mountTableAction('markAllRead')"
                >
                    {{ __('Mark all read') }}
                </x-filament::link>
            @else
                {{-- Match the selection indicator’s second row height when Mark all read is absent. --}}
                <span class="invisible select-none" aria-hidden="true">{{ __('Deselect all') }}</span>
            @endif
        </div>
    </div>
</div>
