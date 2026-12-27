<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Support\Tables;

use App\Filament\Support\Forms\PersonSelect;
use App\Filament\Support\Person;
use App\Filament\Support\Tables\PersonFilter;
use App\Models\User;
use Filament\Tables\Filters\Indicator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PersonFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_form_field_is_a_person_select(): void
    {
        $filter = PersonFilter::make('holder_id');

        $field = $filter->getFormField();

        $this->assertInstanceOf(PersonSelect::class, $field);
        $this->assertTrue($field->isHtmlAllowed());
        $this->assertFalse($field->isNative());
    }

    public function test_the_indicator_uses_the_person_name_rather_than_avatar_html(): void
    {
        $person = User::factory()->create(['name' => 'Casey Holder']);
        $filter = $this->filter(['value' => $person->id])->label('Holder');

        $indicators = $filter->getIndicators();

        $this->assertCount(1, $indicators);
        $this->assertSame('Holder: Casey Holder', $indicators[0]->getLabel());
    }

    public function test_the_empty_relationship_indicator_uses_the_empty_option_label(): void
    {
        $filter = $this->filter(['value' => '__empty'])
            ->label('Managers')
            ->relationship('activeManagers', 'name', hasEmptyOption: true);

        $indicators = $filter->getIndicators();

        $this->assertCount(1, $indicators);
        $this->assertSame(
            'Managers: '.$filter->getEmptyRelationshipOptionLabel(),
            $indicators[0]->getLabel(),
        );
    }

    public function test_a_blank_or_unknown_value_has_no_indicator(): void
    {
        $this->assertSame([], $this->filter([])->getIndicators());
        $this->assertSame([], $this->filter(['value' => 999_999])->getIndicators());
    }

    public function test_grouped_search_matches_person_names_inside_a_group(): void
    {
        $casey = User::factory()->create(['name' => 'Casey Holder']);
        $riley = User::factory()->create(['name' => 'Riley Holder']);
        $field = PersonSelect::make('user_id')->options([
            'me' => __('Me'),
            __('Members') => Person::optionsFor([$casey, $riley]),
        ]);

        $matches = $field->getSearchResults('Casey');
        $members = $matches[__('Members')] ?? null;

        $this->assertSame([__('Members')], array_keys($matches));
        $this->assertIsArray($members);
        $this->assertArrayHasKey((string) $casey->getKey(), $members);
        $this->assertArrayNotHasKey((string) $riley->getKey(), $members);
        $this->assertSame([], $field->getSearchResults('img'));
    }

    public function test_a_custom_indicator_can_replace_the_default(): void
    {
        $person = User::factory()->create(['name' => 'Casey Holder']);
        $indicator = Indicator::make('Custom')->removable(false);
        $filter = $this->filter(['value' => $person->id])->indicator($indicator);

        $this->assertSame([$indicator], $filter->getIndicators());
    }

    /** @param array<string, mixed> $state */
    private function filter(array $state): PersonFilter
    {
        $filter = new class('holder_id') extends PersonFilter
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
