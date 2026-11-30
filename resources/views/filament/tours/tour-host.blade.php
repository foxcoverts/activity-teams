@php
    use Filament\Support\Icons\Heroicon;
@endphp

<div wire:ignore.self class="contents">
    @if ($showShortcut)
        <div data-tour="member.dashboard.help" class="inline-flex">
            <x-filament::icon-button
                color="primary"
                :icon="Heroicon::OutlinedQuestionMarkCircle"
                icon-size="lg"
                :label="__('Help available')"
                :tooltip="__('Help available on this page')"
                wire:click="openHelp"
                class="fi-tour-help-shortcut"
            />
        </div>
    @endif

    <x-filament-actions::modals />
</div>
