<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MailChannel: string implements HasLabel
{
    case BookingsMail = 'bookings.mail';
    case BookingsUpdates = 'bookings.updates';
    case BookingsComments = 'bookings.comments';
    case BookingsReminders = 'bookings.reminders';
    case BookingsDigest = 'bookings.digest';
    case BookingsLogbook = 'bookings.logbook';
    case KeysMail = 'keys.mail';
    case NewsMail = 'news.mail';
    case TasksMail = 'tasks.mail';
    case TasksUpdates = 'tasks.updates';
    case TasksComments = 'tasks.comments';
    case ShopMail = 'shop.mail';

    public function getLabel(): string
    {
        return match ($this) {
            self::BookingsMail, self::KeysMail, self::NewsMail, self::TasksMail, self::ShopMail => __('All mail'),
            self::BookingsUpdates, self::TasksUpdates => __('Updates'),
            self::BookingsComments, self::TasksComments => __('Comments'),
            self::BookingsReminders => __('Reminders'),
            self::BookingsDigest => __('Digest'),
            self::BookingsLogbook => __('Logbook'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::BookingsMail => __('Invites and attendance recorded by a manager.'),
            self::BookingsUpdates => __('Changes, confirms, cancels, and lead-instructor responsibility.'),
            self::BookingsComments => __('Comments on a booking.'),
            self::BookingsReminders => __('Reminders before sessions you said you can help with.'),
            self::BookingsDigest => __('A periodic summary of your rota.'),
            self::BookingsLogbook => __('Reminders to add accepted sessions to your personal logbook.'),
            self::KeysMail => __('When a key is passed to you, passed on, or returned to the cupboard.'),
            self::NewsMail => __('Direct email when a team publishes news.'),
            self::TasksMail => __('When you are assigned a task.'),
            self::TasksUpdates => __('Changes, cancellations and overdue reminders for tasks assigned to you or your team.'),
            self::TasksComments => __('Comments on a task.'),
            self::ShopMail => __('Reminders when items have been sitting in your shop basket, and when a shop order is rejected.'),
        };
    }

    public function group(): MailGroup
    {
        return match ($this) {
            self::BookingsMail, self::BookingsUpdates, self::BookingsComments, self::BookingsReminders, self::BookingsDigest, self::BookingsLogbook => MailGroup::Bookings,
            self::KeysMail => MailGroup::Keys,
            self::NewsMail => MailGroup::News,
            self::TasksMail, self::TasksUpdates, self::TasksComments => MailGroup::Tasks,
            self::ShopMail => MailGroup::Shop,
        };
    }

    public function parent(): ?self
    {
        return match ($this) {
            self::BookingsUpdates, self::BookingsComments, self::BookingsReminders, self::BookingsDigest, self::BookingsLogbook => self::BookingsMail,
            self::TasksUpdates, self::TasksComments => self::TasksMail,
            default => null,
        };
    }

    public function default(): bool
    {
        return match ($this) {
            self::BookingsLogbook => false,
            default => true,
        };
    }

    public function isShown(): bool
    {
        return true;
    }

    public function formKey(): string
    {
        return str_replace('.', '_', $this->value);
    }
}
