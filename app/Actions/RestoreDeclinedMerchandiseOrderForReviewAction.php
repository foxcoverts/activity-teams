<?php

namespace App\Actions;

use App\Enums\MerchandiseOrderStatus;
use App\Models\MerchandiseOrder;
use App\Models\User;
use App\Support\ResolveMerchandiseOrderDeclinedInbox;
use Illuminate\Validation\ValidationException;

class RestoreDeclinedMerchandiseOrderForReviewAction
{
    public function __invoke(MerchandiseOrder $order, User $user): MerchandiseOrder
    {
        $order->loadMissing(['team', 'lines']);

        if (! $user->can('restoreForReview', $order)) {
            throw ValidationException::withMessages([
                'order' => __('You cannot return this order for review.'),
            ]);
        }

        if (! $order->canBeRestoredForReviewByManager()) {
            throw ValidationException::withMessages([
                'order' => __('This order cannot be returned for review.'),
            ]);
        }

        $order->update([
            'status' => MerchandiseOrderStatus::Submitted,
            'declined_at' => null,
            'decline_reason' => null,
            'resubmitted_at' => now(),
            'prior_review_status' => MerchandiseOrderStatus::Declined->value,
        ]);

        $order = $order->refresh()->load(['lines', 'user', 'team']);

        resolve(ResolveMerchandiseOrderDeclinedInbox::class)($order);

        return $order;
    }
}
