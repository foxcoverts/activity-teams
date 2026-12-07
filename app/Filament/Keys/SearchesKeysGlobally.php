<?php

namespace App\Filament\Keys;

use App\Filament\Support\GlobalSearchDetail;
use App\Models\Key;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

trait SearchesKeysGlobally
{
    /**
     * Keys (teams/admin) show who holds the key. My keys skips the holder — every result is already yours.
     *
     * @return list<HtmlString>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof Key) {
            return [];
        }

        if (Filament::getCurrentPanel()?->getId() === 'member') {
            return [];
        }

        $record->loadMissing('holder');

        $user = auth()->user();
        $label = $user instanceof User
            && $record->holder_id !== null
            && (string) $record->holder_id === (string) $user->getKey()
            ? __('Me')
            : $record->holderName();

        return [GlobalSearchDetail::row(Heroicon::OutlinedUser, $label)];
    }
}
