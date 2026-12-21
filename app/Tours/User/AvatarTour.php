<?php

declare(strict_types=1);

namespace App\Tours\User;

use App\Filament\Auth\EditProfile;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;

class AvatarTour implements Tour
{
    public const KEY = 'user.avatar';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 100;
    }

    public function label(): string
    {
        return __('Set your Avatar');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'photo',
            'profile picture',
            'picture',
            'avatar',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            EditProfile::class,
        ];
    }

    public function autoStart(): bool
    {
        return false;
    }

    public function isOffered(User $user): bool
    {
        return true;
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        return true;
    }

    public function overlayClickBehavior(): TourOverlayClickBehavior
    {
        return TourOverlayClickBehavior::None;
    }

    /**
     * @return list<TourStep>
     */
    public function steps(): array
    {
        return [
            TourStep::make(
                'member.edit-profile.avatar',
                __('Show your face'),
                __('Your avatar appears next to your name around the site. You can change your avatar on Gravatar.'),
            ),
        ];
    }
}
