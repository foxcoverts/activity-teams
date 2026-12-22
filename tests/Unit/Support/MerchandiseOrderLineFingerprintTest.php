<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\MerchandiseOrderLineFingerprint;
use App\Support\MerchandisePersonalisation;
use Tests\TestCase;

final class MerchandiseOrderLineFingerprintTest extends TestCase
{
    public function test_make_is_stable_for_the_same_inputs(): void
    {
        $personalisation = [
            ['key' => 'name', 'label' => 'Name', 'value' => 'Alex', 'surcharge' => '1.00'],
        ];

        $this->assertSame(
            MerchandiseOrderLineFingerprint::make('item-1', 'variant-1', $personalisation),
            MerchandiseOrderLineFingerprint::make('item-1', 'variant-1', $personalisation),
        );
    }

    public function test_make_changes_when_item_variant_or_personalisation_changes(): void
    {
        $personalisation = [
            ['key' => 'name', 'label' => 'Name', 'value' => 'Alex'],
        ];
        $base = MerchandiseOrderLineFingerprint::make('item-1', 'variant-1', $personalisation);

        $this->assertNotSame($base, MerchandiseOrderLineFingerprint::make('item-2', 'variant-1', $personalisation));
        $this->assertNotSame($base, MerchandiseOrderLineFingerprint::make('item-1', 'variant-2', $personalisation));
        $this->assertNotSame($base, MerchandiseOrderLineFingerprint::make('item-1', 'variant-1', [
            ['key' => 'name', 'label' => 'Name', 'value' => 'Sam'],
        ]));
    }

    public function test_make_uses_personalisation_fingerprint_not_raw_order(): void
    {
        $a = [
            ['key' => 'b', 'label' => 'B', 'value' => 'two'],
            ['key' => 'a', 'label' => 'A', 'value' => 'one'],
        ];
        $b = [
            ['key' => 'a', 'label' => 'A', 'value' => 'one'],
            ['key' => 'b', 'label' => 'B', 'value' => 'two'],
        ];

        $this->assertSame(
            MerchandisePersonalisation::fingerprint($a),
            MerchandisePersonalisation::fingerprint($b),
        );
        $this->assertSame(
            MerchandiseOrderLineFingerprint::make('i', 'v', $a),
            MerchandiseOrderLineFingerprint::make('i', 'v', $b),
        );
    }
}
