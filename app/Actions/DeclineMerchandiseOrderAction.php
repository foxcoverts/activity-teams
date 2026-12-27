<?php

namespace App\Actions;

use App\Enums\MerchandiseOrderStatus;
use App\Models\MerchandiseOrder;
use App\Models\User;
use App\Notifications\MerchandiseOrderDeclinedNotification;
use App\Support\ResolveMerchandiseOrderSubmittedInbox;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class DeclineMerchandiseOrderAction
{
    public function __invoke(MerchandiseOrder $order, User $user, string $reason): MerchandiseOrder
    {
        $order->loadMissing(['team', 'user']);

        if (! $user->can('decline', $order)) {
            throw ValidationException::withMessages([
                'order' => __('You cannot decline this order.'),
            ]);
        }

        if (! $order->canBeReviewed()) {
            throw ValidationException::withMessages([
                'order' => __('This order can no longer be declined.'),
            ]);
        }

        $validated = Validator::make(
            ['decline_reason' => $reason],
            [
                'decline_reason' => ['required', 'string', 'min:3', 'max:2000'],
            ],
        )->validate();

        $order->update([
            'status' => MerchandiseOrderStatus::Declined,
            'declined_at' => now(),
            'accepted_at' => null,
            'acceptance_note' => null,
            'decline_reason' => trim($validated['decline_reason']),
        ]);

        $order = $order->refresh()->load(['user', 'team', 'lines']);

        resolve(ResolveMerchandiseOrderSubmittedInbox::class)($order);

        $member = $order->user;

        if ($member instanceof User && ! $member->is($user)) {
            $member->notify(new MerchandiseOrderDeclinedNotification($order));
        }

        return $order;
    }
}
