<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Mobile\ChipTone;
use App\Support\Mobile\SelectOption;
use App\Support\Palette;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use PHPUnit\Framework\TestCase;

final class SelectOptionTest extends TestCase
{
    public function test_array_shape_carries_rich_data_for_the_enhancer(): void
    {
        $option = new SelectOption(
            value: '01user',
            label: 'Alex Fox',
            group: 'Members',
            description: 'Foxes',
            avatarUrl: 'https://example.test/a.png',
            color: Palette::positive(),
        );

        $this->assertSame([
            'value' => '01user',
            'label' => 'Alex Fox',
            'group' => 'Members',
            'description' => 'Foxes',
            'avatar_url' => 'https://example.test/a.png',
            'icon' => null,
            'tone' => ChipTone::vars(Palette::positive()),
            'disabled' => false,
        ], $option->toArray());
    }

    public function test_native_label_appends_description_only_when_present(): void
    {
        $this->assertSame('Alex Fox · Foxes', (new SelectOption('1', 'Alex Fox', description: 'Foxes'))->nativeLabel());
        $this->assertSame('Alex Fox', (new SelectOption('1', 'Alex Fox'))->nativeLabel());
    }

    public function test_array_shape_serializes_heroicon_enum_icons_for_the_enhancer(): void
    {
        $option = new SelectOption('attended', 'Attended', icon: Heroicon::OutlinedCheck);

        $this->assertSame('heroicon-o-check', $option->toArray()['icon']);
    }

    public function test_from_enum_uses_label_icon_and_colour(): void
    {
        $option = SelectOption::fromEnum(SelectOptionTestWeather::Sunny, group: 'Weather');

        $this->assertSame('sunny', $option->value);
        $this->assertSame('Sunny', $option->label);
        $this->assertSame('Weather', $option->group);
        $this->assertSame(Heroicon::OutlinedSun, $option->icon);
        $this->assertSame('heroicon-o-sun', $option->toArray()['icon']);
        $this->assertSame(ChipTone::vars(Palette::uncertain()), $option->toArray()['tone']);
    }

    public function test_from_enum_keeps_string_icons_and_drops_named_colours(): void
    {
        $option = SelectOption::fromEnum(SelectOptionTestWeather::Rain);

        $this->assertSame('lucide-cloud-rain', $option->icon);
        $this->assertNull($option->toArray()['tone']);
    }
}

enum SelectOptionTestWeather: string implements HasColor, HasIcon, HasLabel
{
    case Sunny = 'sunny';
    case Rain = 'rain';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getIcon(): string|Heroicon
    {
        return match ($this) {
            self::Sunny => Heroicon::OutlinedSun,
            self::Rain => 'lucide-cloud-rain',
        };
    }

    /**
     * @return string|array<int, string>
     */
    public function getColor(): string|array
    {
        return match ($this) {
            self::Sunny => Palette::uncertain(),
            self::Rain => 'info',
        };
    }
}
