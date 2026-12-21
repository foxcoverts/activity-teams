<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Filament\Admin\Resources\Activities\ActivityResource;
use App\Filament\Admin\Resources\Activities\Pages\ListActivities;
use App\Filament\Admin\Resources\Activities\Pages\ViewActivity;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class ActivityResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
    }

    public function test_the_activity_list_is_sorted_by_name(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $zebra = Activity::factory()->create(['name' => 'Zebra']);
        $archery = Activity::factory()->create(['name' => 'Archery']);
        $climbing = Activity::factory()->create(['name' => 'Climbing']);

        $this->actingAs($admin);

        Livewire::test(ListActivities::class)
            ->assertCanSeeTableRecords([$archery, $climbing, $zebra], inOrder: true)
            ->assertActionHasUrl(
                'create',
                ActivityResource::getUrl('create', panel: 'admin'),
            )
            ->assertActionHasUrl(
                TestAction::make('edit')->table($climbing),
                ActivityResource::getUrl('edit', ['record' => $climbing], panel: 'admin'),
            );

        Livewire::test(ViewActivity::class, ['record' => $climbing->getRouteKey()])
            ->assertActionHasUrl(
                'edit',
                ActivityResource::getUrl('edit', ['record' => $climbing], panel: 'admin'),
            );
    }

    public function test_the_activity_list_shows_audiences_and_an_empty_placeholder(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $scouts = Audience::factory()->create(['name' => 'Scouts']);
        $guides = Audience::factory()->create(['name' => 'Guides']);
        Activity::factory()
            ->withAudience($scouts)
            ->andAudience($guides)
            ->create(['name' => 'Climbing']);
        Activity::factory()->withoutAudiences()->create(['name' => 'Archery']);

        $this->actingAs($admin);

        Livewire::test(ListActivities::class)
            ->assertSee('Scouts')
            ->assertSee('Guides')
            ->assertSee('No audiences');
    }
}
