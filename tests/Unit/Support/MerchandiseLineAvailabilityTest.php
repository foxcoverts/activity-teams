<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Enums\MerchandiseAvailability;
use App\Enums\MerchandiseLineIssue;
use App\Models\MerchandiseItem;
use App\Models\MerchandiseItemVariant;
use App\Support\MerchandiseLineAvailability;
use Tests\TestCase;

final class MerchandiseLineAvailabilityTest extends TestCase
{
    public function test_missing_item_or_variant_is_ghost(): void
    {
        $this->assertSame(
            MerchandiseLineIssue::Ghost,
            MerchandiseLineAvailability::classify(null, null, [], 'team-1'),
        );
    }

    public function test_item_from_another_team_is_ghost(): void
    {
        $item = $this->item('item-1', 'team-1');
        $variant = $this->variant('variant-1', 'item-1');

        $this->assertSame(
            MerchandiseLineIssue::Ghost,
            MerchandiseLineAvailability::classify($item, $variant, [], 'team-2'),
        );
    }

    public function test_unavailable_item_is_ghost(): void
    {
        $item = $this->item('item-1', 'team-1', MerchandiseAvailability::Mothballed);
        $variant = $this->variant('variant-1', 'item-1');

        $this->assertSame(
            MerchandiseLineIssue::Ghost,
            MerchandiseLineAvailability::classify($item, $variant, [], 'team-1'),
        );
    }

    public function test_unavailable_or_mismatched_variant_is_variant_unavailable(): void
    {
        $item = $this->item('item-1', 'team-1');
        $wrongItem = $this->variant('variant-1', 'item-2');
        $draft = $this->variant('variant-2', 'item-1', MerchandiseAvailability::Draft);

        $this->assertSame(
            MerchandiseLineIssue::VariantUnavailable,
            MerchandiseLineAvailability::classify($item, $wrongItem, [], 'team-1'),
        );
        $this->assertSame(
            MerchandiseLineIssue::VariantUnavailable,
            MerchandiseLineAvailability::classify($item, $draft, [], 'team-1'),
        );
    }

    public function test_missing_required_personalisation_is_invalid(): void
    {
        $item = $this->item('item-1', 'team-1', MerchandiseAvailability::Available, [
            ['key' => 'name', 'label' => 'Name', 'required' => true, 'surcharge' => null],
        ]);
        $variant = $this->variant('variant-1', 'item-1');

        $this->assertSame(
            MerchandiseLineIssue::PersonalisationInvalid,
            MerchandiseLineAvailability::classify($item, $variant, [], 'team-1'),
        );
    }

    public function test_valid_line_returns_null(): void
    {
        $item = $this->item('item-1', 'team-1', MerchandiseAvailability::Available, [
            ['key' => 'name', 'label' => 'Name', 'required' => true, 'surcharge' => null],
        ]);
        $variant = $this->variant('variant-1', 'item-1');

        $this->assertNull(MerchandiseLineAvailability::classify(
            $item,
            $variant,
            [['key' => 'name', 'label' => 'Name', 'value' => 'Alex']],
            'team-1',
        ));
    }

    /**
     * @param  list<array{key: string, label: string, required: bool, surcharge: ?string}>  $fields
     */
    private function item(
        string $id,
        string $teamId,
        MerchandiseAvailability $availability = MerchandiseAvailability::Available,
        array $fields = [],
    ): MerchandiseItem {
        $item = new MerchandiseItem;
        $item->forceFill([
            'id' => $id,
            'team_id' => $teamId,
            'availability' => $availability,
            'personalisation_fields' => $fields,
        ]);

        return $item;
    }

    private function variant(
        string $id,
        string $itemId,
        MerchandiseAvailability $availability = MerchandiseAvailability::Available,
    ): MerchandiseItemVariant {
        $variant = new MerchandiseItemVariant;
        $variant->forceFill([
            'id' => $id,
            'merchandise_item_id' => $itemId,
            'availability' => $availability,
        ]);

        return $variant;
    }
}
