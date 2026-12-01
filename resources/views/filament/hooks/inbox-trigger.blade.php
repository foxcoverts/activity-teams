@php
    use App\Filament\Member\Resources\Inbox\InboxResource;
    use App\Models\User;
    use App\Support\Palette;
    use Filament\Support\Icons\Heroicon;

    $user = filament()->auth()->user();
    $count = $user instanceof User ? InboxResource::unreadCount() : 0;
    $label = trans_choice(':count unread notification|:count unread notifications', $count, ['count' => $count]);
@endphp

@if ($user instanceof User && $count > 0)
    <span {{ new \Illuminate\View\ComponentAttributeBag(\App\Tours\TourTarget::attributes('member.header.inbox')) }}>
        <x-filament::icon-button :badge="(string) $count" :badge-color="Palette::informative()" color="gray" :href="InboxResource::getUrl(panel: 'member')" :icon="Heroicon::OutlinedEnvelope"
            icon-size="lg" :label="$label" tag="a" :tooltip="$label" />
    </span>
@endif
