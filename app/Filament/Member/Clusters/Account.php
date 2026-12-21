<?php

declare(strict_types=1);

namespace App\Filament\Member\Clusters;

use App\Filament\Auth\EditProfile;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Clusters\Cluster;
use Filament\Support\Icons\Heroicon;

class Account extends Cluster
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'account';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    public static function getNavigationLabel(): string
    {
        return __('Account');
    }

    public function mount(): void
    {
        $this->redirect(EditProfile::getUrl(panel: 'member'));
    }

    public static function userMenuItem(): Action
    {
        return Action::make('account')
            ->label(__('Account'))
            ->icon(Heroicon::OutlinedCog6Tooth)
            ->url(fn (): string => EditProfile::getUrl(panel: 'member'))
            ->extraAttributes(TourTarget::attributes('member.user-menu.account'))
            ->sort(0);
    }
}
