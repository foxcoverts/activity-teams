<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Venue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VenueOptionLabelTest extends TestCase
{
    /**
     * @param  array<string, string>  $attributes
     */
    #[DataProvider('optionLabelCases')]
    public function test_option_label_uses_the_best_available_place_hint(
        array $attributes,
        string $expected,
    ): void {
        $venue = new Venue($attributes);

        $this->assertSame($expected, $venue->optionLabel());
    }

    /**
     * @return \Iterator<string, array{array<string, string|null>, string}>
     */
    public static function optionLabelCases(): \Iterator
    {
        yield 'city and postcode' => [
            [
                'name' => 'Fox Hall',
                'street' => '1 Example Road',
                'city' => 'Anytown',
                'region' => 'Kent',
                'postcode' => 'AB1 2CD',
            ],
            'Fox Hall (Anytown, AB1 2CD)',
        ];
        yield 'region and postcode without city' => [
            [
                'name' => 'Fox Hall',
                'street' => '1 Example Road',
                'city' => null,
                'region' => 'Kent',
                'postcode' => 'AB1 2CD',
            ],
            'Fox Hall (Kent, AB1 2CD)',
        ];
        yield 'postcode only' => [
            [
                'name' => 'Fox Hall',
                'street' => '1 Example Road',
                'city' => null,
                'region' => null,
                'postcode' => 'AB1 2CD',
            ],
            'Fox Hall (AB1 2CD)',
        ];
        yield 'street when no place fields' => [
            [
                'name' => 'Fox Hall',
                'street' => '1 Example Road',
                'city' => null,
                'region' => null,
                'postcode' => null,
            ],
            'Fox Hall (1 Example Road)',
        ];
        yield 'name alone' => [
            [
                'name' => 'Fox Hall',
                'street' => null,
                'city' => null,
                'region' => null,
                'postcode' => null,
            ],
            'Fox Hall',
        ];
        yield 'whitespace city and postcode trim' => [
            [
                'name' => 'Fox Hall',
                'street' => null,
                'city' => '  Anytown  ',
                'region' => null,
                'postcode' => '  AB1 2CD  ',
            ],
            'Fox Hall (Anytown, AB1 2CD)',
        ];
    }
}
