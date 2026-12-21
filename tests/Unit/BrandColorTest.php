<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\BrandColor;
use App\Models\Team;
use Filament\Support\Colors\Color;
use PHPUnit\Framework\TestCase;

final class BrandColorTest extends TestCase
{
    public function test_from_seed_is_deterministic(): void
    {
        $this->assertSame(BrandColor::fromSeed('Archery'), BrandColor::fromSeed('Archery'));
        $this->assertSame(BrandColor::fromSeed(''), BrandColor::fromSeed(''));
    }

    public function test_from_seed_picks_a_case(): void
    {
        $this->assertContains(BrandColor::fromSeed('Climbing'), BrandColor::cases());
    }

    public function test_hex_returns_a_six_digit_value_without_a_hash(): void
    {
        $hex = BrandColor::Blue->hex();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{6}$/', $hex);
        $this->assertSame(ltrim(Color::convertToHex(Color::Blue[400]), '#'), $hex);
        $this->assertNotSame(ltrim(Color::convertToHex(Color::Blue[500]), '#'), $hex);
    }

    public function test_team_brand_color_resolves_from_name_when_null_and_follows_renames(): void
    {
        $team = new Team(['name' => 'Archery', 'color' => null]);

        $this->assertNull($team->color);
        $this->assertSame(BrandColor::fromSeed('Archery'), $team->brandColor());

        $team->name = 'Climbing';

        $this->assertSame(BrandColor::fromSeed('Climbing'), $team->brandColor());
    }

    public function test_team_brand_color_stays_fixed_when_explicit_colour_is_set(): void
    {
        $team = new Team(['name' => 'Archery', 'color' => BrandColor::Rose]);

        $team->name = 'Climbing';

        $this->assertSame(BrandColor::Rose, $team->color);
        $this->assertSame(BrandColor::Rose, $team->brandColor());
    }
}
