<?php

namespace App\Livewire;

use App\Enums\BookingAttendeeResponse;
use App\Enums\MailGroup;
use App\Enums\TaskAttendeeStatus;
use App\Filament\Inbox\InboxRespondActions;
use App\Filament\Inbox\RespondsFromInbox;
use App\Filament\Member\Resources\Inbox\InboxResource;
use App\Filament\Support\RefreshesNavigationChrome;
use App\Models\InboxNotification;
use App\Models\User;
use App\Support\MemberDashboard;
use App\Support\PruneUnreachableInbox;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;
use Livewire\Component;

class NotificationCentre extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use RespondsFromInbox;

    public string $tab = 'all';

    public string $group = 'all';

    public bool $open = false;

    public function render(): View
    {
        $user = $this->viewer();
        $notifications = $user instanceof User
            ? $this->noticesFor($user)
            : collect();

        $groupEnum = MailGroup::tryFrom($this->group);

        return view('livewire.notification-centre', [
            'user' => $user,
            'unreadCount' => $user instanceof User ? InboxResource::unreadCount() : 0,
            'notifications' => $notifications,
            'actors' => InboxNotification::actorsFor($notifications),
            'groups' => $this->availableGroups($user),
            'groupLabel' => $groupEnum?->getLabel(),
            'inboxUrl' => InboxResource::getUrl(panel: 'member'),
            'bellIcon' => Heroicon::OutlinedBell,
            'funnelIcon' => Heroicon::OutlinedFunnel,
            'clearIcon' => Heroicon::OutlinedXMark,
        ]);
    }

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    public function close(): void
    {
        $this->open = false;
    }

    #[On('tours-open-notifications')]
    public function openFromTour(): void
    {
        $this->open = true;
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['unread', 'all'], true) ? $tab : 'all';
    }

    public function setGroup(string $group): void
    {
        if ($group === 'all' || MailGroup::tryFrom($group) instanceof MailGroup) {
            $this->group = $group;
        }
    }

    public function clearGroup(): void
    {
        $this->group = 'all';
    }

    public function markRead(string $id): void
    {
        if (! $this->viewer() instanceof User) {
            return;
        }

        app(MemberDashboard::class, ['user' => $this->viewer()])->markRead([$id]);
        RefreshesNavigationChrome::dispatch($this);
        $this->dispatch('inbox-updated');
    }

    public function markAllRead(): void
    {
        if (! $this->viewer() instanceof User) {
            return;
        }

        app(MemberDashboard::class, ['user' => $this->viewer()])->markAllRead();
        Notification::make()->success()->title(__('Marked all as read'))->send();
        RefreshesNavigationChrome::dispatch($this);
        $this->dispatch('inbox-updated');
    }

    public function panelBookingRespondYesAction(): Action
    {
        return $this->panelActionNamed('panelBookingRespondYes');
    }

    public function panelBookingRespondNoAction(): Action
    {
        return $this->panelActionNamed('panelBookingRespondNo');
    }

    public function panelBookingRespondMaybeAction(): Action
    {
        return $this->panelActionNamed('panelBookingRespondMaybe');
    }

    public function panelRespondTaskAcceptedAction(): Action
    {
        return $this->panelActionNamed('panelRespondTaskAccepted');
    }

    public function panelRespondTaskDeclinedAction(): Action
    {
        return $this->panelActionNamed('panelRespondTaskDeclined');
    }

    public function bookingRespondMount(string $notificationId, string $response): void
    {
        $name = 'panelBookingRespond'.ucfirst($response);
        $this->mountAction($name, ['notification' => $notificationId]);
    }

    public function taskRespondMount(string $notificationId, string $status): void
    {
        $name = match ($status) {
            TaskAttendeeStatus::Accepted->value, 'accepted' => 'panelRespondTaskAccepted',
            default => 'panelRespondTaskDeclined',
        };

        $this->mountAction($name, ['notification' => $notificationId]);
    }

    public function canShowBookingRespond(InboxNotification $notification): bool
    {
        return InboxRespondActions::canRespondToBooking($notification);
    }

    public function canShowTaskRespond(InboxNotification $notification): bool
    {
        return InboxRespondActions::canRespondToTask($notification);
    }

    public function bookingHasResponded(InboxNotification $notification): bool
    {
        return InboxRespondActions::bookingHasResponded($notification);
    }

    public function taskHasResponded(InboxNotification $notification): bool
    {
        return InboxRespondActions::taskHasResponded($notification);
    }

    /**
     * @return list<BookingAttendeeResponse>
     */
    public function bookingResponsesFor(InboxNotification $notification): array
    {
        return InboxRespondActions::bookingResponsesFor($notification);
    }

    /**
     * @return list<TaskAttendeeStatus>
     */
    public function taskStatusesFor(InboxNotification $notification): array
    {
        return InboxRespondActions::taskStatusesFor($notification);
    }

    #[On('inbox-updated')]
    public function refreshFromInbox(): void
    {
        // Re-render on sibling inbox mutations.
    }

    private function panelActionNamed(string $name): Action
    {
        foreach (InboxRespondActions::panelActions() as $action) {
            if ($action->getName() === $name) {
                return $action;
            }
        }

        return Action::make($name)->hidden();
    }

    /**
     * @return Collection<int, InboxNotification>
     */
    private function noticesFor(User $user): Collection
    {
        if ($this->open) {
            PruneUnreachableInbox::forUser($user);

            return $this->query($user)->limit(20)->get();
        }

        $notifications = $this->query($user)->limit(20)->get();
        $pruned = PruneUnreachableInbox::prune($notifications);

        if ($pruned->count() === $notifications->count()) {
            return $pruned;
        }

        return $this->query($user)->limit(20)->get();
    }

    private function viewer(): ?User
    {
        $user = filament()->auth()->user() ?? auth()->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @return Builder<InboxNotification>
     */
    private function query(User $user): Builder
    {
        $query = $user->notifications()->getQuery();

        if ($this->tab === 'unread') {
            $query->whereNull('read_at');
        }

        if ($this->group !== 'all') {
            $query->where('data->group', $this->group);
        }

        return $query
            ->orderByRaw('read_at is null desc')
            ->orderByDesc('created_at');
    }

    /**
     * @return Collection<int, MailGroup>
     */
    private function availableGroups(?User $user): Collection
    {
        if (! $user instanceof User) {
            return collect();
        }

        return $user->notifications()
            ->reorder()
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn (InboxNotification $notification): ?MailGroup => $notification->group())
            ->filter()
            ->unique(fn (MailGroup $group): string => $group->value)
            ->sortBy(fn (MailGroup $group): string => $group->getLabel())
            ->values();
    }
}
