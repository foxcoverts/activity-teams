<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Support\Tables;

use App\Filament\Support\Forms\TeamSelect;
use App\Filament\Support\Tables\TeamFilter;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class TeamFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_form_field_is_a_team_select(): void
    {
        $filter = TeamFilter::make('team_id');

        $field = $filter->getFormField();

        $this->assertInstanceOf(TeamSelect::class, $field);
        $this->assertTrue($field->isHtmlAllowed());
        $this->assertFalse($field->isNative());
    }

    public function test_the_indicator_uses_the_team_name_rather_than_avatar_html(): void
    {
        $team = Team::factory()->create(['name' => 'Climbing']);
        $filter = $this->filter(['value' => $team->id])->label('Team');

        $indicators = $filter->getIndicators();

        $this->assertCount(1, $indicators);
        $this->assertSame('Team: Climbing', $indicators[0]->getLabel());
    }

    public function test_a_blank_or_unknown_value_has_no_indicator(): void
    {
        $this->assertSame([], $this->filter([])->getIndicators());
        $this->assertSame([], $this->filter(['value' => 'missing-team'])->getIndicators());
    }

    /** @param array<string, mixed> $state */
    private function filter(array $state): TeamFilter
    {
        $filter = new class('team_id') extends TeamFilter
        {
            /** @var array<string, mixed> */
            public array $state;

            /**
             * @return array<string, mixed>
             */
            public function getState(): array
            {
                return $this->state;
            }
        };
        $filter->configure();
        $filter->state = $state;

        return $filter;
    }
}
