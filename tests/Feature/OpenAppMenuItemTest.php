<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Member\Pages\Dashboard;
use App\Filament\Navigation\OpenAppMenuItem;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OpenAppMenuItemTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_app_menu_item_points_at_mobile_home_with_in_icon(): void
    {
        $item = OpenAppMenuItem::make();

        $this->assertSame(__('Open app'), $item->getLabel());
        $this->assertSame(route('mobile.home'), $item->getUrl());
        $this->assertSame(Heroicon::OutlinedArrowLeftEndOnRectangle, $item->getIcon());
    }

    public function test_member_panel_renders_open_app_in_the_user_menu(): void
    {
        $member = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        $this->get(Dashboard::getUrl())
            ->assertOk()
            ->assertSeeHtml(__('Open app'))
            ->assertSeeHtml(route('mobile.home'));
    }
}
