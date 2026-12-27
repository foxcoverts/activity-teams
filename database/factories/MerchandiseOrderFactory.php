<?php

namespace Database\Factories;

use App\Enums\MerchandiseOrderStatus;
use App\Models\MerchandiseOrder;
use App\Models\MerchandiseOrderLine;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MerchandiseOrder>
 */
class MerchandiseOrderFactory extends Factory
{
    protected $model = MerchandiseOrder::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory()->withShop(),
            'user_id' => User::factory(),
            'status' => MerchandiseOrderStatus::Submitted,
            'order_discount' => '0.00',
            'amount_due' => '0.00',
            'decline_reason' => null,
            'acceptance_note' => null,
            'submitted_at' => now(),
            'cancelled_at' => null,
            'accepted_at' => null,
            'paid_at' => null,
            'declined_at' => null,
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => MerchandiseOrderStatus::Cancelled,
            'cancelled_at' => now(),
        ]);
    }

    public function accepted(?string $amountDue = null): static
    {
        return $this->state(function () use ($amountDue): array {
            $due = $amountDue ?? '0.00';

            return [
                'status' => MerchandiseOrderStatus::Accepted,
                'accepted_at' => now(),
                'amount_due' => $due,
                'paid_at' => (float) $due > 0 ? null : now(),
            ];
        });
    }

    public function unpaid(string $amountDue = '10.00'): static
    {
        return $this->accepted($amountDue);
    }

    public function paid(string $amountDue = '10.00'): static
    {
        return $this->state(fn (): array => [
            'status' => MerchandiseOrderStatus::Accepted,
            'accepted_at' => now(),
            'amount_due' => $amountDue,
            'paid_at' => now(),
        ]);
    }

    public function declined(?string $reason = null): static
    {
        return $this->state(fn (): array => [
            'status' => MerchandiseOrderStatus::Declined,
            'declined_at' => now(),
            'decline_reason' => $reason ?? 'Not available.',
        ]);
    }

    public function approved(?string $amountDue = null): static
    {
        return $this->accepted($amountDue);
    }

    public function rejected(?string $reason = null): static
    {
        return $this->declined($reason);
    }

    /**
     * @param  array<string, mixed>|null  $overrides
     */
    public function withLine(?array $overrides = null): static
    {
        return $this->afterCreating(function (MerchandiseOrder $order) use ($overrides): void {
            MerchandiseOrderLine::factory()->for($order, 'order')->create($overrides ?? []);
        });
    }
}
