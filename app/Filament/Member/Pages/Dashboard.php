<?php

declare(strict_types=1);

namespace App\Filament\Member\Pages;

use App\Filament\Member\Widgets\AllCaughtUpWidget;
use App\Filament\Member\Widgets\AssignedTasksWidget;
use App\Filament\Member\Widgets\DebriefsDueWidget;
use App\Filament\Member\Widgets\LatestNewsWidget;
use App\Filament\Member\Widgets\MyTeamsWidget;
use App\Filament\Member\Widgets\NeedsResponseWidget;
use App\Filament\Member\Widgets\NextLedBookingWidget;
use App\Filament\Member\Widgets\OverdueTasksWidget;
use App\Filament\Member\Widgets\ThisWeekWidget;
use App\Filament\Pages\Dashboard as BaseDashboard;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

class Dashboard extends BaseDashboard
{
    protected static string $panel = 'member';

    protected static string $routePath = 'dashboard';

    protected static ?string $title = 'Home';

    protected static ?string $navigationLabel = 'Home';

    protected static ?int $navigationSort = -5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::Home;

    public static function getNavigationUrl(): string
    {
        return static::getUrl(panel: static::$panel);
    }

    /**
     * The fixed section order. Each widget hides itself when it has nothing to show.
     *
     * @return array<class-string>
     */
    public function getWidgets(): array
    {
        return [
            DebriefsDueWidget::class,
            ThisWeekWidget::class,
            OverdueTasksWidget::class,
            NeedsResponseWidget::class,
            AssignedTasksWidget::class,
            NextLedBookingWidget::class,
            AllCaughtUpWidget::class,
            MyTeamsWidget::class,
            LatestNewsWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
