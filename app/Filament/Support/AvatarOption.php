<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Models\Contracts\HasAvatar;

final class AvatarOption
{
    public static function label(HasAvatar $record, string $name, bool $circular, ?string $avatarUrl = null): string
    {
        $avatarUrl ??= $record->getFilamentAvatarUrl();
        $imageClass = $circular
            ? 'size-6 shrink-0 rounded-full'
            : 'size-6 shrink-0 rounded-md';

        $image = filled($avatarUrl)
            ? '<img src="'.e($avatarUrl).'" alt="" width="24" height="24" class="'.$imageClass.'" />'
            : '';

        // `flex` (not inline-flex): Filament wraps HTML labels in a block
        // span; inline-flex baseline alignment leaves a few pixels below the avatar.
        return '<span class="flex items-center gap-2">'
            .$image
            .e($name)
            .'</span>';
    }
}
