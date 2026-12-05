<?php

namespace App\Actions;

use App\Enums\BookingAttendeeStatus;
use App\Enums\CalendarMethod;
use App\Enums\InboundMailOutcome;
use App\Enums\TaskAttendeeStatus;
use App\Models\Booking;
use App\Models\InboundMail;
use App\Models\Key;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Support\InboundCalendar;
use App\Support\InboundCalendarEvent;
use App\Support\InboundCalendarTodo;
use App\Support\InboundMailAddress;
use InvalidArgumentException;
use Throwable;

class ProcessInboundMailAction
{
    public function __invoke(InboundMail $mail): InboundMail
    {
        try {
            $calendar = $mail->calendar();
            $method = $calendar?->method();
            $resource = $this->resourceFromAddress($mail->to_address)
                ?? $calendar?->events()->map->booking()->filter()->first()
                ?? $calendar?->todos()->map->task()->filter()->first();

            if ($resource instanceof Booking || $resource instanceof Key || $resource instanceof Task || $resource instanceof Team) {
                $mail->resource()->associate($resource);
            }

            $mail->calendar_method = $method;

            if ($method === CalendarMethod::Reply && $calendar instanceof InboundCalendar) {
                return $this->handleReply($mail, $calendar);
            }

            if ($method === CalendarMethod::Refresh && $calendar instanceof InboundCalendar) {
                return $this->handleRefresh($mail, $calendar);
            }

            if ($method === null && ($resource instanceof Booking || $resource instanceof Task)) {
                return $this->handlePlainReply($mail, $resource);
            }

            return $this->queueForReview($mail, __('This message could not be processed automatically.'));
        } catch (Throwable $e) {
            $mail->outcome = InboundMailOutcome::Failed;
            $mail->outcome_detail = $e->getMessage();
            $mail->save();

            return $mail;
        }
    }

    protected function handleReply(InboundMail $mail, InboundCalendar $calendar): InboundMail
    {
        $applied = 0;
        $resent = 0;
        $unmapped = 0;
        $matched = false;
        $commentAuthor = null;
        $commentable = null;

        foreach ($calendar->events() as $event) {
            $booking = $event->booking();

            if (! $booking instanceof Booking) {
                continue;
            }

            $matched = true;
            $mail->resource()->associate($booking);
            $commentable = $booking;

            try {
                $respond = new RespondToBookingAction($booking);
            } catch (InvalidArgumentException $e) {
                return $this->queueForReview($mail, $e->getMessage());
            }

            foreach ($event->attendees() as $attendee) {
                $user = $attendee->user();
                $status = $attendee->status();

                if (! $user instanceof User || $status === null || $status === BookingAttendeeStatus::NeedsAction) {
                    if ($user === null && filled($attendee->email())) {
                        $unmapped++;
                    }

                    continue;
                }

                if (! $booking->attendees()->whereKey($user->getKey())->exists()) {
                    $unmapped++;

                    continue;
                }

                $respond($user, $status, via: 'imip');
                $booking->markCalendarChannel($user);
                $applied++;
                $commentAuthor ??= $user;

                if ($this->isStaleBooking($booking, $event)) {
                    (new ResendBookingIcsAction)($booking, $user, force: true);
                    $resent++;
                }
            }
        }

        foreach ($calendar->todos() as $todo) {
            $task = $todo->task();

            if (! $task instanceof Task) {
                continue;
            }

            $matched = true;
            $mail->resource()->associate($task);
            $commentable = $task;

            foreach ($todo->attendees() as $attendee) {
                $user = $attendee->user();
                $status = $attendee->taskStatus();

                if (! $user instanceof User || $status === null || $status === TaskAttendeeStatus::NeedsAction) {
                    if ($user === null && filled($attendee->email())) {
                        $unmapped++;
                    }

                    continue;
                }

                if (! $task->isAssignedTo($user)) {
                    $unmapped++;

                    continue;
                }

                (new RespondToTaskAssigneeAction)($task, $user, $status, via: 'imip');
                $task->markCalendarChannel($user);
                $applied++;
                $commentAuthor ??= $user;

                if ($this->isStaleTask($task, $todo)) {
                    (new ResendTaskIcsAction)($task, $user, force: true);
                    $resent++;
                }
            }
        }

        if ($applied > 0) {
            return $this->finishWithOptionalComment(
                $mail,
                $commentable,
                $commentAuthor,
                responseRecorded: true,
                resent: $resent > 0,
                successDetail: $resent > 0
                    ? __('Recorded the response and resent the current calendar item.')
                    : __('Recorded the response from an iMIP reply.'),
            );
        }

        if ($unmapped > 0 || ! $matched) {
            return $this->queueForReview(
                $mail,
                ! $matched
                    ? __('No calendar item matched the UID.')
                    : __('The reply came from an address that is not linked to a team member.'),
            );
        }

        return $this->queueForReview($mail, __('No changes were applied.'));
    }

    protected function handlePlainReply(InboundMail $mail, Booking|Task $resource): InboundMail
    {
        $mail->resource()->associate($resource);

        $author = filled($mail->from_address)
            ? User::query()->where('email', $mail->from_address)->first()
            : null;

        if (! $author instanceof User) {
            return $this->queueForReview(
                $mail,
                __('The reply came from an address that is not linked to a team member.'),
            );
        }

        return $this->finishWithOptionalComment(
            $mail,
            $resource,
            $author,
            responseRecorded: false,
            resent: false,
            successDetail: __('Recorded a comment from an email reply.'),
        );
    }

    protected function finishWithOptionalComment(
        InboundMail $mail,
        Booking|Task|null $commentable,
        ?User $author,
        bool $responseRecorded,
        bool $resent,
        string $successDetail,
    ): InboundMail {
        if (! $commentable instanceof Booking && ! $commentable instanceof Task) {
            return $this->markHandled($mail, $resent ? InboundMailOutcome::Resent : InboundMailOutcome::Applied, $successDetail);
        }

        if (! $author instanceof User) {
            return $this->markHandled($mail, $resent ? InboundMailOutcome::Resent : InboundMailOutcome::Applied, $successDetail);
        }

        $posted = (new PostInboundReplyCommentAction)->handle(
            $mail,
            $commentable,
            $author,
            responseRecorded: $responseRecorded,
        );

        if ($posted['queued'] && filled($posted['detail'])) {
            return $this->queueForReview($mail, $posted['detail']);
        }

        if ($posted['comment'] !== null) {
            return $this->markHandled(
                $mail,
                $resent ? InboundMailOutcome::Resent : InboundMailOutcome::Applied,
                $successDetail,
            );
        }

        return $this->markHandled(
            $mail,
            $resent ? InboundMailOutcome::Resent : InboundMailOutcome::Applied,
            $successDetail,
        );
    }

    protected function handleRefresh(InboundMail $mail, InboundCalendar $calendar): InboundMail
    {
        $resent = 0;

        foreach ($calendar->events() as $event) {
            $booking = $event->booking();

            if (! $booking instanceof Booking) {
                continue;
            }

            $mail->resource()->associate($booking);

            foreach ($event->attendees() as $attendee) {
                $user = $attendee->user();

                if (! $user instanceof User) {
                    continue;
                }

                if (! $booking->attendees()->whereKey($user->getKey())->exists()) {
                    continue;
                }

                $booking->markCalendarChannel($user);
                (new ResendBookingIcsAction)($booking, $user, force: true);
                $resent++;
            }

            if ($resent === 0 && filled($mail->from_address)) {
                $user = User::query()->where('email', $mail->from_address)->first();

                if ($user instanceof User && $booking->attendees()->whereKey($user->getKey())->exists()) {
                    $booking->markCalendarChannel($user);
                    (new ResendBookingIcsAction)($booking, $user, force: true);
                    $resent++;
                }
            }
        }

        foreach ($calendar->todos() as $todo) {
            $task = $todo->task();

            if (! $task instanceof Task) {
                continue;
            }

            $mail->resource()->associate($task);

            foreach ($todo->attendees() as $attendee) {
                $user = $attendee->user();

                if (! $user instanceof User || ! $task->isAssignedTo($user)) {
                    continue;
                }

                $task->markCalendarChannel($user);
                (new ResendTaskIcsAction)($task, $user, force: true);
                $resent++;
            }

            if ($resent === 0 && filled($mail->from_address)) {
                $user = User::query()->where('email', $mail->from_address)->first();

                if ($user instanceof User && $task->isAssignedTo($user)) {
                    $task->markCalendarChannel($user);
                    (new ResendTaskIcsAction)($task, $user, force: true);
                    $resent++;
                }
            }
        }

        if ($resent > 0) {
            return $this->markHandled($mail, InboundMailOutcome::Resent, __('Resent the current calendar item.'));
        }

        return $this->queueForReview($mail, __('No attendee matched this refresh request.'));
    }

    protected function markHandled(InboundMail $mail, InboundMailOutcome $outcome, string $detail): InboundMail
    {
        $mail->outcome = $outcome;
        $mail->outcome_detail = $detail;
        $mail->handled_at = $mail->freshTimestamp();
        $mail->save();

        return $mail;
    }

    protected function queueForReview(InboundMail $mail, string $detail): InboundMail
    {
        $mail->outcome = InboundMailOutcome::Queued;
        $mail->outcome_detail = $detail;
        $mail->save();

        return $mail;
    }

    protected function resourceFromAddress(?string $address): Booking|Key|Task|Team|null
    {
        if (! filled($address)) {
            return null;
        }

        return InboundMailAddress::findResource($address);
    }

    protected function isStaleBooking(Booking $booking, InboundCalendarEvent $event): bool
    {
        $sequence = $event->sequence();

        if ($sequence !== null) {
            return $sequence < (int) $booking->sequence;
        }

        return false;
    }

    protected function isStaleTask(Task $task, InboundCalendarTodo $todo): bool
    {
        $sequence = $todo->sequence();

        if ($sequence !== null) {
            return $sequence < (int) $task->sequence;
        }

        return false;
    }
}
