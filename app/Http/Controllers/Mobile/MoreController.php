<?php

namespace App\Http\Controllers\Mobile;

use App\Filament\Member\Pages\Logbook;
use App\Filament\Member\Pages\ReportIncident;
use App\Filament\Member\Resources\Qualifications\QualificationResource;
use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class MoreController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $rows = [
            [
                'label' => __('Report an incident'),
                'url' => ReportIncident::getUrl(panel: 'member'),
                'icon' => 'heroicon-o-exclamation-triangle',
                'external' => true,
            ],
            [
                'label' => __('Account'),
                'url' => route('mobile.more.account'),
                'icon' => 'heroicon-o-user-circle',
                'external' => false,
            ],
        ];

        if ($user instanceof User && $this->canAccessTeams($user)) {
            $rows[] = [
                'label' => __('Teams'),
                'url' => route('mobile.more.teams'),
                'icon' => 'heroicon-o-user-group',
                'external' => false,
            ];
        }

        return view('mobile.more', [
            'title' => __('More'),
            'tab' => 'more',
            'rows' => [
                ...$rows,
                [
                    'label' => __('News'),
                    'url' => route('mobile.news'),
                    'icon' => 'heroicon-o-newspaper',
                    'external' => false,
                ],
                ...($user instanceof User && $user->can('viewAny', Task::class) ? [[
                    'label' => __('Tasks'),
                    'url' => route('mobile.tasks'),
                    'icon' => 'heroicon-o-clipboard-document-list',
                    'external' => false,
                ]] : []),
                [
                    'label' => __('Logbook'),
                    'url' => Logbook::getUrl(panel: 'member'),
                    'icon' => 'heroicon-o-book-open',
                    'external' => true,
                ],
                [
                    'label' => __('My keys'),
                    'url' => route('mobile.keys'),
                    'icon' => 'heroicon-o-key',
                    'external' => false,
                ],
                [
                    'label' => __('Qualifications'),
                    'url' => route('mobile.qualifications'),
                    'icon' => QualificationResource::ICON,
                    'external' => false,
                ],
                [
                    'label' => __('Settings'),
                    'url' => route('mobile.settings'),
                    'icon' => 'heroicon-o-cog-6-tooth',
                    'external' => false,
                ],
                [
                    'label' => __('View full site'),
                    'url' => route('mobile.full-site'),
                    'icon' => 'heroicon-o-computer-desktop',
                    'external' => true,
                ],
            ],
        ]);
    }

    private function canAccessTeams(User $user): bool
    {
        $panel = Filament::getPanel('teams');

        return $user->canAccessPanel($panel)
            && $user->getDefaultTenant($panel) instanceof Team;
    }
}
