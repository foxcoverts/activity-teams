<?php

namespace App\Filament\Support;

use App\Models\Team;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

final class GlobalSearchDetail
{
    public static function row(Heroicon $icon, string $text): HtmlString
    {
        return new HtmlString(view('filament.global-search-detail', [
            'icon' => $icon,
            'text' => $text,
        ])->render());
    }

    public static function teamRow(?Team $team): ?HtmlString
    {
        if (Filament::getCurrentPanel()?->getId() !== 'member') {
            return null;
        }

        if (! filled($team?->name)) {
            return null;
        }

        return self::row(Heroicon::OutlinedUserGroup, (string) $team->name);
    }

    /**
     * @param  list<HtmlString>  $details
     * @return list<HtmlString>
     */
    public static function withTeam(array $details, ?Team $team): array
    {
        $row = self::teamRow($team);

        if ($row instanceof HtmlString) {
            $details[] = $row;
        }

        return $details;
    }
}
