<?php

namespace App\Filament\Inbox;

use App\Actions\RespondToBookingAction;
use App\Actions\RespondToTaskAssigneeAction;
use App\Enums\BookingAttendeeResponse;
use App\Enums\BookingAttendeeStatus;
use App\Enums\InboxAction;
use App\Enums\PastBookingAttendeeStatus;
use App\Enums\TaskAttendeeStatus;
use App\Filament\Bookings\BookingResponseChoices;
use App\Filament\Support\RefreshesNavigationChrome;
use App\Filament\Tasks\TaskResponseChoices;
use App\Models\Booking;
use App\Models\InboxNotification;
use App\Models\Task;
use App\Models\User;
use App\Support\LeadAttendanceWarning;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Component;

final class InboxRespondActions
{
    /**
     * Fixed-name table/record actions (record is the inbox notification).
     *
     * @return list<Action>
     */
    public static function recordActions(): array
    {
        $booking = array_map(
            self::recordBookingAction(...),
            BookingAttendeeResponse::cases(),
        );

        return [
            ...$booking,
            self::recordTaskAction(TaskAttendeeStatus::Accepted),
            self::recordTaskAction(TaskAttendeeStatus::Declined),
        ];
    }

    /**
     * Booking response buttons to show under an inbox row (awaiting a first reply).
     *
     * @return list<BookingAttendeeResponse>
     */
    public static function bookingResponsesFor(InboxNotification $record): array
    {
        if (self::bookingHasResponded($record)) {
            return [];
        }

        return array_values(array_filter(
            BookingAttendeeResponse::cases(),
            fn (BookingAttendeeResponse $response): bool => self::bookingResponseIsAvailable($record, $response),
        ));
    }

    public static function bookingHasResponded(InboxNotification $record): bool
    {
        if (! self::canRespondToBooking($record)) {
            return false;
        }

        $status = self::bookingAttendanceStatus($record);

        return $status instanceof BookingAttendeeStatus
            && ! $status->isSame(BookingAttendeeStatus::NeedsAction);
    }

    public static function bookingAttendanceStatus(InboxNotification $record): BookingAttendeeStatus|PastBookingAttendeeStatus|null
    {
        $booking = self::bookingFor($record);

        if (! $booking instanceof Booking) {
            return null;
        }

        return BookingResponseChoices::currentStatus($booking);
    }

    /**
     * Change-response menu when the member already has a firm attendance on the booking.
     */
    public static function bookingRespondGroup(InboxNotification $notification, Component $livewire): ActionGroup
    {
        $status = self::bookingAttendanceStatus($notification) ?? BookingAttendeeStatus::NeedsAction;
        $booking = self::bookingFor($notification);

        $arguments = ['notification' => $notification->getKey()];

        $actions = array_map(
            function (BookingAttendeeResponse $response) use ($arguments, $livewire, $booking): Action {
                // Invoke with mount arguments so wire:click includes them (see HasMountableArguments).
                $action = self::changeRespondAction($response)($arguments)
                    ->livewire($livewire);

                if ($booking instanceof Booking) {
                    $action->record($booking);
                }

                return $action;
            },
            BookingAttendeeResponse::cases(),
        );

        $group = ActionGroup::make($actions)
            ->label($status->getLabel())
            ->icon($status->getIcon())
            ->color($status->getColor())
            ->button()
            ->size('sm')
            ->dropdownTeleport()
            ->livewire($livewire);

        if ($booking instanceof Booking) {
            $group->record($booking);
        }

        return $group;
    }

    public static function changeRespondActionName(BookingAttendeeResponse $response): string
    {
        return 'inboxChangeRespond'.ucfirst($response->value);
    }

    public static function changeRespondAction(BookingAttendeeResponse $response): Action
    {
        return Action::make(self::changeRespondActionName($response))
            ->label($response->getLabel())
            ->icon($response->getIcon())
            ->color($response->getColor())
            ->visible(fn (array $arguments): bool => self::bookingResponseIsAvailableFromArguments($arguments, $response))
            ->authorize(fn (array $arguments): bool => self::canRespondToBookingFromArguments($arguments))
            ->requiresConfirmation(function (array $arguments) use ($response): bool {
                $notification = self::notificationFromArguments($arguments);
                $booking = $notification instanceof InboxNotification ? self::bookingFor($notification) : null;

                return $booking instanceof Booking && self::needsLeadConfirmation($booking, $response);
            })
            ->modalHeading(function (array $arguments) use ($response): ?string {
                $notification = self::notificationFromArguments($arguments);
                $booking = $notification instanceof InboxNotification ? self::bookingFor($notification) : null;

                return $booking instanceof Booking && self::needsLeadConfirmation($booking, $response)
                    ? __('Step down as lead instructor?')
                    : null;
            })
            ->modalDescription(function (array $arguments) use ($response): ?string {
                $notification = self::notificationFromArguments($arguments);
                $booking = $notification instanceof InboxNotification ? self::bookingFor($notification) : null;

                return $booking instanceof Booking && self::needsLeadConfirmation($booking, $response)
                    ? LeadAttendanceWarning::message($booking, $response->toStatus())
                    : null;
            })
            ->action(function (array $arguments, Action $action) use ($response): void {
                $notification = self::notificationFromArguments($arguments);

                if (! $notification instanceof InboxNotification) {
                    return;
                }

                self::respondToBooking($notification, $response, $action->getLivewire());
            });
    }

    public static function canRespondToBooking(InboxNotification $record): bool
    {
        if (! $record->hasAction(InboxAction::BookingRespond)) {
            return false;
        }

        $booking = self::bookingFor($record);

        return $booking instanceof Booking
            && (auth()->user()?->can('respond', [$booking, auth()->user()]) ?? false);
    }

    /**
     * Task response buttons to show under an inbox row (awaiting a first reply).
     *
     * @return list<TaskAttendeeStatus>
     */
    public static function taskStatusesFor(InboxNotification $record): array
    {
        if (self::taskHasResponded($record)) {
            return [];
        }

        return array_values(array_filter(
            [TaskAttendeeStatus::Accepted, TaskAttendeeStatus::Declined],
            fn (TaskAttendeeStatus $status): bool => self::taskResponseIsAvailable($record, $status),
        ));
    }

    public static function taskHasResponded(InboxNotification $record): bool
    {
        if (! self::canRespondToTask($record)) {
            return false;
        }

        $status = self::taskAttendanceStatus($record);

        return in_array($status, [TaskAttendeeStatus::Accepted, TaskAttendeeStatus::Declined], true);
    }

    public static function taskAttendanceStatus(InboxNotification $record): ?TaskAttendeeStatus
    {
        $task = self::taskFor($record);

        if (! $task instanceof Task) {
            return null;
        }

        return TaskResponseChoices::currentStatus($task);
    }

    /**
     * Change-response menu when the assignee has already accepted or declined.
     */
    public static function taskRespondGroup(InboxNotification $notification, Component $livewire): ActionGroup
    {
        $status = self::taskAttendanceStatus($notification) ?? TaskAttendeeStatus::NeedsAction;
        $task = self::taskFor($notification);

        $arguments = ['notification' => $notification->getKey()];

        $actions = array_map(
            function (TaskAttendeeStatus $choice) use ($arguments, $livewire, $task): Action {
                // Invoke with mount arguments so wire:click includes them (see HasMountableArguments).
                $action = self::changeTaskRespondAction($choice)($arguments)
                    ->livewire($livewire);

                if ($task instanceof Task) {
                    $action->record($task);
                }

                return $action;
            },
            [TaskAttendeeStatus::Accepted, TaskAttendeeStatus::Declined],
        );

        $group = ActionGroup::make($actions)
            ->label($status->getLabel())
            ->icon($status->getIcon())
            ->color($status->getColor())
            ->button()
            ->size('sm')
            ->dropdownTeleport()
            ->livewire($livewire);

        if ($task instanceof Task) {
            $group->record($task);
        }

        return $group;
    }

    public static function changeTaskRespondActionName(TaskAttendeeStatus $status): string
    {
        return 'inboxChange'.ucfirst(TaskResponseChoices::actionName($status));
    }

    public static function changeTaskRespondAction(TaskAttendeeStatus $status): Action
    {
        return Action::make(self::changeTaskRespondActionName($status))
            ->label(TaskResponseChoices::label($status))
            ->icon(TaskResponseChoices::icon($status))
            ->color(TaskResponseChoices::color($status))
            ->visible(fn (array $arguments): bool => self::taskResponseIsAvailableFromArguments($arguments, $status))
            ->authorize(fn (array $arguments): bool => self::canRespondToTaskFromArguments($arguments))
            ->action(function (array $arguments, Action $action) use ($status): void {
                $notification = self::notificationFromArguments($arguments);

                if (! $notification instanceof InboxNotification) {
                    return;
                }

                self::respondToTask($notification, $status, $action->getLivewire());
            });
    }

    public static function canRespondToTask(InboxNotification $record): bool
    {
        if (! $record->hasAction(InboxAction::TaskRespond)) {
            return false;
        }

        $task = self::taskFor($record);

        return $task instanceof Task
            && ! $task->isCancelled()
            && (auth()->user()?->can('respondAsAssignee', $task) ?? false);
    }

    public static function recordBookingActionName(BookingAttendeeResponse $response): string
    {
        return 'inboxRespond'.ucfirst($response->value);
    }

    public static function recordTaskActionName(TaskAttendeeStatus $status): string
    {
        return 'inbox'.ucfirst(TaskResponseChoices::actionName($status));
    }

    /**
     * Panel actions that take `notification` from mount arguments.
     *
     * @return list<Action>
     */
    public static function panelActions(): array
    {
        $booking = array_map(
            self::panelBookingAction(...),
            BookingAttendeeResponse::cases(),
        );

        return [
            ...$booking,
            self::panelTaskAction(TaskAttendeeStatus::Accepted),
            self::panelTaskAction(TaskAttendeeStatus::Declined),
        ];
    }

    private static function recordBookingAction(BookingAttendeeResponse $response): Action
    {
        return Action::make(self::recordBookingActionName($response))
            ->label($response->getLabel())
            ->icon($response->getIcon())
            ->color($response->getColor())
            ->size('sm')
            ->button()
            ->visible(fn (InboxNotification $record): bool => self::bookingResponseIsAvailable($record, $response))
            ->authorize(fn (InboxNotification $record): bool => self::canRespondToBooking($record))
            ->requiresConfirmation(function (InboxNotification $record) use ($response): bool {
                $booking = self::bookingFor($record);

                return $booking instanceof Booking && self::needsLeadConfirmation($booking, $response);
            })
            ->modalHeading(function (InboxNotification $record) use ($response): ?string {
                $booking = self::bookingFor($record);

                return $booking instanceof Booking && self::needsLeadConfirmation($booking, $response)
                    ? __('Step down as lead instructor?')
                    : null;
            })
            ->modalDescription(function (InboxNotification $record) use ($response): ?string {
                $booking = self::bookingFor($record);

                return $booking instanceof Booking && self::needsLeadConfirmation($booking, $response)
                    ? LeadAttendanceWarning::message($booking, $response->toStatus())
                    : null;
            })
            ->action(function (InboxNotification $record, Action $action) use ($response): void {
                self::respondToBooking($record, $response, $action->getLivewire());
            });
    }

    private static function recordTaskAction(TaskAttendeeStatus $status): Action
    {
        return Action::make(self::recordTaskActionName($status))
            ->label(TaskResponseChoices::label($status))
            ->icon(TaskResponseChoices::icon($status))
            ->color(TaskResponseChoices::color($status))
            ->size('sm')
            ->button()
            ->visible(fn (InboxNotification $record): bool => self::taskResponseIsAvailable($record, $status))
            ->authorize(fn (InboxNotification $record): bool => self::canRespondToTask($record))
            ->action(function (InboxNotification $record, Action $action) use ($status): void {
                self::respondToTask($record, $status, $action->getLivewire());
            });
    }

    private static function bookingResponseIsAvailable(InboxNotification $record, BookingAttendeeResponse $response): bool
    {
        if (! self::canRespondToBooking($record)) {
            return false;
        }

        $booking = self::bookingFor($record);

        return $booking instanceof Booking
            && in_array($response, BookingResponseChoices::availableFor(BookingResponseChoices::currentStatus($booking)), true);
    }

    private static function taskResponseIsAvailable(InboxNotification $record, TaskAttendeeStatus $status): bool
    {
        if (! self::canRespondToTask($record)) {
            return false;
        }

        $task = self::taskFor($record);

        return $task instanceof Task
            && TaskResponseChoices::isAvailable($task, $status);
    }

    private static function panelBookingAction(BookingAttendeeResponse $response): Action
    {
        return Action::make('panelBookingRespond'.ucfirst($response->value))
            ->label($response->getLabel())
            ->icon($response->getIcon())
            ->color($response->getColor())
            ->visible(fn (array $arguments): bool => self::bookingResponseIsAvailableFromArguments($arguments, $response))
            ->authorize(fn (array $arguments): bool => self::canRespondToBookingFromArguments($arguments))
            ->requiresConfirmation(function (array $arguments) use ($response): bool {
                $notification = self::notificationFromArguments($arguments);
                $booking = $notification instanceof InboxNotification ? self::bookingFor($notification) : null;

                return $booking instanceof Booking && self::needsLeadConfirmation($booking, $response);
            })
            ->modalHeading(function (array $arguments) use ($response): ?string {
                $notification = self::notificationFromArguments($arguments);
                $booking = $notification instanceof InboxNotification ? self::bookingFor($notification) : null;

                return $booking instanceof Booking && self::needsLeadConfirmation($booking, $response)
                    ? __('Step down as lead instructor?')
                    : null;
            })
            ->modalDescription(function (array $arguments) use ($response): ?string {
                $notification = self::notificationFromArguments($arguments);
                $booking = $notification instanceof InboxNotification ? self::bookingFor($notification) : null;

                return $booking instanceof Booking && self::needsLeadConfirmation($booking, $response)
                    ? LeadAttendanceWarning::message($booking, $response->toStatus())
                    : null;
            })
            ->action(function (array $arguments, Action $action) use ($response): void {
                $notification = self::notificationFromArguments($arguments);

                if (! $notification instanceof InboxNotification) {
                    return;
                }

                self::respondToBooking($notification, $response, $action->getLivewire());
            });
    }

    private static function panelTaskAction(TaskAttendeeStatus $status): Action
    {
        return Action::make('panel'.ucfirst(TaskResponseChoices::actionName($status)))
            ->label(TaskResponseChoices::label($status))
            ->icon(TaskResponseChoices::icon($status))
            ->color(TaskResponseChoices::color($status))
            ->visible(fn (array $arguments): bool => self::taskResponseIsAvailableFromArguments($arguments, $status))
            ->authorize(fn (array $arguments): bool => self::canRespondToTaskFromArguments($arguments))
            ->action(function (array $arguments, Action $action) use ($status): void {
                $notification = self::notificationFromArguments($arguments);

                if (! $notification instanceof InboxNotification) {
                    return;
                }

                self::respondToTask($notification, $status, $action->getLivewire());
            });
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private static function canRespondToBookingFromArguments(array $arguments): bool
    {
        $notification = self::notificationFromArguments($arguments);

        return $notification instanceof InboxNotification
            && self::canRespondToBooking($notification);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private static function bookingResponseIsAvailableFromArguments(array $arguments, BookingAttendeeResponse $response): bool
    {
        $notification = self::notificationFromArguments($arguments);

        return $notification instanceof InboxNotification
            && self::bookingResponseIsAvailable($notification, $response);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private static function canRespondToTaskFromArguments(array $arguments): bool
    {
        $notification = self::notificationFromArguments($arguments);

        return $notification instanceof InboxNotification
            && self::canRespondToTask($notification);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private static function taskResponseIsAvailableFromArguments(array $arguments, TaskAttendeeStatus $status): bool
    {
        $notification = self::notificationFromArguments($arguments);

        return $notification instanceof InboxNotification
            && self::taskResponseIsAvailable($notification, $status);
    }

    private static function respondToBooking(InboxNotification $notification, BookingAttendeeResponse $response, mixed $livewire): void
    {
        $user = auth()->user();
        $booking = self::bookingFor($notification);

        if (! $user instanceof User || ! $booking instanceof Booking) {
            return;
        }

        try {
            (new RespondToBookingAction($booking))($user, $response->toStatus(), via: 'inbox');
        } catch (InvalidArgumentException $invalidArgumentException) {
            Notification::make()->danger()->title($invalidArgumentException->getMessage())->send();

            return;
        }

        Notification::make()->success()->title(__('Attendance updated'))->send();
        self::refreshChrome($livewire);
    }

    private static function respondToTask(InboxNotification $notification, TaskAttendeeStatus $status, mixed $livewire): void
    {
        $user = auth()->user();
        $task = self::taskFor($notification);

        if (! $user instanceof User || ! $task instanceof Task) {
            return;
        }

        try {
            resolve(RespondToTaskAssigneeAction::class)(
                $task,
                $user,
                $status,
                via: 'inbox',
            );
        } catch (ValidationException $validationException) {
            Notification::make()
                ->danger()
                ->title(collect($validationException->errors())->flatten()->first() ?? $validationException->getMessage())
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title($status === TaskAttendeeStatus::Accepted
                ? __('Task accepted')
                : __('Task declined'))
            ->send();

        self::refreshChrome($livewire);
    }

    private static function refreshChrome(mixed $livewire): void
    {
        if ($livewire instanceof Component) {
            RefreshesNavigationChrome::dispatch($livewire);
            $livewire->dispatch('inbox-updated');
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private static function notificationFromArguments(array $arguments): ?InboxNotification
    {
        $id = $arguments['notification'] ?? null;
        $user = auth()->user();

        if (! filled($id) || ! $user instanceof User) {
            return null;
        }

        /** @var InboxNotification|null $notification */
        $notification = $user->notifications()->whereKey($id)->first();

        return $notification;
    }

    private static function bookingFor(InboxNotification $notification): ?Booking
    {
        if ($notification->subjectType() !== Booking::class || ! filled($notification->subjectId())) {
            return null;
        }

        return Booking::query()->with(['attendees', 'team'])->find($notification->subjectId());
    }

    private static function taskFor(InboxNotification $notification): ?Task
    {
        if ($notification->subjectType() !== Task::class || ! filled($notification->subjectId())) {
            return null;
        }

        return Task::query()->with(['attendance', 'team'])->find($notification->subjectId());
    }

    private static function needsLeadConfirmation(Booking $booking, BookingAttendeeResponse $response): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $booking->lead_instructor_id === $user->getKey()
            && $response !== BookingAttendeeResponse::Yes;
    }
}
