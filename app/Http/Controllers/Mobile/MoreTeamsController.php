<?php

namespace App\Http\Controllers\Mobile;

use App\Filament\Teams\Pages\Dashboard as TeamsDashboard;
use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use App\Support\Avatars;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class MoreTeamsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->canAccessTeams($user), 403);

        $panel = Filament::getPanel('teams');
        $teams = $user->getTenants($panel)
            ->sortBy(fn (Team $team): string => mb_strtolower($team->name))
            ->values();

        return view('mobile.more', [
            'title' => __('Teams'),
            'tab' => 'more',
            'backUrl' => route('mobile.more'),
            'rows' => $teams
                ->map(fn (Team $team): array => [
                    'label' => $team->name,
                    'url' => TeamsDashboard::getUrl(panel: 'teams', tenant: $team),
                    'avatar_url' => Avatars::teamUrl($team, 40),
                    'external' => true,
                ])
                ->all(),
            'empty' => __('You’re not on any teams yet.'),
        ]);
    }

    private function canAccessTeams(User $user): bool
    {
        $panel = Filament::getPanel('teams');

        return $user->canAccessPanel($panel)
            && $user->getDefaultTenant($panel) instanceof Team;
    }
}
