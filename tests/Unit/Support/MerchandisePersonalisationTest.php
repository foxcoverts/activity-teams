<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\MerchandisePersonalisation;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MerchandisePersonalisationTest extends TestCase
{
    /**
     * @return \Iterator<string, array{mixed, string|null}>
     */
    public static function surchargeProvider(): \Iterator
    {
        yield 'null' => [null, null];
        yield 'empty string' => ['', null];
        yield 'zero' => [0, null];
        yield 'negative' => [-1, null];
        yield 'non numeric' => ['abc', null];
        yield 'integer' => [3, '3.00'];
        yield 'float string' => ['3.5', '3.50'];
        yield 'already two places' => ['3.50', '3.50'];
    }

    #[DataProvider('surchargeProvider')]
    public function test_normalize_surcharge(mixed $value, ?string $expected): void
    {
        $this->assertSame($expected, MerchandisePersonalisation::normalizeSurcharge($value));
    }

    public function test_fingerprint_is_stable_for_key_order_and_ignores_labels(): void
    {
        $a = [
            ['key' => 'b', 'label' => 'B', 'value' => 'two'],
            ['key' => 'a', 'label' => 'A', 'value' => 'one'],
        ];
        $b = [
            ['key' => 'a', 'label' => 'Different', 'value' => 'one'],
            ['key' => 'b', 'label' => 'Also different', 'value' => 'two'],
        ];

        $this->assertSame(
            MerchandisePersonalisation::fingerprint($a),
            MerchandisePersonalisation::fingerprint($b),
        );
    }

    public function test_fingerprint_changes_when_a_value_changes(): void
    {
        $base = [
            ['key' => 'a', 'label' => 'A', 'value' => 'one'],
        ];
        $changed = [
            ['key' => 'a', 'label' => 'A', 'value' => 'two'],
        ];

        $this->assertNotSame(
            MerchandisePersonalisation::fingerprint($base),
            MerchandisePersonalisation::fingerprint($changed),
        );
    }

    public function test_surcharge_total_sums_answered_surcharges(): void
    {
        $this->assertSame(0.0, MerchandisePersonalisation::surchargeTotal([]));
        $this->assertSame(5.5, MerchandisePersonalisation::surchargeTotal([
            ['key' => 'a', 'label' => 'A', 'value' => 'x', 'surcharge' => '2.50'],
            ['key' => 'b', 'label' => 'B', 'value' => 'y', 'surcharge' => '3'],
            ['key' => 'c', 'label' => 'C', 'value' => 'z', 'surcharge' => null],
        ]));
    }
}
