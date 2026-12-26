<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Support\Forms;

use App\Filament\Support\Forms\TeamSelect;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class TeamSelectTest extends TestCase
{
    use RefreshDatabase;

    public function test_static_id_options_render_a_rounded_mark_and_the_team_name(): void
    {
        $team = Team::factory()->create(['name' => 'Climbing']);
        $field = TeamSelect::make('team_id')
            ->options([$team->id => $team->name]);

        $label = $field->getOptions()[$team->id] ?? null;

        $this->assertIsString($label);
        $this->assertStringContainsString('Climbing', $label);
        $this->assertStringContainsString(e((string) $team->getFilamentAvatarUrl()), $label);
        $this->assertStringContainsString('rounded-md', $label);
        $this->assertStringNotContainsString('rounded-full', $label);
        $this->assertTrue($field->isHtmlAllowed());
        $this->assertFalse($field->isNative());
    }

    public function test_search_matches_team_names_but_not_avatar_markup(): void
    {
        $climbing = Team::factory()->create(['name' => 'Climbing']);
        Team::factory()->create(['name' => 'Archery']);

        $field = TeamSelect::make('team_id')
            ->options(Team::query()->orderBy('name')->pluck('name', 'id')->all());

        $this->assertTrue($field->hasDynamicSearchResults());
        $this->assertSame([], $field->getSearchResultsForJs('img'));
        $this->assertSame([], $field->getSearchResultsForJs('ui-avatars'));

        $matches = $field->getSearchResultsForJs('Climbing');

        $this->assertCount(1, $matches);
        $this->assertSame($climbing->id, $matches[0]['value']);
        $this->assertStringContainsString('Climbing', $matches[0]['label']);
    }
}
