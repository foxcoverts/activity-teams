<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Support\Forms;

use App\Filament\Support\Forms\EnumSelect;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Tests\TestCase;

final class EnumSelectTest extends TestCase
{
    public function test_static_options_render_translated_labels_and_decorative_icons_with_enum_colors(): void
    {
        resolve(Translator::class)->addLines(['select.ready' => 'Ready & waiting'], app()->getLocale());
        $field = EnumSelect::make('status')->options(ExampleStatus::class);

        $this->assertFalse($field->hasDynamicOptions());
        $this->assertFalse($field->hasDynamicSearchResults());
        $this->assertTrue($field->isHtmlAllowed());
        $options = $field->getOptionsForJs();
        $this->assertSame(['0', '1', '2'], array_column($options, 'value'));
        $this->assertStringContainsString('<svg', $options[0]['label']);
        $this->assertStringContainsString('aria-hidden="true"', $options[0]['label']);
        $this->assertStringContainsString('<strong>Ready &amp; waiting</strong>', $options[0]['label']);
        $this->assertStringContainsString('var(--success-500)', $options[0]['label']);
        $this->assertStringContainsString('#123456', $options[1]['label']);
        $this->assertStringContainsString('&lt;b&gt;Late&lt;/b&gt;', $options[1]['label']);
        $this->assertSame('No &lt;icon&gt;', $options[2]['label']);
    }

    public function test_an_icon_without_a_color_uses_the_case_name_when_there_is_no_label_contract(): void
    {
        $option = EnumSelect::make('direction')->options(ExampleDirection::class)->getOptionsForJs()[0];

        $this->assertSame('n', $option['value']);
        $this->assertStringContainsString('<svg', $option['label']);
        $this->assertStringNotContainsString('--color-', $option['label']);
        $this->assertSame('North', trim(strip_tags($option['label'])));
    }

    public function test_label_only_enums_keep_filaments_plain_text_rendering_and_local_search(): void
    {
        $field = EnumSelect::make('size')->options(ExampleSize::class)->searchable();

        $this->assertFalse($field->isHtmlAllowed());
        $this->assertFalse($field->hasDynamicSearchResults());
        $this->assertSame(['s' => 'Small & compact'], $field->getOptions());
    }

    public function test_search_matches_labels_and_optional_values_but_not_icon_markup(): void
    {
        $field = EnumSelect::make('status')->options(ExampleStatus::class)->searchable();

        $this->assertTrue($field->hasDynamicSearchResults());
        $this->assertSame([], $field->getSearchResultsForJs('svg'));
        $this->assertSame([], $field->getSearchResultsForJs('strong'));
        $this->assertSame([$field->getOptionsForJs()[1]], $field->getSearchResultsForJs('LATE'));
        $this->assertSame([], $field->getSearchResultsForJs('1'));
        $field->searchValues();
        $this->assertSame([$field->getOptionsForJs()[1]], $field->getSearchResultsForJs('1'));
    }

    public function test_grouped_options_keep_standalone_choices_icons_and_scalar_selections_in_order(): void
    {
        $field = EnumSelect::make('choices')->multiple()->groupedOptions([
            '__empty' => 'None & <other>',
            'Status' => ExampleStatus::class,
            'Direction' => ExampleDirection::class,
        ]);
        $form = $this->form($field);

        $field->state(['n', '0', '__empty']);

        $this->assertFalse($field->hasDynamicOptions());
        $options = $field->getOptions();
        $this->assertSame(['__empty', 'Status', 'Direction'], array_keys($options));
        $status = $this->optionGroup($options, 'Status');
        $direction = $this->optionGroup($options, 'Direction');
        $this->assertSame('None &amp; &lt;other&gt;', $this->optionLabel($options, '__empty'));
        $this->assertStringContainsString('var(--success-500)', $status[0]);
        $this->assertStringContainsString('<svg', $direction['n']);
        $this->assertSame([
            'n' => $direction['n'],
            0 => $status[0],
            '__empty' => $this->optionLabel($options, '__empty'),
        ], $field->getOptionLabels());
        $this->assertSame(['n', 0, '__empty'], $form->getState()['choices']);
    }

    public function test_grouped_search_keeps_matching_groups_only_and_ignores_icon_markup(): void
    {
        $field = EnumSelect::make('choice')->searchable()->groupedOptions([
            'none' => 'None',
            'Direction' => ExampleDirection::class,
            'Size' => ExampleSize::class,
        ]);

        $this->assertSame(['Size' => ['s' => 'Small &amp; compact']], $field->getSearchResults('COMPACT'));
        $this->assertSame(['none' => 'None'], $field->getSearchResults('none'));
        $this->assertSame([], $field->getSearchResults('svg'));
        $this->assertSame(['Direction'], array_keys($field->getSearchResults('north')));
    }

    public function test_group_labels_are_not_selectable_values(): void
    {
        $field = EnumSelect::make('choice')->groupedOptions(['Direction' => ExampleDirection::class]);
        $form = $this->form($field);
        $field->state('Direction');

        $this->expectException(ValidationException::class);
        $form->getState();
    }

    public function test_zero_default_shows_the_same_icon_when_selected_and_can_be_cleared(): void
    {
        $field = EnumSelect::make('status')->options(ExampleStatus::class)->default(ExampleStatus::Ready)->nullable();
        $form = $this->form($field);

        $this->assertSame($field->getOptionsForJs()[0]['label'], $field->getOptionLabel());
        $this->assertSame(ExampleStatus::Ready, $form->getState()['status']);
        $field->state(null);
        $this->assertNull($form->getState()['status']);
    }

    public function test_multiple_selected_labels_and_submitted_cases_preserve_order(): void
    {
        $field = EnumSelect::make('status')->options(ExampleStatus::class)->multiple();
        $form = $this->form($field);
        $field->state(['1', '0']);

        $options = $field->getOptionsForJs();
        $this->assertSame([$options[1], $options[0]], $field->getOptionLabelsForJs());
        $this->assertSame([ExampleStatus::Late, ExampleStatus::Ready], $form->getState()['status']);
    }

    public function test_a_disabled_option_is_unavailable_in_the_list_and_on_submission(): void
    {
        $field = EnumSelect::make('status')->options(ExampleStatus::class)
            ->disableOptionWhen(fn (int $value): bool => $value === ExampleStatus::Late->value);
        $form = $this->form($field);
        $field->state('1');

        $this->assertSame([false, true, false], array_column($field->getOptionsForJs(), 'isDisabled'));
        $this->expectException(ValidationException::class);
        $form->getState();
    }

    public function test_invalid_backing_values_are_rejected_even_when_the_field_is_nullable(): void
    {
        $field = EnumSelect::make('status')->options(ExampleStatus::class)->nullable();
        $form = $this->form($field);
        $form->rawState(['status' => '999']);

        $this->expectException(ValidationException::class);
        $form->getState();
    }

    private function form(EnumSelect $field): Schema
    {
        $component = new class extends Component implements HasSchemas
        {
            use InteractsWithSchemas;

            /** @var array<string, mixed> */
            public array $data = [];
        };

        return Schema::make($component)->statePath('data')->components([$field])->fill();
    }
}

enum ExampleStatus: int implements HasColor, HasIcon, HasLabel
{
    case Ready = 0;
    case Late = 1;
    case Unknown = 2;

    public function getLabel(): string|HtmlString
    {
        return match ($this) {
            self::Ready => new HtmlString('<strong>'.e(__('select.ready')).'</strong>'),
            self::Late => '<b>Late</b>',
            self::Unknown => 'No <icon>',
        };
    }

    public function getIcon(): ?Heroicon
    {
        return match ($this) {
            self::Ready => Heroicon::CheckCircle,
            self::Late => Heroicon::Clock,
            self::Unknown => null,
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Ready => 'success',
            self::Late => [500 => '#123456'],
            self::Unknown => null,
        };
    }
}

enum ExampleDirection: string implements HasIcon
{
    case North = 'n';

    public function getIcon(): string
    {
        return 'heroicon-o-arrow-up';
    }
}

enum ExampleSize: string implements HasLabel
{
    case Small = 's';

    public function getLabel(): string
    {
        return 'Small & compact';
    }
}
