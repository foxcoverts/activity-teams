<?php

namespace App\Filament\Member\Widgets;

use App\Enums\BookingAttendeeResponse;
use App\Enums\TaskAttendeeStatus;
use App\Filament\Bookings\BookingResponseChoices;
use App\Filament\Bookings\DashboardRespondActions;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Filament\Member\Resources\Tasks\TaskResource;
use App\Filament\Tasks\DashboardTaskRespondActions;
use App\Filament\Tasks\TaskResponseChoices;
use App\Models\Booking;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;

trait RespondsFromDashboard
{
    public function respondYesAction(): Action
    {
        return $this->dashboardResponseAction(BookingAttendeeResponse::Yes);
    }

    public function respondMaybeAction(): Action
    {
        return $this->dashboardResponseAction(BookingAttendeeResponse::Maybe);
    }

    public function respondNoAction(): Action
    {
        return $this->dashboardResponseAction(BookingAttendeeResponse::No);
    }

    public function respondTaskAcceptedAction(): Action
    {
        return $this->dashboardTaskResponseAction(TaskAttendeeStatus::Accepted);
    }

    public function respondTaskDeclinedAction(): Action
    {
        return $this->dashboardTaskResponseAction(TaskAttendeeStatus::Declined);
    }

    public function respondGroupFor(Booking $booking, bool $tourTarget = false): ActionGroup
    {
        return DashboardRespondActions::make($booking, $this, $tourTarget);
    }

    public function taskRespondGroupFor(Task $task, bool $tourTarget = false): ActionGroup
    {
        return DashboardTaskRespondActions::make($task, $this, $tourTarget);
    }

    private function dashboardResponseAction(BookingAttendeeResponse $response): Action
    {
        return BookingResponseChoices::action($response)
            ->record(fn (array $arguments): ?Booking => $this->bookingForResponse($arguments['booking'] ?? null));
    }

    private function dashboardTaskResponseAction(TaskAttendeeStatus $status): Action
    {
        return TaskResponseChoices::action($status)
            ->record(fn (array $arguments): ?Task => $this->taskForResponse($arguments['task'] ?? null));
    }

    private function bookingForResponse(mixed $id): ?Booking
    {
        if (! is_string($id)) {
            return null;
        }

        return BookingResource::getEloquentQuery()->with('attendees')->find($id);
    }

    private function taskForResponse(mixed $id): ?Task
    {
        if (! is_string($id)) {
            return null;
        }

        return TaskResource::getEloquentQuery()
            ->with(['attendance' => fn ($attendance) => $attendance->where('user_id', auth()->id())])
            ->find($id);
    }
}
