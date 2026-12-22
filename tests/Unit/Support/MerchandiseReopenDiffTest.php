<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Enums\MerchandiseOrderStatus;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseOrder;
use App\Models\MerchandiseOrderLine;
use App\Support\MerchandiseReopenDiff;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MerchandiseReopenDiffTest extends TestCase
{
    public function test_identical_quantities_and_fingerprints_are_identical(): void
    {
        $order = $this->order(MerchandiseOrderStatus::Accepted, [
            $this->orderLine('item-1', 'variant-1', 2),
        ]);
        $basket = collect([
            $this->basketLine('item-1', 'variant-1', 2),
        ]);

        $this->assertSame(MerchandiseReopenDiff::Identical, MerchandiseReopenDiff::classify($order, $basket));
    }

    public function test_qty_down_from_accepted_is_safe_only(): void
    {
        $order = $this->order(MerchandiseOrderStatus::Accepted, [
            $this->orderLine('item-1', 'variant-1', 3),
        ]);
        $basket = collect([
            $this->basketLine('item-1', 'variant-1', 1),
        ]);

        $this->assertSame(MerchandiseReopenDiff::SafeOnly, MerchandiseReopenDiff::classify($order, $basket));
    }

    public function test_qty_up_from_accepted_needs_look(): void
    {
        $order = $this->order(MerchandiseOrderStatus::Accepted, [
            $this->orderLine('item-1', 'variant-1', 1),
        ]);
        $basket = collect([
            $this->basketLine('item-1', 'variant-1', 2),
        ]);

        $this->assertSame(MerchandiseReopenDiff::NeedsLook, MerchandiseReopenDiff::classify($order, $basket));
    }

    public function test_new_fingerprint_from_accepted_needs_look(): void
    {
        $order = $this->order(MerchandiseOrderStatus::Accepted, [
            $this->orderLine('item-1', 'variant-1', 1),
        ]);
        $basket = collect([
            $this->basketLine('item-1', 'variant-2', 1),
        ]);

        $this->assertSame(MerchandiseReopenDiff::NeedsLook, MerchandiseReopenDiff::classify($order, $basket));
    }

    /**
     * @return \Iterator<string, array{MerchandiseOrderStatus}>
     */
    public static function nonAcceptedPriorProvider(): \Iterator
    {
        yield 'submitted' => [MerchandiseOrderStatus::Submitted];
        yield 'declined' => [MerchandiseOrderStatus::Declined];
    }

    #[DataProvider('nonAcceptedPriorProvider')]
    public function test_any_change_from_non_accepted_prior_needs_look(MerchandiseOrderStatus $prior): void
    {
        $order = $this->order($prior, [
            $this->orderLine('item-1', 'variant-1', 2),
        ]);
        $basket = collect([
            $this->basketLine('item-1', 'variant-1', 1),
        ]);

        $this->assertSame(MerchandiseReopenDiff::NeedsLook, MerchandiseReopenDiff::classify($order, $basket));
    }

    /**
     * @param  list<MerchandiseOrderLine>  $lines
     */
    private function order(MerchandiseOrderStatus $amendingFrom, array $lines): MerchandiseOrder
    {
        $order = new MerchandiseOrder([
            'status' => MerchandiseOrderStatus::Amending,
            'amending_from' => $amendingFrom->value,
        ]);
        $order->setRelation('lines', new Collection($lines));

        return $order;
    }

    private function orderLine(string $itemId, string $variantId, int $quantity): MerchandiseOrderLine
    {
        return new MerchandiseOrderLine([
            'merchandise_item_id' => $itemId,
            'merchandise_item_variant_id' => $variantId,
            'quantity' => $quantity,
            'personalisation' => [],
        ]);
    }

    private function basketLine(string $itemId, string $variantId, int $quantity): MerchandiseBasketLine
    {
        return new MerchandiseBasketLine([
            'merchandise_item_id' => $itemId,
            'merchandise_item_variant_id' => $variantId,
            'quantity' => $quantity,
            'personalisation' => [],
        ]);
    }
}
