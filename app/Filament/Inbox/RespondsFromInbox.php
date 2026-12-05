<?php

namespace App\Filament\Inbox;

use App\Enums\BookingAttendeeResponse;
use App\Enums\TaskAttendeeStatus;
use App\Models\InboxNotification;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;

trait RespondsFromInbox
{
    public function inboxChangeRespondYesAction(): Action
    {
        return InboxRespondActions::changeRespondAction(BookingAttendeeResponse::Yes);
    }

    public function inboxChangeRespondMaybeAction(): Action
    {
        return InboxRespondActions::changeRespondAction(BookingAttendeeResponse::Maybe);
    }

    public function inboxChangeRespondNoAction(): Action
    {
        return InboxRespondActions::changeRespondAction(BookingAttendeeResponse::No);
    }

    public function inboxChangeRespondTaskAcceptedAction(): Action
    {
        return InboxRespondActions::changeTaskRespondAction(TaskAttendeeStatus::Accepted);
    }

    public function inboxChangeRespondTaskDeclinedAction(): Action
    {
        return InboxRespondActions::changeTaskRespondAction(TaskAttendeeStatus::Declined);
    }

    public function bookingRespondGroupFor(InboxNotification $notification): ActionGroup
    {
        return InboxRespondActions::bookingRespondGroup($notification, $this);
    }

    public function taskRespondGroupFor(InboxNotification $notification): ActionGroup
    {
        return InboxRespondActions::taskRespondGroup($notification, $this);
    }
}
