@php
    use App\Models\User;

    $user = filament()->auth()->user();
@endphp

@if ($user instanceof User)
    <livewire:notification-centre wire:key="notification-centre" />
@endif
