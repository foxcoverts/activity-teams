<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Booking;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum MailGroup: string implements HasIcon, HasLabel
{
    case Bookings = 'bookings';
    case Keys = 'keys';
    case News = 'news';
    case Shop = 'shop';
    case Manager = 'manager';
    case Account = 'account';
    case Tasks = 'tasks';

    public function getLabel(): string
    {
        return match ($this) {
            self::Bookings => __('Bookings'),
            self::Tasks => __('Tasks'),
            self::Keys => __('Keys'),
            self::News => __('News'),
            self::Shop => __('Shop'),
            self::Manager => __('Manager'),
            self::Account => __('Account'),
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Bookings => Heroicon::OutlinedCalendarDays,
            self::Tasks => Heroicon::OutlinedClipboardDocumentCheck,
            self::Keys => Heroicon::OutlinedKey,
            self::News => Heroicon::OutlinedNewspaper,
            self::Shop => Heroicon::OutlinedShoppingBag,
            self::Manager => Heroicon::OutlinedShieldCheck,
            self::Account => Heroicon::OutlinedUserCircle,
        };
    }

    public function alwaysOn(): bool
    {
        return match ($this) {
            self::Manager, self::Account => true,
            default => false,
        };
    }

    public function hasSubject(): bool
    {
        return $this === self::Bookings;
    }

    public function listUnsubscribe(): bool
    {
        return $this === self::News;
    }

    public function subjectClass(): ?string
    {
        return $this === self::Bookings ? Booking::class : null;
    }

    public function isReleased(): bool
    {
        return match ($this) {
            self::Bookings, self::Tasks, self::Keys, self::News, self::Shop, self::Manager => true,
            self::Account => false,
        };
    }

    /**
     * @return list<MailChannel>
     */
    public function channels(): array
    {
        return array_values(array_filter(
            MailChannel::cases(),
            fn (MailChannel $channel): bool => $channel->group() === $this,
        ));
    }

    /**
     * @return list<MailChannel>
     */
    public function shownChannels(): array
    {
        return array_values(array_filter(
            $this->channels(),
            fn (MailChannel $channel): bool => $channel->isShown(),
        ));
    }

    public function masterChannel(): ?MailChannel
    {
        return match ($this) {
            self::Bookings => MailChannel::BookingsMail,
            self::Tasks => MailChannel::TasksMail,
            self::Keys => MailChannel::KeysMail,
            self::News => MailChannel::NewsMail,
            self::Shop => MailChannel::ShopMail,
            default => null,
        };
    }
}
